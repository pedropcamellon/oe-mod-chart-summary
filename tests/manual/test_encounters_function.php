<?php

/**
 * Direct test for the getPatientEncounters method
 */

// Import the PatientDataService class from relative path
require_once dirname(__FILE__, 3) . '/src/Services/PatientDataService.php';

// Set error reporting for testing
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Create a testing subclass to expose the protected method
class TestPatientDataService extends \OpenEMR\Modules\ChartSummary\Services\PatientDataService
{
    // Expose protected methods for testing
    public function testGetPatientEncounters($pid)
    {
        return $this->getPatientEncounters($pid);
    }
}

// Test with a sample patient ID
$pid = 1; // Default test patient ID
echo "Testing getPatientEncounters with Patient ID: $pid\n";

try {
    $service = new TestPatientDataService();
    $result = $service->testGetPatientEncounters($pid);

    if (!empty($result)) {
        echo "Success! Found " . count($result) . " form entries\n";

        // Display some sample data
        echo "\nSample of form entries found:\n";
        $count = min(count($result), 3);
        for ($i = 0; $i < $count; $i++) {
            $form = $result[$i];
            echo "--------------------------------\n";
            echo "Form #" . ($i + 1) . "\n";
            echo "Form Name: " . ($form['form_name'] ?? 'Unknown') . "\n";
            echo "Form Type: " . ($form['form_dir'] ?? 'Unknown') . "\n";
            echo "Has Content: " . (isset($form['content']) && !empty($form['content']) ? 'Yes' : 'No') . "\n";

            if (isset($form['content']) && isset($form['content']['type'])) {
                echo "Content Type: " . $form['content']['type'] . "\n";

                if (isset($form['content']['data'])) {
                    echo "Data Keys: " . implode(", ", array_keys($form['content']['data'])) . "\n";
                }
            }
        }

        echo "\nTest completed successfully!\n";
    } else {
        echo "No forms found for this patient ID. This might be expected if no data exists.\n";
    }
} catch (Exception $e) {
    echo "TEST ERROR: " . $e->getMessage() . "\n";
    echo "Stack Trace:\n" . $e->getTraceAsString() . "\n";
}
