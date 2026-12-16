<?php

/**
 * Validated request values for summary generation.
 *
 * @author Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary\Models;

use OpenEMR\Modules\ChartSummary\Utilities\SummaryTimeframe;

class SummaryGenerationRequest
{
    private int $patientId;
    private ?string $providerSpecialty;
    private string $timeframe;
    private bool $forceRefresh;

    private function __construct(int $patientId, ?string $providerSpecialty, string $timeframe, bool $forceRefresh)
    {
        $this->patientId = $patientId;
        $this->providerSpecialty = $providerSpecialty;
        $this->timeframe = $timeframe;
        $this->forceRefresh = $forceRefresh;
    }

    /**
     * @param array<string, mixed> $requestValues
     * @throws \InvalidArgumentException When the patient ID or timeframe is invalid
     */
    public static function fromRequestValues(array $requestValues): self
    {
        $patientId = isset($requestValues['pid']) ? intval($requestValues['pid']) : 0;
        if ($patientId <= 0) {
            throw new \InvalidArgumentException('Invalid patient ID');
        }

        $providerSpecialty = isset($requestValues['specialty']) && is_string($requestValues['specialty'])
            ? $requestValues['specialty']
            : null;
        $timeframe = SummaryTimeframe::requireSupported($requestValues['timeframe'] ?? null);
        $forceRefresh = isset($requestValues['force_refresh']) && $requestValues['force_refresh'] == 1;

        return new self($patientId, $providerSpecialty, $timeframe, $forceRefresh);
    }

    public function getPatientId(): int
    {
        return $this->patientId;
    }

    public function getProviderSpecialty(): ?string
    {
        return $this->providerSpecialty;
    }

    public function getTimeframe(): string
    {
        return $this->timeframe;
    }

    public function shouldForceRefresh(): bool
    {
        return $this->forceRefresh;
    }
}
