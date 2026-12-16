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

namespace OpenEMR\Modules\ChartSummary\Models;

use OpenEMR\Common\Logging\SystemLogger;

class ModuleSchema
{
    private SystemLogger $logger;

    /** @var list<string> */
    private array $tables = [
        'module_chart_summary_summaries',
        'module_chart_summary_form_config',
        'module_chart_summary_form_fields',
        'module_chart_summary_selected_forms',
        'module_chart_summary_forms_config',
        'module_chart_summary_config',
        'module_chart_summary_provider_settings'
    ];

    public function __construct()
    {
        $this->logger = new SystemLogger();
    }

    /**
     * Initialize all module database tables
     *
     * @return bool Success or failure
     */
    public function initializeTables(): bool
    {
        $missingTables = [];
        foreach ($this->tables as $tableName) {
            if (!$this->tableExists($tableName)) {
                $missingTables[] = $tableName;
            }
        }

        if (!empty($missingTables)) {
            $this->logger->warning('Patient Chart Summary expected tables are missing', [
                'missing_tables' => $missingTables,
                'hint' => 'table.sql is the install/upgrade schema source of truth'
            ]);
        }

        return true;
    }

    /**
     * Check if a specific table exists
     *
     * @param string $tableName Table name
     * @return bool Whether the table exists
     */
    public function tableExists(string $tableName): bool
    {

        try {
            $result = \sqlQuery('SHOW TABLES LIKE ?', [$tableName]);
            return !empty($result);
        } catch (\Throwable $e) {
            $this->logger->error("Exception checking if table $tableName exists: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Drop all module tables (for uninstallation)
     *
     * @return bool Success or failure
     */
    public function dropTables(): bool
    {
        $success = true;
        foreach ($this->tables as $tableName) {
            if ($this->tableExists($tableName)) {
                try {
                    $sql = "DROP TABLE `" . escape_table_name($tableName) . "`";
                    \sqlStatementThrowException($sql, []);
                } catch (\Throwable $e) {
                    $this->logger->error("Exception dropping table $tableName: " . $e->getMessage());
                    $success = false;
                }
            }
        }

        return $success;
    }
}
