<?php

/*
 * package   OpenEMR
 * link      http://www.open-emr.org
 * author    Pedro P. Camellon <pedropcamellon@gmail.com>
 * All rights reserved
 * Copyright (c) 2026 Pedro P. Camellon.
 */

namespace OpenEMR\Modules\ChartSummary\Services;

use OpenEMR\Common\Logging\SystemLogger;

class FormDiscoveryService
{
    private SystemLogger $logger;

    public function __construct()
    {
        $this->logger = new SystemLogger();
    }

    /**
     * Get all available standard forms
     *
     * @return list<array{form_name: string, form_title: string, table_name: string, category: 'standard'}>
     */
    public function getAvailableStandardForms(): array
    {
        $standardForms = [];

        try {
            // Query the registry table to get standard forms
            $sql = "SELECT 
                        d.name,
                        d.nickname,
                        d.directory,
                        d.sql_run,
                        d.unpackaged,
                        r.state
                    FROM 
                        registry AS r
                    JOIN 
                        registry_directory AS d ON r.directory_id = d.directory_id
                    WHERE 
                        r.category = 'form' AND
                        r.state = 1";

            $result = sqlStatement($sql);

            while ($row = sqlFetchArray($result)) {
                // Create a unique form identifier
                $formName = $row['directory'];
                $formTitle = $row['nickname'] ?: ucwords(str_replace('_', ' ', $row['name']));
                $tableName = "form_{$row['directory']}";

                $standardForms[] = [
                    'form_name' => $formName,
                    'form_title' => $formTitle,
                    'table_name' => $tableName,
                    'category' => 'standard'
                ];
            }

        } catch (\Throwable $e) {
            $this->logger->error('Error getting standard forms (' . get_class($e) . ')');
        }

        return $standardForms;
    }

    /**
     * Get all available layout-based forms
     *
     * @return list<array{form_name: string, form_title: string, table_name: string, category: 'lbf'}>
     */
    public function getAvailableLBForms(): array
    {
        $lbfForms = [];

        try {
            // Get unique LBF forms from layout_group_properties
            $sql = "SELECT DISTINCT 
                       lgp.grp_form_id,
                       lgp.grp_title,
                       lgp.grp_aco_spec
                    FROM 
                       layout_group_properties lgp
                    WHERE 
                       lgp.grp_form_id IS NOT NULL
                       AND lgp.grp_form_id <> ''
                       AND lgp.grp_form_id NOT LIKE 'HIS%'
                    ORDER BY 
                       lgp.grp_title";

            $result = sqlStatement($sql);

            while ($row = sqlFetchArray($result)) {
                $formId = $row['grp_form_id'];
                $formName = $row['grp_form_id'];
                $formTitle = $row['grp_title'] ?: ucwords(str_replace('_', ' ', $row['grp_form_id']));

                $lbfForms[] = [
                    'form_name' => $formName,
                    'form_title' => $formTitle,
                    'table_name' => 'form_' . $formName,
                    'category' => 'lbf'
                ];
            }

        } catch (\Throwable $e) {
            $this->logger->error('Error getting LBF forms (' . get_class($e) . ')');
        }

        return $lbfForms;
    }

    /**
     * Get information about a specific form
     *
     * @param string $formName The name of the form
     * @return array<string, string>|null Form metadata keyed by field name, or null when not found
     */
    public function getFormInfo(string $formName): ?array
    {
        $form = null;

        // First check standard forms
        $standardForms = $this->getAvailableStandardForms();
        foreach ($standardForms as $standardForm) {
            if ($standardForm['form_name'] === $formName) {
                return $standardForm;
            }
        }

        // Then check LBF forms
        $lbfForms = $this->getAvailableLBForms();
        foreach ($lbfForms as $lbfForm) {
            if ($lbfForm['form_name'] === $formName) {
                return $lbfForm;
            }
        }

        return null;
    }

    /**
     * Get fields for a specific form
     *
     * @param string $formName Name of the form
     * @param string $category Form category ('standard' or 'lbf')
     * @return list<array{field_id: string, field_name: string, field_type: string, is_required: bool, include_in_summary: bool}>
     */
    public function getFormFields(string $formName, string $category = 'standard'): array
    {
        $fields = [];

        try {
            if ($category === 'lbf') {
                // For layout-based forms, get fields from layout_options
                $sql = "SELECT 
                           field_id,
                           title,
                           data_type,
                           uor
                        FROM 
                           layout_options
                        WHERE 
                           form_id = ?
                        ORDER BY
                           group_id, seq";

                $result = sqlStatement($sql, [$formName]);

                while ($row = sqlFetchArray($result)) {
                    $fields[] = [
                        'field_id' => $row['field_id'],
                        'field_name' => $row['title'],
                        'field_type' => $this->mapDataTypeToFieldType($row['data_type']),
                        'is_required' => ($row['uor'] == 1),
                        'include_in_summary' => true
                    ];
                }
            } else {
                // For standard forms, get fields from the form's table
                $tableName = "form_{$formName}";

                // Check if table exists
                $tableExists = sqlQuery("SHOW TABLES LIKE ?", [$tableName]);
                if (!$tableExists) {
                    return [];
                }

                // Get columns from the form table
                $sql = "SHOW COLUMNS FROM " . escape_table_name($tableName);
                $result = sqlStatement($sql);

                while ($row = sqlFetchArray($result)) {
                    // Skip common metadata fields
                    if (in_array($row['Field'], ['id', 'pid', 'encounter', 'user', 'groupname', 'authorized', 'activity', 'date'])) {
                        continue;
                    }

                    $fields[] = [
                        'field_id' => $row['Field'],
                        'field_name' => ucwords(str_replace('_', ' ', $row['Field'])),
                        'field_type' => $this->mapSqlTypeToFieldType($row['Type']),
                        'is_required' => ($row['Null'] === 'NO'),
                        'include_in_summary' => true
                    ];
                }
            }
        } catch (\Throwable $e) {
            $this->logger->error('Error getting form fields (' . get_class($e) . ')');
        }

        return $fields;
    }

    /**
     * Map SQL data type to field type
     *
     * @param string $sqlType SQL data type
     * @return string Normalized field type
     */
    private function mapSqlTypeToFieldType(string $sqlType): string
    {
        $sqlType = strtolower($sqlType);

        if (strpos($sqlType, 'int') !== false || strpos($sqlType, 'decimal') !== false ||
            strpos($sqlType, 'float') !== false || strpos($sqlType, 'double') !== false) {
            return 'number';
        } elseif (strpos($sqlType, 'date') !== false) {
            return 'date';
        } elseif (strpos($sqlType, 'time') !== false) {
            return 'datetime';
        } elseif (strpos($sqlType, 'text') !== false || strpos($sqlType, 'longtext') !== false) {
            return 'textarea';
        } elseif (strpos($sqlType, 'tinyint(1)') !== false) {
            return 'checkbox';
        } else {
            return 'text';
        }
    }

    /**
     * Map layout option data type to field type
     *
     * @param int $dataType Data type from layout_options
     * @return string Normalized field type
     */
    private function mapDataTypeToFieldType(int $dataType): string
    {
        $typeMap = [
            1 => 'text',       // Text
            2 => 'number',     // Number
            3 => 'textarea',   // Textarea
            4 => 'date',       // Date
            10 => 'checkbox',  // Checkbox
            21 => 'checkbox',  // Checkbox list
            26 => 'select',    // Select list
            27 => 'radio',     // Radio buttons
            28 => 'date',      // Date selector
            32 => 'text',      // Text with search
            40 => 'image',     // Image
            41 => 'checkbox',  // Insurance
            46 => 'checkbox'   // Billing checkbox
            // Add more mappings as needed
        ];

        return $typeMap[$dataType] ?? 'text';
    }
}
