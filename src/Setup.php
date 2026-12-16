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

namespace OpenEMR\Modules\ChartSummary;

use OpenEMR\Common\Logging\SystemLogger;
use OpenEMR\Modules\ChartSummary\Models\ModuleSchema;

class Setup
{
    public const MODULE_NAME = 'oe-module-chart-summary';
    public const MODULE_DIRECTORY = '/interface/modules/custom_modules/' . self::MODULE_NAME;

    private SystemLogger $logger;
    private ModuleSchema $moduleSchema;

    public function __construct()
    {
        $this->logger = new SystemLogger();
        $this->moduleSchema = new ModuleSchema();
    }

    /**
     * Install the module
     *
     * @return bool Success or failure
     */
    public function install(): bool
    {
        error_log("Installing Patient Chart Summary module");

        // Create database tables
        $tablesCreated = $this->moduleSchema->initializeTables();
        if (!$tablesCreated) {
            $this->logger->error("Failed to create module database tables");
            return false;
        }

        error_log("Module installation completed successfully");
        return true;
    }

    /**
     * Upgrade the module
     *
     * @param string $oldVersion Previous version
     * @param string $newVersion New version
     * @return bool Success or failure
     */
    public function upgrade(string $oldVersion, string $newVersion): bool
    {
        error_log("Upgrading Patient Chart Summary module from $oldVersion to $newVersion");

        // Perform version-specific upgrades here
        // For example, if we need to add new tables or modify existing ones

        // For now, just ensure tables exist
        $tablesCreated = $this->moduleSchema->initializeTables();
        if (!$tablesCreated) {
            $this->logger->error("Failed to create/update module database tables during upgrade");
            return false;
        }

        error_log("Module upgrade completed successfully");
        return true;
    }

    /**
     * Uninstall the module
     *
     * @return bool Success or failure
     */
    public function uninstall(): bool
    {
        error_log("Uninstalling Patient Chart Summary module");

        // Drop database tables
        $tablesDropped = $this->moduleSchema->dropTables();
        if (!$tablesDropped) {
            $this->logger->error("Failed to drop module database tables during uninstall");
            return false;
        }

        error_log("Module uninstallation completed successfully");
        return true;
    }
}
