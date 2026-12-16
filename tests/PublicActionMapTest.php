<?php

namespace OpenEMR\Modules\ChartSummary\Tests;

use OpenEMR\Modules\ChartSummary\Controllers\ConfigController;
use OpenEMR\Modules\ChartSummary\Controllers\ConfigurationActionController;
use OpenEMR\Modules\ChartSummary\Controllers\FormsActionController;
use OpenEMR\Modules\ChartSummary\Controllers\PublicActionMap;
use OpenEMR\Modules\ChartSummary\Controllers\PublicPageActionController;
use OpenEMR\Modules\ChartSummary\Controllers\SummaryActionController;
use OpenEMR\Modules\ChartSummary\Services\ConfigService;
use OpenEMR\Modules\ChartSummary\Services\PatientDataService;
use OpenEMR\Modules\ChartSummary\Services\SummaryService;
use PHPUnit\Framework\TestCase;

class PublicActionMapTest extends TestCase
{
    private $originalGet;
    private $originalPost;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalGet = $_GET;
        $this->originalPost = $_POST;
    }

    protected function tearDown(): void
    {
        $_GET = $this->originalGet;
        $_POST = $this->originalPost;
        parent::tearDown();
    }

    public function testActionMapKeepsAllPublicActionsCallable(): void
    {
        // Arrange
        $pages = $this->createMock(PublicPageActionController::class);
        $configuration = $this->createMock(ConfigurationActionController::class);
        $summaries = $this->createMock(SummaryActionController::class);
        $forms = $this->createMock(FormsActionController::class);

        // Act
        $actionMap = PublicActionMap::create($pages, $configuration, $summaries, $forms);

        // Assert
        $this->assertSame([
            'home',
            'config',
            'save-config',
            'test-connection',
            'get-summary',
            'generate-summary',
            'summary',
            'widget',
            'forms-config',
            'get-lbf-forms',
            'get-registered-forms',
            'save-forms-config'
        ], array_keys($actionMap));

        foreach ($actionMap as $handler) {
            $this->assertIsCallable($handler);
        }

        $this->assertSame([$pages, 'home'], $actionMap['home']);
        $this->assertSame([$configuration, 'saveConfig'], $actionMap['save-config']);
        $this->assertSame([$summaries, 'generateSummary'], $actionMap['generate-summary']);
        $this->assertSame([$forms, 'saveConfig'], $actionMap['save-forms-config']);
    }

    public function testConfigurationActionRejectsMissingCsrfBeforeCallingController(): void
    {
        // Arrange
        $_POST = [];
        $configController = $this->createMock(ConfigController::class);
        $configController->expects($this->never())->method('saveConfig');

        $actionController = new ConfigurationActionController($configController);

        // Assert
        $this->expectOutputString(
            '{"success":false,"message":"CSRF token verification failed. Please refresh the page and try again."}'
        );

        // Act
        $actionController->saveConfig();
    }

    public function testConfigurationActionReturnsJsonAfterValidCsrf(): void
    {
        // Arrange
        $_POST = ['csrf_token' => 'valid_token'];
        $configController = $this->createMock(ConfigController::class);
        $configController->expects($this->once())
            ->method('saveConfig')
            ->willReturn(['success' => true]);

        $actionController = new ConfigurationActionController($configController);

        // Assert
        $this->expectOutputString('{"success":true}');

        // Act
        $actionController->saveConfig();
    }

    public function testSummaryPageRejectsInvalidPatientId(): void
    {
        // Arrange
        $_GET = ['pid' => '0'];
        $pages = new PublicPageActionController(
            $this->createMock(\OpenEMR\Modules\ChartSummary\Controllers\HomeController::class),
            $this->createMock(\OpenEMR\Modules\ChartSummary\Controllers\ConfigController::class),
            $this->createMock(ConfigService::class),
            $this->createMock(PatientDataService::class),
            $this->createMock(SummaryService::class),
            $this->createMock(\OpenEMR\Modules\ChartSummary\Controllers\TemplateController::class)
        );

        // Assert
        $this->expectOutputString('Error: Invalid patient ID');

        // Act
        $pages->summary();
    }
}
