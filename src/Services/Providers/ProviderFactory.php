<?php

/**
 * @license GPL-3.0-only
 */

namespace OpenEMR\Modules\ChartSummary\Services\Providers;

use OpenEMR\Modules\ChartSummary\Services\ConfigService;

class ProviderFactory
{
    /**
     * @param array<string, mixed> $configOverrides
     */
    public static function create(
        ConfigService $configService,
        array $configOverrides = [],
        ?ProviderRegistry $registry = null
    ): SummaryProviderInterface {
        $config = array_merge($configService->getConfig(), $configOverrides);
        $provider = $config['provider'] ?? ConfigService::DEFAULT_PROVIDER;
        return ($registry ?? ProviderRegistry::defaults())->create($provider, $configService, $config);
    }
}
