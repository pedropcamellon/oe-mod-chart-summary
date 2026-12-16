<?php

/**
 * Validated patient chart metadata.
 *
 * @author Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary\Models;

class PatientChartMetadata extends PatientDataRecord
{
    /**
     * @param array<string, mixed> $input
     */
    public static function fromArray(array $input): self
    {
        return new self($input);
    }

    protected function allowNestedValues(): bool
    {
        return true;
    }
}
