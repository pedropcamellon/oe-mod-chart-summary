<?php

/*
 * package   OpenEMR
 * link      http://www.open-emr.org
 * author    Pedro P. Camellon <pedropcamellon@gmail.com>
 * All rights reserved
 * Copyright (c) 2026 Pedro P. Camellon.
 */

namespace OpenEMR\Modules\ChartSummary\Controllers;

use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Common\Twig\TwigContainer;
use OpenEMR\Core\Kernel;
use OpenEMR\Modules\ChartSummary\Services\FormDiscoveryService;
use OpenEMR\Modules\ChartSummary\Services\FormSelectionService;

class FormsDiscoveryAndSelection
{
    private object $twig;
    private FormSelectionService $formSelectionService;
    private FormDiscoveryService $formDiscoveryService;

    public function __construct()
    {
        $twigContainer = new TwigContainer(dirname(__DIR__, 2) . '/templates', new Kernel());
        $this->twig = $twigContainer->getTwig();
        $this->formSelectionService = new FormSelectionService();
        $this->formDiscoveryService = new FormDiscoveryService();
    }

    public function formsDiscoveryAndSelection(): void
    {
        // Get all available forms
        $standardForms = $this->formDiscoveryService->getAvailableStandardForms();
        $lbfForms = $this->formDiscoveryService->getAvailableLBForms();

        // Get currently selected forms
        $selectedFormIds = $this->formSelectionService->getSelectedFormIds();

        $data = [
            'csrf_token' => CsrfUtils::collectCsrfToken(),
            'webroot' => $GLOBALS['webroot'],
            'module_name' => 'Patient Chart Summary Dashboard',
            'standard_forms' => $standardForms,
            'lbf_forms' => $lbfForms,
            'selected_form_ids' => $selectedFormIds
        ];

        echo $this->twig->render('forms-config.html.twig', $data);
    }

    /**
     * Save forms configuration settings
     *
     * @return array{success: false, message: string}|array{success: true, message: string}
     *     Result of the save operation
     */
    public function saveFormsConfig(): array
    {
        if (!isset($_POST['forms']) && !isset($_POST['lbf']) && !isset($_POST['options'])) {
            return [
                'success' => false,
                'message' => 'No configuration data provided.'
            ];
        }

        try {
            // Process standard forms selection
            $formsConfig = [
                'standard_forms' => [],
                'lbf_forms' => [],
                'options' => []
            ];

            // Standard forms
            if (isset($_POST['forms']) && is_array($_POST['forms'])) {
                foreach ($_POST['forms'] as $formKey => $value) {
                    if ($value == '1') {
                        $formsConfig['standard_forms'][] = $formKey;
                    }
                }
            }

            // Layout-Based Forms
            if (isset($_POST['lbf'])) {
                if (isset($_POST['lbf']['all']) && $_POST['lbf']['all'] == '1') {
                    $formsConfig['lbf_forms'] = ['all'];
                } elseif (isset($_POST['lbf']['forms']) && is_array($_POST['lbf']['forms'])) {
                    $formsConfig['lbf_forms'] = $_POST['lbf']['forms'];
                }
            }

            // Options
            if (isset($_POST['options']) && is_array($_POST['options'])) {
                foreach ($_POST['options'] as $optKey => $value) {
                    if ($value == '1') {
                        $formsConfig['options'][] = $optKey;
                    }
                }
            }

            // Get form IDs to save in the database
            $selectedFormIds = [];

            // Process standard forms
            foreach ($formsConfig['standard_forms'] as $formName) {
                $formId = $this->getOrCreateFormId($formName);
                if ($formId) {
                    $selectedFormIds[] = $formId;
                }
            }

            // Process LBF forms
            foreach ($formsConfig['lbf_forms'] as $formName) {
                if ($formName === 'all') {
                    // If 'all' is selected, get all LBF form IDs
                    $allLbfForms = $this->formDiscoveryService->getAvailableLBForms();
                    foreach ($allLbfForms as $lbfForm) {
                        $formId = $this->getOrCreateFormId($lbfForm['form_name']);
                        if ($formId) {
                            $selectedFormIds[] = $formId;
                        }
                    }
                } else {
                    $formId = $this->getOrCreateFormId($formName);
                    if ($formId) {
                        $selectedFormIds[] = $formId;
                    }
                }
            }

            // Save the selected form IDs using the FormSelectionService
            $this->formSelectionService->saveSelectedForms($selectedFormIds);

            return [
                'success' => true,
                'message' => 'Forms configuration saved successfully.'
            ];

        } catch (\Throwable $e) {
            error_log('Error saving forms configuration (' . get_class($e) . ')');
            return [
                'success' => false,
                'message' => 'An error occurred. Please try again.'
            ];
        }
    }

    /**
     * Get a form ID from the database, or create it if it doesn't exist
     *
     * @param string $formName Name of the form
     * @return int|null Form ID or null if not found or created
     */
    private function getOrCreateFormId(string $formName): ?int
    {
        try {
            // Check if form exists in the form config table
            $sql = "SELECT id FROM module_chart_summary_form_config WHERE form_name = ?";
            $result = sqlQuery($sql, [$formName]);

            if ($result && isset($result['id'])) {
                return (int)$result['id'];
            }

            // If not, create it
            $formInfo = $this->formDiscoveryService->getFormInfo($formName);
            if (!$formInfo) {
                return null;
            }

            $sql = "INSERT INTO module_chart_summary_form_config 
                   (form_name, form_title, table_name, is_active) 
                   VALUES (?, ?, ?, 1)";

            $formTitle = $formInfo['form_title'] ?? $formName;
            $tableName = $formInfo['table_name'] ?? '';

            sqlStatement($sql, [$formName, $formTitle, $tableName]);

            // Get the newly created ID
            $newId = sqlLastID();
            return (int)$newId;

        } catch (\Throwable $e) {
            error_log('Error getting/creating form ID (' . get_class($e) . ')');
            return null;
        }
    }
}
