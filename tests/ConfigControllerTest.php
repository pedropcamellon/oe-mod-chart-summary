<?php

namespace OpenEMR\Modules\ChartSummary\Tests;

use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Core\MockTwigEnvironment;
use OpenEMR\Modules\ChartSummary\Controllers\ConfigController;
use OpenEMR\Modules\ChartSummary\Routes;
use OpenEMR\Modules\ChartSummary\Services\ConfigService;
use OpenEMR\Modules\ChartSummary\Services\OpenAIService;
use PHPUnit\Framework\TestCase;

class ConfigControllerTest extends TestCase
{
    private ConfigController $configController;
    private $configService;
    private $openAIService;
    private $originalPost;
    private $originalGet;
    private $originalAcl;

    protected function setUp(): void
    {
        $this->originalPost = $_POST;
        $this->originalGet = $_GET;
        $this->originalAcl = AclMain::$allow;
        $_POST = [];
        $_GET = [];
        AclMain::$allow = true;
        $this->configService = $this->createMock(ConfigService::class);
        $this->configService->method('maskProviderSettings')->willReturnCallback(
            static function ($providerId, array $settings): array {
                return (new ConfigService())->maskProviderSettings($providerId, $settings);
            }
        );
        $this->openAIService = $this->createMock(OpenAIService::class);
        $this->configController = new ConfigController($this->configService, $this->openAIService);
    }

    protected function tearDown(): void
    {
        $_POST = $this->originalPost;
        $_GET = $this->originalGet;
        AclMain::$allow = $this->originalAcl;
        MockTwigEnvironment::$captureRender = false;
        MockTwigEnvironment::$lastRender = null;
    }

    public function testRenderPassesMaskedSettingsAndActionsToTemplate(): void
    {
        // Arrange
        $this->configService->expects($this->once())
            ->method('getConfig')
            ->willReturn([
                'provider_settings' => [
                    'base_url' => 'http://localhost:11434/v1',
                    'model' => 'llama',
                    'api_key' => 'abcdefghijkl'
                ],
                'provider' => 'local',
                'cache_ttl' => 3600,
                'verify_ssl' => 1
            ]);
        $this->configService->expects($this->once())
            ->method('getProviderSettings')
            ->with('openai')
            ->willReturn(['api_key' => 'mnopqrstuvwx', 'model' => 'cloud-model']);

        MockTwigEnvironment::$lastRender = null;
        MockTwigEnvironment::$captureRender = true;

        // Act
        $html = $this->configController->render();

        // Assert
        $this->assertSame('<div>Mock Template: config.html.twig</div>', $html);
        $this->assertSame('config.html.twig', MockTwigEnvironment::$lastRender['template']);
        $renderedVariables = MockTwigEnvironment::$lastRender['variables'];
        $this->assertSame('test_csrf_token', $renderedVariables['csrf_token']);
        $this->assertSame('local', $renderedVariables['config']['provider']);
        $this->assertSame('llama', $renderedVariables['config']['provider_settings']['model']);
        $this->assertSame('', $renderedVariables['config']['provider_settings']['api_key']);
        $this->assertSame('', $renderedVariables['provider_settings']['local']['api_key']);
        $this->assertSame('', $renderedVariables['provider_settings']['openai']['api_key']);
        $this->assertSame('abcd****ijkl', $renderedVariables['secret_masks']['local']['api_key']);
        $this->assertSame('mnop****uvwx', $renderedVariables['secret_masks']['openai']['api_key']);
        $this->assertContains('local', $renderedVariables['available_providers']);
        $this->assertContains('openai', $renderedVariables['available_providers']);
        $this->assertArrayHasKey('local', $renderedVariables['provider_definitions']);
        $this->assertArrayHasKey('openai', $renderedVariables['provider_definitions']);
        $this->assertSame(Routes::getActionUrl('save-config'), $renderedVariables['saveConfigUrl']);
        $this->assertSame(Routes::getActionUrl('test-connection'), $renderedVariables['testConnectionUrl']);
        $this->assertSame(Routes::getActionUrl('home'), $renderedVariables['dashboardUrl']);
        $this->assertStringNotContainsString('abcdefghijkl', json_encode($renderedVariables));
        $this->assertStringNotContainsString('mnopqrstuvwx', json_encode($renderedVariables));
    }

    public function testSaveRejectsUnauthorizedAndInvalidCsrfRequests(): void
    {
        // Arrange
        $this->configService->expects($this->never())->method('saveConfig');
        $this->configService->expects($this->never())->method('getProviderSettings');
        $_POST = ['csrf_token' => 'valid_token'];
        AclMain::$allow = false;

        // Act
        $result = $this->configController->saveConfig();

        // Assert
        $this->assertSame(
            ['success' => false, 'message' => 'Administrator access required'],
            $result
        );

        // Arrange
        AclMain::$allow = true;
        $_POST['csrf_token'] = 'invalid_token';

        // Act
        $result = $this->configController->saveConfig();

        // Assert
        $this->assertSame(
            ['success' => false, 'message' => 'Invalid CSRF token'],
            $result
        );
    }

    public function testSaveMergesSettingsAndPreservesEmptySecret(): void
    {
        // Arrange
        $_POST = [
            'provider' => 'openai',
            'provider_settings' => [
                'openai' => ['api_key' => ' ', 'model' => ' new-model ', 'unexpected' => 'ignored'],
                'local' => ['model' => 'ignored']
            ],
            'cache_ttl' => '7200',
            'verify_ssl' => '1',
            'csrf_token' => 'valid_token'
        ];
        $expected = [
            'provider' => 'openai',
            'provider_settings' => ['api_key' => 'saved-secret', 'model' => 'new-model'],
            'cache_ttl' => 7200,
            'verify_ssl' => 1
        ];
        $this->configService->expects($this->once())->method('getProviderSettings')
            ->with('openai')->willReturn(['api_key' => 'saved-secret', 'model' => 'old-model']);
        $this->configService->expects($this->once())->method('validateConfig')->with($expected)->willReturn(true);
        $this->configService->expects($this->once())->method('saveConfig')->with($expected)->willReturn(true);

        // Act
        $result = $this->configController->saveConfig();

        // Assert
        $this->assertSame(
            ['success' => true, 'message' => 'Configuration saved successfully'],
            $result
        );
    }

    public function testSaveRejectsInvalidProviderAndInvalidSettings(): void
    {
        // Arrange
        $this->configService->expects($this->never())->method('saveConfig');
        $_POST = ['csrf_token' => 'valid_token', 'provider' => 'unknown'];

        // Act
        $result = $this->configController->saveConfig();

        // Assert
        $this->assertSame(
            ['success' => false, 'message' => 'Invalid provider selected'],
            $result
        );

        // Arrange
        $_POST['provider'] = 'openai';
        $this->configService->expects($this->once())->method('validateConfig')->willReturn(false);

        // Act
        $result = $this->configController->saveConfig();

        // Assert
        $this->assertSame(
            ['success' => false, 'message' => 'The selected provider settings are incomplete or invalid'],
            $result
        );
    }

    public function testConnectionRejectsUnauthorizedAndInvalidCsrfRequests(): void
    {
        // Arrange
        $this->configService->expects($this->never())->method('getConfig');
        $this->openAIService->expects($this->never())->method('testConnection');
        $_POST = ['csrf_token' => 'valid_token'];
        AclMain::$allow = false;

        // Act
        $result = $this->configController->testConnection();

        // Assert
        $this->assertSame(
            ['success' => false, 'message' => 'Administrator access required'],
            $result
        );

        // Arrange
        AclMain::$allow = true;
        $_POST['csrf_token'] = 'invalid_token';

        // Act
        $result = $this->configController->testConnection();

        // Assert
        $this->assertSame(
            ['success' => false, 'message' => 'Invalid CSRF token'],
            $result
        );
    }

    public function testConnectionUsesPostedSettingsAndReturnsProviderResult(): void
    {
        // Arrange
        $_POST = [
            'csrf_token_form' => 'valid_token',
            'provider' => 'openai',
            'provider_settings' => ['openai' => ['api_key' => '', 'model' => ' test-model ']]
        ];
        $this->configService->method('getConfig')->willReturn(['provider' => 'local']);
        $this->configService->method('getProviderSettings')
            ->with('openai')->willReturn(['api_key' => 'saved-secret', 'model' => 'old-model']);
        $this->configService->expects($this->once())->method('isConfigured')->with([
            'provider' => 'openai',
            'provider_settings' => ['api_key' => 'saved-secret', 'model' => 'test-model'],
            'verify_ssl' => 0
        ])->willReturn(true);
        $result = ['success' => false, 'message' => 'Provider unavailable'];
        $this->openAIService->expects($this->once())->method('testConnection')->willReturn($result);

        // Act
        $response = $this->configController->testConnection();

        // Assert
        $this->assertSame($result, $response);
    }

    public function testConnectionDoesNotCallProviderForInvalidSettings(): void
    {
        // Arrange
        $_GET = ['csrf_token' => 'valid_token'];
        $this->configService->method('getConfig')->willReturn(['provider' => 'local']);
        $this->configService->expects($this->once())->method('isConfigured')->willReturn(false);
        $this->openAIService->expects($this->never())->method('testConnection');

        // Act
        $result = $this->configController->testConnection();

        // Assert
        $this->assertSame(
            ['success' => false, 'message' => 'The selected provider configuration is incomplete or invalid'],
            $result
        );
    }

    public function testConnectionExceptionReturnsOnlyGenericMessage(): void
    {
        $_POST = [
            'csrf_token' => 'valid_token',
            'provider' => 'openai',
            'provider_settings' => ['openai' => ['api_key' => 'configured-key', 'model' => 'test-model']]
        ];
        $this->configService->method('getConfig')->willReturn(['provider' => 'openai']);
        $this->configService->method('getProviderSettings')->with('openai')->willReturn([
            'api_key' => 'configured-key',
            'model' => 'test-model'
        ]);
        $this->configService->method('isConfigured')->willReturn(true);
        $this->openAIService->expects($this->once())
            ->method('testConnection')
            ->willThrowException(new \RuntimeException('private endpoint and API key'));

        $result = $this->configController->testConnection();

        $this->assertSame(
            ['success' => false, 'message' => 'An error occurred. Please try again.'],
            $result
        );
        $this->assertStringNotContainsString('private endpoint', $result['message']);
        $this->assertStringNotContainsString('API key', $result['message']);
    }
}
