<?php

/**
 * Public form-configuration actions for the Patient Chart Summary module.
 *
 * @license GPL-3.0-only
 */

namespace OpenEMR\Modules\ChartSummary\Controllers;

use OpenEMR\Common\Csrf\CsrfUtils;

class FormsActionController
{
    private FormsDiscoveryAndSelector $formsController;

    public function __construct(FormsDiscoveryAndSelector $formsController)
    {
        $this->formsController = $formsController;
    }

    public function showConfig(): void
    {
        $this->formsController->formsDiscoveryAndSelector();
    }

    public function getLbfForms(): void
    {
        $this->formsController->getLbfForms();
    }

    public function getRegisteredForms(): void
    {
        $this->formsController->getRegisteredForms();
    }

    public function saveConfig(): void
    {
        if (
            (!isset($_POST['csrf_token']) && !isset($_POST['csrf_token_form'])) ||
            (isset($_POST['csrf_token']) && !CsrfUtils::verifyCsrfToken($_POST['csrf_token'])) ||
            (isset($_POST['csrf_token_form']) && !CsrfUtils::verifyCsrfToken($_POST['csrf_token_form']))
        ) {
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'message' => 'CSRF token verification failed. Please refresh the page and try again.'
            ]);
            return;
        }

        $this->formsController->saveFormsConfig();
    }
}
