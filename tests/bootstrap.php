<?php

/**
 * Test bootstrap file for the OpenEMR Connector module
 * This file sets up the testing environment by defining mock classes for OpenEMR dependencies
 */

// Define OpenEMR constants if not already defined
if (!defined('OPENEMR_BASE_DIR')) {
    define('OPENEMR_BASE_DIR', realpath(dirname(__FILE__, 6)));
}

// Define $GLOBALS array with necessary values
$GLOBALS['OE_SITE_DIR'] = sys_get_temp_dir() . '/openemr_test_site';

// Create temp directory for cache if it doesn't exist
if (!is_dir($GLOBALS['OE_SITE_DIR'] . '/documents/cache')) {
    mkdir($GLOBALS['OE_SITE_DIR'] . '/documents/cache', 0777, true);
}

// Include Composer autoloader
$autoloader = require dirname(__FILE__, 2) . '/vendor/autoload.php';

// Register autoloading for mock classes
spl_autoload_register(function ($class) {
    // Map of classes to mock
    $mockClasses = [
        'OpenEMR\\Core\\SystemLogger' => __DIR__ . '/mocks/SystemLogger.php',
        'OpenEMR\\Core\\Csrf\\CsrfUtils' => __DIR__ . '/mocks/CsrfUtils.php',
        'OpenEMR\\Core\\UuidRegistry' => __DIR__ . '/mocks/UuidRegistry.php',
        'OpenEMR\\Core\\SqlFunctions' => __DIR__ . '/mocks/SqlFunctions.php',
        'OpenEMR\\Core\\TwigContainer' => __DIR__ . '/mocks/TwigContainer.php',
        'OpenEMR\\Common\\Acl\\AclMain' => __DIR__ . '/mocks/AclMain.php',
        'OpenEMR\\Modules\\ChartSummary\\Bootstrap' => __DIR__ . '/mocks/Bootstrap.php',
        'OpenEMR\\Modules\\ChartSummary\\Controllers\\ConfigController' => __DIR__ . '/mocks/ConfigController.php',
        'OpenEMR\\Modules\\ChartSummary\\Controllers\\TemplateController' => __DIR__ . '/mocks/TemplateController.php',
        'OpenEMR\\Modules\\ChartSummary\\Services\\PatientDataService' => __DIR__ . '/mocks/PatientDataService.php',
        'OpenEMR\\Modules\\ChartSummary\\Services\\SummaryService' => __DIR__ . '/mocks/SummaryService.php',
        'OpenEMR\\Common\\Kernel\\Kernel' => __DIR__ . '/mocks/Kernel.php',
    ];

    if (isset($mockClasses[$class])) {
        require_once $mockClasses[$class];
        return true;
    }

    return false;
});

// Include mock classes - order matters for dependencies
require_once __DIR__ . '/mocks/SystemLogger.php';
require_once __DIR__ . '/mocks/CsrfUtils.php';
require_once __DIR__ . '/mocks/UuidRegistry.php';
require_once __DIR__ . '/mocks/SqlFunctions.php';
require_once __DIR__ . '/mocks/TwigContainer.php'; // Load TwigContainer before Kernel
require_once __DIR__ . '/mocks/AclMain.php';
require_once __DIR__ . '/mocks/Kernel.php';
require_once __DIR__ . '/mocks/PatientDataService.php';
if (getenv('CHART_SUMMARY_TEST_REAL_SUMMARY_SERVICE') !== '1') {
    require_once __DIR__ . '/mocks/SummaryService.php';
}
require_once __DIR__ . '/mocks/TemplateController.php';
require_once __DIR__ . '/mocks/Bootstrap.php';
