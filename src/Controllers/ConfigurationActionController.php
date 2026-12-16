<?php

/**
 * Public configuration write actions for the Patient Chart Summary module.
 *
 * @license GPL-3.0-only
 */

namespace OpenEMR\Modules\ChartSummary\Controllers;

use OpenEMR\Common\Csrf\CsrfUtils;

class ConfigurationActionController
{
    private ConfigController $configController;

    public function __construct(ConfigController $configController)
    {
        $this->configController = $configController;
    }

    public function saveConfig(): void
    {
        if (!headers_sent()) {
            header('Content-Type: application/json');
        }
        if (!$this->hasValidPostCsrfToken()) {
            echo json_encode([
                'success' => false,
                'message' => 'CSRF token verification failed. Please refresh the page and try again.'
            ]);
            return;
        }

        echo json_encode($this->configController->saveConfig());
    }

    public function testConnection(): void
    {
        if (!headers_sent()) {
            header('Content-Type: application/json');
        }
        if (!$this->hasValidPostCsrfToken()) {
            echo json_encode([
                'success' => false,
                'message' => 'CSRF token verification failed. Please refresh the page and try again.'
            ]);
            return;
        }

        echo json_encode($this->configController->testConnection());
    }

    private function hasValidPostCsrfToken(): bool
    {
        return !(
            (!isset($_POST['csrf_token']) && !isset($_POST['csrf_token_form'])) ||
            (isset($_POST['csrf_token']) && !CsrfUtils::verifyCsrfToken($_POST['csrf_token'])) ||
            (isset($_POST['csrf_token_form']) && !CsrfUtils::verifyCsrfToken($_POST['csrf_token_form']))
        );
    }
}
