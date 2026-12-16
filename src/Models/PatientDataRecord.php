<?php

/**
 * Base class for validated patient chart records.
 *
 * @author Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary\Models;

abstract class PatientDataRecord
{
    /** @var array<string, mixed> */
    private $fields;

    /**
     * @param array<string, mixed> $fields
     */
    protected function __construct(array $fields)
    {
        self::validateFields($fields, static::class, $this->allowNestedValues());
        $this->fields = $fields;
    }

    protected function allowNestedValues(): bool
    {
        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->fields;
    }

    /**
     * @param array<array-key, mixed> $fields
     */
    private static function validateFields(array $fields, string $recordName, bool $allowNestedValues): void
    {
        foreach ($fields as $fieldName => $fieldValue) {
            if (!is_string($fieldName)) {
                throw new InvalidPatientChartDataException($recordName . ' field names must be strings.');
            }
            self::validateValue($fieldValue, $recordName . '.' . $fieldName, $allowNestedValues);
        }
    }

    /**
     * @param mixed $value
     */
    private static function validateValue($value, string $fieldPath, bool $allowNestedValues): void
    {
        if (is_scalar($value) || $value === null) {
            return;
        }
        if (!is_array($value)) {
            throw new InvalidPatientChartDataException(
                'Patient chart field "' . $fieldPath . '" must contain only scalar or supported array values.'
            );
        }
        if (!$allowNestedValues) {
            throw new InvalidPatientChartDataException(
                'Patient chart field "' . $fieldPath . '" must be a scalar value.'
            );
        }
        foreach ($value as $nestedKey => $nestedValue) {
            self::validateValue($nestedValue, $fieldPath . '.' . $nestedKey, true);
        }
    }
}
