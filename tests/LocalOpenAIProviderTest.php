<?php

/**
 * @license GPL-3.0-only
 */

namespace OpenEMR\Modules\ChartSummary\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use OpenEMR\Modules\ChartSummary\Services\ConfigService;
use OpenEMR\Modules\ChartSummary\Services\OpenAIService;
use OpenEMR\Modules\ChartSummary\Services\Providers\LocalOpenAIProvider;
use OpenEMR\Modules\ChartSummary\Models\PatientChartData;
use PHPUnit\Framework\TestCase;

class LocalOpenAIProviderTest extends TestCase
{
    public function testLocalProviderUsesLongerRequestTimeout(): void
    {
        // Arrange
        $provider = new class ($this->configService()) extends LocalOpenAIProvider {
            protected function preflightConnectionTest(array $config): ?array
            {
                return ['success' => true, 'timeout' => $this->client->getConfig('timeout')];
            }
        };

        // Act
        $result = $provider->testConnection();

        // Assert
        $this->assertSame(['success' => true, 'timeout' => 180], $result);
    }

    public function testSummaryUsesConfiguredModelBearerKeyAndDeidentifiedPrompt(): void
    {
        // Arrange
        $history = [];
        $client = $this->createClient([
            new Response(200, [], json_encode([
                'choices' => [['message' => ['content' => 'Local summary response']]]
            ]))
        ], $history);
        $provider = new LocalOpenAIProvider(
            $this->configService(['provider_settings' => [
                'api_key' => 'local-secret',
                'base_url' => 'http://localhost:11434/v1',
                'model' => 'localLLM',
                'max_tokens' => 1800
            ]]),
            [],
            $client
        );

        // Act
        $result = $provider->generatePatientSummary(PatientChartData::fromArray([
            'demographics' => [
                'fname' => 'PrivateName',
                'lname' => 'Patient',
                'age' => 46,
                'sex' => 'F'
            ],
            'problems' => [['title' => 'Hypertension']]
        ]), 'Cardiology', '6 months');

        // Assert
        $this->assertTrue($result->isSuccessful());
        $this->assertSame('Local summary response', $result->getSummary());
        $this->assertSame(
            'http://localhost:11434/v1/chat/completions',
            (string) $history[0]['request']->getUri()
        );
        $this->assertSame('Bearer local-secret', $history[0]['request']->getHeaderLine('Authorization'));
        $payload = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('localLLM', $payload['model']);
        $this->assertStringNotContainsString('PrivateName', json_encode($payload['messages']));
        $this->assertStringContainsString('Markdown only', json_encode($payload['messages']));
        $this->assertStringContainsString('not HTML', json_encode($payload['messages']));
    }

    public function testConnectionAllowsNoApiKey(): void
    {
        // Arrange
        $history = [];
        $provider = new LocalOpenAIProvider(
            $this->configService(['provider_settings' => [
                'api_key' => '',
                'base_url' => 'http://localhost:11434/v1',
                'model' => 'localLLM',
                'max_tokens' => 1800
            ]]),
            [],
            $this->createClient([
                new Response(200, [], json_encode(['data' => [['id' => 'localLLM']]]))
            ], $history)
        );

        // Act
        $result = $provider->testConnection();

        // Assert
        $this->assertTrue($result['success']);
        $this->assertSame('', $history[0]['request']->getHeaderLine('Authorization'));
        $this->assertSame('GET', $history[0]['request']->getMethod());
        $this->assertSame('http://localhost:11434/v1/models', (string) $history[0]['request']->getUri());
    }

    public function testConnectionReportsServedModelsWhenConfiguredModelIsMissing(): void
    {
        // Arrange
        $history = [];
        $provider = new LocalOpenAIProvider(
            $this->configService(['provider_settings' => ['model' => 'missing-model']]),
            [],
            $this->createClient([
                new Response(200, [], json_encode([
                    'data' => [['id' => 'localLLM'], ['id' => 'qwen2.5']]
                ]))
            ], $history)
        );

        // Act
        $result = $provider->testConnection();

        // Assert
        $this->assertFalse($result['success']);
        $this->assertStringContainsString('configured model name', $result['message']);
        $this->assertCount(1, $history);
        $this->assertSame('GET', $history[0]['request']->getMethod());
    }

    public function testConnectionFallsBackToChatRequestWhenModelsEndpointIsNotFound(): void
    {
        // Arrange
        $history = [];
        $provider = new LocalOpenAIProvider(
            $this->configService(),
            [],
            $this->createClient([
                new Response(404, [], json_encode(['error' => ['message' => 'Models endpoint unavailable']])),
                new Response(200, [], '{}')
            ], $history)
        );

        // Act
        $result = $provider->testConnection();

        // Assert
        $this->assertTrue($result['success']);
        $this->assertCount(2, $history);
        $this->assertSame('GET', $history[0]['request']->getMethod());
        $this->assertSame('POST', $history[1]['request']->getMethod());
        $this->assertSame(
            'localLLM',
            json_decode((string) $history[1]['request']->getBody(), true)['model']
        );
    }

    public function testFallbackShowsServerMessageForUnknownModel(): void
    {
        // Arrange
        $history = [];
        $provider = new LocalOpenAIProvider(
            $this->configService(),
            [],
            $this->createClient([
                new Response(404, [], json_encode(['error' => ['message' => 'Models endpoint unavailable']])),
                new Response(404, [], json_encode(['error' => ['message' => 'The model does not exist']]))
            ], $history)
        );

        // Act
        $result = $provider->testConnection();

        // Assert
        $this->assertFalse($result['success']);
        $this->assertStringContainsString('could not find the configured endpoint or model', $result['message']);
    }

    /**
     * @dataProvider localConnectionFailurePaths
     */
    public function testLocalConnectionFailureOffersActionableHelp(string $path): void
    {
        $history = [];
        $responses = [];
        if ($path === 'fallback') {
            $responses[] = new Response(404);
        }
        $responses[] = new ConnectException(
            'cURL error 7: private endpoint and secret',
            new Request('POST', 'http://localhost:11434/v1')
        );
        $provider = new LocalOpenAIProvider($this->configService(), [], $this->createClient($responses, $history));

        if ($path === 'summary') {
            $result = $provider->generatePatientSummary(PatientChartData::fromArray([
                'demographics' => ['age' => 46, 'sex' => 'F']
            ]), null, '6 months');
            $this->assertFalse($result->isSuccessful());
            $message = $result->getMessage();
        } else {
            $result = $provider->testConnection();
            $this->assertFalse($result['success']);
            $message = $result['message'];
        }

        $this->assertSame(
            'The local AI service is unavailable. Start the local AI server and check that its configured base URL is reachable from OpenEMR.',
            $message
        );
        $this->assertCount($path === 'fallback' ? 2 : 1, $history);
        $this->assertSame($path === 'preflight' ? 'GET' : 'POST', $history[count($history) - 1]['request']->getMethod());
    }

    public static function localConnectionFailurePaths(): array
    {
        return [
            'summary' => ['summary'],
            'models preflight' => ['preflight'],
            'chat fallback' => ['fallback']
        ];
    }

    public function testOpenAIConnectionFailuresKeepExistingMessages(): void
    {
        $history = [];
        $config = $this->configService(['provider_settings' => ['api_key' => 'key']]);
        $exception = new ConnectException('connection failed', new Request('POST', 'https://api.openai.com'));
        $provider = new OpenAIService($config, [], $this->createClient([$exception], $history));
        $this->assertSame(
            [
                'success' => false,
                'message' => 'Unable to reach the configured provider. Check the connection settings and try again.'
            ],
            $provider->testConnection()
        );

        $history = [];
        $provider = new OpenAIService($config, [], $this->createClient([$exception], $history));
        $result = $provider->generatePatientSummary(PatientChartData::fromArray([
            'demographics' => ['age' => 46, 'sex' => 'F']
        ]), null, '6 months');
        $this->assertFalse($result->isSuccessful());
        $this->assertSame(
            'Unable to reach the configured provider. Check the connection settings and try again.',
            $result->getMessage()
        );
    }

    public function testOtherExceptionsKeepExistingMessages(): void
    {
        $history = [];
        $provider = new LocalOpenAIProvider(
            $this->configService(),
            [],
            $this->createClient([new \RuntimeException('other failure')], $history)
        );
        $this->assertSame(
            [
                'success' => false,
                'message' => 'Unable to test the local AI connection. Check the server settings and try again.'
            ],
            $provider->testConnection()
        );

        $history = [];
        $provider = new LocalOpenAIProvider(
            $this->configService(),
            [],
            $this->createClient([new \RuntimeException('other failure')], $history)
        );
        $result = $provider->generatePatientSummary(PatientChartData::fromArray([
            'demographics' => ['age' => 46, 'sex' => 'F']
        ]), null, '6 months');
        $this->assertFalse($result->isSuccessful());
        $this->assertSame(
            'Unable to complete the provider request. Please try again.',
            $result->getMessage()
        );
    }

    public function testConnectionShowsServerMessageForInvalidApiKey(): void
    {
        // Arrange
        $history = [];
        $provider = new LocalOpenAIProvider(
            $this->configService(['provider_settings' => ['api_key' => 'bad-key']]),
            [],
            $this->createClient([
                new Response(401, [], json_encode(['error' => ['message' => 'Invalid API key']]))
            ], $history)
        );

        // Act
        $result = $provider->testConnection();

        // Assert
        $this->assertFalse($result['success']);
        $this->assertStringContainsString('rejected the configured credentials', $result['message']);
    }

    public function testContextLengthErrorSuggestsShorterTimeframeOrLargerContext(): void
    {
        // Arrange
        $history = [];
        $provider = new LocalOpenAIProvider(
            $this->configService(),
            [],
            $this->createClient([
                new Response(400, [], json_encode([
                    'error' => ['message' => 'This model maximum context length is 8192 tokens']
                ]))
            ], $history)
        );

        // Act
        $result = $provider->generatePatientSummary(PatientChartData::fromArray([
            'demographics' => ['age' => 46, 'sex' => 'F'],
            'problems' => [['title' => 'Hypertension']]
        ]), 'Cardiology', '6 months');

        // Assert
        $this->assertFalse($result->isSuccessful());
        $this->assertStringContainsString('Choose a shorter timeframe', $result->getMessage());
        $this->assertStringContainsString('model with a larger context', $result->getMessage());
    }

    public function testMaxTokensSettingValidatesConfiguredRange(): void
    {
        // Arrange
        $provider = new LocalOpenAIProvider($this->configService());

        // Act
        $settings = LocalOpenAIProvider::getSettingDefinitions();
        $validSettings = $provider->validateSettings([
            'base_url' => 'http://localhost:11434/v1',
            'model' => 'localLLM',
            'max_tokens' => 32768
        ]);
        $highTokenSettings = $provider->validateSettings([
            'base_url' => 'http://localhost:11434/v1',
            'model' => 'localLLM',
            'max_tokens' => 32769
        ]);
        $zeroTokenSettings = $provider->validateSettings([
            'base_url' => 'http://localhost:11434/v1',
            'model' => 'localLLM',
            'max_tokens' => 0
        ]);

        // Assert
        $this->assertSame([], $validSettings);
        $this->assertNotEmpty($highTokenSettings);
        $this->assertNotEmpty($zeroTokenSettings);
        $this->assertStringContainsString('http://localhost:8000/v1', $settings[0]->getHelpText());
        $this->assertSame('Qwen/Qwen2.5-7B-Instruct', $settings[1]->getPlaceholderText());
        $this->assertStringContainsString('--served-model-name', $settings[1]->getHelpText());
        $this->assertStringContainsString('--max-model-len', $settings[3]->getHelpText());
    }

    private function configService(array $overrides = []): ConfigService
    {
        return new class ($overrides) extends ConfigService {
            private $config;

            public function __construct(array $overrides)
            {
                $this->config = array_merge([
                    'provider' => 'local',
                    'provider_settings' => [
                        'api_key' => '',
                        'model' => 'localLLM',
                        'base_url' => 'http://localhost:11434/v1',
                        'max_tokens' => 1800
                    ],
                    'verify_ssl' => 1,
                    'cache_ttl' => 3600
                ], $overrides);
                if (isset($overrides['provider_settings'])) {
                    $this->config['provider_settings'] = array_merge(
                        [
                            'api_key' => '',
                            'model' => 'localLLM',
                            'base_url' => 'http://localhost:11434/v1',
                            'max_tokens' => 1800
                        ],
                        $overrides['provider_settings']
                    );
                }
            }

            public function getConfig(): array
            {
                return $this->config;
            }
        };
    }

    private function createClient(array $responses, array &$history): ClientInterface
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($history));
        return new Client(['handler' => $stack]);
    }
}
