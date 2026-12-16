<?php

/**
 * Public summary API actions for the Patient Chart Summary module.
 *
 * @license GPL-3.0-only
 */

namespace OpenEMR\Modules\ChartSummary\Controllers;

use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Modules\ChartSummary\Helpers\MarkdownHelper;
use OpenEMR\Modules\ChartSummary\Models\SummaryResult;
use OpenEMR\Modules\ChartSummary\Models\SummaryGenerationRequest;
use OpenEMR\Modules\ChartSummary\Services\SummaryService;

class SummaryActionController
{
    private SummaryService $summaryService;

    public function __construct(SummaryService $summaryService)
    {
        $this->summaryService = $summaryService;
    }

    public function getSummary(): void
    {
        $this->sendJsonHeader();
        $pid = intval($_GET['pid'] ?? 0);
        if ($pid <= 0) {
            echo json_encode([
                'success' => false,
                'message' => 'Invalid patient ID'
            ]);
            return;
        }

        echo json_encode($this->serializeSummaryResult($this->summaryService->getPatientSummary($pid)));
    }

    public function generateSummary(): void
    {
        try {
            error_log("Patient Chart Summary: Starting generate-summary action");

            if (!$this->hasValidCsrfToken()) {
                error_log("Patient Chart Summary: CSRF token verification failed");
                $this->respondWithJson(['success' => false, 'message' => 'Invalid CSRF token']);
                exit;
            }

            try {
                $request = SummaryGenerationRequest::fromRequestValues($_REQUEST);
            } catch (\InvalidArgumentException $requestException) {
                error_log(
                    "Patient Chart Summary: Summary generation request validation failed ("
                    . get_class($requestException) . ')'
                );
                $this->respondWithJson(['success' => false, 'message' => $requestException->getMessage()]);
                exit;
            }

            $summaryResult = $this->summaryService->generateSummary($request);
            $this->respondWithJson($this->serializeSummaryResult($summaryResult));
            exit;
        } catch (\Throwable $e) {
            error_log('Patient Chart Summary: generate-summary action failed (' . get_class($e) . ')');
            $this->respondWithJson([
                'success' => false,
                'message' => 'An error occurred. Please try again.'
            ]);
            exit;
        }
    }

    private function hasValidCsrfToken(): bool
    {
        return isset($_REQUEST['csrf_token_form']) && CsrfUtils::verifyCsrfToken($_REQUEST['csrf_token_form']);
    }

    /**
     * Include server-rendered, sanitized Markdown for clients to display.
     *
     * @return array<string, mixed>
     */
    private function serializeSummaryResult(SummaryResult $summaryResult): array
    {
        $payload = $summaryResult->toArray();
        $summary = $summaryResult->getSummary();
        if ($summaryResult->isSuccessful() && $summary !== null) {
            $payload['summary_html'] = MarkdownHelper::toHtml($summary);
        }

        return $payload;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function respondWithJson(array $payload): void
    {
        $this->sendJsonHeader();
        echo json_encode($payload);
    }

    private function sendJsonHeader(): void
    {
        if (!headers_sent()) {
            header('Content-Type: application/json');
        }
    }

}
