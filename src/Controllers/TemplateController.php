<?php

/**
 * OpenEMR Patient Chart Summary dashboard
 *
 * @package   OpenEMR
 * @link      http://www.open-emr.org
 * @author    Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary\Controllers;

use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Common\Logging\SystemLogger;
use OpenEMR\Common\Twig\TwigContainer;
use OpenEMR\Core\Kernel;
use OpenEMR\Modules\ChartSummary\Helpers\MarkdownHelper;
use OpenEMR\Modules\ChartSummary\Routes;
use OpenEMR\Modules\ChartSummary\Services\ConfigService;
use OpenEMR\Modules\ChartSummary\Services\SummaryService;
use OpenEMR\Modules\ChartSummary\Services\Providers\ProviderRegistry;

class TemplateController
{
    private SystemLogger $logger;
    private ?object $twig;
    private ConfigService $configService;
    private ?SummaryService $summaryService;

    /**
     * Safely convert any value to a string for logging
     *
     * @param mixed $value Value to convert
     * @return string Safe string representation
     */
    private function safeStr($value): string
    {
        try {
            if ($value instanceof \Throwable) {
                return get_class($value);
            }
            if (is_scalar($value) || $value === null) {
                return (string) $value;
            }
            if (is_object($value)) {
                return '[' . get_class($value) . ']';
            }
            return '[unknown]';
        } catch (\Throwable $t) {
            return '[unprintable]';
        }
    }

    /**
     * TemplateController constructor
     *
     * @param ConfigService $configService Optional config service
     * @param SummaryService $summaryService Optional summary service
     */
    public function __construct(?ConfigService $configService = null, ?SummaryService $summaryService = null)
    {
        $this->logger = new SystemLogger();
        $this->configService = $configService ?? new ConfigService();
        $this->summaryService = $summaryService;
        $this->twig = null; // Initialize lazily only when needed
    }

    /**
     * Get or initialize the Twig environment (lazy loading)
     * This is only used for full page renders, not widget rendering
     *
     * @return object|null Twig environment or null if initialization fails
     */
    private function getTwigEnvironment(): ?object
    {
        if ($this->twig === null) {
            try {
                $templatePath = dirname(__DIR__, 2) . '/templates';
                // Use $GLOBALS['kernel'] if available, otherwise create new instance
                $kernel = $GLOBALS['kernel'] ?? new Kernel();
                $twigContainer = new TwigContainer($templatePath, $kernel);
                $this->twig = $twigContainer->getTwig();
            } catch (\Exception $e) {
                $this->logger->error('Failed to initialize Twig: ' . $this->safeStr($e));
                return null;
            }
        }
        return $this->twig;
    }

    /**
     * Render the summary widget template
     * Renders using PHP directly to avoid Twig initialization issues in Bootstrap context
     *
     * @param int $pid Patient ID
     * @return string Rendered HTML
     */
    public function renderSummaryWidget(int $pid): string
    {
        try {
            // Get module configuration
            error_log("[TemplateController] Attempting to get config");
            $config = $this->configService->getConfig();
            $isConfigured = $this->configService->isConfigured($config);
            $providerLabel = $this->getProviderLabel($config);
            error_log("[TemplateController] isConfigured: " . ($isConfigured ? 'true' : 'false'));

            // Check if patient has any summaries
            // NOTE: Do not instantiate SummaryService here. It may pull in Symfony cache
            // which is not available in this context. Only use injected service if present.
            error_log("[TemplateController] Checking for patient summaries");
            $summaryHtml = '';
            $summaryTimestamp = '';
            if ($this->summaryService) {
                error_log("[TemplateController] Using provided summary service");
                $storedSummary = $this->summaryService->getPatientSummary($pid);
                if ($storedSummary->isSuccessful() && $storedSummary->getSummary() !== null) {
                    $summaryHtml = MarkdownHelper::toHtml($storedSummary->getSummary());
                    $summaryRecord = sqlQuery(
                        "SELECT generated_date
                        FROM module_chart_summary_summaries
                        WHERE pid = ? AND expires_date > NOW()
                        ORDER BY generated_date DESC
                        LIMIT 1",
                        [$pid]
                    );
                    $summaryTimestamp = $this->formatSummaryTimestamp($summaryRecord['generated_date'] ?? null);
                }
            } else {
                try {
                    $summaryRecord = sqlQuery(
                        "SELECT summary_text, generated_date
                        FROM module_chart_summary_summaries
                        WHERE pid = ? AND expires_date > NOW()
                        ORDER BY generated_date DESC
                        LIMIT 1",
                        [$pid]
                    );
                    if ($summaryRecord && !empty($summaryRecord['summary_text'])) {
                        $summaryHtml = MarkdownHelper::toHtml($summaryRecord['summary_text']);
                        $summaryTimestamp = $this->formatSummaryTimestamp($summaryRecord['generated_date'] ?? null);
                    }
                } catch (\Throwable $summaryLookupException) {
                    error_log(
                        'Patient Chart Summary: Stored summary lookup failed ('
                        . get_class($summaryLookupException) . ')'
                    );
                }
            }
            // Generate CSRF token
            error_log("[TemplateController] Collecting CSRF token");
            $csrfToken = CsrfUtils::collectCsrfToken();
            error_log("[TemplateController] CSRF token collected");

            // Build URLs
            error_log("[TemplateController] Building URLs");
            $generateSummaryUrl = Routes::getActionUrl('generate-summary');
            // Render widget HTML directly in PHP to avoid Twig bootstrap issues
            error_log("[TemplateController] Rendering widget HTML");
            $html = $this->renderWidgetHtml(
                $pid,
                $isConfigured,
                $csrfToken,
                $generateSummaryUrl,
                $summaryHtml,
                $summaryTimestamp,
                $providerLabel
            );
            error_log("[TemplateController] Widget HTML rendered successfully, length: " . strlen($html));

            return $html;
        } catch (\Throwable $e) {
            $errorMsg = $this->safeStr($e);
            error_log("[TemplateController] EXCEPTION in renderSummaryWidget: " . $errorMsg);
            $this->logger->error("Error rendering summary widget template: " . $errorMsg);
            return "<div class='alert alert-danger'>An error occurred. Please try again.</div>";
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    private function getProviderLabel(array $config): string
    {
        $providerId = (string) ($config['provider'] ?? '');
        $providerDefinition = ProviderRegistry::defaults()->definitions()[$providerId] ?? null;

        return $providerDefinition ? $providerDefinition->getDisplayLabel() : $providerId;
    }

    /**
     * @param mixed $generatedDate
     */
    private function formatSummaryTimestamp($generatedDate): string
    {
        if (!is_string($generatedDate) || $generatedDate === '') {
            return '';
        }

        $generatedTimestamp = strtotime($generatedDate);
        return $generatedTimestamp === false ? '' : date('M d, Y H:i', $generatedTimestamp);
    }

    /**
     * Render widget HTML using PHP directly
     * This avoids Twig initialization which can fail when called from Bootstrap hooks
     *
     * @param int $pid Patient ID
     * @param bool $isConfigured Whether module is configured
     * @param string $csrfToken CSRF token
     * @param string $generateSummaryUrl Generate URL
     * @param string $summaryHtml Safely rendered stored summary
     * @param string $summaryTimestamp Formatted summary generation time
     * @param string $providerLabel Configured provider display name
     * @return string Rendered HTML
     */
    private function renderWidgetHtml(
        int $pid,
        bool $isConfigured,
        string $csrfToken,
        string $generateSummaryUrl,
        string $summaryHtml,
        string $summaryTimestamp,
        string $providerLabel
    ): string {
        ob_start();
        ?>
<div class="card mt-2 mb-2 chart-summary-widget" id="chart-summary-summary-widget"
     data-pid="<?php echo intval($pid); ?>"
     data-generate-url="<?php echo htmlspecialchars($generateSummaryUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>"
     data-csrf-token="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>"
     data-provider-label="<?php echo htmlspecialchars($providerLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>"
     data-timeframe-error="<?php echo htmlspecialchars(xlt('Select a timeframe before generating a summary.'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
    <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
        <h5 class="mb-0">
            <?php echo xlt("Patient Chart Summary"); ?>
        </h5>
    </div>

    <div class="card-body d-flex flex-column align-items-stretch text-center">
        <?php if (!$isConfigured): ?>
            <div class="alert alert-warning">
                <?php echo xlt("This module is not configured. Please configure it through the Module Manager to enable patient summaries."); ?>
            </div>
        <?php else: ?>
            <div class="summary-controls d-flex flex-column align-items-stretch text-left mt-3">
            <div class="form-group mb-2">
                <label for="summary-timeframe" class="form-label"><?php echo xlt("Select Timeframe"); ?></label>
                <select class="form-control form-control-sm w-100" id="summary-timeframe" name="timeframe">
                    <option value="" selected><?php echo xlt("Select a timeframe"); ?></option>
                    <option value="3 months"><?php echo xlt("Last 3 Months"); ?></option>
                    <option value="6 months"><?php echo xlt("Last 6 Months"); ?></option>
                    <option value="1 year"><?php echo xlt("Last 1 Year"); ?></option>
                    <option value="2 years"><?php echo xlt("Last 2 Years"); ?></option>
                    <option value="all"><?php echo xlt("All Available Data"); ?></option>
                </select>
                <small class="form-text text-muted"><?php echo xlt("Choose how far back to include patient data in the summary."); ?></small>
            </div>

            <div class="button-group d-flex flex-wrap align-items-center">
                <button type="button" class="btn btn-primary generate-summary-btn" data-pid="<?php echo intval($pid); ?>">
                    <?php echo xlt($summaryHtml !== '' ? "Refresh Summary" : "Generate Summary"); ?>
                </button>
            </div>

            <div class="summary-status mt-3 d-none" role="status" aria-live="polite">
                <div class="spinner-border spinner-border-sm mr-2" role="status">
                    <span class="sr-only"><?php echo xlt("Loading..."); ?></span>
                </div>
                <span class="status-text"><?php echo xlt("Generating summary..."); ?></span>
            </div>

            <div class="summary-error alert alert-danger mt-3 d-none" role="alert"></div>
            </div>

            <?php if ($summaryHtml !== ''): ?>
                <div class="summary-metadata small text-muted mt-2">
                    <?php echo xlt('Generated:'); ?>
                    <span class="summary-generated-at"><?php echo htmlspecialchars($summaryTimestamp ?: 'N/A', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></span>
                    <span class="mx-1">·</span>
                    <?php echo xlt('Provider:'); ?>
                    <span class="summary-provider"><?php echo htmlspecialchars($providerLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></span>
                </div>
                <div class="summary-content text-left w-100"><?php echo $summaryHtml; ?></div>
            <?php else: ?>
                <div class="summary-metadata small text-muted mt-2 d-none">
                    <?php echo xlt('Generated:'); ?>
                    <span class="summary-generated-at"></span>
                    <span class="mx-1">·</span>
                    <?php echo xlt('Provider:'); ?>
                    <span class="summary-provider"><?php echo htmlspecialchars($providerLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></span>
                </div>
                <p class="summary-placeholder mt-3"><?php echo xlt("No summary is available yet. Choose a timeframe to generate one."); ?></p>
                <div class="summary-content text-left d-none w-100"></div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
        <?php
        return ob_get_clean();
    }

    /**
     * Render a template with the given variables
     *
     * @param array<string, mixed> $variables Template variables
     * @return string Rendered HTML
     */
    public function render(string $template, array $variables = []): string
    {
        try {
            // Get Twig environment (lazy load)
            $twig = $this->getTwigEnvironment();
            if ($twig === null) {
                return "<div class='alert alert-warning'>Template engine unavailable. Please check module configuration.</div>";
            }

            // Add CSRF token to all templates
            $variables['csrfToken'] = CsrfUtils::collectCsrfToken();

            // Add common variables
            $variables['assetPath'] = Routes::getAssetUrl();
            $variables['baseUrl'] = Routes::getBaseUrl();
            $variables['webRoot'] = $GLOBALS['webroot'] ?? '';

            // Render the template
            return $twig->render($template, $variables);
        } catch (\Throwable $e) {
            $errorMsg = $this->safeStr($e);
            $this->logger->error("Error rendering template '{$template}': " . $errorMsg);
            return "<div class='alert alert-danger'>An error occurred. Please try again.</div>";
        }
    }

    /**
     * Get the Twig Environment (lazy load)
     *
     * @return object|null Twig environment or null if unavailable
     */
    public function getTwig(): ?object
    {
        return $this->getTwigEnvironment();
    }
}
