<?php

/**
 * OpenEMR Patient Chart Summary - Configuration Service
 *
 * @package   OpenEMR
 * @link      http://www.open-emr.org
 * @author    Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary\Services;

use OpenEMR\Common\Logging\SystemLogger;
use OpenEMR\Modules\ChartSummary\Services\Providers\ProviderRegistry;
use OpenEMR\Modules\ChartSummary\Services\Providers\ProviderSetting;

class ConfigService
{
    private const CONFIG_ROW_ID = 1;
    private string $tableName = 'module_chart_summary_config';
    private string $providerSettingsTable = 'module_chart_summary_provider_settings';
    private SystemLogger $logger;

    public const DEFAULT_PROVIDER = 'local';

    public function __construct()
    {
        $this->logger = new SystemLogger();
    }

    /**
     * Get shared configuration and the selected provider's normalized settings.
     *
     * @return array{provider?: string, provider_settings?: array<string, mixed>, cache_ttl?: int|string, verify_ssl?: int|string}
     */
    public function getConfig(): array
    {
        $config = [
            'provider' => self::DEFAULT_PROVIDER,
            'provider_settings' => [],
            'cache_ttl' => 3600,
            'verify_ssl' => 1
        ];

        try {
            $row = $this->query(
                "SELECT provider, cache_ttl, verify_ssl FROM {$this->tableName} ORDER BY id DESC LIMIT 1",
                []
            );
            if (!empty($row)) {
                $config['provider'] = $row['provider'] ?? self::DEFAULT_PROVIDER;
                $config['cache_ttl'] = $row['cache_ttl'] ?? 3600;
                $config['verify_ssl'] = $row['verify_ssl'] ?? 1;
            }
        } catch (\Throwable $e) {
            $this->logger->error('Exception getting config: ' . $this->safeStr($e));
        }

        $config['provider_settings'] = $this->getProviderSettings($config['provider']);
        return $config;
    }

    /**
     * Return a provider's values in the normalized setting-key shape.
     */
    /**
     * @return array<string, mixed> Values keyed by the provider setting id.
     */
    public function getProviderSettings(string $providerId): array
    {
        $registry = ProviderRegistry::defaults();
        $providerDefinitions = $registry->definitions();
        if (!isset($providerDefinitions[$providerId])) {
            throw new \InvalidArgumentException('Unsupported summary provider: ' . $providerId);
        }

        $providerSettings = [];
        foreach ($providerDefinitions[$providerId]->getSettings() as $providerSettingDefinition) {
            $providerSettings[$providerSettingDefinition->getKey()] = $providerSettingDefinition->getDefaultValue();
        }

        try {
            $rows = $this->statement(
                "SELECT setting_key, setting_value FROM {$this->providerSettingsTable} WHERE provider = ?",
                [$providerId]
            );
            while ($row = $this->fetchArray($rows)) {
                if (array_key_exists($row['setting_key'], $providerSettings)) {
                    $providerSettings[$row['setting_key']] = $row['setting_value'];
                }
            }
        } catch (\Throwable $e) {
            $this->logger->error('Exception getting provider settings: ' . $this->safeStr($e));
        }

        return $providerSettings;
    }

    /**
     * Save a provider's normalized settings. Empty/masked secrets retain their stored value.
     *
     * @param array<string, mixed> $settings
     */
    public function saveProviderSettings(string $providerId, array $settings): bool
    {
        try {
            $registry = ProviderRegistry::defaults();
            $providerDefinitions = $registry->definitions();
            if (!isset($providerDefinitions[$providerId])) {
                throw new \InvalidArgumentException('Unsupported summary provider: ' . $providerId);
            }

            $existingProviderSettings = $this->getProviderSettings($providerId);
            foreach ($providerDefinitions[$providerId]->getSettings() as $providerSettingDefinition) {
                $settingKey = $providerSettingDefinition->getKey();
                $settingValue = array_key_exists($settingKey, $settings)
                    ? $settings[$settingKey]
                    : ($existingProviderSettings[$settingKey] ?? $providerSettingDefinition->getDefaultValue());
                if ($providerSettingDefinition->isSecret()
                    && ($settingValue === '' || $settingValue === $this->maskApiKey((string) ($existingProviderSettings[$settingKey] ?? '')))) {
                    $settingValue = $existingProviderSettings[$settingKey] ?? '';
                }
                if ($providerSettingDefinition->getType() === ProviderSetting::TYPE_BOOL) {
                    $settingValue = $settingValue ? '1' : '0';
                } elseif (!is_scalar($settingValue)) {
                    $settingValue = '';
                } else {
                    $settingValue = trim((string) $settingValue);
                }
                $settings[$settingKey] = $settingValue;
            }

            $provider = $registry->create($providerId, $this);
            if ($provider->validateSettings($settings) !== []) {
                return false;
            }

            foreach ($providerDefinitions[$providerId]->getSettings() as $providerSettingDefinition) {
                $settingKey = $providerSettingDefinition->getKey();
                $this->statement(
                    "INSERT INTO {$this->providerSettingsTable} (provider, setting_key, setting_value) "
                    . 'VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)',
                    [$providerId, $settingKey, (string) ($settings[$settingKey] ?? '')]
                );
            }

            return true;
        } catch (\Throwable $e) {
            $this->logger->error('Exception saving provider settings: ' . $this->safeStr($e));
            return false;
        }
    }

    /**
     * Save shared values and the selected provider's normalized settings.
     *
     * @param array<string, mixed> $config
     */
    public function saveConfig(array $config): bool
    {
        try {
            $config = array_merge([
                'provider' => self::DEFAULT_PROVIDER,
                'provider_settings' => [],
                'cache_ttl' => 3600,
                'verify_ssl' => 1
            ], $config);

            if (!$this->validateConfig($config)) {
                $this->logger->error('Invalid AI provider configuration');
                return false;
            }

            $this->statement(
                "INSERT INTO {$this->tableName} (id, provider, cache_ttl, verify_ssl) VALUES (?, ?, ?, ?) "
                . 'ON DUPLICATE KEY UPDATE provider = VALUES(provider), cache_ttl = VALUES(cache_ttl), '
                . 'verify_ssl = VALUES(verify_ssl)',
                [
                    self::CONFIG_ROW_ID,
                    $config['provider'],
                    (int) $config['cache_ttl'],
                    !empty($config['verify_ssl']) ? 1 : 0
                ]
            );

            return $this->saveProviderSettings($config['provider'], $config['provider_settings']);
        } catch (\Throwable $e) {
            $this->logger->error('Exception saving config: ' . $this->safeStr($e));
            return false;
        }
    }

    /**
     * Validate selected-provider settings from their registered definitions.
     *
     * @param array<string, mixed> $config
     */
    public function validateConfig(array $config): bool
    {
        $providerId = $config['provider'] ?? self::DEFAULT_PROVIDER;
        $registry = ProviderRegistry::defaults();
        if (!in_array($providerId, $registry->ids(), true)) {
            return false;
        }
        $settings = $config['provider_settings'] ?? $this->getProviderSettings($providerId);
        $settings = is_array($settings) ? $settings : [];
        $storedSettings = $this->getProviderSettings($providerId);
        foreach ($registry->definitions()[$providerId]->getSettings() as $providerSettingDefinition) {
            $settingKey = $providerSettingDefinition->getKey();
            if ($providerSettingDefinition->isSecret() && empty($settings[$settingKey])) {
                $settings[$settingKey] = $storedSettings[$settingKey] ?? '';
            }
        }
        return $registry->create($providerId, $this)->validateSettings($settings) === [];
    }

    /**
     * @param array<string, mixed>|null $config
     */
    public function isConfigured(?array $config = null): bool
    {
        return $this->validateConfig($config ?? $this->getConfig());
    }

    /**
     * Read a shared configuration value.
     *
     * @param mixed $default
     * @return mixed
     */
    public function getConfigValue(string $key, $default = null)
    {
        if (!in_array($key, ['provider', 'cache_ttl', 'verify_ssl'], true)) {
            return $default;
        }
        try {
            $row = $this->query("SELECT {$key} FROM {$this->tableName} ORDER BY id DESC LIMIT 1", []);
            if (isset($row[$key]) && $row[$key] !== '') {
                return $row[$key];
            }
        } catch (\Throwable $e) {
            $this->logger->error('Error retrieving config value: ' . $this->safeStr($e), ['key' => $key]);
        }
        return $default;
    }

    /**
     * Mask a secret for display, preserving short-secret masking behavior.
     */
    public function maskApiKey(string $apiKey): string
    {
        if ($apiKey === '') {
            return '';
        }
        $length = strlen($apiKey);
        if ($length <= 8) {
            return str_repeat('*', $length);
        }
        return substr($apiKey, 0, 4) . str_repeat('*', $length - 8) . substr($apiKey, -4);
    }

    /**
     * @param array<string, mixed> $settings
     * @return array{settings: array<string, mixed>, masks: array<string, string>}
     */
    public function maskProviderSettings(string $providerId, array $settings): array
    {
        $providerDefinitions = ProviderRegistry::defaults()->definitions();
        if (!isset($providerDefinitions[$providerId])) {
            throw new \InvalidArgumentException('Unsupported summary provider: ' . $providerId);
        }
        $maskedProviderSettings = ['settings' => $settings, 'masks' => []];
        foreach ($providerDefinitions[$providerId]->getSettings() as $providerSettingDefinition) {
            if (!$providerSettingDefinition->isSecret()) {
                continue;
            }
            $settingKey = $providerSettingDefinition->getKey();
            $settingValue = (string) ($settings[$settingKey] ?? '');
            $maskedProviderSettings['masks'][$settingKey] = $this->maskApiKey($settingValue);
            $maskedProviderSettings['settings'][$settingKey] = '';
        }
        return $maskedProviderSettings;
    }

    /**
     * @param mixed $value
     */
    private function safeStr($value): string
    {
        if ($value instanceof \Throwable) {
            return get_class($value);
        }
        if (is_scalar($value) || $value === null) {
            return (string) $value;
        }
        return is_object($value) ? '[' . get_class($value) . ']' : '[value]';
    }

    /**
     * @param array<int|string, mixed> $binds
     * @return array<string, mixed>|false
     */
    protected function query(string $sql, array $binds = [])
    {
        return \sqlQuery($sql, $binds);
    }

    /**
     * @param array<int|string, mixed> $binds
     * @return mixed
     */
    protected function statement(string $sql, array $binds = [])
    {
        return \sqlStatementThrowException($sql, $binds);
    }

    /**
     * @param mixed $result
     * @return array<string, mixed>|false
     */
    protected function fetchArray($result)
    {
        return \sqlFetchArray($result);
    }
}
