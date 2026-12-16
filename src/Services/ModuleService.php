<?php

/**
 * Module Service for Patient Chart Summary
 *
 * @package   OpenEMR Modules
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary\Services;

use OpenEMR\Common\Logging\SystemLogger;

class ModuleService
{
    private SystemLogger $logger;

    public function __construct()
    {
        $this->logger = new SystemLogger();
    }

    /**
     * Check if the Patient Chart Summary is properly configured.
     *
     * @return bool
     */
    public function isChartSummaryConfigured(): bool
    {
        try {
            return (new ConfigService())->isConfigured();
        } catch (\Throwable $exception) {
            $this->logger->debug('Patient Chart Summary configuration not available yet', [
                'error' => get_class($exception)
            ]);
            return false;
        }
    }

    /**
     * Set the module state in the database.
     *
     * @param string $modId The module ID
     * @param string $active Whether the module is active (1) or not (0)
     * @param string $ui Whether the module UI is active (1) or not (0)
     * @return void
     */
    public static function setModuleState(string $modId, string $active, string $ui): void
    {
        $sql = "UPDATE modules SET mod_active = ?, mod_ui_active = ? WHERE mod_id = ?";
        \sqlStatementThrowException($sql, [$active, $ui, $modId]);
    }

    /**
     * Get the module state from the database.
     *
     * @param string $modId The module ID
     * @return bool Whether the module is active
     */
    public static function getModuleState(string $modId): bool
    {
        $sql = "SELECT mod_active FROM modules WHERE mod_id = ?";
        $result = \sqlQuery($sql, [$modId]);

        return !empty($result['mod_active']);
    }
}
