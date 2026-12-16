<?php

/**
 * OpenEMR Patient Chart Summary Dashboard
 *
 * @package   OpenEMR
 * @link      http://www.open-emr.org
 * @author    Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary\Tests;

use OpenEMR\Modules\ChartSummary\Services\PatientDataService;
use OpenEMR\Modules\ChartSummary\Models\PatientChartData;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

class PatientDataServiceTest extends TestCase
{
    private $patientDataService;

    protected function setUp(): void
    {
        // Create a partial mock of PatientDataService to avoid database calls
        $this->patientDataService = $this->getMockBuilder(PatientDataService::class)
            ->setMethods(['fetchPatientData'])
            ->getMock();

        // Replace the cache with an in-memory cache for testing
        $reflectionClass = new \ReflectionClass(PatientDataService::class);
        $cacheProperty = $reflectionClass->getProperty('cache');
        $cacheProperty->setAccessible(true);
        $cacheProperty->setValue($this->patientDataService, new ArrayAdapter());
    }

    public function testGetPatientData()
    {
        // Arrange
        $pid = 123;

        // Mock patient data
        $mockPatientData = [
            'demographics' => [
                'fname' => 'John',
                'lname' => 'Doe',
                'DOB' => '1980-01-01',
                'sex' => 'M',
                'age' => 45
            ],
            'problems' => [
                [
                    'title' => 'Hypertension',
                    'diagnosis' => 'I10',
                    'begdate' => '2020-01-15'
                ],
                [
                    'title' => 'Type 2 Diabetes',
                    'diagnosis' => 'E11.9',
                    'begdate' => '2019-05-20'
                ]
            ],
            'medications' => [
                [
                    'drug' => 'Lisinopril',
                    'dosage' => '10mg',
                    'start_date' => '2020-01-20'
                ],
                [
                    'drug' => 'Metformin',
                    'dosage' => '500mg',
                    'start_date' => '2019-06-01'
                ]
            ]
        ];

        // Set up the mock to return our test data
        $this->patientDataService->expects($this->once())
            ->method('fetchPatientData')
            ->with($pid)
            ->willReturn(PatientChartData::fromArray($mockPatientData));

        // Act
        $result = $this->patientDataService->getPatientData($pid);

        // Assert
        $this->assertEquals(PatientChartData::fromArray($mockPatientData)->toArray(), $result->toArray());
        $this->assertEquals('John', $result->getDemographics()->toArray()['fname']);
        $this->assertEquals('Doe', $result->getDemographics()->toArray()['lname']);
        $this->assertEquals(2, count($result->getProblems()));
        $this->assertEquals(2, count($result->getMedications()));
    }

    public function testGetPatientDataWithCaching()
    {
        // Arrange
        $pid = 123;

        // Mock patient data
        $mockPatientData = [
            'demographics' => [
                'fname' => 'Jane',
                'lname' => 'Smith',
                'DOB' => '1975-05-15',
                'sex' => 'F',
                'age' => 50
            ],
            'problems' => [
                [
                    'title' => 'Asthma',
                    'diagnosis' => 'J45.909',
                    'begdate' => '2018-03-10'
                ]
            ]
        ];

        // Set up the mock to return our test data, but only expect it to be called once
        // because the second call should use cached data
        $this->patientDataService->expects($this->once())
            ->method('fetchPatientData')
            ->with($pid)
            ->willReturn(PatientChartData::fromArray($mockPatientData));

        // Act
        $result1 = $this->patientDataService->getPatientData($pid);

        // Act
        $result2 = $this->patientDataService->getPatientData($pid);

        // Assert
        $this->assertEquals($result1, $result2);
        $this->assertEquals('Jane', $result1->getDemographics()->toArray()['fname']);
    }

    public function testGetPatientDataWithForceRefresh()
    {
        // Arrange
        $pid = 123;

        // Mock patient data for first call
        $mockPatientData1 = [
            'demographics' => [
                'fname' => 'Robert',
                'lname' => 'Johnson',
                'DOB' => '1965-10-25',
                'sex' => 'M',
                'age' => 60
            ]
        ];

        // Mock updated patient data for second call
        $mockPatientData2 = [
            'demographics' => [
                'fname' => 'Robert',
                'lname' => 'Johnson',
                'DOB' => '1965-10-25',
                'sex' => 'M',
                'age' => 60
            ],
            'vitals' => [[
                'bp' => '120/80',
                'pulse' => 72,
                'temperature' => 98.6
            ]]
        ];

        // Set up the mock to return different data for each call
        $this->patientDataService->expects($this->exactly(2))
            ->method('fetchPatientData')
            ->with($pid)
            ->willReturnOnConsecutiveCalls(
                PatientChartData::fromArray($mockPatientData1),
                PatientChartData::fromArray($mockPatientData2)
            );

        // Act
        $result1 = $this->patientDataService->getPatientData($pid);

        // Act
        $result2 = $this->patientDataService->getPatientData($pid, '6 months', true);

        // Assert
        $this->assertNotEquals($result1, $result2);
        $this->assertSame([], $result1->getVitals());
        $this->assertCount(1, $result2->getVitals());
        $this->assertEquals('120/80', $result2->getVitals()[0]->toArray()['bp']);
    }

    public function testDataTransformation()
    {
        // Arrange
        // Create a real PatientDataService instance for testing the transformation methods
        $realService = new PatientDataService();

        // Use reflection to access protected methods
        $reflectionClass = new \ReflectionClass(PatientDataService::class);

        // Test formatMedicationsForAI method
        $formatMedsMethod = $reflectionClass->getMethod('formatMedicationsForAI');
        $formatMedsMethod->setAccessible(true);

        $rawMeds = [
            [
                'drug' => 'Lisinopril',
                'dosage' => '10mg',
                'frequency' => 'Daily',
                'start_date' => '2020-01-20'
            ],
            [
                'drug' => 'Metformin',
                'dosage' => '500mg',
                'frequency' => 'Twice daily',
                'start_date' => '2019-06-01'
            ]
        ];

        // Act
        $formattedMeds = $formatMedsMethod->invoke($realService, $rawMeds);

        // Assert
        $this->assertIsArray($formattedMeds);
        $this->assertEquals(2, count($formattedMeds));
        $this->assertStringContainsString('Lisinopril', $formattedMeds[0]);
        $this->assertStringContainsString('10mg', $formattedMeds[0]);
        $this->assertStringContainsString('Daily', $formattedMeds[0]);
    }

    public function testZeroDateOfBirthDoesNotProduceAnAge(): void
    {
        $GLOBALS['mockSqlQueryResult'] = [
            'pid' => 123,
            'fname' => 'Test',
            'lname' => 'Patient',
            'DOB' => '0000-00-00',
            'sex' => 'F'
        ];

        try {
            $patientChartData = (new PatientDataService())->getPatientData(123, 'all', true);
            $demographics = $patientChartData->getDemographics()->toArray();
        } finally {
            unset($GLOBALS['mockSqlQueryResult']);
        }

        $this->assertArrayNotHasKey('age', $demographics);
    }
}
