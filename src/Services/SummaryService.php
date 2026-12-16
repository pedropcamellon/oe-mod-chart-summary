<?php

/**
 * OpenEMR Patient Chart Summary - Summary Service
 *
 * @package   OpenEMR
 * @link      http://www.open-emr.org
 * @author    Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary\Services;

use OpenEMR\Common\Uuid\UuidRegistry;
use OpenEMR\Modules\ChartSummary\Models\PatientChartData;
use OpenEMR\Modules\ChartSummary\Models\SummaryGenerationRequest;
use OpenEMR\Modules\ChartSummary\Models\SummaryResult;
use OpenEMR\Modules\ChartSummary\Services\Providers\ProviderFactory;
use OpenEMR\Modules\ChartSummary\Services\Providers\SummaryProviderInterface;
use OpenEMR\Modules\ChartSummary\Utilities\SummaryTimeframe;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;

class SummaryService
{
    private FilesystemAdapter $cache;
    private ConfigService $configService;
    private PatientDataService $patientDataService;
    private SummaryProviderInterface $summaryProvider;
    private string $tableName = 'module_chart_summary_summaries';

    /**
     * SummaryService constructor
     *
     * @param ConfigService $configService Optional config service
     * @param SummaryProviderInterface|null $summaryProvider Optional summary provider
     * @param PatientDataService|null $patientDataService Optional patient data service
     */
    public function __construct(
        ?ConfigService $configService = null,
        ?SummaryProviderInterface $summaryProvider = null,
        ?PatientDataService $patientDataService = null
    ) {
        $this->configService = $configService ?? new ConfigService();
        $this->summaryProvider = $summaryProvider ?? ProviderFactory::create($this->configService);
        $this->patientDataService = $patientDataService ?? new PatientDataService($this->configService);

        // Initialize cache with proper path
        // Check if OE_SITE_DIR is set, otherwise use a fallback
        if (!empty($GLOBALS['OE_SITE_DIR'])) {
            $cachePath = $GLOBALS['OE_SITE_DIR'] . '/documents/cache';
        } else {
            // Fallback: try to construct path from sites directory
            $siteId = $_SESSION['site_id'] ?? 'default';
            if (!empty($GLOBALS['OE_SITES_DIR'])) {
                $cachePath = $GLOBALS['OE_SITES_DIR'] . '/' . $siteId . '/documents/cache';
            } else {
                // Last resort: use system temp directory
                $cachePath = sys_get_temp_dir() . '/openemr_cache';
                error_log("SummaryService: OE_SITE_DIR not set, using temp directory: " . $cachePath);
            }
        }

        // Ensure cache directory exists
        if (!is_dir($cachePath)) {
            if (!mkdir($cachePath, 0755, true)) {
                error_log("SummaryService: Failed to create cache directory: " . $cachePath);
            }
        }

        $this->cache = new FilesystemAdapter('patient_summaries', 0, $cachePath);
    }

    /**
     * Get the stored summary for a patient. This never generates a summary, because
     * generation requires an explicit timeframe.
     *
     * @param int $pid Patient ID
     * @return SummaryResult Result containing the stored summary or an error message
     */
    public function getPatientSummary($pid)
    {
        try {
            $pid = intval($pid);
            if ($pid <= 0) {
                return SummaryResult::failure('Invalid patient ID');
            }

            $summary = $this->findStoredSummaryText($pid);
            if (empty($summary)) {
                return SummaryResult::failure('No summary is available yet. Select a timeframe and generate a summary.');
            }

            return SummaryResult::success($summary, null, true);
        } catch (\Exception $e) {
            error_log('Error getting patient summary (' . get_class($e) . ')');
            return SummaryResult::failure('Unable to retrieve the patient summary. Please try again.');
        }
    }

    /**
     * Fetch chart data and generate a summary for a validated request.
     *
     * @param SummaryGenerationRequest $summaryGenerationRequest Validated summary generation request
     * @return SummaryResult Result of the summary generation
     */
    public function generateSummary(SummaryGenerationRequest $summaryGenerationRequest): SummaryResult
    {
        $patientId = $summaryGenerationRequest->getPatientId();

        try {
            try {
                $patientData = $this->patientDataService->getPatientData(
                    $patientId,
                    $summaryGenerationRequest->getTimeframe(),
                    true
                );
            } catch (\Throwable $patientDataException) {
                error_log('Error retrieving patient chart data (' . get_class($patientDataException) . ')');
                return SummaryResult::failure('Unable to retrieve patient chart data. Please try again.');
            }

            if (empty($patientData->getDemographics()->toArray())) {
                return SummaryResult::failure('Missing required patient demographics data');
            }

            return $this->generateSummaryFromPatientData(
                $patientId,
                $patientData,
                $summaryGenerationRequest->shouldForceRefresh(),
                $summaryGenerationRequest->getProviderSpecialty(),
                $summaryGenerationRequest->getTimeframe()
            );
        } catch (\Throwable $exception) {
            error_log('Error generating patient summary (' . get_class($exception) . ')');
            return SummaryResult::failure('Unable to generate the patient summary. Please try again.');
        }
    }

    /**
     * Generate a summary from already fetched patient chart data.
     *
     * @param int $pid Patient ID
     * @param PatientChartData $patientData Patient chart data
     * @param bool $forceRefresh Force refresh the summary
     * @param string|null $providerSpecialty Provider specialty (optional)
     * @param string $timeframe Required time frame for summary
     * @return SummaryResult Result of the summary generation
     */
    private function generateSummaryFromPatientData(
        $pid,
        PatientChartData $patientData,
        $forceRefresh,
        ?string $providerSpecialty,
        string $timeframe
    ): SummaryResult {
        try {
            $timeframe = SummaryTimeframe::requireSupported($timeframe);
        } catch (\InvalidArgumentException $e) {
            return SummaryResult::failure($e->getMessage());
        }

        $cacheKey = "patient_summary_{$pid}";

        try {
            $cacheTtl = intval($this->configService->getConfigValue('cache_ttl', 3600));
            error_log("SummaryService::generateSummary - Starting summary generation.");

            if ($forceRefresh) {
                error_log("SummaryService::generateSummary - Clearing summary cache.");
                $this->cache->delete($cacheKey);
            }

            if (empty($providerSpecialty)) {
                $providerSpecialty = $this->getProviderSpecialty($pid);
                error_log("SummaryService::generateSummary - Provider specialty resolved.");
            }

            if (empty($patientData->getDemographics()->toArray())) {
                error_log("SummaryService::generateSummary - Invalid patient chart data.");
                return SummaryResult::failure('Invalid patient data');
            }

            // Providers de-identify and verify the chart before making a request.
            error_log("SummaryService::generateSummary - Calling selected summary provider.");
            $result = $this->summaryProvider->generatePatientSummary($patientData, $providerSpecialty, $timeframe);

            if (!$result->isSuccessful()) {
                $message = $result->getMessage() ?? 'Unknown error';
                error_log("SummaryService::generateSummary - Selected summary provider returned a failure.");
                return SummaryResult::failure($message);
            }

            $summary = $result->getSummary() ?? '';
            error_log("SummaryService::generateSummary - Summary generated successfully.");
            $this->persistGeneratedSummary($pid, $patientData, $summary, $cacheKey, $cacheTtl);

            return SummaryResult::success($summary, $result->getGeneratedAt() ?? date('Y-m-d H:i:s'));
        } catch (\Throwable $e) {
            error_log('SummaryService::generateSummary - Critical error (' . get_class($e) . ')');
            return SummaryResult::failure('Unable to generate the patient summary. Please try again.');
        }
    }

    /** @param mixed $pid */
    private function persistGeneratedSummary($pid, PatientChartData $patientData, string $summary, string $cacheKey, int $cacheTtl): void
    {
        try {
            $demographics = $patientData->getDemographics()->toArray();
            $this->saveSummary($pid, $summary, $demographics['uuid'] ?? null);
            error_log("SummaryService::generateSummary - Summary saved to database.");
        } catch (\Throwable $dbEx) {
            error_log('SummaryService::generateSummary - Database save failed (' . get_class($dbEx) . ')');
        }

        try {
            $cacheItem = $this->cache->getItem($cacheKey);
            $cacheItem->set($summary);
            $cacheItem->expiresAfter($cacheTtl);
            $this->cache->save($cacheItem);
            error_log("SummaryService::generateSummary - Summary saved to cache.");
        } catch (\Throwable $cacheEx) {
            error_log('SummaryService::generateSummary - Cache save failed (' . get_class($cacheEx) . ')');
        }
    }

    /**
     * Find the stored summary text for a patient
     *
     * @param int $pid Patient ID
     * @return string|null Summary text or null if not found
     */
    public function findStoredSummaryText($pid)
    {
        $cacheKey = "patient_summary_{$pid}";

        try {
            // First check cache
            $cachedSummary = $this->cache->getItem($cacheKey);
            if ($cachedSummary->isHit()) {
                return $cachedSummary->get();
            }

            // If not in cache, check database
            $pid = intval($pid);

            $sql = "SELECT summary_text FROM " . escape_table_name($this->tableName) . " WHERE pid = ? AND expires_date > NOW()";
            $result = sqlQuery($sql, [$pid]);

            if ($result && !empty($result['summary_text'])) {
                // Store in cache for future use
                $cacheTtl = intval($this->configService->getConfigValue('cache_ttl', 3600));
                $cacheItem = $this->cache->getItem($cacheKey);
                $cacheItem->set($result['summary_text']);
                $cacheItem->expiresAfter($cacheTtl);
                $this->cache->save($cacheItem);

                return $result['summary_text'];
            }

            return null;
        } catch (\Exception $e) {
            error_log('Exception getting patient summary (' . get_class($e) . ')');
            return null;
        }
    }

    /**
     * Save a patient summary to the database
     *
     * @param int $pid Patient ID
     * @param string $summary Summary text
     * @param string $patientUuid Patient UUID (optional)
     * @return bool Success or failure
     */
    public function saveSummary($pid, $summary, $patientUuid = null)
    {
        try {
            $pid = intval($pid);
            $cacheTtl = intval($this->configService->getConfigValue('cache_ttl', 3600));

            // Calculate expiration date
            $expiresDate = date('Y-m-d H:i:s', time() + $cacheTtl);

            // Check if summary already exists
            $sql = "SELECT uuid FROM " . escape_table_name($this->tableName) . " WHERE pid = ?";
            $existing = sqlQuery($sql, [$pid]);

            if ($existing && !empty($existing['uuid'])) {
                // Update existing summary
                $sql = "UPDATE " . escape_table_name($this->tableName) . "
                        SET summary_text = ?,
                            patient_uuid = ?,
                            generated_date = NOW(),
                            expires_date = ?
                        WHERE pid = ?";

                sqlStatement($sql, [$summary, $patientUuid, $expiresDate, $pid]);
            } else {
                // Create new summary with UUID
                $summaryUuid = (new UuidRegistry(['table_name' => $this->tableName]))->createUuid();

                $sql = "INSERT INTO " . escape_table_name($this->tableName) . "
                        (uuid, pid, patient_uuid, summary_text, generated_date, expires_date)
                        VALUES (?, ?, ?, ?, NOW(), ?)";

                sqlStatement($sql, [$summaryUuid, $pid, $patientUuid, $summary, $expiresDate]);
            }

            return true;
        } catch (\Exception $e) {
            error_log('Exception saving patient summary (' . get_class($e) . ')');
            return false;
        }
    }

    /**
     * Delete a patient summary from the database and cache
     *
     * @param int $pid Patient ID
     * @return bool Success or failure
     */
    public function deleteSummary($pid)
    {
        try {
            $pid = intval($pid);

            // Delete from database
            $sql = "DELETE FROM " . escape_table_name($this->tableName) . " WHERE pid = ?";
            sqlStatement($sql, [$pid]);

            // Delete from cache
            $cacheKey = "patient_summary_{$pid}";
            $this->cache->delete($cacheKey);

            return true;
        } catch (\Exception $e) {
            error_log('Exception deleting patient summary (' . get_class($e) . ')');
            return false;
        }
    }

    /**
     * Delete a summary by UUID
     *
     * @param string $uuid Summary UUID
     * @return bool Success or failure
     */
    public function deleteSummaryByUuid($uuid)
    {
        try {
            // First get the pid to clear cache
            $sql = "SELECT pid FROM " . escape_table_name($this->tableName) . " WHERE uuid = ?";
            $result = sqlQuery($sql, [$uuid]);

            if ($result && isset($result['pid'])) {
                $pid = $result['pid'];

                // Delete from database
                $sql = "DELETE FROM " . escape_table_name($this->tableName) . " WHERE uuid = ?";
                sqlStatement($sql, [$uuid]);

                // Delete from cache
                $cacheKey = "patient_summary_{$pid}";
                $this->cache->delete($cacheKey);

                return true;
            }

            return false;
        } catch (\Exception $e) {
            error_log('Exception deleting summary by UUID (' . get_class($e) . ')');
            return false;
        }
    }

    /**
     * Get the specialty of the patient's provider
     *
     * @param int $pid Patient ID
     * @return string Provider specialty or 'General' if not found
     */
    private function getProviderSpecialty($pid)
    {
        try {
            $pid = intval($pid);

            // Get the patient's primary provider
            $sql = "SELECT u.specialty
                    FROM users u
                    JOIN patient_data pd ON pd.providerID = u.id
                    WHERE pd.pid = ?";

            $result = sqlQuery($sql, [$pid]);

            if ($result && !empty($result['specialty'])) {
                return $result['specialty'];
            }

            // If no primary provider or no specialty, return default
            return 'General';
        } catch (\Exception $e) {
            error_log('Error getting provider specialty (' . get_class($e) . ')');
            return 'General';
        }
    }
}
