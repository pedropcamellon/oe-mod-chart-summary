<?php

/**
 * OpenEMR Patient Chart Summary - Public Entry Point
 *
 * @package   OpenEMR
 * @link      http://www.open-emr.org
 * @author    Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

require_once __DIR__ . '/../src/Utilities/EntryPointRoots.php';

$moduleRoot = \OpenEMR\Modules\ChartSummary\Utilities\EntryPointRoots::findModuleRoot(__DIR__);
$openEmrRoot = \OpenEMR\Modules\ChartSummary\Utilities\EntryPointRoots::findOpenEmrRoot($moduleRoot);
require_once $openEmrRoot . '/interface/globals.php';
require_once $moduleRoot . '/vendor/autoload.php';

use OpenEMR\Common\Logging\SystemLogger;
use OpenEMR\Modules\ChartSummary\Controllers\HomeController;
use OpenEMR\Modules\ChartSummary\Controllers\ConfigController;
use OpenEMR\Modules\ChartSummary\Controllers\ConfigurationActionController;
use OpenEMR\Modules\ChartSummary\Controllers\FormsActionController;
use OpenEMR\Modules\ChartSummary\Controllers\PublicActionMap;
use OpenEMR\Modules\ChartSummary\Controllers\PublicPageActionController;
use OpenEMR\Modules\ChartSummary\Controllers\SummaryActionController;
use OpenEMR\Modules\ChartSummary\Controllers\TemplateController;
use OpenEMR\Modules\ChartSummary\Controllers\FormsDiscoveryAndSelector;
use OpenEMR\Modules\ChartSummary\Services\ConfigService;
use OpenEMR\Modules\ChartSummary\Services\PatientDataService;
use OpenEMR\Modules\ChartSummary\Services\Providers\ProviderFactory;
use OpenEMR\Modules\ChartSummary\Services\SummaryService;

$logger = new SystemLogger();
$configService = new ConfigService();
$patientDataService = new PatientDataService($configService);
$summaryProvider = ProviderFactory::create($configService);
$summaryService = new SummaryService($configService, $summaryProvider, $patientDataService);

$logger->debug("API Request", [
    'action' => $_GET['action'] ?? 'none',
    'method' => $_SERVER['REQUEST_METHOD'] ?? 'unknown'
]);

$homeController = new HomeController();
$configController = new ConfigController($configService);
$templateController = new TemplateController($configService);
$formsConfigController = new FormsDiscoveryAndSelector();

$pageActions = new PublicPageActionController(
    $homeController,
    $configController,
    $configService,
    $patientDataService,
    $summaryService,
    $templateController
);
$configurationActions = new ConfigurationActionController($configController);
$summaryActions = new SummaryActionController($summaryService);
$formsActions = new FormsActionController($formsConfigController);
$actionMap = PublicActionMap::create(
    $pageActions,
    $configurationActions,
    $summaryActions,
    $formsActions
);

$action = $_GET['action'] ?? 'home';

try {
    if (is_string($action) && isset($actionMap[$action])) {
        call_user_func($actionMap[$action]);
    } else {
        http_response_code(404);
        echo "404 Not Found: The requested action '{$action}' does not exist.";
    }
} catch (\Throwable $e) {
    $logger->error(
        'Error in the Patient Chart Summary module (' . get_class($e) . ')',
        ['action' => is_string($action) ? $action : 'unknown']
    );
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode([
        'success' => false,
        'message' => 'An error occurred. Please try again.'
    ]);
}
