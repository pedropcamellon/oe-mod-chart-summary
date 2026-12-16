<?php

namespace OpenEMR\Modules\ChartSummary\Tests;

use OpenEMR\Modules\ChartSummary\Bootstrap;
use OpenEMR\Modules\ChartSummary\Controllers\ConfigController;
use OpenEMR\Modules\ChartSummary\Controllers\TemplateController;
use OpenEMR\Modules\ChartSummary\Models\SummaryGenerationRequest;
use OpenEMR\Modules\ChartSummary\Services\ConfigService;
use OpenEMR\Modules\ChartSummary\Services\OpenAIService;
use OpenEMR\Modules\ChartSummary\Services\PatientDataService;
use OpenEMR\Modules\ChartSummary\Services\SummaryService;
use PHPUnit\Framework\TestCase;

class IntegrationTest extends TestCase
{
    private $configService;
    private $openAIService;
    private PatientDataService $patientDataService;
    private SummaryService $summaryService;
    private ConfigController $configController;
    private TemplateController $templateController;
    private Bootstrap $bootstrap;

    protected function setUp(): void
    {
        $this->configService = $this->createMock(ConfigService::class);
        $this->openAIService = $this->createMock(OpenAIService::class);
        $this->patientDataService = new PatientDataService($this->configService);
        $this->summaryService = new SummaryService($this->configService, $this->openAIService, $this->patientDataService);

        $this->configController = new ConfigController($this->configService, $this->openAIService);
        $this->templateController = new TemplateController($this->configService, $this->summaryService);
        $this->bootstrap = new Bootstrap();
    }

    public function testCompleteFlow(): void
    {
        // Arrange
        $_POST = [
            'provider' => 'openai',
            'provider_settings' => ['openai' => ['api_key' => 'test_api_key', 'model' => 'test-model']],
            'cache_ttl' => 3600,
            'csrf_token' => 'valid_token'
        ];
        $_GET = ['csrf_token' => 'valid_token'];
        $this->configService->method('saveConfig')->willReturn(true);
        $this->configService->method('validateConfig')->willReturn(true);
        $this->configService->method('isConfigured')->willReturn(true);
        $this->openAIService->method('testConnection')
            ->willReturn(['success' => true, 'message' => 'Connection successful']);

        // Act
        $configResult = $this->configController->saveConfig();

        // Assert
        $this->assertTrue($configResult['success']);

        // Arrange
        $_POST = ['csrf_token' => 'valid_token'];

        // Act
        $connectionResult = $this->configController->testConnection();

        // Assert
        $this->assertTrue($connectionResult['success']);

        // Arrange
        $_POST = ['csrf_token' => 'valid_token'];

        // Act
        $summaryResult = $this->summaryService->generateSummary(SummaryGenerationRequest::fromRequestValues([
            'pid' => 123,
            'timeframe' => '6 months'
        ]));

        // Assert
        $this->assertTrue($summaryResult->isSuccessful());
        $this->assertNotNull($summaryResult->getSummary());

        // Act
        $widget = $this->templateController->renderSummaryWidget(123);

        // Assert
        $this->assertStringContainsString('chart-summary-widget', $widget);

        // Act
        $this->bootstrap->moduleBootstrap();

        // Assert
        $this->assertTrue(true);
    }

    public function testCsrfProtection(): void
    {
        // Arrange
        $_POST = [
            'provider' => 'openai',
            'provider_settings' => ['openai' => ['api_key' => 'test_api_key', 'model' => 'test-model']],
            'csrf_token' => 'invalid_token'
        ];
        $_GET = ['csrf_token' => 'invalid_token'];

        // Act
        $configResult = $this->configController->saveConfig();

        // Assert
        $this->assertFalse($configResult['success']);

        // Act
        $connectionResult = $this->configController->testConnection();

        // Assert
        $this->assertFalse($connectionResult['success']);

    }
}
