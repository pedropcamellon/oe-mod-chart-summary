<?php

/**
 * @author Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary\Tests;

use OpenEMR\Modules\ChartSummary\Models\PatientChartData;
use OpenEMR\Modules\ChartSummary\Models\SummaryGenerationRequest;
use OpenEMR\Modules\ChartSummary\Models\SummaryResult;
use OpenEMR\Modules\ChartSummary\Services\ConfigService;
use OpenEMR\Modules\ChartSummary\Services\PatientDataService;
use OpenEMR\Modules\ChartSummary\Services\Providers\SummaryProviderInterface;
use OpenEMR\Modules\ChartSummary\Services\SummaryService;
use PHPUnit\Framework\TestCase;

class SummaryProviderInjectionTest extends TestCase
{
    private static $originalRealServiceFlag;

    public static function setUpBeforeClass(): void
    {
        self::$originalRealServiceFlag = getenv('CHART_SUMMARY_TEST_REAL_SUMMARY_SERVICE');
        putenv('CHART_SUMMARY_TEST_REAL_SUMMARY_SERVICE=1');
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$originalRealServiceFlag === false) {
            putenv('CHART_SUMMARY_TEST_REAL_SUMMARY_SERVICE');
        } else {
            putenv('CHART_SUMMARY_TEST_REAL_SUMMARY_SERVICE=' . self::$originalRealServiceFlag);
        }
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testEachServiceUsesItsOwnProviderAndPreservesTimeframe(): void
    {
        // Arrange
        $patientData = PatientChartData::fromArray(['demographics' => ['age' => 46, 'sex' => 'F']]);
        $firstProvider = $this->createMock(SummaryProviderInterface::class);
        $firstProvider->expects($this->once())
            ->method('generatePatientSummary')
            ->with($patientData, 'Cardiology', '1 year')
            ->willReturn(SummaryResult::failure('First provider'));
        $firstPatientDataService = $this->createMock(PatientDataService::class);
        $firstPatientDataService->expects($this->once())
            ->method('getPatientData')
            ->with(123, '1 year', true)
            ->willReturn($patientData);
        $secondProvider = $this->createMock(SummaryProviderInterface::class);
        $secondProvider->expects($this->once())
            ->method('generatePatientSummary')
            ->with($patientData, 'Oncology', '3 months')
            ->willReturn(SummaryResult::failure('Second provider'));
        $secondPatientDataService = $this->createMock(PatientDataService::class);
        $secondPatientDataService->expects($this->once())
            ->method('getPatientData')
            ->with(123, '3 months', true)
            ->willReturn($patientData);

        // Act
        $firstResult = $this->generateRequestWithoutLogOutput(
            $this->createSummaryService($firstProvider, $firstPatientDataService),
            ['pid' => 123, 'specialty' => 'Cardiology', 'timeframe' => '1 year']
        );
        $secondResult = $this->generateRequestWithoutLogOutput(
            $this->createSummaryService($secondProvider, $secondPatientDataService),
            ['pid' => 123, 'specialty' => 'Oncology', 'timeframe' => '3 months']
        );

        // Assert
        $this->assertSame('First provider', $firstResult->getMessage());
        $this->assertSame('Second provider', $secondResult->getMessage());
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testGeneratingWithAnotherTimeframeDoesNotReuseCachedSummary(): void
    {
        // Arrange
        $patientData = PatientChartData::fromArray(['demographics' => ['age' => 46, 'sex' => 'F']]);
        $provider = $this->createMock(SummaryProviderInterface::class);
        $provider->expects($this->exactly(2))
            ->method('generatePatientSummary')
            ->willReturnCallback(static function ($chart, $specialty, $timeframe) {
                return SummaryResult::success('Summary for ' . $timeframe);
            });
        $patientId = random_int(10000000, 99999999);
        $patientDataService = $this->createMock(PatientDataService::class);
        $patientDataService->expects($this->exactly(2))
            ->method('getPatientData')
            ->withConsecutive(
                [$patientId, '1 year', true],
                [$patientId, '3 months', true]
            )
            ->willReturn($patientData);
        $summaryService = $this->createSummaryService($provider, $patientDataService);

        // Act
        try {
            $results = $this->withoutLogOutput(function () use ($summaryService, $patientId) {
                return [
                    $summaryService->generateSummary(SummaryGenerationRequest::fromRequestValues([
                        'pid' => $patientId,
                        'specialty' => 'Cardiology',
                        'timeframe' => '1 year'
                    ])),
                    $summaryService->generateSummary(SummaryGenerationRequest::fromRequestValues([
                        'pid' => $patientId,
                        'specialty' => 'Cardiology',
                        'timeframe' => '3 months'
                    ]))
                ];
            });
        } finally {
            $summaryService->deleteSummary($patientId);
        }

        // Assert
        $this->assertSame('Summary for 1 year', $results[0]->getSummary());
        $this->assertSame('Summary for 3 months', $results[1]->getSummary());
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testSummaryGenerationRejectsMissingDemographics(): void
    {
        // Arrange
        $patientDataService = $this->createMock(PatientDataService::class);
        $patientDataService->expects($this->once())
            ->method('getPatientData')
            ->with(123, '2 years', true)
            ->willReturn(PatientChartData::fromArray(['demographics' => []]));
        $provider = $this->createMock(SummaryProviderInterface::class);
        $provider->expects($this->never())->method('generatePatientSummary');
        $summaryService = $this->createSummaryService($provider, $patientDataService);

        // Act
        $result = $this->generateRequestWithoutLogOutput($summaryService, ['pid' => 123, 'timeframe' => '2 years']);

        // Assert
        $this->assertFalse($result->isSuccessful());
        $this->assertSame('Missing required patient demographics data', $result->getMessage());
    }

    public function testSummaryActionValidatesAndDispatchesRequests(): void
    {
        // Arrange
        $script = <<<'PHP'
require $argv[1];
class ActionTestSummaryService extends \OpenEMR\Modules\ChartSummary\Services\SummaryService {
    public function __construct() {}
    public function generateSummary(\OpenEMR\Modules\ChartSummary\Models\SummaryGenerationRequest $request): \OpenEMR\Modules\ChartSummary\Models\SummaryResult {
        if ($request->getProviderSpecialty() === 'failure') {
            return \OpenEMR\Modules\ChartSummary\Models\SummaryResult::failure('Generation failed');
        }
        return \OpenEMR\Modules\ChartSummary\Models\SummaryResult::success(
            $request->getPatientId() . '|' . $request->getProviderSpecialty() . '|' . $request->getTimeframe() . '|' . ($request->shouldForceRefresh() ? 'true' : 'false'),
            null,
            true
        );
    }
}
$_REQUEST = json_decode($argv[2], true);
(new \OpenEMR\Modules\ChartSummary\Controllers\SummaryActionController(new ActionTestSummaryService()))->generateSummary();
PHP;
        $requests = [
            [['pid' => 123, 'csrf_token_form' => 'invalid'], ['success' => false, 'message' => 'Invalid CSRF token']],
            [['pid' => 0, 'csrf_token_form' => 'valid_token'], ['success' => false, 'message' => 'Invalid patient ID']],
            [['pid' => 123, 'csrf_token_form' => 'valid_token'], [
                'success' => false,
                'message' => 'A timeframe is required. Select a timeframe (3 months, 6 months, 1 year, 2 years, 5 years, all) and try again.'
            ]],
            [['pid' => 123, 'csrf_token_form' => 'valid_token', 'timeframe' => 'forever'], [
                'success' => false,
                'message' => 'The timeframe is not supported. Select one of: 3 months, 6 months, 1 year, 2 years, 5 years, all.'
            ]],
            [[
                'pid' => 123,
                'csrf_token_form' => 'valid_token',
                'specialty' => 'Cardiology',
                'timeframe' => ' 2 YEARS ',
                'force_refresh' => '1'
            ], [
                'success' => true,
                'summary' => '123|Cardiology|2 years|true',
                'timestamp' => 'generated',
                'cached' => true,
                'summary_html' => "<p>123|Cardiology|2 years|true</p>\n"
            ]],
            [[
                'pid' => 123,
                'csrf_token_form' => 'valid_token',
                'specialty' => 'failure',
                'timeframe' => '1 year'
            ], [
                'success' => false,
                'message' => 'Generation failed'
            ]]
        ];

        foreach ($requests as [$request, $expected]) {
            // Act
            $process = proc_open(
                [PHP_BINARY, '-r', $script, __DIR__ . '/bootstrap.php', json_encode($request)],
                [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
                $pipes
            );
            $this->assertIsResource($process);
            fclose($pipes[0]);
            $output = stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            $errors = stream_get_contents($pipes[2]);
            fclose($pipes[2]);
            $exitCode = proc_close($process);

            // Assert
            $this->assertSame(0, $exitCode, $errors);
            $result = json_decode($output, true);
            $this->assertIsArray($result, $output);
            if (($expected['timestamp'] ?? null) === 'generated') {
                $this->assertArrayHasKey('timestamp', $result);
                $this->assertMatchesRegularExpression(
                    '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',
                    $result['timestamp']
                );
                $expected['timestamp'] = $result['timestamp'];
            }
            $this->assertSame($expected, $result);
        }
    }

    private function createSummaryService(
        SummaryProviderInterface $provider,
        PatientDataService $patientDataService
    ): SummaryService {
        $configService = $this->createMock(ConfigService::class);
        $configService->method('getConfigValue')->willReturn(3600);

        return new SummaryService($configService, $provider, $patientDataService);
    }

    private function generateRequestWithoutLogOutput(SummaryService $summaryService, array $requestValues): SummaryResult
    {
        return $this->withoutLogOutput(function () use ($summaryService, $requestValues) {
            return $summaryService->generateSummary(SummaryGenerationRequest::fromRequestValues($requestValues));
        });
    }

    private function withoutLogOutput(callable $action)
    {
        $originalErrorLog = ini_set('error_log', '/dev/null');

        try {
            return $action();
        } finally {
            ini_set('error_log', $originalErrorLog);
        }
    }
}
