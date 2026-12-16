<?php

namespace OpenEMR\Modules\ChartSummary\Controllers;

use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Common\Kernel\Kernel;
use OpenEMR\Core\TwigContainer;
use OpenEMR\Modules\ChartSummary\Services\ConfigService;
use OpenEMR\Modules\ChartSummary\Services\SummaryService;

/**
 * Mock TemplateController class for testing
 */
class TemplateController
{
    private $configService;
    private $summaryService;
    private $kernel;
    public $twig;

    /**
     * Constructor
     *
     * @param ConfigService $configService Optional config service
     * @param SummaryService $summaryService Optional summary service
     */
    public function __construct(?ConfigService $configService = null, ?SummaryService $summaryService = null)
    {
        $this->configService = $configService ?? new ConfigService();
        $this->summaryService = $summaryService ?? new SummaryService();

        // Create a kernel instance
        $this->kernel = new Kernel();

        // Get Twig environment from kernel
        $this->twig = $this->kernel->getTwigContainer()->getTwig();
    }

    /**
     * Render the summary widget
     * Uses PHP direct rendering to avoid Twig dependencies in tests
     *
     * @param int $pid Patient ID
     * @return string Rendered widget
     */
    public function renderSummaryWidget($pid)
    {
        return '<div class="card mt-2 mb-2 chart-summary-widget" id="chart-summary-summary-widget">'
            . '<div class="card-body d-flex flex-column align-items-stretch">'
            . '<div class="summary-controls d-flex flex-column">'
            . '<div class="button-group"><button class="generate-summary-btn">Refresh Summary</button></div>'
            . '</div><div class="summary-metadata"><span class="summary-generated-at">N/A</span>'
            . '<span class="summary-provider">Mock Provider</span></div>'
            . '<div class="summary-content text-left w-100">Mock summary for testing</div>'
            . '</div></div>';
    }

    /**
     * Render a template
     *
     * @param string $template Template name
     * @param array $variables Template variables
     * @return string Rendered template
     */
    public function render($template, $variables = [])
    {
        // If twig is set, use it to render the template
        if ($this->twig) {
            return $this->twig->render($template, $variables);
        }

        // For tests, return a simple response
        return '<div>Mock Rendered: ' . htmlspecialchars($template) . '</div>';
    }
}
