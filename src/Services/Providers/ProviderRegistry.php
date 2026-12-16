<?php

/**
 * @author Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary\Services\Providers;

use OpenEMR\Modules\ChartSummary\Services\ConfigService;
use OpenEMR\Modules\ChartSummary\Services\OpenAIService;

class ProviderRegistry
{
    /** @var array<string, class-string<SummaryProviderInterface>> */
    /** @var array<string, class-string<SummaryProviderInterface>> */
    private array $providers = [];

    public function __construct(bool $includeBuiltInProviders = true)
    {
        if ($includeBuiltInProviders) {
            $this->register(OpenAIService::class);
            $this->register(LocalOpenAIProvider::class);
        }
    }

    /**
     * @param class-string<SummaryProviderInterface> $providerClass
     */
    public function register(string $providerClass): void
    {
        if (!is_subclass_of($providerClass, SummaryProviderInterface::class)) {
            throw new \InvalidArgumentException('Provider must implement SummaryProviderInterface');
        }
        $id = $providerClass::getId();
        if ($id === '') {
            throw new \InvalidArgumentException('Provider id cannot be empty');
        }
        $this->providers[$id] = $providerClass;
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        return array_keys($this->providers);
    }

    /**
     * @return array<string, ProviderDefinition>
     */
    public function definitions(): array
    {
        $providerDefinitions = [];
        foreach ($this->providers as $providerId => $providerClass) {
            $providerDefinitions[$providerId] = new ProviderDefinition(
                $providerId,
                $providerClass::getLabel(),
                $providerClass::getSettingDefinitions()
            );
        }

        return $providerDefinitions;
    }

    /**
     * @param array<string, mixed> $overrides
     */
    public function create(string $id, ConfigService $configService, array $overrides = []): SummaryProviderInterface
    {
        if (!isset($this->providers[$id])) {
            throw new \InvalidArgumentException('Unsupported summary provider: ' . $id);
        }

        $providerClass = $this->providers[$id];
        return new $providerClass($configService, $overrides);
    }

    public static function defaults(): self
    {
        return new self();
    }
}
