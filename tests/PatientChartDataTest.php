<?php

/**
 * Patient chart data model tests.
 *
 * @author Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary\Tests;

use OpenEMR\Modules\ChartSummary\Models\InvalidPatientChartDataException;
use OpenEMR\Modules\ChartSummary\Models\PatientChartData;
use OpenEMR\Modules\ChartSummary\Models\SummaryResult;
use OpenEMR\Modules\ChartSummary\Utilities\PatientDataDeidentifier;
use PHPUnit\Framework\TestCase;

class PatientChartDataTest extends TestCase
{
    public function testCreatesTypedDataObjectsAndKeepsExistingArrayShape(): void
    {
        $chartData = PatientChartData::fromArray([
            'demographics' => ['pid' => 17, 'fname' => 'Sam', 'DOB' => '1985-01-02', 'sex' => 'F'],
            'problems' => [['title' => 'Asthma', 'diagnosis' => 'J45']],
            'encounters' => [['content' => ['type' => 'soap', 'data' => ['assessment' => 'Stable']]]],
            '_metadata' => ['selected_forms' => ['soap']],
        ]);

        $this->assertSame('Sam', $chartData->getDemographics()->toArray()['fname']);
        $this->assertSame('Asthma', $chartData->getProblems()[0]->toArray()['title']);
        $this->assertSame(['soap'], $chartData->getMetadata()->toArray()['selected_forms']);
        $this->assertSame([], $chartData->getMedications());
        $this->assertSame('J45', $chartData->toArray()['problems'][0]['diagnosis']);
    }

    public function testMissingOptionalCollectionsDefaultToEmptyArrays(): void
    {
        $chartData = PatientChartData::fromArray(['demographics' => ['age' => 42]]);

        $this->assertSame([], $chartData->getProblems());
        $this->assertSame([], $chartData->getVitals());
        $this->assertSame([], $chartData->getMetadata()->toArray());
    }

    public function testRejectsMissingDemographicsAndInvalidCollectionTypes(): void
    {
        $this->expectException(InvalidPatientChartDataException::class);
        PatientChartData::fromArray(['problems' => 'not-a-list']);
    }

    public function testRejectsWrongRecordAndFieldTypes(): void
    {
        $this->expectException(InvalidPatientChartDataException::class);
        PatientChartData::fromArray([
            'demographics' => ['age' => ['not' => 'scalar']],
        ]);
    }

    public function testRejectsNullOptionalCollectionWhenProvided(): void
    {
        $this->expectException(InvalidPatientChartDataException::class);
        PatientChartData::fromArray([
            'demographics' => ['age' => 42],
            'problems' => null,
        ]);
    }

    public function testTypedDeidentificationRemovesPatientIdentifiers(): void
    {
        $chartData = PatientChartData::fromArray([
            'demographics' => [
                'pid' => 123,
                'fname' => 'PrivateName',
                'lname' => 'Patient',
                'DOB' => '1980-01-15',
                'sex' => 'F',
                'age' => 46,
                'address' => '123 Main Street',
                'phone' => '555-555-5555',
                'email' => 'private@example.test',
            ],
            'labs' => [[
                'procedure_order_id' => 987,
                'title' => 'A1C',
                'result' => '6.5',
            ]],
        ]);

        $deidentified = PatientDataDeidentifier::deidentify($chartData);
        $serialized = json_encode($deidentified->toArray());

        $this->assertSame(['age' => 46, 'sex' => 'F'], $deidentified->getDemographics()->toArray());
        $this->assertStringNotContainsString('PrivateName', $serialized);
        $this->assertStringNotContainsString('1980-01-15', $serialized);
        $this->assertStringNotContainsString('Main Street', $serialized);
        $this->assertStringNotContainsString('555-555-5555', $serialized);
        $this->assertStringNotContainsString('private@example.test', $serialized);
        $this->assertStringNotContainsString('987', $serialized);
        $this->assertTrue(PatientDataDeidentifier::verify($deidentified)['safe']);
    }

    public function testSummaryResultSerializesLegacyResponseKeys(): void
    {
        $result = SummaryResult::success('Done', '2026-12-16 09:00:00', true);

        $this->assertSame([
            'success' => true,
            'summary' => 'Done',
            'timestamp' => '2026-12-16 09:00:00',
            'cached' => true,
        ], $result->toArray());
    }
}
