<?php

/**
 * @author Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary\Services\Providers;

class ProviderDefinition
{
    private string $providerId;
    private string $displayLabel;

    /** @var ProviderSetting[] */
    private array $providerSettings;

    /**
     * @param array<array-key, mixed> $providerSettings
     */
    public function __construct(string $providerId, string $displayLabel, array $providerSettings)
    {
        $validatedProviderSettings = [];
        foreach ($providerSettings as $providerSettingDefinition) {
            if (!$providerSettingDefinition instanceof ProviderSetting) {
                throw new \InvalidArgumentException('Provider settings must be ProviderSetting objects');
            }
            $validatedProviderSettings[] = $providerSettingDefinition;
        }

        $this->providerId = $providerId;
        $this->displayLabel = $displayLabel;
        $this->providerSettings = $validatedProviderSettings;
    }

    public function getId(): string
    {
        return $this->providerId;
    }

    public function getDisplayLabel(): string
    {
        return $this->displayLabel;
    }

    /**
     * @return ProviderSetting[]
     */
    public function getSettings(): array
    {
        return $this->providerSettings;
    }

    public function findSettingByKey(string $settingKey): ?ProviderSetting
    {
        foreach ($this->providerSettings as $providerSettingDefinition) {
            if ($providerSettingDefinition->getKey() === $settingKey) {
                return $providerSettingDefinition;
            }
        }

        return null;
    }
}
