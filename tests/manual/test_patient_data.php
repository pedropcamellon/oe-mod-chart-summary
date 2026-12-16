<?php

/**
 * Manual test script for PatientDataService
 */

// Ensure we're running from OpenEMR
$ignoreAuth = true; // This allows running without login for testing
require_once dirname(__FILE__, 6) . "/interface/globals.php";

use OpenEMR\Modules\ChartSummary\Services\PatientDataService;

// Set error reporting for testing
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Function to print data in readable format
function printData($data, $level = 0)
{
    $indent = str_repeat("  ", $level);

    if (is_array($data)) {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                echo $indent . $key . ":" . PHP_EOL;
                printData($value, $level + 1);
            } else {
                echo $indent . $key . ": " . $value . PHP_EOL;
            }
        }
    } else {
        echo $indent . $data . PHP_EOL;
    }
}

// Test with a specific patient ID
// Get from URL param or default to 1
$pid = $_GET['pid'] ?? 1;
echo "Testing with Patient ID: $pid" . PHP_EOL;

// Create service instance
$patientDataService = new PatientDataService();

// Get full patient data
try {
    echo "Fetching patient data..." . PHP_EOL;
    $patientData = $patientDataService->getPatientData($pid, '6 months', true)->toArray();

    // Check if encounters data exists
    if (isset($patientData['encounters']) && count($patientData['encounters']) > 0) {
        echo "Found " . count($patientData['encounters']) . " form entries" . PHP_EOL;

        // Display form data
        echo "Form Data Summary:" . PHP_EOL;
        foreach ($patientData['encounters'] as $index => $form) {
            echo "-------------------------------------" . PHP_EOL;
            echo "Form #" . ($index + 1) . PHP_EOL;
            echo "Form Name: " . ($form['form_name'] ?? 'Unknown') . PHP_EOL;
            echo "Form Type: " . ($form['form_dir'] ?? 'Unknown') . PHP_EOL;
            echo "Date: " . ($form['date'] ?? 'Unknown') . PHP_EOL;

            if (isset($form['content']) && !empty($form['content'])) {
                echo "Content Type: " . ($form['content']['type'] ?? 'Unknown') . PHP_EOL;
                if (isset($form['content']['data']) && !empty($form['content']['data'])) {
                    echo "Data Fields: " . count($form['content']['data']) . PHP_EOL;
                    // Show first 3 fields as sample
                    $i = 0;
                    foreach ($form['content']['data'] as $field => $value) {
                        if ($i < 3) {
                            echo "  - " . $field . ": " . (strlen($value) > 50 ? substr($value, 0, 50) . "..." : $value) . PHP_EOL;
                        }
                        $i++;
                    }
                    if ($i > 3) {
                        echo "  (and " . ($i - 3) . " more fields)" . PHP_EOL;
                    }
                } else {
                    echo "No data fields present" . PHP_EOL;
                }
            } else {
                echo "No content available" . PHP_EOL;
            }
        }
    } else {
        echo "No encounters found for this patient." . PHP_EOL;
    }

    // Check other data sections briefly
    foreach (['allergies', 'medications', 'problems', 'immunizations', 'labs', 'vitals', 'social_history'] as $section) {
        if (isset($patientData[$section])) {
            echo "-------------------------------------" . PHP_EOL;
            echo ucfirst($section) . ": " . count($patientData[$section]) . " entries" . PHP_EOL;
        }
    }

} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . PHP_EOL;
    echo "Trace: " . $e->getTraceAsString() . PHP_EOL;
}
