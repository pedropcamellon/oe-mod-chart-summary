<?php

namespace OpenEMR\Modules\ChartSummary;

use OpenEMR\Common\Kernel\Kernel;
use OpenEMR\Common\Logging\SystemLogger;
use OpenEMR\Modules\ChartSummary\Controllers\TemplateController;
use OpenEMR\Modules\ChartSummary\Services\ConfigService;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Mock Bootstrap class for testing
 */
class Bootstrap
{
    public const MODULE_NAME = 'oe-module-chart-summary';

    private $eventDispatcher;
    private $logger;
    private $templateController;
    private $configService;

    /**
     * Bootstrap constructor
     *
     * @param EventDispatcherInterface $eventDispatcher Optional event dispatcher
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
        $this->templateController = new TemplateController();
    }

    /**
     * Module bootstrap - called when the module is loaded
     */
    public function moduleBootstrap(): void
    {
        // Register the patient summary widget
        $this->registerPatientSummaryWidget();
    }

    /**
     * Register the patient summary widget
     */
    public function registerPatientSummaryWidget()
    {
        // This is a mock implementation that does nothing
        // The test will verify that this method is called
    }

    /**
     * Register all hooks and event listeners for the module
     */
    public function registerHooks(): void
    {
        // Mock implementation
    }

    /**
     * Add patient summary widget to the patient demographics page
     */
    public function addPatientSummaryWidget($event): void
    {
        // Mock implementation
    }

    /**
     * Add patient summary assets to the patient demographics page
     */
    public function addPatientSummaryAssets($event): void
    {
        // Mock implementation
    }

    /**
     * Add configuration menu item
     */
    public function addConfigurationMenuItem($event): void
    {
        // Mock implementation
    }

    /**
     * Subscribe to events
     */
    public function subscribeToEvents(): void
    {
        // Mock implementation
    }
}
