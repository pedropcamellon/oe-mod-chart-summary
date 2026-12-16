<?php

/**
 * Unit tests for PatientDataDeidentifier
 *
 * @package   OpenEMR
 * @link      http://www.open-emr.org
 */

namespace OpenEMR\Modules\ChartSummary\Tests;

use OpenEMR\Modules\ChartSummary\Utilities\PatientDataDeidentifier;
use OpenEMR\Modules\ChartSummary\Models\PatientChartData;
use PHPUnit\Framework\TestCase;

class DeidentifierTest extends TestCase
{
    /**
     * Test that PII fields are removed
     */
    public function testRemovesPIIbutKeepsAgeAndSex()
    {
        // Arrange
        $data = [
            'demographics' => [
                'pid' => 123,
                'fname' => 'John',
                'lname' => 'Doe',
                'DOB' => '1980-01-15',
                'sex' => 'M',
                'age' => 45,
                'ssn' => '123-45-6789',
                'address' => '123 Main St',
                'phone' => '555-1234'
            ],
            'problems' => [],
            'medications' => [],
            'allergies' => [],
            'vitals' => [],
            'encounters' => [],
            'labs' => [],
            'immunizations' => [],
            'procedures' => [],
            'social_history' => []
        ];

        // Act
        $deidentified = PatientDataDeidentifier::deidentify(PatientChartData::fromArray($data))->toArray();

        // Assert
        // Verify PII is removed
        $this->assertArrayHasKey('demographics', $deidentified);
        $this->assertArrayNotHasKey('pid', $deidentified['demographics']);
        $this->assertArrayNotHasKey('fname', $deidentified['demographics']);
        $this->assertArrayNotHasKey('lname', $deidentified['demographics']);
        $this->assertArrayNotHasKey('DOB', $deidentified['demographics']);
        $this->assertArrayNotHasKey('ssn', $deidentified['demographics']);
        $this->assertArrayNotHasKey('address', $deidentified['demographics']);
        $this->assertArrayNotHasKey('phone', $deidentified['demographics']);

        // Verify age and gender are preserved
        $this->assertArrayHasKey('age', $deidentified['demographics']);
        $this->assertEquals(45, $deidentified['demographics']['age']);
        $this->assertArrayHasKey('sex', $deidentified['demographics']);
        $this->assertEquals('M', $deidentified['demographics']['sex']);
    }

    /**
     * Test that clinical data is preserved
     */
    public function testPreservesClinicaData()
    {
        // Arrange
        $data = [
            'demographics' => [
                'age' => 45,
                'sex' => 'F'
            ],
            'problems' => [
                ['title' => 'Hypertension', 'diagnosis' => 'I10', 'begdate' => '2020-01-15'],
                ['title' => 'Type 2 Diabetes', 'diagnosis' => 'E11.9', 'begdate' => '2019-05-20']
            ],
            'medications' => [
                ['drug' => 'Lisinopril', 'dosage' => '10mg', 'date_added' => '2020-01-20', 'active' => 1],
                ['drug' => 'Metformin', 'dosage' => '500mg', 'date_added' => '2019-06-01', 'active' => 1]
            ],
            'vitals' => [
                ['bps' => 140, 'bpd' => 90, 'pulse' => 72, 'weight' => 180, 'date' => '2024-01-10'],
                ['bps' => 138, 'bpd' => 88, 'pulse' => 70, 'weight' => 179, 'date' => '2024-01-05']
            ],
            'allergies' => [],
            'encounters' => [],
            'labs' => [],
            'immunizations' => [],
            'procedures' => [],
            'social_history' => []
        ];

        // Act
        $deidentified = PatientDataDeidentifier::deidentify(PatientChartData::fromArray($data))->toArray();

        // Assert
        $this->assertCount(2, $deidentified['problems']);
        $this->assertEquals('Hypertension', $deidentified['problems'][0]['title']);
        $this->assertEquals('I10', $deidentified['problems'][0]['diagnosis']);

        $this->assertCount(2, $deidentified['medications']);
        $this->assertEquals('Lisinopril', $deidentified['medications'][0]['drug']);
        $this->assertEquals('10mg', $deidentified['medications'][0]['dosage']);

        $this->assertCount(2, $deidentified['vitals']);
        $this->assertEquals(140, $deidentified['vitals'][0]['bps']);
        $this->assertEquals(72, $deidentified['vitals'][0]['pulse']);
    }

    /**
     * Test verification detects potential PII
     */
    public function testVerificationDetectsPII()
    {
        // Arrange
        $data = [
            'demographics' => [
                'age' => 45,
                'sex' => 'M'
            ],
            'problems' => [
                ['title' => 'Contact: John Doe at 555-1234', 'diagnosis' => 'I10']
            ]
        ];

        // Act
        $verification = PatientDataDeidentifier::verify(PatientChartData::fromArray($data));

        // Assert
        // Verification should fail because data contains a name and phone number
        $this->assertFalse($verification['safe']);
        $this->assertNotEmpty($verification['issues']);
    }

    /**
     * Test that properly de-identified data passes verification
     */
    public function testVerificationPassesOnCleanData()
    {
        // Arrange
        $data = [
            'demographics' => [
                'age' => 45,
                'sex' => 'M'
            ],
            'problems' => [
                ['title' => 'Hypertension', 'diagnosis' => 'I10'],
                ['title' => 'Type 2 Diabetes', 'diagnosis' => 'E11.9']
            ],
            'medications' => [
                ['drug' => 'Lisinopril', 'dosage' => '10mg', 'active' => 1]
            ]
        ];

        // Act
        $verification = PatientDataDeidentifier::verify(PatientChartData::fromArray($data));

        // Assert
        // Verification should pass because data is properly de-identified
        $this->assertTrue($verification['safe']);
        $this->assertEmpty($verification['issues']);
    }

    /**
     * Test that dates are handled properly
     */
    public function testHandlesDates()
    {
        // Arrange
        $data = [
            'demographics' => [
                'age' => 45,
                'sex' => 'M'
            ],
            'problems' => [
                ['title' => 'Hypertension', 'diagnosis' => 'I10', 'begdate' => '2020-01-15']
            ],
            'vitals' => []
        ];

        // Act
        $deidentified = PatientDataDeidentifier::deidentify(PatientChartData::fromArray($data))->toArray();

        // Assert
        // Date fields should be removed from problems
        $this->assertArrayNotHasKey('begdate', $deidentified['problems'][0]);
        $this->assertArrayHasKey('title', $deidentified['problems'][0]);
        $this->assertArrayHasKey('diagnosis', $deidentified['problems'][0]);
    }

    /**
     * Test that gender normalization works
     */
    public function testNormalizeGender()
    {
        // Arrange
        $testCases = [
            ['input' => 'M', 'expected' => 'M'],
            ['input' => 'F', 'expected' => 'F'],
            ['input' => 'Male', 'expected' => 'M'],
            ['input' => 'Female', 'expected' => 'F'],
            ['input' => 'male', 'expected' => 'M'],
            ['input' => 'female', 'expected' => 'F'],
        ];

        foreach ($testCases as $testCase) {
            $data = [
                'demographics' => [
                    'age' => 45,
                    'sex' => $testCase['input']
                ],
                'problems' => [],
                'medications' => [],
                'allergies' => [],
                'vitals' => [],
                'encounters' => [],
                'labs' => [],
                'immunizations' => [],
                'procedures' => [],
                'social_history' => []
            ];

            // Act
            $deidentified = PatientDataDeidentifier::deidentify(PatientChartData::fromArray($data))->toArray();

            // Assert
            $this->assertEquals(
                $testCase['expected'],
                $deidentified['demographics']['sex'],
                "Failed for input: {$testCase['input']}"
            );
        }
    }

    /**
     * Test metadata is preserved
     */
    public function testMetadataPreserved()
    {
        // Arrange
        $data = [
            'demographics' => ['age' => 45, 'sex' => 'M'],
            'problems' => [],
            'medications' => [],
            'allergies' => [],
            'vitals' => [],
            'encounters' => [],
            'labs' => [],
            'immunizations' => [],
            'procedures' => [],
            'social_history' => [],
            '_metadata' => [
                'selected_forms' => ['soap', 'vitals']
            ]
        ];

        // Act
        $deidentified = PatientDataDeidentifier::deidentify(PatientChartData::fromArray($data))->toArray();

        // Assert
        // Metadata should be preserved
        $this->assertArrayHasKey('_metadata', $deidentified);
        $this->assertTrue($deidentified['_metadata']['deidentified']);
        $this->assertArrayHasKey('selected_forms', $deidentified['_metadata']);
        $this->assertEquals(['soap', 'vitals'], $deidentified['_metadata']['selected_forms']);
    }
}
