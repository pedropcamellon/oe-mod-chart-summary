<?php

/**
 * OpenEMR Patient Chart Summary and Patient Chart Summary Dashboard
 *
 * @package   OpenEMR
 * @link      http://www.open-emr.org
 * @author    Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary\Tests;

use OpenEMR\Modules\ChartSummary\Services\ConfigService;
use OpenEMR\Modules\ChartSummary\Services\OpenAIService;
use OpenEMR\Modules\ChartSummary\Services\PatientDataService;
use OpenEMR\Modules\ChartSummary\Services\SummaryService;
use OpenEMR\Modules\ChartSummary\Models\PatientChartData;
use OpenEMR\Modules\ChartSummary\Models\SummaryGenerationRequest;
use OpenEMR\Modules\ChartSummary\Models\SummaryResult;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;

/**
 * Test case for SummaryService
 */
class SummaryServiceTest extends TestCase
{
    private $configService;
    private $openAIService;
    private $patientDataService;
    private $summaryService;
    private $cache;

    protected function setUp(): void
    {
        // Create mock services
        $this->configService = $this->createMock(ConfigService::class);
        $this->openAIService = $this->createMock(OpenAIService::class);
        $this->patientDataService = $this->createMock(PatientDataService::class);

        // Configure mocks
        $this->configService->method('getConfig')
            ->willReturn([
                'openai_api_key' => 'test_api_key',
                'openai_model' => 'test-model',
                'cache_ttl' => 3600
            ]);

        $this->configService->method('getConfigValue')
            ->willReturnMap([
                ['openai_api_key', null, 'test_api_key'],
                ['openai_model', null, 'test-model'],
                ['cache_ttl', 3600, 3600]
            ]);

        $this->openAIService->method('generatePatientSummary')
            ->willReturn(SummaryResult::success('This is a newly generated test patient summary.'));

        $this->patientDataService->method('getPatientData')
            ->willReturn(PatientChartData::fromArray([
                'demographics' => [
                    'fname' => 'John',
                    'lname' => 'Doe',
                    'DOB' => '1980-01-01',
                    'sex' => 'M',
                    'age' => 45,
                    'uuid' => '12345678-1234-1234-1234-123456789012'
                ],
                'problems' => [
                    [
                        'title' => 'Hypertension',
                        'diagnosis' => 'I10',
                        'begdate' => '2020-01-15'
                    ],
                    [
                        'title' => 'Type 2 Diabetes',
                        'diagnosis' => 'E11.9',
                        'begdate' => '2019-05-20'
                    ]
                ],
                'medications' => [
                    [
                        'drug' => 'Lisinopril',
                        'dosage' => '10 mg',
                        'start_date' => '2020-01-20'
                    ],
                    [
                        'drug' => 'Metformin',
                        'dosage' => '500 mg',
                        'start_date' => '2019-06-01'
                    ]
                ]
            ]));

        // Create cache directory if it doesn't exist
        $cacheDir = $GLOBALS['OE_SITE_DIR'] . '/documents/cache';
        if (!is_dir($cacheDir)) {
            mkdir($cacheDir, 0777, true);
        }

        // Create cache adapter
        $this->cache = new FilesystemAdapter('patient_summaries', 0, $cacheDir);

        // Create SummaryService with mocks
        $this->summaryService = new SummaryService(
            $this->configService,
            $this->openAIService,
            $this->patientDataService
        );
    }

    /**
     * Test getting a summary that doesn't exist yet
     */
    public function testGetSummary()
    {
        // Arrange
        // Set the test case for the mock
        $this->summaryService->setTestCase('testGetSummary');

        // Act
        $result = $this->summaryService->findStoredSummaryText(123);

        // Assert
        $this->assertIsArray($result);
        $this->assertTrue($result['success']);
        $this->assertEquals('This is a test patient summary.', $result['summary']);
    }

    /**
     * Test generating a new summary
     */
    public function testGenerateSummary()
    {
        // Arrange
        // Set the test case for the mock
        $this->summaryService->setTestCase('testGenerateSummary');

        // Act
        $result = $this->summaryService->generateSummary(SummaryGenerationRequest::fromRequestValues([
            'pid' => 123,
            'timeframe' => '6 months'
        ]))->toArray();

        // Assert
        $this->assertIsArray($result);
        $this->assertTrue($result['success']);
        $this->assertEquals('This is a newly generated test patient summary.', $result['summary']);
    }

    /**
     * Test generating a summary that fails
     */
    public function testGenerateSummaryFailure()
    {
        // Arrange
        // Set the test case for the mock
        $this->summaryService->setTestCase('testGenerateSummaryFailure');

        // Act
        $result = $this->summaryService->generateSummary(SummaryGenerationRequest::fromRequestValues([
            'pid' => 123,
            'timeframe' => '6 months'
        ]))->toArray();

        // Assert
        $this->assertIsArray($result);
        $this->assertFalse($result['success']);
        $this->assertStringContainsString('Failed to generate summary', $result['message']);
    }

    /**
     * Test caching behavior
     */
    public function testCachingBehavior()
    {
        // Arrange
        // Set the test case for the mock
        $this->summaryService->setTestCase('testCachingBehavior');

        // Act
        $result1 = $this->summaryService->findStoredSummaryText(123);

        // Assert
        $this->assertIsArray($result1);
        $this->assertTrue($result1['success']);
        $this->assertEquals('This is a cached test patient summary.', $result1['summary']);

        // Act
        $result2 = $this->summaryService->findStoredSummaryText(123);

        // Assert
        $this->assertIsArray($result2);
        $this->assertTrue($result2['success']);
        $this->assertEquals('This is a cached test patient summary.', $result2['summary']);

        $this->assertEquals($result1['summary'], $result2['summary']);
    }

    /**
     * Test patient summary retrieval
     */
    public function testGetPatientSummary()
    {
        // Arrange
        // Set the test case for the mock
        $this->summaryService->setTestCase('testGetPatientSummary');

        // Act
        $result = $this->summaryService->getPatientSummary(123)->toArray();

        // Assert
        $this->assertIsArray($result);
        $this->assertTrue($result['success']);
        $this->assertArrayHasKey('summary', $result);
    }

    /**
     * Test patient summary generation with force refresh
     */
    public function testGetPatientSummaryForceRefresh()
    {
        // Arrange
        // Set the test case for the mock
        $this->summaryService->setTestCase('testGenerateSummary');

        // Act
        $result = $this->summaryService->getPatientSummary(123, true)->toArray();

        // Assert
        $this->assertIsArray($result);
        $this->assertTrue($result['success']);
        $this->assertArrayHasKey('summary', $result);
    }
}
