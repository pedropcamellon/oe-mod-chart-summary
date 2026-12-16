<?php

/**
 * Test page for PatientDataService
 *
 * This file tests the PatientDataService implementation through the normal OpenEMR interface.
 * Access it via: http://your-openemr-url/interface/modules/custom_modules/oe-module-chart-summary/public/test-patient-data.php
 */

require_once "../../../globals.php";
require_once $GLOBALS['srcdir'] . '/options.inc.php';

use OpenEMR\Common\Twig\TwigContainer;
use OpenEMR\Core\Kernel;
use OpenEMR\Modules\ChartSummary\Services\PatientDataService;

if (!acl_check('patients', 'demo')) {
    echo "Not authorized";
    exit;
}

$pid = $_GET['pid'] ?? null;
$timeframe = $_GET['timeframe'] ?? null;
$patientData = null;
$executionTime = null;
$errorMessage = null;
$errorTrace = null;

if ($pid) {
    try {
        $patientDataService = new PatientDataService();
        $start = microtime(true);
        $patientData = $patientDataService->getPatientData($pid, $timeframe, true)->toArray();
        $executionTime = microtime(true) - $start;
    } catch (Exception $e) {
        $errorMessage = $e->getMessage();
        $errorTrace = $e->getTraceAsString();
    }
}

$twigContainer = new TwigContainer(dirname(__DIR__) . '/templates', $GLOBALS['kernel'] ?? new Kernel());
echo $twigContainer->getTwig()->render('test-patient-data.html.twig', [
    'pid' => $pid,
    'timeframe' => $timeframe,
    'patientData' => $patientData,
    'executionTime' => $executionTime,
    'errorMessage' => $errorMessage,
    'errorTrace' => $errorTrace,
    'demoFields' => [
        'ethnicity' => 'Ethnicity',
        'race' => 'Race',
        'language' => 'Language',
        'marital_status' => 'Marital Status',
    ],
]);
