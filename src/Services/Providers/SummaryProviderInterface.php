<?php

/**
 * @license GPL-3.0-only
 */

namespace OpenEMR\Modules\ChartSummary\Services\Providers;

use OpenEMR\Modules\ChartSummary\Models\PatientChartData;
use OpenEMR\Modules\ChartSummary\Models\SummaryResult;

interface SummaryProviderInterface
{
    public static function getId(): string;

    public static function getLabel(): string;

    /**
     * @return list<ProviderSetting>
     */
    public static function getSettingDefinitions(): array;

    /**
     * @param array<string, mixed> $settings
     * @return list<string> Validation errors
     */
    public function validateSettings(array $settings): array;

    /**
     * Generate a summary. Implementations must de-identify and verify input
     * before sending it to a model endpoint.
     *
     * @param array<string, mixed> $options
     */
    public function generatePatientSummary(
        PatientChartData $patientData,
        ?string $providerSpecialty,
        string $timeframe,
        array $options = []
    ): SummaryResult;

    /** @return array{success: bool, message: string} */
    public function testConnection(): array;
}
