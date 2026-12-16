<?php

/**
 * OpenEMR Patient Chart Summary dashboard
 *
 * @package   OpenEMR
 * @link      http://www.open-emr.org
 * @author    Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary\Services;

use OpenEMR\Modules\ChartSummary\Models\PatientChartData;
use OpenEMR\Modules\ChartSummary\Utilities\SummaryTimeframe;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Contracts\Cache\ItemInterface;

class PatientDataService
{
    private FilesystemAdapter $cache;
    private ConfigService $configService;
    /** @var list<string>|null */
    private ?array $selectedForms = null;
    /** @var list<string>|null */
    private ?array $selectedLbfForms = null;

    /**
     * Safely convert any value to a string for logging
     * Prevents "Object could not be converted to string" errors
     *
     * @param mixed $value Value to convert
     * @return string Safe string representation
     */
    private function safeStr($value): string
    {
        try {
            if ($value instanceof \Throwable) {
                return get_class($value);
            }
            if ($value instanceof \Psr\Cache\CacheItemInterface) {
                return '[CacheItem]';
            }
            if (is_scalar($value) || $value === null) {
                return (string) $value;
            }
            if (is_object($value)) {
                return '[' . get_class($value) . ']';
            }
            if (is_array($value)) {
                return '[array]';
            }
            return '[unknown]';
        } catch (\Throwable $t) {
            return '[unprintable]';
        }
    }

    /**
     * PatientDataService constructor
     *
     * @param ConfigService $configService Optional config service
     */
    public function __construct(?ConfigService $configService = null)
    {
        $this->configService = $configService ?? new ConfigService();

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
                error_log("PatientDataService: OE_SITE_DIR not set, using temp directory: " . $cachePath);
            }
        }

        // Ensure cache directory exists
        if (!is_dir($cachePath)) {
            if (!mkdir($cachePath, 0755, true)) {
                error_log("PatientDataService: Failed to create cache directory: " . $cachePath);
            }
        }

        $this->cache = new FilesystemAdapter('patient_data', 0, $cachePath);
    }

    /**
     * Convert timeframe string to SQL date for filtering
     *
     * @param string $timeframe Supported timeframe (for example '3 months', '1 year', 'all')
     * @return string SQL date string or empty string for 'all'
     * @throws \InvalidArgumentException When the timeframe is missing or unsupported
     */
    private function timeframeToDate(string $timeframe): string
    {
        return SummaryTimeframe::toSqlStartDate($timeframe);
    }

    /**
     * Get comprehensive patient data for AI processing
     *
     * @param int $pid Patient ID
     * @param string $timeframe Required timeframe for data filtering (e.g., '6 months', '1 year', 'all')
     * @param bool $forceRefresh Force refresh the cache
     * @return PatientChartData Patient data
     * @throws \InvalidArgumentException When the patient ID or timeframe is invalid
     */
    public function getPatientData($pid, $timeframe, $forceRefresh = false): PatientChartData
    {
        $pid = intval($pid);
        if ($pid <= 0) {
            error_log("Invalid patient ID provided to patient data service.");
            throw new \InvalidArgumentException('Invalid patient ID');
        }

        $timeframe = SummaryTimeframe::requireSupported($timeframe);

        // Include timeframe in cache key to avoid mixing cached data from different timeframes
        $timeframeKey = str_replace(' ', '_', strtolower($timeframe));
        $cacheKey = 'patient_data_' . $pid . '_' . $timeframeKey;
        $cacheTtl = 3600; // 1 hour default

        $configTtl = $this->configService->getConfigValue('cache_ttl', 3600);
        if ($configTtl) {
            $cacheTtl = intval($configTtl);
        }

        if ($forceRefresh) {
            error_log("Force refreshing patient data cache.");
            $this->cache->delete($cacheKey);
        }

        try {
            error_log("Attempting to get patient data from cache.");
            $data = $this->cache->get($cacheKey, function (ItemInterface $item) use ($pid, $cacheTtl, $timeframe) {
                $item->expiresAfter($cacheTtl);
                error_log("Patient data cache miss; fetching current chart data.");
                return $this->fetchPatientData($pid, $timeframe);
            });

            if ($data instanceof PatientChartData) {
                return $data;
            }
            if (is_array($data)) {
                return PatientChartData::fromArray($data);
            }

            error_log("Patient data cache returned an invalid data type: " . gettype($data));
            try {
                $this->cache->delete($cacheKey);
            } catch (\Throwable $deleteException) {
                error_log("Error deleting invalid patient data cache key.");
            }
            return $this->fetchPatientData($pid, $timeframe);
        } catch (\Throwable $e) {
            // Get exception class and message without trying to convert objects to strings
            $errorClass = get_class($e);
            $errorMsg = $this->safeStr($e);
            error_log("Error getting patient data from cache (" . $errorClass . ").");

            // If cache fails, clear it and fetch directly
            try {
                $this->cache->delete($cacheKey);
            } catch (\Throwable $deleteEx) {
                error_log("Error deleting cache key: " . get_class($deleteEx));
            }

            try {
                return $this->fetchPatientData($pid, $timeframe);
            } catch (\Throwable $innerEx) {
                $innerErrorClass = get_class($innerEx);
                $innerErrorMsg = $this->safeStr($innerEx);
                error_log("Critical error fetching patient data (" . $innerErrorClass . ").");
                throw new \RuntimeException(
                    'Unable to retrieve patient chart data.',
                    0,
                    $innerEx
                );
            }
        }
    }

    /**
     * Fetch complete patient data
     *
     * @param int $pid Patient ID
     * @param string $timeframe Timeframe for data filtering
     * @return PatientChartData Complete patient data
     */
    private function fetchPatientData(int $pid, string $timeframe): PatientChartData
    {
        $pid = intval($pid);
        error_log("PatientDataService::fetchPatientData - Starting chart data retrieval.");

        // Convert timeframe to SQL date
        $sinceDate = $this->timeframeToDate($timeframe);

        // Load selected forms from configuration
        $this->loadSelectedForms();

        try {
            // Initialize with empty arrays for all data types to ensure consistent structure
            $patientData = [
                'demographics' => [],
                'problems' => [],
                'medications' => [],
                'allergies' => [],
                'vitals' => [],
                'encounters' => [],
                'labs' => [],
                'immunizations' => [],
                'procedures' => [],
                'social_history' => []
            ];

            // Fetch each data type in a separate try-catch to prevent one error from stopping everything
            try {
                $patientData['demographics'] = $this->getPatientDemographics($pid);
                error_log("PatientDataService::fetchPatientData - Demographics retrieved.");
            } catch (\Throwable $e) {
                error_log("PatientDataService::fetchPatientData - Error retrieving demographics (" . get_class($e) . ').');
            }

            try {
                $patientData['problems'] = $this->getPatientProblems($pid, $sinceDate);
                error_log("PatientDataService::fetchPatientData - Problems retrieved.");
            } catch (\Throwable $e) {
                error_log("PatientDataService::fetchPatientData - Error retrieving problems (" . get_class($e) . ').');
            }

            try {
                $patientData['medications'] = $this->getPatientMedications($pid, $sinceDate);
                error_log("PatientDataService::fetchPatientData - Medications retrieved.");
            } catch (\Throwable $e) {
                error_log("PatientDataService::fetchPatientData - Error retrieving medications (" . get_class($e) . ').');
            }

            try {
                $patientData['allergies'] = $this->getPatientAllergies($pid);
                error_log("PatientDataService::fetchPatientData - Allergies retrieved.");
            } catch (\Throwable $e) {
                error_log("PatientDataService::fetchPatientData - Error retrieving allergies (" . get_class($e) . ').');
            }

            try {
                $patientData['vitals'] = $this->getPatientVitals($pid, $sinceDate);
                error_log("PatientDataService::fetchPatientData - Vitals retrieved.");
            } catch (\Throwable $e) {
                error_log("PatientDataService::fetchPatientData - Error retrieving vitals (" . get_class($e) . ').');
            }

            try {
                $patientData['encounters'] = $this->getPatientEncounters($pid, $sinceDate);
                error_log("PatientDataService::fetchPatientData - Encounters retrieved.");
            } catch (\Throwable $e) {
                error_log("PatientDataService::fetchPatientData - Error retrieving encounters (" . get_class($e) . ').');
            }

            try {
                $patientData['labs'] = $this->getPatientLabs($pid, $sinceDate);
                error_log("PatientDataService::fetchPatientData - Labs retrieved.");
            } catch (\Throwable $e) {
                error_log("PatientDataService::fetchPatientData - Error retrieving labs (" . get_class($e) . ').');
            }

            try {
                $patientData['immunizations'] = $this->getPatientImmunizations($pid, $sinceDate);
                error_log("PatientDataService::fetchPatientData - Immunizations retrieved.");
            } catch (\Throwable $e) {
                error_log("PatientDataService::fetchPatientData - Error retrieving immunizations (" . get_class($e) . ').');
            }

            try {
                $patientData['procedures'] = $this->getPatientProcedures($pid, $sinceDate);
                error_log("PatientDataService::fetchPatientData - Procedures retrieved.");
            } catch (\Throwable $e) {
                error_log("PatientDataService::fetchPatientData - Error retrieving procedures (" . get_class($e) . ').');
            }

            try {
                $patientData['social_history'] = $this->getPatientSocialHistory($pid);
                error_log("PatientDataService::fetchPatientData - Social history retrieved.");
            } catch (\Throwable $e) {
                error_log("PatientDataService::fetchPatientData - Error retrieving social history (" . get_class($e) . ').');
            }

            // Add metadata about which forms were included
            $patientData['_metadata'] = [
                'selected_forms' => $this->getSelectedFormsMetadata(),
                'data_collection_timestamp' => date('Y-m-d H:i:s')
            ];

            error_log("PatientDataService::fetchPatientData - Completed chart data retrieval.");
            return PatientChartData::fromArray($patientData);

        } catch (\Throwable $e) {
            // Safely handle exception without risking object-to-string conversion
            $errorClass = get_class($e);
            error_log("PatientDataService::fetchPatientData - Critical error (" . $errorClass . ').');

            throw new \RuntimeException('Unable to retrieve patient chart data.', 0, $e);
        }
    }

    /**
     * Get patient demographics
     *
     * @param int $pid Patient ID
     * @return array<string, mixed> Patient demographics
     */
    public function getPatientDemographics(int $pid): array
    {
        $pid = intval($pid);

        $sql = "SELECT
                pd.pid,
                pd.fname,
                pd.lname,
                pd.sex,
                pd.DOB,
                pd.ethnicity
            FROM patient_data pd
            WHERE pd.pid = ?";

        $demographics = [];

        try {
            $result = sqlQuery($sql, [$pid]);

            if ($result) {
                $demographics = $result;

                // Calculate age from DOB
                $dateOfBirth = trim((string) ($result['DOB'] ?? ''));
                if ($dateOfBirth !== '' && $dateOfBirth !== '0000-00-00') {
                    $birthDate = new \DateTime($dateOfBirth);
                    $currentDate = new \DateTime();
                    $demographics['age'] = $currentDate->diff($birthDate)->y;
                }
            }
        } catch (\Exception $e) {
            error_log("Error fetching patient demographics (" . get_class($e) . ').');
        }

        return $demographics;
    }

    /**
     * Get patient problems/diagnoses
     *
     * @param int $pid Patient ID
     * @param string $sinceDate SQL date expression for filtering
     * @return list<array<string, mixed>> Patient problems
     */
    private function getPatientProblems(int $pid, string $sinceDate = ''): array
    {
        $pid = intval($pid);

        $sql = "SELECT
                l.title,
                l.diagnosis,
                l.begdate,
                l.enddate,
                l.occurrence,
                l.outcome,
                l.comments
            FROM lists l
            WHERE l.pid = ?
            AND l.type = 'medical_problem'
            AND (l.enddate IS NULL OR l.enddate = '' OR l.enddate > CURDATE())";

        // Add date filtering if sinceDate is provided
        if (!empty($sinceDate)) {
            $sql .= " AND (l.begdate >= $sinceDate OR l.enddate IS NULL OR l.enddate >= $sinceDate)";
        }

        $sql .= " ORDER BY l.begdate DESC";

        $problems = [];

        try {
            $result = sqlStatement($sql, [$pid]);

            while ($row = sqlFetchArray($result)) {
                $problems[] = $row;
            }
        } catch (\Exception $e) {
            error_log("Error fetching patient problems (" . get_class($e) . ').');
        }

        return $problems;
    }

    /**
     * Get patient medications
     *
     * @param int $pid Patient ID
     * @param string $sinceDate SQL date expression for filtering
     * @return list<array<string, mixed>> Patient medications
     */
    private function getPatientMedications(int $pid, string $sinceDate = ''): array
    {
        $pid = intval($pid);

        $sql = "SELECT
                p.drug,
                p.dosage,
                p.size,
                p.form,
                p.route,
                p.interval,
                p.substitute,
                p.refills,
                p.per_refill,
                p.date_added,
                p.date_modified,
                p.active
            FROM prescriptions p
            WHERE p.patient_id = ?
            AND p.active = 1";

        // Add date filtering if sinceDate is provided
        if (!empty($sinceDate)) {
            $sql .= " AND p.date_added >= $sinceDate";
        }

        $sql .= " ORDER BY p.date_added DESC";

        $medications = [];

        try {
            $result = sqlStatement($sql, [$pid]);

            while ($row = sqlFetchArray($result)) {
                $medications[] = $row;
            }
        } catch (\Exception $e) {
            error_log("Error fetching patient medications (" . get_class($e) . ').');
        }

        return $medications;
    }

    /**
     * Get patient allergies
     *
     * @param int $pid Patient ID
     * @return list<array<string, mixed>> Patient allergies
     */
    private function getPatientAllergies($pid)
    {
        $pid = intval($pid);

        $sql = "SELECT
                l.title,
                l.comments,
                l.begdate,
                l.enddate
            FROM lists l
            WHERE l.pid = ?
            AND l.type = 'allergy'
            AND (l.enddate IS NULL OR l.enddate = '' OR l.enddate > CURDATE())
            ORDER BY l.begdate DESC";

        $allergies = [];

        try {
            $result = sqlStatement($sql, [$pid]);

            while ($row = sqlFetchArray($result)) {
                $allergies[] = $row;
            }
        } catch (\Exception $e) {
            error_log("Error fetching patient allergies (" . get_class($e) . ').');
        }

        return $allergies;
    }

    /**
     * Get patient vitals
     *
     * @param int $pid Patient ID
     * @param string $sinceDate SQL date expression for filtering
     * @return list<array<string, mixed>> Patient vitals
     */
    private function getPatientVitals(int $pid, string $sinceDate = ''): array
    {
        $pid = intval($pid);

        $sql = "SELECT
                v.date,
                v.bps,
                v.bpd,
                v.weight,
                v.height,
                v.temperature,
                v.temp_method,
                v.pulse,
                v.respiration,
                v.note,
                v.BMI,
                v.waist_circ,
                v.head_circ,
                v.oxygen_saturation
            FROM form_vitals v
            WHERE v.pid = ?";

        // Add date filtering if sinceDate is provided
        if (!empty($sinceDate)) {
            $sql .= " AND v.date >= $sinceDate";
        }

        $sql .= " ORDER BY v.date DESC LIMIT 10";

        $vitals = [];

        try {
            $result = sqlStatement($sql, [$pid]);

            while ($row = sqlFetchArray($result)) {
                $vitals[] = $row;
            }
        } catch (\Exception $e) {
            error_log("Error fetching patient vitals (" . get_class($e) . ').');
        }

        return $vitals;
    }

    /**
     * Get patient encounters
     *
     * @param int $pid Patient ID
     * @param string $sinceDate SQL date expression for filtering
     * @return list<array<string, mixed>> Patient forms data
     */
    private function getPatientEncounters(int $pid, string $sinceDate = ''): array
    {
        $pid = intval($pid);
        $formsData = [];

        try {
            // Query forms table directly to get all relevant clinical forms
            $sql = "SELECT
                    f.id AS form_id,
                    f.form_name,
                    f.formdir,
                    f.date,
                    f.encounter
                FROM forms f
                WHERE f.pid = ?
                AND f.deleted = 0
                AND f.formdir != 'newpatient'";

            // Add date filtering if sinceDate is provided
            if (!empty($sinceDate)) {
                $sql .= " AND f.date >= $sinceDate";
            }

            $sql .= " ORDER BY f.date DESC LIMIT 50";

            $result = sqlStatement($sql, [$pid]);

            while ($row = sqlFetchArray($result)) {
                // Check if this form type is selected (if form selection is configured)
                if (!$this->isFormTypeSelected($row['formdir'])) {
                    continue; // Skip forms that aren't selected
                }

                // Get the form content based on the form type
                try {
                    $content = $this->getFormContentByType($row['form_id'], $row['formdir']);
                } catch (\Throwable $formEx) {
                    // Skip this form if there's an error retrieving its content
                    continue;
                }

                // Only include forms that have content
                if (!empty($content)) {
                    $formsData[] = [
                        'form_id' => $row['form_id'],
                        'form_name' => $row['form_name'],
                        'form_dir' => $row['formdir'],
                        'date' => $row['date'],
                        'encounter' => $row['encounter'],
                        'content' => $content
                    ];
                }
            }

        } catch (\Exception $e) {
            error_log("Error fetching patient forms data (" . get_class($e) . ').');
        }

        return $formsData;
    }

    /**
     * Get content from a form based on its type
     *
     * @param int $formId Form ID
     * @param string $formDir Form directory name
     * @return array{type: string, data: array<array-key, mixed>, form_name?: mixed}|null Form content or null if not found
     */
    private function getFormContentByType($formId, $formDir): ?array
    {
        // Handle standard form types
        switch ($formDir) {
            case 'soap':
                return $this->getSoapFormData($formId);

            case 'vitals':
                return $this->getVitalsFormData($formId);

            case 'ros':
                return $this->getReviewOfSystemsData($formId);

            case 'dictation':
                return $this->getDictationData($formId);

            case 'misc_billing_options':
                return $this->getBillingNoteData($formId);

            case 'procedure_order':
                return $this->getProcedureOrderData($formId);

                // Non-standard form handling
            case 'eye_mag':
                return $this->getEyeExamData($formId);

            case 'clinical_notes':
                return $this->getClinicalNotesData($formId);

            case 'care_plan':
                return $this->getCarePlanData($formId);

            default:
                // Check if this is a Layout-Based Form (LBF)
                if (strpos($formDir, 'LBF') === 0) {
                    return $this->getLBFData($formId, $formDir);
                }

                // Try generic approach - look for a table named form_[formdir]
                $genericData = $this->getGenericFormData($formId, $formDir);
                if (!empty($genericData)) {
                    return $genericData;
                }
        }

        return null;
    }

    /**
     * Get vitals form data
     *
     * @param int $formId Form ID
     * @return array{type: string, data: array<string, mixed>}|null Vitals data or null if not found
     */
    private function getVitalsFormData($formId): ?array
    {
        $sql = "SELECT
                weight,
                height,
                bps,
                bpd,
                pulse,
                temperature,
                respiration,
                oxygen_saturation,
                BMI
            FROM form_vitals
            WHERE id = ?";

        $result = sqlQuery($sql, [$formId]);

        if (empty($result)) {
            return null;
        }

        // Filter out empty fields
        $data = array_filter($result, function ($value) {
            return !empty($value) && $value != 0;
        });

        // If no meaningful fields, return null
        if (empty($data)) {
            return null;
        }

        return [
            'type' => 'vitals',
            'data' => $data
        ];
    }

    /**
     * Get Review of Systems data
     *
     * @param int $formId Form ID
     * @return array{type: string, data: array<string, mixed>}|null ROS data or null if not found
     */
    private function getReviewOfSystemsData($formId): ?array
    {
        $sql = "SELECT
                general,
                heent,
                cardiovascular,
                respiratory,
                gastrointestinal,
                musculoskeletal,
                skin,
                neurologic,
                psychiatric
            FROM form_ros
            WHERE id = ?";

        $result = sqlQuery($sql, [$formId]);

        if (empty($result)) {
            return null;
        }

        // Filter out empty fields
        $data = array_filter($result, function ($value) {
            return !empty($value);
        });

        // If no meaningful fields, return null
        if (empty($data)) {
            return null;
        }

        return [
            'type' => 'review_of_systems',
            'data' => $data
        ];
    }

    /**
     * Get dictation data
     *
     * @param int $formId Form ID
     * @return array{type: string, data: array<string, mixed>}|null Dictation data or null if not found
     */
    private function getDictationData($formId): ?array
    {
        $sql = "SELECT
                dictation,
                additional_notes
            FROM form_dictation
            WHERE id = ?";

        $result = sqlQuery($sql, [$formId]);

        if (empty($result) || (empty($result['dictation']) && empty($result['additional_notes']))) {
            return null;
        }

        return [
            'type' => 'dictation',
            'data' => $result
        ];
    }

    /**
     * Get billing note data
     *
     * @param int $formId Form ID
     * @return array{type: string, data: array<string, mixed>}|null Billing note data or null if not found
     */
    private function getBillingNoteData($formId): ?array
    {
        $sql = "SELECT
                notes
            FROM form_misc_billing_options
            WHERE id = ?";

        $result = sqlQuery($sql, [$formId]);

        if (empty($result) || empty($result['notes'])) {
            return null;
        }

        return [
            'type' => 'billing_note',
            'data' => $result
        ];
    }

    /**
     * Get procedure order data
     *
     * @param int $formId Form ID
     * @return array{type: string, data: array<string, mixed>}|null Procedure order data or null if not found
     */
    private function getProcedureOrderData($formId): ?array
    {
        $sql = "SELECT
                procedure_order_id,
                procedure_name,
                procedure_code,
                diagnosis
            FROM form_procedure_order
            WHERE procedure_order_id = ?";

        $result = sqlQuery($sql, [$formId]);

        if (empty($result)) {
            return null;
        }

        return [
            'type' => 'procedure_order',
            'data' => $result
        ];
    }

    /**
     * Try to get form data using a generic approach
     *
     * @param int $formId Form ID
     * @param string $formDir Form directory name
     * @return array{type: string, data: array<string, mixed>}|null Form data or null if not found
     */
    private function getGenericFormData($formId, $formDir): ?array
    {
        // Only handle standard format forms
        if (empty($formDir) || preg_match('/[^a-zA-Z0-9_]/', $formDir)) {
            return null;
        }

        $tableName = 'form_' . $formDir;

        // Check if table exists - wrap in try-catch and skip if table doesn't exist
        try {
            $checkSql = "SHOW TABLES LIKE '" . add_escape_custom($tableName) . "'";
            $exists = sqlQuery($checkSql);

            if (empty($exists)) {
                return null;
            }
        } catch (\Exception $e) {
            // Table doesn't exist or query failed, skip this form
            return null;
        }

        // Try to get data from the table
        $sql = "SELECT * FROM " . escape_table_name($tableName) . " WHERE id = ?";
        $result = sqlQuery($sql, [$formId]);

        if (empty($result)) {
            return null;
        }

        // Remove metadata fields
        unset($result['id']);
        unset($result['pid']);
        unset($result['user']);
        unset($result['groupname']);
        unset($result['authorized']);
        unset($result['date']);
        unset($result['activity']);

        // Filter out empty fields
        $data = array_filter($result, function ($value) {
            return !empty($value);
        });

        // If no meaningful fields, return null
        if (empty($data)) {
            return null;
        }

        return [
            'type' => $formDir,
            'data' => $data
        ];
    }

    /**
     * Get SOAP form data
     *
     * @param int $formId Form ID
     * @return array{type: string, data: array<string, mixed>}|null SOAP data or null if not found
     */
    private function getSoapFormData($formId): ?array
    {
        $sql = "SELECT
                subjective,
                objective,
                assessment,
                plan
            FROM form_soap
            WHERE id = ?";

        $result = sqlQuery($sql, [$formId]);

        if (empty($result)) {
            return null;
        }

        // Filter out empty fields
        $data = array_filter($result, function ($value) {
            return !empty($value);
        });

        // If all fields are empty, return null
        if (empty($data)) {
            return null;
        }

        return [
            'type' => 'soap',
            'data' => $data
        ];
    }

    /**
     * Get patient lab results
     *
     * @param int $pid Patient ID
     * @param string $sinceDate SQL date expression for filtering
     * @return list<array<string, mixed>> Patient lab results
     */
    private function getPatientLabs(int $pid, string $sinceDate = ''): array
    {
        $pid = intval($pid);

        // Let's try a simpler approach to avoid SQL errors
        // Just get basic lab data without complex joins
        $sql = "SELECT
                po.procedure_order_id,
                po.date_ordered,
                po.order_status,
                po.provider_id,
                po.date_collected,
                po.date_transmitted
            FROM procedure_order po
            WHERE po.patient_id = ?";

        // Add date filtering if sinceDate is provided
        if (!empty($sinceDate)) {
            $sql .= " AND po.date_ordered >= $sinceDate";
        }

        $sql .= " ORDER BY po.date_ordered DESC LIMIT 20";

        $labs = [];

        try {
            $result = sqlStatement($sql, [$pid]);

            while ($row = sqlFetchArray($result)) {
                $labs[] = $row;
            }

            error_log("Successfully retrieved " . count($labs) . " lab orders.");
        } catch (\Exception $e) {
            error_log("Error fetching patient labs (" . get_class($e) . ').');
        }

        return $labs;
    }

    /**
     * Get patient immunizations
     *
     * @param int $pid Patient ID
     * @param string $sinceDate SQL date expression for filtering
     * @return list<array<string, mixed>> Patient immunizations
     */
    private function getPatientImmunizations(int $pid, string $sinceDate = ''): array
    {
        $pid = intval($pid);

        $sql = "SELECT
                i.immunization_id,
                i.administered_date,
                i.cvx_code,
                i.manufacturer,
                i.lot_number,
                i.education_date,
                i.note
            FROM immunizations i
            WHERE i.patient_id = ?";

        // Add date filtering if sinceDate is provided
        if (!empty($sinceDate)) {
            $sql .= " AND i.administered_date >= $sinceDate";
        }

        $sql .= " ORDER BY i.administered_date DESC";

        $immunizations = [];

        try {
            $result = sqlStatement($sql, [$pid]);

            while ($row = sqlFetchArray($result)) {
                $immunizations[] = $row;
            }
        } catch (\Exception $e) {
            error_log("Error fetching patient immunizations (" . get_class($e) . ').');
        }

        return $immunizations;
    }

    /**
     * Get patient procedures
     *
     * @param int $pid Patient ID
     * @param string $sinceDate SQL date expression for filtering
     * @return list<array<string, mixed>> Patient procedures
     */
    private function getPatientProcedures(int $pid, string $sinceDate = ''): array
    {
        $pid = intval($pid);

        $sql = "SELECT
                b.date,
                b.code,
                b.code_type,
                b.code_text,
                b.fee,
                b.units,
                b.justify
            FROM billing b
            WHERE b.pid = ?
            AND b.activity = 1
            AND b.code_type = 'CPT4'";

        // Add date filtering if sinceDate is provided
        if (!empty($sinceDate)) {
            $sql .= " AND b.date >= $sinceDate";
        }

        $sql .= " ORDER BY b.date DESC LIMIT 20";

        $procedures = [];

        try {
            $result = sqlStatement($sql, [$pid]);

            while ($row = sqlFetchArray($result)) {
                $procedures[] = $row;
            }
        } catch (\Exception $e) {
            error_log("Error fetching patient procedures (" . get_class($e) . ').');
        }

        return $procedures;
    }

    /**
     * Get patient social history
     *
     * @param int $pid Patient ID
     * @return array<string, mixed> Patient social history
     */
    private function getPatientSocialHistory(int $pid): array
    {
        $pid = intval($pid);

        error_log("PatientDataService::getPatientSocialHistory - Starting chart query.");

        // Simplified query with only common columns that are likely to exist
        $sql = "SELECT
                h.tobacco,
                h.alcohol,
                h.history_mother,
                h.history_father
            FROM history_data h
            WHERE h.pid = ?
            ORDER BY h.id DESC
            LIMIT 1";

        $socialHistory = [];

        try {
            $result = sqlQuery($sql, [$pid]);

            if ($result) {
                $socialHistory = $result;
                error_log("PatientDataService::getPatientSocialHistory - Social history retrieved.");
            } else {
                error_log("PatientDataService::getPatientSocialHistory - No social history found.");
            }
        } catch (\Exception $e) {
            error_log("PatientDataService::getPatientSocialHistory - Error fetching social history (" . get_class($e) . ').');

            // If the query fails, try an even more simplified query
            try {
                error_log("PatientDataService::getPatientSocialHistory - Attempting fallback query.");
                $fallbackSql = "SELECT * FROM history_data WHERE pid = ? ORDER BY id DESC LIMIT 1";
                $fallbackResult = sqlQuery($fallbackSql, [$pid]);

                if ($fallbackResult) {
                    // Only include safe fields that we know exist
                    $socialHistory = [
                        'tobacco' => $fallbackResult['tobacco'] ?? null,
                        'alcohol' => $fallbackResult['alcohol'] ?? null
                    ];
                    error_log("PatientDataService::getPatientSocialHistory - Fallback query succeeded.");
                }
            } catch (\Exception $fallbackEx) {
                error_log("PatientDataService::getPatientSocialHistory - Fallback query failed (" . get_class($fallbackEx) . ').');
                // Return empty array if both queries fail
            }
        }

        return $socialHistory;
    }

    /**
     * Load selected forms from configuration
     */
    private function loadSelectedForms(): void
    {
        try {
            // Get selected registered forms
            $sql = "SELECT form_identifier, form_name, form_type 
                    FROM module_chart_summary_selected_forms 
                    WHERE active = 1";

            $result = sqlStatement($sql);

            $this->selectedForms = [];
            $this->selectedLbfForms = [];

            while ($row = sqlFetchArray($result)) {
                if ($row['form_type'] === 'lbf') {
                    $this->selectedLbfForms[] = $row['form_identifier'];
                } elseif ($row['form_type'] === 'registered') {
                    $this->selectedForms[] = $row['form_identifier'];
                }
            }

            error_log("PatientDataService: Loaded " . count($this->selectedForms) . " registered forms and " . count($this->selectedLbfForms) . " LBF forms from selection");
        } catch (\Exception $e) {
            error_log("PatientDataService: Error loading selected forms: " . $this->safeStr($e));
            // If there's an error or no selection, allow all forms (backwards compatibility)
            $this->selectedForms = null;
            $this->selectedLbfForms = null;
        }
    }

    /**
     * Check if a form type is selected
     *
     * @param string $formDir Form directory name
     * @return bool True if selected or no selection configured
     */
    private function isFormTypeSelected(string $formDir): bool
    {
        // If no forms are specifically selected, allow all (backwards compatibility)
        if ($this->selectedForms === null && $this->selectedLbfForms === null) {
            return true;
        }

        if (empty($this->selectedForms) && empty($this->selectedLbfForms)) {
            return true;
        }

        // Check if this is an LBF form
        if (strpos($formDir, 'LBF') === 0) {
            // Extract the LBF form ID
            $lbfFormId = substr($formDir, 3); // Remove 'LBF' prefix
            return in_array($lbfFormId, $this->selectedLbfForms ?? []);
        }

        // Check registered forms
        return in_array($formDir, $this->selectedForms ?? []);
    }

    /**
     * Get metadata about selected forms for context
     *
     * @return array{note: string}|array{registered_forms: list<array{directory: string, description: string}>, lbf_forms: list<array{form_id: string, name: mixed}>} Metadata about selected forms
     */
    private function getSelectedFormsMetadata(): array
    {
        $metadata = [
            'registered_forms' => [],
            'lbf_forms' => []
        ];

        if (empty($this->selectedForms) && empty($this->selectedLbfForms)) {
            return ['note' => 'All forms included - no specific selection configured'];
        }

        // Get details about registered forms
        if (!empty($this->selectedForms)) {
            foreach ($this->selectedForms as $formDir) {
                $metadata['registered_forms'][] = [
                    'directory' => $formDir,
                    'description' => $this->getFormDescription($formDir)
                ];
            }
        }

        // Get details about LBF forms
        if (!empty($this->selectedLbfForms)) {
            foreach ($this->selectedLbfForms as $lbfFormId) {
                $sql = "SELECT form_name FROM layout_group_properties WHERE grp_form_id = ?";
                $result = sqlQuery($sql, [$lbfFormId]);

                $metadata['lbf_forms'][] = [
                    'form_id' => $lbfFormId,
                    'name' => $result['form_name'] ?? $lbfFormId
                ];
            }
        }

        return $metadata;
    }

    /**
     * Get human-readable description for a form type
     *
     * @param string $formDir Form directory name
     * @return string Description
     */
    private function getFormDescription(string $formDir): string
    {
        $descriptions = [
            'soap' => 'SOAP Notes (Subjective, Objective, Assessment, Plan)',
            'vitals' => 'Vital Signs (BP, Pulse, Temperature, Weight, etc.)',
            'ros' => 'Review of Systems',
            'dictation' => 'Clinical Dictation',
            'clinical_notes' => 'Clinical Notes',
            'misc_billing_options' => 'Billing Notes',
            'procedure_order' => 'Procedure Orders',
            'eye_mag' => 'Eye Examination',
            'care_plan' => 'Care Plan'
        ];

        return $descriptions[$formDir] ?? ucwords(str_replace('_', ' ', $formDir));
    }

    /**
     * Get Layout Based Form (LBF) data
     *
     * @param int $formId Form ID
     * @param string $formDir Form directory name
     * @return array{type: string, form_name: mixed, data: array<array-key, mixed>}|null LBF data or null if not found
     */
    private function getLBFData($formId, $formDir): ?array
    {
        // First get all field data for this form
        $sql = "SELECT
                field_id,
                field_value
            FROM lbf_data
            WHERE form_id = ?
            AND field_value != ''";

        $result = sqlStatement($sql, [$formId]);

        if (!$result) {
            return null;
        }

        $lbfData = [];
        while ($row = sqlFetchArray($result)) {
            $fieldId = $row['field_id'];
            $fieldValue = $row['field_value'];

            // Extract the field name from field_id (format is usually groupname|fieldname)
            $parts = explode('|', $fieldId);
            $fieldName = end($parts);

            // Store the field value
            $lbfData[$fieldName] = $fieldValue;
        }

        // If no data, return null
        if (empty($lbfData)) {
            return null;
        }

        // Get form name to include in the data
        $formNameSql = "SELECT form_name FROM forms WHERE id = ?";
        $formNameResult = sqlQuery($formNameSql, [$formId]);
        $formName = $formNameResult['form_name'] ?? $formDir;

        return [
            'type' => 'lbf',
            'form_name' => $formName,
            'data' => $lbfData
        ];
    }

    /**
     * Get eye exam data (non-standard form)
     *
     * @param int $formId Form ID
     * @return array{type: string, data: array<string, mixed>}|null Eye exam data or null if not found
     */
    private function getEyeExamData($formId): ?array
    {
        // The eye_mag form stores data in a custom table called 'form_eye_base'
        $sql = "SELECT
                CC1,
                HPI1,
                PMSFH_details,
                journalist,
                IMP,
                PLAN
            FROM form_eye_base
            WHERE id = ?";

        $result = sqlQuery($sql, [$formId]);

        if (empty($result)) {
            return null;
        }

        // Filter out empty fields
        $data = array_filter($result, function ($value) {
            return !empty($value);
        });

        if (empty($data)) {
            return null;
        }

        return [
            'type' => 'eye_exam',
            'data' => $data
        ];
    }

    /**
     * Get clinical notes data (non-standard form)
     *
     * @param int $formId Form ID
     * @return array{type: string, data: array<string, mixed>}|null Clinical notes data or null if not found
     */
    private function getClinicalNotesData($formId): ?array
    {
        // Clinical notes are often stored in form_clinical_notes
        $sql = "SELECT
                clinical_notes
            FROM form_clinical_notes
            WHERE id = ?";

        $result = sqlQuery($sql, [$formId]);

        if (empty($result) || empty($result['clinical_notes'])) {
            return null;
        }

        return [
            'type' => 'clinical_notes',
            'data' => $result
        ];
    }

    /**
     * Get care plan data (non-standard form)
     *
     * @param int $formId Form ID
     * @return array{type: string, data: array<string, mixed>}|null Care plan data or null if not found
     */
    private function getCarePlanData($formId): ?array
    {
        // Care plan data might be in form_care_plan
        $sql = "SELECT
                care_plan_type,
                care_plan_contents
            FROM form_care_plan
            WHERE id = ?";

        $result = sqlQuery($sql, [$formId]);

        if (empty($result)) {
            return null;
        }

        // Filter out empty fields
        $data = array_filter($result, function ($value) {
            return !empty($value);
        });

        if (empty($data)) {
            return null;
        }

        return [
            'type' => 'care_plan',
            'data' => $data
        ];
    }
}
