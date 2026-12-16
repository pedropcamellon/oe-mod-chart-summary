<?php

/**
 * @license GPL-3.0-only
 */

namespace OpenEMR\Modules\ChartSummary\Services\Providers;

use GuzzleHttp\Exception\ConnectException;
use OpenEMR\Modules\ChartSummary\Services\OpenAIService;
use OpenEMR\Modules\ChartSummary\Services\Providers\ProviderSetting;

class LocalOpenAIProvider extends OpenAIService
{
    public const DEFAULT_BASE_URL = 'http://localhost:11434/v1';

    public static function getId(): string
    {
        return 'local';
    }

    public static function getLabel(): string
    {
        return 'Local OpenAI-compatible server';
    }

    public static function getSettingDefinitions(): array
    {
        return [
            new ProviderSetting(
                'base_url',
                'Local server base URL',
                'url',
                true,
                self::DEFAULT_BASE_URL,
                'http://localhost:11434/v1',
                'Use the OpenAI-compatible API base URL, including /v1. Common defaults: Ollama http://localhost:11434/v1, vLLM http://localhost:8000/v1, and LM Studio http://localhost:1234/v1.'
            ),
            new ProviderSetting(
                'model',
                'Local model name',
                'text',
                true,
                '',
                'Qwen/Qwen2.5-7B-Instruct',
                'For vLLM, use the value configured by --served-model-name, or the Hugging Face model ID if no served name is set.'
            ),
            new ProviderSetting(
                'api_key',
                'Local API key (optional)',
                'secret',
                false,
                '',
                '',
                'Required only when the local server is configured to require an API key.'
            ),
            new ProviderSetting(
                'max_tokens',
                'Maximum response tokens',
                'number',
                false,
                1800,
                '',
                'Prompt tokens plus this response limit must fit within the model context. For vLLM, the context size is set with --max-model-len.',
                null,
                1,
                32768
            )
        ];
    }

    protected function getRequestTimeout(): int
    {
        return 180;
    }

    protected function getApiKey(array $config): string
    {
        return (string) ($config['provider_settings']['api_key'] ?? '');
    }

    protected function getModel(array $config): string
    {
        return trim((string) ($config['provider_settings']['model'] ?? ''));
    }

    protected function getApiUrl(array $config): string
    {
        $baseUrl = rtrim((string) ($config['provider_settings']['base_url'] ?? self::DEFAULT_BASE_URL), '/');
        return $baseUrl . '/chat/completions';
    }

    protected function getDefaultMaxTokens(array $config): int
    {
        return (int) ($config['provider_settings']['max_tokens'] ?? self::DEFAULT_MAX_TOKENS);
    }

    protected function getProviderName(): string
    {
        return 'local model server';
    }

    protected function getApiLabel(): string
    {
        return 'local model server';
    }

    protected function requiresApiKey(): bool
    {
        return false;
    }

    protected function getConnectionFailureMessage(): ?string
    {
        return 'The local AI service is unavailable. Start the local AI server and check that its configured base URL is reachable from OpenEMR.';
    }

    protected function preflightConnectionTest(array $config): ?array
    {
        $baseUrl = rtrim((string) ($config['provider_settings']['base_url'] ?? self::DEFAULT_BASE_URL), '/');

        try {
            $response = $this->client->request('GET', $baseUrl . '/models', [
                'headers' => $this->getRequestHeaders($config)
            ]);
        } catch (ConnectException $e) {
            throw $e;
        } catch (\GuzzleHttp\Exception\RequestException $e) {
            $statusCode = $e->hasResponse() ? $e->getResponse()->getStatusCode() : 0;
            if ($statusCode === 404) {
                return null;
            }

            $responseBody = $e->hasResponse() ? $e->getResponse()->getBody()->getContents() : '';
            $errorData = json_decode($responseBody, true);
            $errorMessage = is_array($errorData) && isset($errorData['error']['message'])
                && is_string($errorData['error']['message'])
                ? $errorData['error']['message']
                : '';
            error_log(
                'Local AI connection preflight failed (HTTP ' . $statusCode . ')'
            );
            return [
                'success' => false,
                'message' => 'Failed to connect to ' . $this->getApiLabel() . ': '
                    . $this->formatApiErrorMessage($statusCode, $errorMessage)
            ];
        } catch (\Exception $e) {
            error_log('Local AI connection preflight failed (' . get_class($e) . ')');
            return [
                'success' => false,
                'message' => 'Unable to test the local AI connection. Check the server settings and try again.'
            ];
        }

        if ($response->getStatusCode() !== 200) {
            return [
                'success' => false,
                'message' => 'Unexpected response from ' . $this->getApiLabel() . ': ' . $response->getStatusCode()
            ];
        }

        $body = json_decode($response->getBody()->getContents(), true);
        $models = [];
        $availableModels = isset($body['data']) && is_array($body['data']) ? $body['data'] : [];
        foreach ($availableModels as $model) {
            if (isset($model['id']) && is_string($model['id'])) {
                $models[] = $model['id'];
            }
        }

        $configuredModel = $this->getModel($config);
        if (in_array($configuredModel, $models, true)) {
            return [
                'success' => true,
                'message' => 'Successfully connected to ' . $this->getApiLabel() . ' with model ' . $configuredModel
            ];
        }

        return [
            'success' => false,
            'message' => 'Configured model is not served by the local AI server. Check the configured model name.'
        ];
    }

    protected function formatApiErrorMessage(int $statusCode, string $message): string
    {
        if ($statusCode === 400 && stripos($message, 'maximum context length') !== false) {
            return 'The request exceeds the model context length. Choose a shorter timeframe or a model with a larger context.';
        }

        if ($statusCode === 401 || $statusCode === 403) {
            return 'The local AI server rejected the configured credentials. Check the API key and try again.';
        }

        if ($statusCode === 404) {
            return 'The local AI server could not find the configured endpoint or model. Check the server URL and model name.';
        }

        return 'The local AI server rejected the request. Check its configuration and try again.';
    }

    protected function getErrorLogMessage(string $message): string
    {
        return 'Request failed';
    }
}
