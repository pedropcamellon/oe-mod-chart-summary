<?php

/**
 * @license GPL-3.0-only
 */

namespace OpenEMR\Modules\ChartSummary\Tests;

use OpenEMR\Modules\ChartSummary\Services\ConfigService;
use OpenEMR\Modules\ChartSummary\Services\OpenAIService;
use OpenEMR\Modules\ChartSummary\Models\PatientChartData;
use OpenEMR\Modules\ChartSummary\Models\SummaryResult;
use OpenEMR\Modules\ChartSummary\Services\Providers\AbstractSummaryProvider;
use OpenEMR\Modules\ChartSummary\Services\Providers\LocalOpenAIProvider;
use OpenEMR\Modules\ChartSummary\Services\Providers\ProviderFactory;
use OpenEMR\Modules\ChartSummary\Services\Providers\ProviderRegistry;
use OpenEMR\Modules\ChartSummary\Services\Providers\ProviderSetting;
use PHPUnit\Framework\TestCase;

class ProviderFactoryTest extends TestCase
{
    public function testSelectsConfiguredProvider(): void
    {
        // Arrange
        $localConfig = $this->createMock(ConfigService::class);
        $localConfig->method('getConfig')->willReturn(['provider' => 'local']);

        // Act
        $localProvider = ProviderFactory::create($localConfig);

        // Assert
        $this->assertInstanceOf(LocalOpenAIProvider::class, $localProvider);

        // Arrange
        $openAiConfig = $this->createMock(ConfigService::class);
        $openAiConfig->method('getConfig')->willReturn(['provider' => 'openai']);

        // Act
        $openAiProvider = ProviderFactory::create($openAiConfig);

        // Assert
        $this->assertInstanceOf(OpenAIService::class, $openAiProvider);
    }

    public function testUnknownProviderHasClearError(): void
    {
        // Arrange
        $configService = $this->createMock(ConfigService::class);

        // Assert
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported summary provider: missing');

        // Act
        ProviderFactory::create($configService, ['provider' => 'missing']);
    }

    public function testFakeProviderCanBeRegisteredWithoutChangingConfigOrController(): void
    {
        // Arrange
        $registry = new ProviderRegistry(false);
        $registry->register(FakeSummaryProvider::class);
        $configService = $this->createMock(ConfigService::class);

        // Act
        $provider = ProviderFactory::create($configService, ['provider' => 'fake'], $registry);

        // Assert
        $this->assertInstanceOf(FakeSummaryProvider::class, $provider);
        $this->assertSame(['fake'], $registry->ids());
        $this->assertSame('fake', FakeSummaryProvider::getId());
        $this->assertSame(
            'token',
            $registry->definitions()['fake']->findSettingByKey('token')->getKey()
        );
    }

    public function testValidationRetainsRequiredSettingErrorMessage(): void
    {
        $provider = new FakeSummaryProvider();

        $this->assertSame(['Token is required'], $provider->validateSettings(['token' => '']));
        $this->assertSame(['Token must be text'], $provider->validateSettings(['token' => 123]));
    }
}

class FakeSummaryProvider extends AbstractSummaryProvider
{
    public function __construct(?ConfigService $configService = null, array $overrides = [])
    {
    }

    public static function getId(): string
    {
        return 'fake';
    }

    public static function getLabel(): string
    {
        return 'Fake provider';
    }

    public static function getSettingDefinitions(): array
    {
        return [new ProviderSetting('token', 'Token', 'secret', true)];
    }

    public function testConnection(): array
    {
        return ['success' => true, 'message' => 'connected'];
    }

    public function generatePatientSummary(
        PatientChartData $patientData,
        ?string $providerSpecialty,
        string $timeframe,
        array $options = []
    ): SummaryResult {
        return SummaryResult::success('');
    }
}
