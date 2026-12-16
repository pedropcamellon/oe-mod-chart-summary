<?php

namespace OpenEMR\Modules\ChartSummary\Tests;

use OpenEMR\Modules\ChartSummary\Services\ConfigService;
use PHPUnit\Framework\TestCase;

class ConfigServiceTest extends TestCase
{
    public function testGetConfigReturnsSharedAndNormalizedProviderSettings(): void
    {
        // Arrange
        $configService = new ConfigService();

        // Act
        $config = $configService->getConfig();

        // Assert
        $this->assertSame('local', $config['provider']);
        $this->assertSame(3600, $config['cache_ttl']);
        $this->assertSame('http://localhost:11434/v1', $config['provider_settings']['base_url']);
        $this->assertArrayNotHasKey('openai_api_key', $config);
    }

    public function testValidationUsesProviderSettingDefinitions(): void
    {
        // Arrange
        $configService = new ConfigService();

        // Act
        $validConfig = $configService->validateConfig([
            'provider' => 'openai',
            'provider_settings' => ['api_key' => 'secret', 'model' => 'arbitrary-provider-model']
        ]);

        // Assert
        $this->assertTrue($validConfig);

        // Act
        $missingKeyConfig = $configService->validateConfig([
            'provider' => 'openai',
            'provider_settings' => ['api_key' => '', 'model' => 'model']
        ]);

        // Assert
        $this->assertFalse($missingKeyConfig);

        // Act
        $longModelConfig = $configService->validateConfig([
            'provider' => 'openai',
            'provider_settings' => ['api_key' => 'secret', 'model' => str_repeat('m', 65)]
        ]);

        // Assert
        $this->assertFalse($longModelConfig);

        // Act
        $invalidUrlConfig = $configService->validateConfig([
            'provider' => 'local',
            'provider_settings' => ['base_url' => 'ftp://localhost/model', 'model' => 'llama']
        ]);

        // Assert
        $this->assertFalse($invalidUrlConfig);

        // Act
        $unknownProviderConfig = $configService->validateConfig([
            'provider' => 'not-registered',
            'provider_settings' => []
        ]);

        // Assert
        $this->assertFalse($unknownProviderConfig);
    }

    public function testSaveLoadRoundTripUsesKeyValueSettingsAndPreservesEmptySecrets(): void
    {
        // Arrange
        $configService = new InMemoryConfigService();

        // Act
        $saved = $configService->saveConfig([
            'provider' => 'local',
            'provider_settings' => [
                'base_url' => 'http://localhost:11434/v1',
                'model' => 'localLLM',
                'api_key' => 'private-token',
                'max_tokens' => 2048
            ],
            'cache_ttl' => 900,
            'verify_ssl' => 1
        ]);

        // Assert
        $this->assertTrue($saved);

        // Act
        $saved = $configService->saveConfig([
            'provider' => 'local',
            'provider_settings' => [
                'base_url' => 'http://localhost:11434/v1',
                'model' => 'localLLM',
                'api_key' => 'priv*****oken',
                'max_tokens' => 2048
            ],
            'cache_ttl' => 900,
            'verify_ssl' => 1
        ]);

        // Assert
        $this->assertTrue($saved);

        // Act
        $saved = $configService->saveConfig([
            'provider' => 'local',
            'provider_settings' => [
                'base_url' => 'http://localhost:11434/v1',
                'model' => 'localLLM',
                'api_key' => '',
                'max_tokens' => 2048
            ],
            'cache_ttl' => 900,
            'verify_ssl' => 1
        ]);

        // Assert
        $this->assertTrue($saved);

        // Act
        $config = $configService->getConfig();

        // Assert
        $this->assertSame('localLLM', $config['provider_settings']['model']);
        $this->assertSame('private-token', $config['provider_settings']['api_key']);
        $this->assertSame('2048', $config['provider_settings']['max_tokens']);
        $this->assertSame(900, $config['cache_ttl']);
    }

    public function testProviderSecretsAreMaskedFromDefinitions(): void
    {
        // Arrange
        $configService = new ConfigService();

        // Act
        $masked = $configService->maskProviderSettings('local', [
            'api_key' => 'local-secret',
            'model' => 'localLLM'
        ]);

        // Assert
        $this->assertSame('', $masked['settings']['api_key']);
        $this->assertSame('loca****cret', $masked['masks']['api_key']);
        $this->assertSame('localLLM', $masked['settings']['model']);
    }

    public function testMaskApiKey(): void
    {
        // Arrange
        $configService = new ConfigService();

        // Act
        $emptyKey = $configService->maskApiKey('');
        $shortKey = $configService->maskApiKey('1234');
        $fullKey = $configService->maskApiKey('abcd1234wxyz');

        // Assert
        $this->assertSame('', $emptyKey);
        $this->assertSame('****', $shortKey);
        $this->assertSame('abcd****wxyz', $fullKey);
    }
}

class InMemoryConfigService extends ConfigService
{
    private $shared = [];
    private $settings = [];

    protected function query(string $sql, array $binds = [])
    {
        if (strpos($sql, 'SELECT provider, cache_ttl, verify_ssl') !== false) {
            return $this->shared;
        }
        if (preg_match('/SELECT ([a-z_]+) FROM module_chart_summary_config/', $sql, $matches)) {
            return isset($this->shared[$matches[1]]) ? [$matches[1] => $this->shared[$matches[1]]] : [];
        }
        return [];
    }

    protected function statement(string $sql, array $binds = [])
    {
        if (strpos($sql, 'SELECT setting_key, setting_value') === 0) {
            $provider = $binds[0];
            $rows = [];
            foreach ($this->settings[$provider] ?? [] as $key => $value) {
                $rows[] = ['setting_key' => $key, 'setting_value' => $value];
            }
            return (object) ['rows' => $rows, 'index' => 0];
        }
        if (strpos($sql, 'INSERT INTO module_chart_summary_config') === 0) {
            $this->shared = [
                'provider' => $binds[1],
                'cache_ttl' => $binds[2],
                'verify_ssl' => $binds[3]
            ];
        } elseif (strpos($sql, 'INSERT INTO module_chart_summary_provider_settings') === 0) {
            $this->settings[$binds[0]][$binds[1]] = $binds[2];
        }
        return true;
    }

    protected function fetchArray($result)
    {
        if ($result->index >= count($result->rows)) {
            return false;
        }
        return $result->rows[$result->index++];
    }
}
