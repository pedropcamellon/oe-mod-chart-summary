<?php

/**
 * Public page actions for the Patient Chart Summary module.
 *
 * @license GPL-3.0-only
 */

namespace OpenEMR\Modules\ChartSummary\Controllers;

use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Common\Logging\SystemLogger;
use OpenEMR\Modules\ChartSummary\Helpers\MarkdownHelper;
use OpenEMR\Modules\ChartSummary\Routes;
use OpenEMR\Modules\ChartSummary\Services\ConfigService;
use OpenEMR\Modules\ChartSummary\Services\PatientDataService;
use OpenEMR\Modules\ChartSummary\Services\SummaryService;

class PublicPageActionController
{
    private HomeController $homeController;
    private ConfigController $configController;
    private ConfigService $configService;
    private PatientDataService $patientDataService;
    private SummaryService $summaryService;
    private TemplateController $templateController;
    private SystemLogger $logger;

    public function __construct(
        HomeController $homeController,
        ConfigController $configController,
        ConfigService $configService,
        PatientDataService $patientDataService,
        SummaryService $summaryService,
        TemplateController $templateController
    ) {
        $this->homeController = $homeController;
        $this->configController = $configController;
        $this->configService = $configService;
        $this->patientDataService = $patientDataService;
        $this->summaryService = $summaryService;
        $this->templateController = $templateController;
        $this->logger = new SystemLogger();
    }

    public function home(): void
    {
        $this->homeController->render();
    }

    public function config(): void
    {
        echo $this->configController->render();
    }

    public function summary(): void
    {
        $pid = intval($_GET['pid'] ?? 0);
        if ($pid <= 0) {
            echo "Error: Invalid patient ID";
            return;
        }

        echo $this->renderSummaryPage($pid);
    }

    public function widget(): void
    {
        $pid = intval($_GET['pid'] ?? 0);
        if ($pid <= 0) {
            echo "Error: Invalid patient ID";
            return;
        }

        echo $this->templateController->renderSummaryWidget($pid);
    }

    private function renderSummaryPage(int $pid): string
    {
        try {
            $pid = intval($pid);
            if ($pid <= 0) {
                return "<div class='alert alert-danger'>Invalid patient ID</div>";
            }

            $demographics = $this->patientDataService->getPatientDemographics($pid);
            $summaryData = $this->summaryService->getPatientSummary($pid);
            $summary = null;
            $summaryTimestamp = null;
            if ($summaryData->isSuccessful()) {
                $summary = MarkdownHelper::toHtml($summaryData->getSummary() ?? '');
                $summaryTimestamp = $summaryData->getGeneratedAt();
            }

            $templateVariables = [
                'pid' => $pid,
                'patientName' => ($demographics['fname'] ?? '') . ' ' . ($demographics['lname'] ?? ''),
                'patientDob' => $demographics['DOB'] ?? '',
                'patientGender' => $demographics['sex'] ?? '',
                'patientId' => $demographics['pid'] ?? $pid,
                'summary' => $summary,
                'summaryTimestamp' => $summaryTimestamp,
                'isConfigured' => $this->configService->isConfigured(),
                'csrfToken' => CsrfUtils::collectCsrfToken(),
                'getSummaryUrl' => Routes::getActionUrl('get-summary', ['pid' => $pid]),
                'generateSummaryUrl' => Routes::getActionUrl('generate-summary'),
                'configUrl' => Routes::getActionUrl('config')
            ];

            return $this->templateController->render('summary.html.twig', $templateVariables);
        } catch (\Throwable $exception) {
            $this->logger->error('Error rendering summary page (' . get_class($exception) . ')');
            return "<div class='alert alert-danger'>An error occurred. Please try again.</div>";
        }
    }

}
