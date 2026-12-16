<?php

/**
 * @author Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary\Services\Providers;

abstract class AbstractSummaryProvider implements SummaryProviderInterface
{
    /**
     * @param array<string, mixed> $settings
     * @return list<string>
     */
    public function validateSettings(array $settings): array
    {
        $errors = [];
        foreach (static::getSettingDefinitions() as $providerSettingDefinition) {
            $settingKey = $providerSettingDefinition->getKey();
            $settingValue = $settings[$settingKey] ?? $providerSettingDefinition->getDefaultValue();
            $settingLabel = $providerSettingDefinition->getDisplayLabel();
            $settingType = $providerSettingDefinition->getType();
            if ($providerSettingDefinition->isRequired() && (!is_scalar($settingValue) || trim((string) $settingValue) === '')) {
                $errors[] = $settingLabel . ' is required';
                continue;
            }
            if ($settingValue === '' || $settingValue === null) {
                continue;
            }

            switch ($settingType) {
                case ProviderSetting::TYPE_TEXT:
                case ProviderSetting::TYPE_SECRET:
                    if (!is_string($settingValue)) {
                        $errors[] = $settingLabel . ' must be text';
                    } elseif (
                        $providerSettingDefinition->getMaximumLength() !== null
                        && strlen(trim($settingValue)) > $providerSettingDefinition->getMaximumLength()
                    ) {
                        $errors[] = $settingLabel . ' must be '
                            . $providerSettingDefinition->getMaximumLength() . ' characters or fewer';
                    }
                    break;
                case ProviderSetting::TYPE_URL:
                    if (!is_string($settingValue) || !$this->isValidHttpUrl($settingValue)) {
                        $errors[] = $settingLabel . ' must be a valid HTTP or HTTPS URL';
                    }
                    break;
                case ProviderSetting::TYPE_NUMBER:
                    if (!is_numeric($settingValue)) {
                        $errors[] = $settingLabel . ' must be a number';
                    } elseif (
                        $providerSettingDefinition->getMinimumValue() !== null
                        && (float) $settingValue < $providerSettingDefinition->getMinimumValue()
                    ) {
                        $errors[] = $settingLabel . ' is below the minimum';
                    } elseif (
                        $providerSettingDefinition->getMaximumValue() !== null
                        && (float) $settingValue > $providerSettingDefinition->getMaximumValue()
                    ) {
                        $errors[] = $settingLabel . ' exceeds the maximum';
                    }
                    break;
                case ProviderSetting::TYPE_BOOL:
                    if (!in_array($settingValue, [true, false, 0, 1, '0', '1'], true)) {
                        $errors[] = $settingLabel . ' must be true or false';
                    }
                    break;
            }
        }

        return array_merge($errors, $this->validateProviderSpecificSettings($settings));
    }

    /**
     * @param array<string, mixed> $settings
     * @return list<string>
     */
    protected function validateProviderSpecificSettings(array $settings): array
    {
        return [];
    }

    private function isValidHttpUrl(string $url): bool
    {
        $normalizedUrl = trim($url);
        if ($normalizedUrl === '' || filter_var($normalizedUrl, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $scheme = strtolower((string) parse_url($normalizedUrl, PHP_URL_SCHEME));
        return in_array($scheme, ['http', 'https'], true) && !empty(parse_url($normalizedUrl, PHP_URL_HOST));
    }
}
