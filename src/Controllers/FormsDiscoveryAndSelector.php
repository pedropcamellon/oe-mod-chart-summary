<?php

/*
 * package   OpenEMR
 * link      http://www.open-emr.org
 * author    Pedro P. Camellon <pedropcamellon@gmail.com>
 * All rights reserved
 * Copyright (c) 2026 Pedro P. Camellon.
 */

namespace OpenEMR\Modules\ChartSummary\Controllers;

use OpenEMR\Common\Twig\TwigContainer;
use OpenEMR\Core\Kernel;
use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Modules\ChartSummary\Services\LbfListGenerator;
use OpenEMR\Modules\ChartSummary\Services\RegisteredFormsListGenerator;
use OpenEMR\Modules\ChartSummary\Utilities\SqlHelper;

class FormsDiscoveryAndSelector
{
    private object $twig;

    public function __construct()
    {
        $path = dirname(__DIR__, 2) . '/templates';
        $twigContainer = new TwigContainer($path, new Kernel());
        $this->twig = $twigContainer->getTwig();
    }

    private function generateLayoutBaseFormsList(): string
    {
        return json_encode(LbfListGenerator::generateLbfList());
    }

    private function generateRegisteredFormsList(): string
    {
        return json_encode(RegisteredFormsListGenerator::generateRegisteredFormsList());
    }

    /**
     * AJAX endpoint to get LBF forms
     */
    public function getLbfForms(): void
    {
        // Verify CSRF
        if (!CsrfUtils::verifyCsrfToken($_GET['csrf_token'] ?? null)) {
            header('Content-Type: application/json');
            echo json_encode(['error' => 'CSRF token verification failed']);
            return;
        }

        header('Content-Type: application/json');
        echo $this->generateLayoutBaseFormsList();
    }

    /**
     * AJAX endpoint to get registered forms
     */
    public function getRegisteredForms(): void
    {
        // Verify CSRF
        if (!CsrfUtils::verifyCsrfToken($_GET['csrf_token'] ?? null)) {
            header('Content-Type: application/json');
            echo json_encode(['error' => 'CSRF token verification failed']);
            return;
        }

        header('Content-Type: application/json');
        echo $this->generateRegisteredFormsList();
    }

    /**
     * Save selected forms configuration to database
     */
    public function saveFormsConfig(): void
    {
        // Verify CSRF
        if (!CsrfUtils::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            header('Content-Type: application/json');
            echo json_encode(['error' => 'CSRF token verification failed']);
            return;
        }

        // Begin transaction
        $dbh = $GLOBALS['adodb']['db'];
        $dbh->StartTrans();

        try {
            // Clear existing selections
            $sqlClear = "DELETE FROM module_chart_summary_selected_forms";
            \sqlStatementThrowException($sqlClear, []);

            // Save LBF form selections
            $lbfForms = $_POST['lbf']['forms'] ?? [];
            if (!empty($lbfForms)) {
                $lbfList = json_decode($this->generateLayoutBaseFormsList(), true);
                $lbfMap = [];
                foreach ($lbfList as $form) {
                    $lbfMap[$form['form_id']] = $form['form_name'];
                }

                foreach ($lbfForms as $formId) {
                    $formName = $lbfMap[$formId] ?? '';

                    // Insert into selected forms table
                    $sqlLbf = "INSERT INTO module_chart_summary_selected_forms
                              (form_type, form_identifier, form_name, active)
                              VALUES (?, ?, ?, ?)";
                    \sqlStatementThrowException($sqlLbf, ['lbf', $formId, $formName, 1]);

                    // Store comprehensive form metadata for AI understanding
                    $this->storeFormMetadata('lbf', $formId, $formName);
                }
            }

            // Save registered form selections
            $registeredForms = $_POST['forms'] ?? [];
            if (!empty($registeredForms)) {
                $regList = json_decode($this->generateRegisteredFormsList(), true);
                $regMap = [];
                foreach ($regList as $form) {
                    $regMap[$form['directory']] = $form['name'];
                }

                foreach (array_keys($registeredForms) as $directory) {
                    $formName = $regMap[$directory] ?? '';

                    // Insert into selected forms table
                    $sqlReg = "INSERT INTO module_chart_summary_selected_forms
                              (form_type, form_identifier, form_name, active)
                              VALUES (?, ?, ?, ?)";
                    \sqlStatementThrowException($sqlReg, ['registered', $directory, $formName, 1]);

                    // Store comprehensive form metadata for AI understanding
                    $this->storeFormMetadata('registered', $directory, $formName);
                }
            }

            // Save options
            $options = $_POST['options'] ?? [];
            $this->saveOption('exclude_empty', !empty($options['exclude_empty']) ? '1' : '0');

            $dbh->CompleteTrans();

            // Redirect back to the form with success message
            header('Location: ' . $GLOBALS['webroot'] . '/interface/modules/custom_modules/oe-module-chart-summary/public/index.php?action=forms-config&message=saved');
            exit;
        } catch (\Throwable $e) {
            $dbh->RollbackTrans();
            error_log('Error saving forms configuration (' . get_class($e) . ')');

            header('Location: ' . $GLOBALS['webroot'] . '/interface/modules/custom_modules/oe-module-chart-summary/public/index.php?action=forms-config&error=save_failed');
            exit;
        }
    }

    /**
     * Save a configuration option
     *
     * @param string $optionName
     * @param mixed $optionValue
     */
    private function saveOption(string $optionName, $optionValue): void
    {
        $sqlCheck = "SELECT id FROM module_chart_summary_forms_config WHERE option_name = ?";
        $existingId = SqlHelper::fetchSingleValue($sqlCheck, 'id', [$optionName]);

        if ($existingId) {
            $sql = "UPDATE module_chart_summary_forms_config SET option_value = ? WHERE option_name = ?";
            \sqlStatementThrowException($sql, [$optionValue, $optionName]);
        } else {
            $sql = "INSERT INTO module_chart_summary_forms_config (option_name, option_value) VALUES (?, ?)";
            \sqlStatementThrowException($sql, [$optionName, $optionValue]);
        }
    }

    /**
     * Get a configuration option
     *
     * @param string $optionName
     * @param mixed $default
     * @return mixed
     */
    private function getOption(string $optionName, $default = null)
    {
        $sql = "SELECT option_value FROM module_chart_summary_forms_config WHERE option_name = ?";
        $result = SqlHelper::fetchSingleValue($sql, 'option_value', [$optionName]);
        return $result !== false ? $result : $default;
    }

    /**
     * Get selected forms from database
     *
     * @return array{lbf: array<int, string>, registered: array<int, string>}
     */
    private function getSelectedForms(): array
    {
        $sql = "SELECT form_type, form_identifier FROM module_chart_summary_selected_forms WHERE active = 1";
        $result = SqlHelper::fetchRecords($sql);

        $selected = [
            'lbf' => [],
            'registered' => []
        ];

        foreach ($result as $row) {
            if ($row['form_type'] === 'lbf') {
                $selected['lbf'][] = $row['form_identifier'];
            } elseif ($row['form_type'] === 'registered') {
                $selected['registered'][] = $row['form_identifier'];
            }
        }

        return $selected;
    }

    /**
     * Store comprehensive form metadata for AI understanding
     *
     * @param string $formType
     * @param string $formIdentifier
     * @param string $formName
     */
    private function storeFormMetadata(string $formType, string $formIdentifier, string $formName): void
    {
        // Check if form config already exists
        $sqlCheck = "SELECT id FROM module_chart_summary_form_config WHERE form_name = ?";
        $existingId = SqlHelper::fetchSingleValue($sqlCheck, 'id', [$formIdentifier]);

        if ($existingId) {
            // Update existing record
            $this->updateFormMetadata($existingId, $formType, $formIdentifier, $formName);
        } else {
            // Create new record
            $this->createFormMetadata($formType, $formIdentifier, $formName);
        }
    }

    /**
     * Create comprehensive form metadata record
     *
     * @param string $formType
     * @param string $formIdentifier
     * @param string $formName
     */
    private function createFormMetadata(string $formType, string $formIdentifier, string $formName): void
    {
        // Determine table name based on form type
        $tableName = $this->getFormTableName($formType, $formIdentifier);

        // Get field metadata
        $fieldMetadata = $this->extractFieldMetadata($formType, $formIdentifier);

        // Create form config record
        $sqlForm = "INSERT INTO module_chart_summary_form_config
                   (form_name, form_title, table_name, is_active, config_json)
                   VALUES (?, ?, ?, ?, ?)";

        $configJson = json_encode([
            'form_type' => $formType,
            'form_identifier' => $formIdentifier,
            'field_count' => count($fieldMetadata),
            'extraction_rules' => $this->generateExtractionRules($formType, $formIdentifier),
            'ai_context' => $this->generateAiContext($formType, $formIdentifier, $formName)
        ]);

        \sqlStatementThrowException($sqlForm, [
            $formIdentifier,
            $formName,
            $tableName,
            1,
            $configJson
        ]);

        // Get the inserted form ID
        $formId = SqlHelper::fetchSingleValue(
            "SELECT id FROM module_chart_summary_form_config WHERE form_name = ?",
            'id',
            [$formIdentifier]
        );

        // Store field metadata
        $this->storeFieldMetadata($formId, $fieldMetadata);
    }

    /**
     * Update existing form metadata record
     *
     * @param int $formId
     * @param string $formType
     * @param string $formIdentifier
     * @param string $formName
     */
    private function updateFormMetadata(int $formId, string $formType, string $formIdentifier, string $formName): void
    {
        // Update form config
        $tableName = $this->getFormTableName($formType, $formIdentifier);
        $fieldMetadata = $this->extractFieldMetadata($formType, $formIdentifier);

        $configJson = json_encode([
            'form_type' => $formType,
            'form_identifier' => $formIdentifier,
            'field_count' => count($fieldMetadata),
            'extraction_rules' => $this->generateExtractionRules($formType, $formIdentifier),
            'ai_context' => $this->generateAiContext($formType, $formIdentifier, $formName),
            'last_updated' => date('Y-m-d H:i:s')
        ]);

        $sqlUpdate = "UPDATE module_chart_summary_form_config
                     SET form_title = ?, table_name = ?, is_active = ?, config_json = ?, updated_at = NOW()
                     WHERE id = ?";

        \sqlStatementThrowException($sqlUpdate, [
            $formName,
            $tableName,
            1,
            $configJson,
            $formId
        ]);

        // Clear existing field metadata
        \sqlStatementThrowException(
            "DELETE FROM module_chart_summary_form_fields WHERE form_id = ?",
            [$formId]
        );

        // Store updated field metadata
        $this->storeFieldMetadata($formId, $fieldMetadata);
    }

    /**
     * Get the database table name for a form
     *
     * @param string $formType
     * @param string $formIdentifier
     * @return string
     */
    private function getFormTableName(string $formType, string $formIdentifier): string
    {
        if ($formType === 'lbf') {
            return 'lbf_data';
        } else {
            // For registered forms, try to determine table name
            $sql = "SELECT directory FROM registry WHERE directory = ?";
            $result = SqlHelper::fetchSingleValue($sql, 'directory', [$formIdentifier]);

            if ($result) {
                // Most registered forms follow the pattern form_[directory]
                return 'form_' . $formIdentifier;
            }
        }

        return 'unknown';
    }

    /**
     * Extract field metadata from form definition
     *
     * @param string $formType
     * @param string $formIdentifier
     * @return array<int, array{
     *     field_id: string,
     *     field_name: string,
     *     field_type: string,
     *     description: string|null,
     *     is_required: bool,
     *     business_rule: string,
     *     list_id?: string|null
     * }>
     */
    private function extractFieldMetadata(string $formType, string $formIdentifier): array
    {
        $fields = [];

        if ($formType === 'lbf') {
            // Extract LBF field definitions
            $sql = "SELECT field_id, title, data_type, description, list_id, titlecols, datacols, edit_options
                   FROM layout_options
                   WHERE form_id = ? AND uor > 0
                   ORDER BY group_id, seq";

            $rows = SqlHelper::fetchRecords($sql, [$formIdentifier]);

            foreach ($rows as $row) {
                $fields[] = [
                    'field_id' => $row['field_id'],
                    'field_name' => $row['title'] ?: $row['field_id'],
                    'field_type' => $this->mapDataType($row['data_type']),
                    'description' => $row['description'],
                    'list_id' => $row['list_id'],
                    'is_required' => strpos($row['edit_options'], 'R') !== false,
                    'business_rule' => $this->generateFieldBusinessRule($row)
                ];
            }
        } else {
            // For registered forms, try to extract from table structure
            $tableName = $this->getFormTableName($formType, $formIdentifier);
            if ($tableName !== 'unknown') {
                $fields = $this->extractTableStructure($tableName);
            }
        }

        return $fields;
    }

    /**
     * Store field metadata in database
     *
     * @param int $formId
     * @param array<int, array{
     *     field_id: string,
     *     field_name: string,
     *     field_type: string,
     *     is_required: bool,
     *     business_rule?: string
     * }> $fieldMetadata
     */
    private function storeFieldMetadata(int $formId, array $fieldMetadata): void
    {
        foreach ($fieldMetadata as $field) {
            $sql = "INSERT INTO module_chart_summary_form_fields
                   (form_id, field_id, field_name, field_type, is_required, include_in_summary, business_rule)
                   VALUES (?, ?, ?, ?, ?, ?, ?)";

            \sqlStatementThrowException($sql, [
                $formId,
                $field['field_id'],
                $field['field_name'],
                $field['field_type'],
                $field['is_required'] ? 1 : 0,
                1, // Include in summary by default
                $field['business_rule'] ?? ''
            ]);
        }
    }

    /**
     * Map OpenEMR data types to standard types
     *
     * @param string $dataType
     * @return string
     */
    private function mapDataType(string $dataType): string
    {
        $typeMap = [
            '1' => 'text',
            '2' => 'textarea',
            '3' => 'number',
            '4' => 'date',
            '21' => 'select',
            '22' => 'multi_select',
            '23' => 'checkbox',
            '26' => 'radio',
            '27' => 'boolean',
            '28' => 'provider',
            '31' => 'datetime'
        ];

        return $typeMap[$dataType] ?? 'text';
    }

    /**
     * Generate business rule description for AI context
     *
     * @param array{description: string|null, list_id: string|null, edit_options: string} $fieldData
     * @return string
     */
    private function generateFieldBusinessRule(array $fieldData): string
    {
        $rules = [];

        if (!empty($fieldData['description'])) {
            $rules[] = "Description: " . $fieldData['description'];
        }

        if (!empty($fieldData['list_id'])) {
            $rules[] = "Uses list: " . $fieldData['list_id'];
        }

        if (strpos($fieldData['edit_options'], 'R') !== false) {
            $rules[] = "Required field";
        }

        return implode('; ', $rules);
    }

    /**
     * Generate extraction rules for data collection
     *
     * @param string $formType
     * @param string $formIdentifier
     * @return array{
     *     primary_key: string,
     *     patient_key: string,
     *     date_field: string,
     *     exclude_fields: array<int, string>,
     *     special_handling: array<string, true>
     * }
     */
    private function generateExtractionRules(string $formType, string $formIdentifier): array
    {
        return [
            'primary_key' => 'id',
            'patient_key' => 'pid',
            'date_field' => 'date',
            'exclude_fields' => ['id', 'pid', 'user', 'groupname', 'authorized', 'activity', 'date'],
            'special_handling' => $this->getSpecialHandlingRules($formType, $formIdentifier)
        ];
    }

    /**
     * Generate AI context information
     *
     * @param string $formType
     * @param string $formIdentifier
     * @param string $formName
     * @return array{
     *     purpose: string,
     *     data_category: string,
     *     clinical_significance: string,
     *     summary_priority: int
     * }
     */
    private function generateAiContext(string $formType, string $formIdentifier, string $formName): array
    {
        return [
            'purpose' => "Clinical documentation form: " . $formName,
            'data_category' => $this->categorizeForm($formName),
            'clinical_significance' => $this->getClinicaSignificance($formName),
            'summary_priority' => $this->getSummaryPriority($formName)
        ];
    }

    /**
     * Get special handling rules for specific forms
     *
     * @param string $formType
     * @param string $formIdentifier
     * @return array<string, true>
     */
    private function getSpecialHandlingRules(string $formType, string $formIdentifier): array
    {
        // Define special handling for known forms
        $specialRules = [
            'vitals' => ['merge_readings' => true, 'calculate_bmi' => true],
            'soap' => ['combine_sections' => true, 'preserve_structure' => true],
            'ros' => ['group_by_system' => true, 'highlight_positives' => true]
        ];

        return $specialRules[strtolower($formIdentifier)] ?? [];
    }

    /**
     * Categorize form for AI understanding
     *
     * @param string $formName
     * @return string
     */
    private function categorizeForm(string $formName): string
    {
        $name = strtolower($formName);

        if (strpos($name, 'vital') !== false) {
            return 'vital_signs';
        }
        if (strpos($name, 'soap') !== false) {
            return 'clinical_notes';
        }
        if (strpos($name, 'ros') !== false || strpos($name, 'review') !== false) {
            return 'review_of_systems';
        }
        if (strpos($name, 'history') !== false) {
            return 'medical_history';
        }
        if (strpos($name, 'exam') !== false) {
            return 'physical_examination';
        }
        if (strpos($name, 'assessment') !== false || strpos($name, 'plan') !== false) {
            return 'assessment_plan';
        }

        return 'general_clinical';
    }

    /**
     * Get clinical significance for AI prioritization
     *
     * @param string $formName
     * @return string
     */
    private function getClinicaSignificance(string $formName): string
    {
        $name = strtolower($formName);

        if (strpos($name, 'vital') !== false) {
            return 'high';
        }
        if (strpos($name, 'soap') !== false) {
            return 'high';
        }
        if (strpos($name, 'assessment') !== false) {
            return 'high';
        }
        if (strpos($name, 'history') !== false) {
            return 'medium';
        }
        if (strpos($name, 'ros') !== false) {
            return 'medium';
        }

        return 'low';
    }

    /**
     * Get summary priority for AI processing
     *
     * @param string $formName
     * @return int
     */
    private function getSummaryPriority(string $formName): int
    {
        $significance = $this->getClinicaSignificance($formName);

        switch ($significance) {
            case 'high': return 1;
            case 'medium': return 2;
            default: return 3;
        }
    }

    /**
     * Extract table structure for registered forms
     *
     * @param string $tableName
     * @return array<int, array{
     *     field_id: string,
     *     field_name: string,
     *     field_type: string,
     *     description: string,
     *     is_required: bool,
     *     business_rule: string
     * }>
     */
    private function extractTableStructure(string $tableName): array
    {
        $fields = [];

        try {
            $sql = "DESCRIBE `$tableName`";
            $rows = SqlHelper::fetchRecords($sql);

            foreach ($rows as $row) {
                if (!in_array($row['Field'], ['id', 'pid', 'user', 'groupname', 'authorized', 'activity', 'date'])) {
                    $fields[] = [
                        'field_id' => $row['Field'],
                        'field_name' => ucwords(str_replace('_', ' ', $row['Field'])),
                        'field_type' => $this->mapMysqlType($row['Type']),
                        'description' => '',
                        'is_required' => $row['Null'] === 'NO',
                        'business_rule' => "Database field: " . $row['Field']
                    ];
                }
            }
        } catch (\Exception $e) {
            // Table doesn't exist or can't be accessed
            error_log("Could not extract structure for table: $tableName (" . get_class($e) . ')');
        }

        return $fields;
    }

    /**
     * Map MySQL data types to standard types
     *
     * @param string $mysqlType
     * @return string
     */
    private function mapMysqlType(string $mysqlType): string
    {
        if (strpos($mysqlType, 'int') !== false) {
            return 'number';
        }
        if (strpos($mysqlType, 'decimal') !== false || strpos($mysqlType, 'float') !== false) {
            return 'decimal';
        }
        if (strpos($mysqlType, 'date') !== false) {
            return 'date';
        }
        if (strpos($mysqlType, 'datetime') !== false || strpos($mysqlType, 'timestamp') !== false) {
            return 'datetime';
        }
        if (strpos($mysqlType, 'text') !== false) {
            return 'textarea';
        }
        if (strpos($mysqlType, 'tinyint(1)') !== false) {
            return 'boolean';
        }

        return 'text';
    }

    public function formsDiscoveryAndSelector(): void
    {
        // Get selected forms
        $selectedForms = $this->getSelectedForms();

        // Get options
        $excludeEmpty = $this->getOption('exclude_empty', '1') === '1';

        // Process any messages
        $message = $_GET['message'] ?? '';
        $error = $_GET['error'] ?? '';

        $data = [
            'csrf_token' => CsrfUtils::collectCsrfToken(),
            'webroot' => $GLOBALS['webroot'],
            'module_name' => 'Forms Discovery and Selector',
            'layoutBaseFormsList' => $this->generateLayoutBaseFormsList(),
            'registeredFormsList' => $this->generateRegisteredFormsList(),
            'selectedForms' => $selectedForms,
            'excludeEmpty' => $excludeEmpty,
            'message' => $message,
            'error' => $error
        ];

        echo $this->twig->render('forms-config.html.twig', $data);
    }
}
