<?php

namespace OpenEMR\Modules\ChartSummary\Tests;

use OpenEMR\Modules\ChartSummary\Controllers\TemplateController;
use OpenEMR\Modules\ChartSummary\Services\ConfigService;
use OpenEMR\Modules\ChartSummary\Services\SummaryService;
use PHPUnit\Framework\TestCase;

class TemplateControllerTest extends TestCase
{
    private TemplateController $templateController;

    protected function setUp(): void
    {
        $configService = new ConfigService();
        $summaryService = new SummaryService();
        $this->templateController = new TemplateController($configService, $summaryService);
    }

    public function testRenderSummaryWidget(): void
    {
        // Arrange
        $pid = 123;

        // Act
        $html = $this->templateController->renderSummaryWidget($pid);

        // Assert
        $this->assertIsString($html);
        $this->assertNotEmpty($html);

        $this->assertStringContainsString('chart-summary-widget', $html);
        $this->assertStringContainsString('Refresh Summary', $html);
        $this->assertStringContainsString('Mock summary for testing', $html);
        $this->assertStringNotContainsString('View Full Summary', $html);
        $controlsPosition = strpos($html, 'class="summary-controls');
        $metadataPosition = strpos($html, 'class="summary-metadata');
        $summaryPosition = strpos($html, 'class="summary-content text-left w-100"');

        $this->assertNotFalse($controlsPosition);
        $this->assertNotFalse($metadataPosition);
        $this->assertNotFalse($summaryPosition);
        $this->assertLessThan($metadataPosition, $controlsPosition);
        $this->assertLessThan($summaryPosition, $metadataPosition);
        $this->assertStringContainsString('summary-generated-at', $html);
        $this->assertStringContainsString('summary-provider', $html);
    }

    public function testRenderSummaryWidgetDoesNotExposeHistoryActions(): void
    {
        // Arrange
        $pid = 123;

        // Act
        $html = $this->templateController->renderSummaryWidget($pid);

        // Assert
        $this->assertStringContainsString('button-group', $html);
        $this->assertStringNotContainsString('View Summary History', $html);
        $this->assertStringNotContainsString('get-history-list', $html);
    }

    public function testRenderTemplateWithVariables(): void
    {
        // Arrange
        $variables = [
            'testVar' => 'testValue'
        ];

        // Act
        try {
            $html = $this->templateController->render('summary-widget.html.twig', $variables);

            // Assert
            $this->assertIsString($html);
        } catch (\Exception $e) {
            $this->fail("Template rendering failed: " . $e->getMessage());
        }
    }
}
