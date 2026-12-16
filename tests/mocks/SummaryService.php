<?php

/**
 * Mock SummaryService for testing
 */

namespace OpenEMR\Modules\ChartSummary\Services;

use OpenEMR\Modules\ChartSummary\Models\SummaryGenerationRequest;
use OpenEMR\Modules\ChartSummary\Models\SummaryResult;

class SummaryService
{
    private string $testCase = '';
    private bool $cachedSummaryReturned = false;
    public $openAIService = null;
    public function __construct($configService = null, $openAIService = null, $patientDataService = null)
    {
        // Mock constructor
    }
    public function setTestCase(string $testCase): void
    {
        $this->testCase = $testCase;
    }

    public function findStoredSummaryText($pid): array
    {
        if ($this->testCase === 'testCachingBehavior') {
            return [
                'success' => true,
                'summary' => 'This is a cached test patient summary.'
            ];
        }

        return [
            'success' => true,
            'summary' => 'This is a test patient summary.'
        ];
    }

    public function getPatientSummary($pid, $forceRefresh = false)
    {
        if ($this->testCase === 'testGetPatientSummary' || $this->testCase === 'testGenerateSummary') {
            return SummaryResult::success('This is a test patient summary.', date('Y-m-d H:i:s'));
        }
        return SummaryResult::success('Mock summary for testing', date('Y-m-d H:i:s'));
    }

    public function generatePatientSummary($pid, $specialty = null, $timeframe = '6 months', $forceRefresh = false)
    {
        // Mock method
        return [
            'success' => true,
            'summary' => 'Mock summary for testing',
            'timestamp' => date('Y-m-d H:i:s')
        ];
    }

    public function generateSummary(SummaryGenerationRequest $summaryGenerationRequest): SummaryResult
    {
        if ($this->testCase === 'testGenerateSummaryFailure') {
            return SummaryResult::failure('Failed to generate summary');
        }

        return SummaryResult::success('This is a newly generated test patient summary.', date('Y-m-d H:i:s'));
    }
}
