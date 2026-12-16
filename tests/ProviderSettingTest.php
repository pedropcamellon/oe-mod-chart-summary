<?php

/**
 * @license GPL-3.0-only
 */

namespace OpenEMR\Modules\ChartSummary\Tests;

use OpenEMR\Modules\ChartSummary\Services\Providers\ProviderDefinition;
use OpenEMR\Modules\ChartSummary\Services\Providers\ProviderSetting;
use PHPUnit\Framework\TestCase;

class ProviderSettingTest extends TestCase
{
    public function testTypedGettersReturnSettingValues(): void
    {
        $providerSetting = new ProviderSetting(
            'endpoint',
            'Endpoint URL',
            ProviderSetting::TYPE_URL,
            true,
            'https://example.test',
            'https://',
            'Provider endpoint',
            120,
            1,
            10
        );

        $this->assertSame('endpoint', $providerSetting->getKey());
        $this->assertSame('Endpoint URL', $providerSetting->getDisplayLabel());
        $this->assertSame(ProviderSetting::TYPE_URL, $providerSetting->getType());
        $this->assertTrue($providerSetting->isRequired());
        $this->assertSame('https://example.test', $providerSetting->getDefaultValue());
        $this->assertSame('https://', $providerSetting->getPlaceholderText());
        $this->assertSame('Provider endpoint', $providerSetting->getHelpText());
        $this->assertSame(120, $providerSetting->getMaximumLength());
        $this->assertSame(1, $providerSetting->getMinimumValue());
        $this->assertSame(10, $providerSetting->getMaximumValue());
        $this->assertFalse($providerSetting->isSecret());
        $this->assertTrue((new ProviderSetting('token', 'Token', ProviderSetting::TYPE_SECRET))->isSecret());
        $this->assertNull((new ProviderSetting('note', 'Note'))->getMaximumLength());
    }

    public function testUnsupportedTypeThrowsInvalidArgumentException(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported provider setting type: unsupported');

        new ProviderSetting('field', 'Field', 'unsupported');
    }

    public function testEmptyKeyThrowsInvalidArgumentException(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Provider setting key cannot be empty');

        new ProviderSetting('  ', 'Field');
    }

    public function testProviderDefinitionFindsSettingByKey(): void
    {
        $providerSetting = new ProviderSetting('api_key', 'API key', ProviderSetting::TYPE_SECRET);
        $providerDefinition = new ProviderDefinition('example', 'Example provider', [$providerSetting]);

        $this->assertSame('example', $providerDefinition->getId());
        $this->assertSame('Example provider', $providerDefinition->getDisplayLabel());
        $this->assertSame([$providerSetting], $providerDefinition->getSettings());
        $this->assertSame($providerSetting, $providerDefinition->findSettingByKey('api_key'));
        $this->assertNull($providerDefinition->findSettingByKey('missing'));
    }
}
