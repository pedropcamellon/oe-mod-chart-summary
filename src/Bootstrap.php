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

namespace OpenEMR\Modules\ChartSummary;

use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Common\Logging\SystemLogger;
use OpenEMR\Events\Globals\GlobalsInitializedEvent;
use OpenEMR\Events\PatientDemographics\RenderEvent as PatientDemographicsRenderEvent;
use OpenEMR\Events\PatientDemographics\ViewEvent as PatientDemographicsViewEvent;
use OpenEMR\Menu\MenuEvent;
use OpenEMR\Services\Globals\GlobalSetting;
use OpenEMR\Core\Kernel;
use OpenEMR\Events\PatientDemographics\RenderEvent;
use OpenEMR\Events\PatientDemographics\ViewEvent;
use OpenEMR\Modules\ChartSummary\Controllers\TemplateController;
use OpenEMR\Modules\ChartSummary\Services\ConfigService;
use OpenEMR\Services\PatientService;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

class Bootstrap
{
    public const MODULE_NAME = 'oe-module-chart-summary';

    private EventDispatcherInterface $eventDispatcher;
    private SystemLogger $logger;
    private TemplateController $templateController;
    private ConfigService $configService;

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

    public function subscribeToEvents(): void
    {
        // Use either event listeners or hooks, not both
        // We'll use hooks for backward compatibility
        /*
        $this->eventDispatcher->addListener(
            PatientDemographicsRenderEvent::EVENT_SECTION_LIST_RENDER_AFTER,
            [$this, 'addPatientSummaryWidget']
        );
        */

        // Commented out for now - can be enabled later for a different purpose

        $this->eventDispatcher->addListener(
            MenuEvent::MENU_UPDATE,
            [$this, 'addConfigurationMenuItem']
        );


        // Register hooks for backward compatibility
        $this->registerHooks();
    }

    /**
     * Bootstrap constructor
     *
     * @param EventDispatcherInterface|null $eventDispatcher Optional event dispatcher
     * @throws \Exception
     */
    public function __construct(?EventDispatcherInterface $eventDispatcher = null)
    {
        if ($eventDispatcher) {
            $this->eventDispatcher = $eventDispatcher;
        } else {
            // Get the event dispatcher from the OpenEMR kernel if not provided
            $kernel = new Kernel();
            $this->eventDispatcher = $kernel->getEventDispatcher();
        }

        $this->logger = new SystemLogger();
        $this->configService = new ConfigService();
        $this->templateController = new TemplateController($this->configService);
    }

    /**
     * Module bootstrap - called when the module is loaded
     */
    public function moduleBootstrap(): void
    {
        try {
            $this->registerHooks();
            error_log("Patient Chart Summary module bootstrapped successfully");
        } catch (\Throwable $e) {
            $this->logger->error(
                'Error bootstrapping Patient Chart Summary module (' . get_class($e) . ')'
            );
        }
    }

    /**
     * Register all hooks and event listeners for the module
     */
    public function registerHooks(): void
    {
        // Add a patient summary widget to the patient dashboard
        $this->eventDispatcher->addListener(
            PatientDemographicsRenderEvent::EVENT_SECTION_LIST_RENDER_AFTER,
            [$this, 'addPatientSummaryWidget']
        );

        // Add necessary JavaScript and CSS to patient dashboard
        $this->eventDispatcher->addListener(
            PatientDemographicsRenderEvent::EVENT_RENDER_POST_PAGELOAD,
            [$this, 'addPatientSummaryAssets']
        );
    }

    /**
     * Add the patient summary widget to the patient dashboard
     *
     * @param PatientDemographicsRenderEvent $event
     * @return PatientDemographicsRenderEvent
     */
    public function addPatientSummaryWidget(PatientDemographicsRenderEvent $event): PatientDemographicsRenderEvent
    {
        error_log("[Bootstrap] addPatientSummaryWidget() called");

        // Extract only scalar values from event - NEVER pass the Event object itself
        $pid = null;
        try {
            error_log("[Bootstrap] Extracting PID from event");
            $pid = $event->getPid();
            $pid = intval($pid); // Ensure it's an integer
        } catch (\Throwable $e) {
            error_log("[Bootstrap] Error extracting PID: " . $this->safeStr($e));
            return $event;
        }

        if (empty($pid) || $pid <= 0) {
            error_log("[Bootstrap] Invalid or empty PID.");
            return $event;
        }

        try {
            error_log("[Bootstrap] TemplateController instance: " . get_class($this->templateController));
            // Use the TemplateController to render the widget
            // Pass ONLY the integer PID, never any Event objects
            $widgetHtml = $this->templateController->renderSummaryWidget($pid);
            error_log("[Bootstrap] Widget HTML returned, length: " . strlen($widgetHtml));

            // Output the widget HTML
            error_log("[Bootstrap] Echoing widget HTML");
            echo $widgetHtml;
            error_log("[Bootstrap] Widget HTML echoed successfully");
        } catch (\Throwable $e) {
            // Use safeStr() to prevent Event object from leaking into error messages
            $errorMsg = $this->safeStr($e);
            error_log("[Bootstrap] EXCEPTION in addPatientSummaryWidget: " . $errorMsg);
            // Add a minimal error placeholder
            echo "<div class='alert alert-warning mt-2'>
                <strong>" . xlt("Patient Chart Summary") . "</strong><br>
                <small>" . xlt("Widget temporarily unavailable. Please check module configuration.") . "</small>
            </div>";
        }

        return $event;
    }

    /**
     * Add necessary JavaScript and CSS assets to the patient dashboard
     *
     * @param PatientDemographicsRenderEvent $event
     * @return PatientDemographicsRenderEvent
     */
    public function addPatientSummaryAssets(PatientDemographicsRenderEvent $event): PatientDemographicsRenderEvent
    {
        try {
            // Use Routes class to get asset URLs
            $cssUrl = Routes::getAssetUrl('css/chart-summary.css');
            $requestJsUrl = Routes::getAssetUrl('js/chart-summary-request.js');
            $jsUrl = Routes::getAssetUrl('js/summary-widget.js');

            // Add CSS by directly outputting the link tag
            echo "<link rel='stylesheet' href='" . $cssUrl . "' />\n";

            // Add JavaScript with CSRF token and module URLs
            $jsCode = $this->generateJavaScriptConfig();
            echo $jsCode . "\n";

            // Add JavaScript file
            echo "<script src='" . $requestJsUrl . "'></script>\n";
            echo "<script src='" . $jsUrl . "'></script>\n";
        } catch (\Exception $e) {
            $this->logger->error("Error adding patient summary assets: " . $this->safeStr($e));
        }

        return $event;
    }

    /**
     * Generate JavaScript configuration with CSRF token and module URLs
     *
     * @return string JavaScript code with configuration
     */
    private function generateJavaScriptConfig(): string
    {
        // Get CSRF token using CsrfUtils
        $csrfToken = CsrfUtils::collectCsrfToken();

        // Create a configuration object with URLs and CSRF token
        $config = [
            'csrfToken' => $csrfToken,
            'getSummaryUrl' => Routes::getActionUrl('get-summary'),
            'generateSummaryUrl' => Routes::getActionUrl('generate-summary'),
            'widgetUrl' => Routes::getActionUrl('widget'),
            'moduleBaseUrl' => Routes::getBaseUrl(),
            'apiBaseUrl' => Routes::getBaseUrl()
        ];

        // Convert to JavaScript
        $jsConfig = json_encode($config);

        return "<script>
            /* Patient Chart Summary Configuration */
            window.chartSummaryConfig = {$jsConfig};
        </script>";
    }

    /**
     * Add a menu item for the Patient Chart Summary configuration
     *
     * @param MenuEvent $event The menu event
     * @return MenuEvent The modified menu event
     */
    public function addConfigurationMenuItem(MenuEvent $event): MenuEvent
    {
        $menu = $event->getMenu();

        $menuItem = new \stdClass();
        $menuItem->requirement = 0;
        $menuItem->target = 'ais';
        $menuItem->menu_id = 'ais0';
        $menuItem->label = xlt("Data Forms Selector");
        $menuItem->url = Routes::getFormsConfigUrl();
        $menuItem->children = [];
        $menuItem->acl_req = ["admin", "super"];
        $menuItem->global_req = [];

        foreach ($menu as $item) {
            if ($item->menu_id == 'modimg') {
                $item->children[] = $menuItem;
                break;
            }
        }

        $event->setMenu($menu);

        return $event;
    }
}
