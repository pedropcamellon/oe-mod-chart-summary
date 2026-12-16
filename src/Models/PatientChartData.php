<?php

/**
 * Validated patient chart data.
 *
 * @author Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary\Models;

class PatientChartData
{
    private PatientDemographics $demographics;

    /** @var list<PatientProblem> */
    private array $problems;

    /** @var list<PatientMedication> */
    private array $medications;

    /** @var list<PatientAllergy> */
    private array $allergies;

    /** @var list<PatientVitalSign> */
    private array $vitals;

    /** @var list<PatientEncounter> */
    private array $encounters;

    /** @var list<PatientLabResult> */
    private array $labs;

    /** @var list<PatientImmunization> */
    private array $immunizations;

    /** @var list<PatientProcedure> */
    private array $procedures;

    private PatientSocialHistory $socialHistory;
    private PatientChartMetadata $metadata;

    /**
     * @param list<PatientProblem> $problems
     * @param list<PatientMedication> $medications
     * @param list<PatientAllergy> $allergies
     * @param list<PatientVitalSign> $vitals
     * @param list<PatientEncounter> $encounters
     * @param list<PatientLabResult> $labs
     * @param list<PatientImmunization> $immunizations
     * @param list<PatientProcedure> $procedures
     */
    private function __construct(
        PatientDemographics $demographics,
        array $problems,
        array $medications,
        array $allergies,
        array $vitals,
        array $encounters,
        array $labs,
        array $immunizations,
        array $procedures,
        PatientSocialHistory $socialHistory,
        PatientChartMetadata $metadata
    ) {
        $this->demographics = $demographics;
        $this->problems = $problems;
        $this->medications = $medications;
        $this->allergies = $allergies;
        $this->vitals = $vitals;
        $this->encounters = $encounters;
        $this->labs = $labs;
        $this->immunizations = $immunizations;
        $this->procedures = $procedures;
        $this->socialHistory = $socialHistory;
        $this->metadata = $metadata;
    }

    /**
     * @param array<string, mixed> $input
     */
    public static function fromArray(array $input): self
    {
        if (!isset($input['demographics']) || !is_array($input['demographics'])) {
            throw new InvalidPatientChartDataException('Patient chart data requires a demographics object.');
        }

        /** @var array{
         *     problems: class-string<PatientProblem>,
         *     medications: class-string<PatientMedication>,
         *     allergies: class-string<PatientAllergy>,
         *     vitals: class-string<PatientVitalSign>,
         *     encounters: class-string<PatientEncounter>,
         *     labs: class-string<PatientLabResult>,
         *     immunizations: class-string<PatientImmunization>,
         *     procedures: class-string<PatientProcedure>
         * } $collectionDefinitions
         */
        $collectionDefinitions = [
            'problems' => PatientProblem::class,
            'medications' => PatientMedication::class,
            'allergies' => PatientAllergy::class,
            'vitals' => PatientVitalSign::class,
            'encounters' => PatientEncounter::class,
            'labs' => PatientLabResult::class,
            'immunizations' => PatientImmunization::class,
            'procedures' => PatientProcedure::class,
        ];
        /** @var array{
         *     problems: list<PatientProblem>,
         *     medications: list<PatientMedication>,
         *     allergies: list<PatientAllergy>,
         *     vitals: list<PatientVitalSign>,
         *     encounters: list<PatientEncounter>,
         *     labs: list<PatientLabResult>,
         *     immunizations: list<PatientImmunization>,
         *     procedures: list<PatientProcedure>
         * } $collections
         */
        $collections = [
            'problems' => [],
            'medications' => [],
            'allergies' => [],
            'vitals' => [],
            'encounters' => [],
            'labs' => [],
            'immunizations' => [],
            'procedures' => [],
        ];
        foreach ($collectionDefinitions as $collectionName => $recordClass) {
            $collection = array_key_exists($collectionName, $input) ? $input[$collectionName] : [];
            if (!is_array($collection)) {
                throw new InvalidPatientChartDataException(
                    'Patient chart data field "' . $collectionName . '" must be an array.'
                );
            }

            foreach ($collection as $recordIndex => $recordInput) {
                if (!is_array($recordInput)) {
                    throw new InvalidPatientChartDataException(
                        'Patient chart data field "' . $collectionName . '" record '
                        . $recordIndex . ' must be an object.'
                    );
                }
                /** @var array<string, mixed> $recordInput */
                $collections[$collectionName][] = $recordClass::fromArray($recordInput);
            }
        }

        $metadataInput = array_key_exists('_metadata', $input) ? $input['_metadata'] : [];
        if (!is_array($metadataInput)) {
            throw new InvalidPatientChartDataException('Patient chart metadata must be an object.');
        }

        return new self(
            PatientDemographics::fromArray($input['demographics']),
            $collections['problems'],
            $collections['medications'],
            $collections['allergies'],
            $collections['vitals'],
            $collections['encounters'],
            $collections['labs'],
            $collections['immunizations'],
            $collections['procedures'],
            PatientSocialHistory::fromArray(
                self::requireArrayField($input, 'social_history')
            ),
            PatientChartMetadata::fromArray($metadataInput)
        );
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function requireArrayField(array $input, string $fieldName): array
    {
        $fieldValue = array_key_exists($fieldName, $input) ? $input[$fieldName] : [];
        if (!is_array($fieldValue)) {
            throw new InvalidPatientChartDataException(
                'Patient chart data field "' . $fieldName . '" must be an object.'
            );
        }
        return $fieldValue;
    }

    public function getDemographics(): PatientDemographics
    {
        return $this->demographics;
    }

    /** @return PatientProblem[] */
    public function getProblems(): array
    {
        return $this->problems;
    }

    /** @return PatientMedication[] */
    public function getMedications(): array
    {
        return $this->medications;
    }

    /** @return PatientAllergy[] */
    public function getAllergies(): array
    {
        return $this->allergies;
    }

    /** @return PatientVitalSign[] */
    public function getVitals(): array
    {
        return $this->vitals;
    }

    /** @return PatientEncounter[] */
    public function getEncounters(): array
    {
        return $this->encounters;
    }

    /** @return PatientLabResult[] */
    public function getLabs(): array
    {
        return $this->labs;
    }

    /** @return PatientImmunization[] */
    public function getImmunizations(): array
    {
        return $this->immunizations;
    }

    /** @return PatientProcedure[] */
    public function getProcedures(): array
    {
        return $this->procedures;
    }

    public function getSocialHistory(): PatientSocialHistory
    {
        return $this->socialHistory;
    }

    public function getMetadata(): PatientChartMetadata
    {
        return $this->metadata;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'demographics' => $this->demographics->toArray(),
            'problems' => self::recordsToArrays($this->problems),
            'medications' => self::recordsToArrays($this->medications),
            'allergies' => self::recordsToArrays($this->allergies),
            'vitals' => self::recordsToArrays($this->vitals),
            'encounters' => self::recordsToArrays($this->encounters),
            'labs' => self::recordsToArrays($this->labs),
            'immunizations' => self::recordsToArrays($this->immunizations),
            'procedures' => self::recordsToArrays($this->procedures),
            'social_history' => $this->socialHistory->toArray(),
            '_metadata' => $this->metadata->toArray(),
        ];
    }

    /**
     * @param PatientDataRecord[] $records
     * @return array<int, array<string, mixed>>
     */
    private static function recordsToArrays(array $records): array
    {
        return array_map(function (PatientDataRecord $record): array {
            return $record->toArray();
        }, $records);
    }
}
