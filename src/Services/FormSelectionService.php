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

use OpenEMR\Common\Logging\SystemLogger;

class FormSelectionService
{
    private string $tableName = 'module_chart_summary_form_selections';
    private SystemLogger $logger;

    public function __construct()
    {
        $this->logger = new SystemLogger();
    }

    /**
     * Save selected forms to the database
     *
     * @param list<int> $selectedForms Array of form IDs to be selected
     * @param string $configName Name of the configuration group, defaults to 'default'
     * @return bool Success or failure
     */
    public function saveSelectedForms(array $selectedForms, string $configName = 'default'): bool
    {
        try {
            // First remove all existing selections for this config
            $sql = "DELETE FROM " . escape_table_name($this->tableName) .
                   " WHERE config_name = ?";
            sqlStatement($sql, [$configName]);

            // Then insert new selections
            $order = 1;
            foreach ($selectedForms as $formId) {
                $sql = "INSERT INTO " . escape_table_name($this->tableName) .
                       " (config_name, form_id, is_selected, selection_order) VALUES (?, ?, 1, ?)";
                sqlStatement($sql, [$configName, $formId, $order]);
                $order++;
            }

            return true;
        } catch (\Throwable $e) {
            $this->logger->error('Exception saving form selections (' . get_class($e) . ')');
            return false;
        }
    }

    /**
     * Get selected form IDs
     *
     * @param string $configName Name of the configuration group, defaults to 'default'
     * @return list<int|string> Array of selected form IDs as returned by the database
     */
    public function getSelectedFormIds(string $configName = 'default'): array
    {
        $selectedFormIds = [];

        try {
            $sql = "SELECT form_id FROM " . escape_table_name($this->tableName) .
                   " WHERE config_name = ? AND is_selected = 1 ORDER BY selection_order";

            $result = sqlStatement($sql, [$configName]);

            while ($row = sqlFetchArray($result)) {
                $selectedFormIds[] = $row['form_id'];
            }
        } catch (\Throwable $e) {
            $this->logger->error('Exception getting selected form IDs (' . get_class($e) . ')');
        }

        return $selectedFormIds;
    }

    /**
     * Get selected forms with details
     *
     * @param string $configName Name of the configuration group, defaults to 'default'
     * @return list<array{id: int|string, form_name: string, form_title: string, table_name: string, selection_order: int|string}>
     */
    public function getSelectedForms(string $configName = 'default'): array
    {
        $selectedForms = [];

        try {
            $sql = "SELECT fc.id, fc.form_name, fc.form_title, fc.table_name, fs.selection_order 
                    FROM " . escape_table_name($this->tableName) . " fs
                    JOIN module_chart_summary_form_config fc ON fs.form_id = fc.id
                    WHERE fs.config_name = ? AND fs.is_selected = 1 
                    ORDER BY fs.selection_order";

            $result = sqlStatement($sql, [$configName]);

            while ($row = sqlFetchArray($result)) {
                $selectedForms[] = $row;
            }
        } catch (\Throwable $e) {
            $this->logger->error('Exception getting selected forms (' . get_class($e) . ')');
        }

        return $selectedForms;
    }

    /**
     * Check if a form is selected
     *
     * @param int $formId The form ID to check
     * @param string $configName Name of the configuration group, defaults to 'default'
     * @return bool Whether the form is selected
     */
    public function isFormSelected(int $formId, string $configName = 'default'): bool
    {
        try {
            $sql = "SELECT COUNT(*) as count FROM " . escape_table_name($this->tableName) .
                   " WHERE config_name = ? AND form_id = ? AND is_selected = 1";

            $result = sqlQuery($sql, [$configName, $formId]);

            return ($result['count'] > 0);
        } catch (\Throwable $e) {
            $this->logger->error('Exception checking if form is selected (' . get_class($e) . ')');
            return false;
        }
    }
}
