<?php

/**
 * OpenEMR Patient Chart Summary - OpenAI Service
 *
 * @package   OpenEMR
 * @link      http://www.open-emr.org
 * @author    Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary\Services;

use OpenEMR\Modules\ChartSummary\Models\PatientChartData;
use OpenEMR\Modules\ChartSummary\Models\SummaryResult;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use OpenEMR\Modules\ChartSummary\Services\Providers\AbstractSummaryProvider;
use OpenEMR\Modules\ChartSummary\Services\Providers\ProviderSetting;
use OpenEMR\Modules\ChartSummary\Services\Providers\SummaryProviderInterface;
use OpenEMR\Modules\ChartSummary\Utilities\PatientDataDeidentifier;

class OpenAIService extends AbstractSummaryProvider implements SummaryProviderInterface
{
    protected ?ClientInterface $client = null;
    private ConfigService $configService;
    private bool $initialized = false;
    /** @var array<string, mixed> */
    protected array $configOverrides = [];

    public const OPENAI_API_URL = 'https://api.openai.com/v1/chat/completions';
    public const DEFAULT_TEMPERATURE = 0.3;
    public const DEFAULT_MAX_TOKENS = 1800;
    public const MAX_RETRIES = 3;

    public static function getId(): string
    {
        return 'openai';
    }

    public static function getLabel(): string
    {
        return 'OpenAI';
    }

    public static function getSettingDefinitions(): array
    {
        return [
            new ProviderSetting('api_key', 'OpenAI API Key', 'secret', true, '', 'sk-...'),
            new ProviderSetting(
                'model',
                'OpenAI Model',
                'text',
                true,
                '',
                'provider-model',
                'Enter the model name from your provider. Test Connection checks it.',
                64
            )
        ];
    }

    /**
     * OpenAIService constructor
     *
     * @param ConfigService $configService Optional config service
     * @param array<string, mixed> $configOverrides
     */
    public function __construct(
        ?ConfigService $configService = null,
        array $configOverrides = [],
        ?ClientInterface $client = null
    ) {
        $this->configService = $configService ?? new ConfigService();
        $this->configOverrides = $configOverrides;
        if ($client !== null) {
            $this->client = $client;
            $this->initialized = true;
        }
    }

    /** @return array<string, mixed> */
    protected function getCurrentConfig(): array
    {
        /** @var array<string, mixed> $storedConfig */
        $storedConfig = $this->configService->getConfig();
        $config = array_merge($storedConfig, $this->configOverrides);
        $config['provider_settings'] = array_merge(
            $storedConfig['provider_settings'] ?? [],
            $this->configOverrides['provider_settings'] ?? []
        );
        return $config;
    }

    /** @param array<string, mixed> $config */
    protected function getApiKey(array $config): string
    {
        return (string) ($config['provider_settings']['api_key'] ?? '');
    }

    /** @param array<string, mixed> $config */
    protected function getModel(array $config): string
    {
        return trim((string) ($config['provider_settings']['model'] ?? ''));
    }

    /** @param array<string, mixed> $config */
    protected function getApiUrl(array $config): string
    {
        return self::OPENAI_API_URL;
    }

    protected function getRequestTimeout(): int
    {
        return 30;
    }

    protected function getConnectTimeout(): int
    {
        return 10;
    }

    /** @param array<string, mixed> $config */
    protected function getDefaultMaxTokens(array $config): int
    {
        return self::DEFAULT_MAX_TOKENS;
    }

    protected function getProviderName(): string
    {
        return 'OpenAI';
    }

    protected function getApiLabel(): string
    {
        return 'OpenAI API';
    }

    protected function requiresApiKey(): bool
    {
        return true;
    }

    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>|null
     */
    protected function preflightConnectionTest(array $config): ?array
    {
        return null;
    }

    protected function formatApiErrorMessage(int $statusCode, string $message): string
    {
        if ($statusCode === 401 || $statusCode === 403) {
            return 'The provider rejected the configured credentials. Check the API key and try again.';
        }
        if ($statusCode === 400 && stripos($message, 'maximum context length') !== false) {
            return 'The request exceeds the model context length. Choose a shorter timeframe or a model with a larger context.';
        }
        if ($statusCode === 429) {
            return 'The provider is rate limiting requests. Please try again later.';
        }
        if ($statusCode >= 500) {
            return 'The provider is temporarily unavailable. Please try again later.';
        }
        return 'The provider rejected the request. Check the configuration and try again.';
    }

    protected function getErrorLogMessage(string $message): string
    {
        return 'Provider request failed';
    }

    protected function getConnectionFailureMessage(): ?string
    {
        return null;
    }

    /**
     * @param array<string, mixed> $config
     * @return array<string, string>
     */
    protected function getRequestHeaders(array $config): array
    {
        $headers = ['Content-Type' => 'application/json'];
        $apiKey = $this->getApiKey($config);
        if ($apiKey !== '') {
            $headers['Authorization'] = 'Bearer ' . $apiKey;
        }

        return $headers;
    }

    /**
     * Initialize the HTTP client with configuration
     *
     * @return bool True if initialization was successful, false otherwise
     */
    private function initializeClient(): bool
    {
        if ($this->initialized) {
            return true;
        }

        try {
            $config = $this->getCurrentConfig();
            $apiKey = $this->getApiKey($config);

            if ($this->requiresApiKey() && $apiKey === '') {
                error_log("OpenAIService::initializeClient - " . $this->getProviderName() . " API key not configured");
                return false;
            }

            $this->client = new Client([
                'timeout' => $this->getRequestTimeout(),
                'connect_timeout' => $this->getConnectTimeout(),
                'headers' => $this->getRequestHeaders($config),
                'verify' => !empty($config['verify_ssl']) ? true : false
            ]);

            $this->initialized = true;
            return true;
        } catch (\Exception $e) {
            error_log(
                'OpenAIService::initializeClient - Failed to initialize client ('
                . get_class($e) . ')'
            );
            return false;
        }
    }

    /**
     * Test the connection to OpenAI API
     *
     * @return array<string, mixed> Result of the connection test
     */
    public function testConnection(): array
    {
        try {
            $config = $this->getCurrentConfig();
            if ($this->requiresApiKey() && $this->getApiKey($config) === '') {
                return ['success' => false, 'message' => $this->getApiLabel() . ' key is not configured'];
            }

            if (!$this->initializeClient()) {
                return ['success' => false, 'message' => 'Failed to initialize ' . $this->getProviderName() . ' client'];
            }

            $preflightResult = $this->preflightConnectionTest($config);
            if ($preflightResult !== null) {
                return $preflightResult;
            }

            // Make a minimal API call to test the connection
            $response = $this->client->request('POST', $this->getApiUrl($config), [
                'headers' => $this->getRequestHeaders($config),
                'json' => [
                    'model' => $this->getModel($config),
                    'messages' => [
                        ['role' => 'user', 'content' => 'Test connection']
                    ],
                    'max_tokens' => 5
                ]
            ]);

            $statusCode = $response->getStatusCode();

            if ($statusCode === 200) {
                return ['success' => true, 'message' => 'Successfully connected to ' . $this->getApiLabel()];
            } else {
                return ['success' => false, 'message' => 'Unexpected response from ' . $this->getApiLabel() . ': ' . $statusCode];
            }
        } catch (ConnectException $e) {
            error_log(
                'OpenAIService::testConnection - ' . $this->getProviderName()
                . ' connection failed (' . get_class($e) . ')'
            );
            return [
                'success' => false,
                'message' => $this->getConnectionFailureMessage()
                    ?? 'Unable to reach the configured provider. Check the connection settings and try again.'
            ];
        } catch (RequestException $e) {
            $statusCode = $e->hasResponse() ? $e->getResponse()->getStatusCode() : 0;
            error_log(
                'OpenAIService::testConnection - ' . $this->getProviderName()
                . ' request failed (HTTP ' . $statusCode . ')'
            );
            return [
                'success' => false,
                'message' => $this->formatApiErrorMessage($statusCode, '')
            ];
        } catch (\Exception $e) {
            error_log(
                'OpenAIService::testConnection - ' . $this->getProviderName()
                . ' connection test failed (' . get_class($e) . ')'
            );
            return [
                'success' => false,
                'message' => 'Unable to test the provider connection. Check the configuration and try again.'
            ];
        }
    }

    /**
     * Generate a patient summary using OpenAI
     *
     * @param PatientChartData $patientData Patient data
     * @param string|null $providerSpecialty Provider specialty
     * @param string $timeframe Time frame for summary
     * @param array<string, mixed> $options Additional options
     * @return SummaryResult Result of the summary generation
     */
    public function generatePatientSummary(
        PatientChartData $patientData,
        ?string $providerSpecialty,
        string $timeframe,
        array $options = []
    ): SummaryResult {
        try {
            // De-identify patient data before sending to OpenAI
            error_log("OpenAIService::generatePatientSummary - De-identifying patient data");
            $deidentifiedData = PatientDataDeidentifier::deidentify($patientData);

            // Verify no PII remains
            $verification = PatientDataDeidentifier::verify($deidentifiedData);
            if (!$verification['safe']) {
                error_log("OpenAIService::generatePatientSummary - De-identification verification failed");
                return SummaryResult::failure('Data de-identification verification failed. Please contact support.');
            }
            error_log("OpenAIService::generatePatientSummary - De-identification verification passed");

            $config = $this->getCurrentConfig();
            if (!$this->initializeClient()) {
                error_log("OpenAIService::generatePatientSummary - Client not initialized");
                return SummaryResult::failure($this->getProviderName() . ' client not properly configured');
            }
            $model = $this->getModel($config);
            $temperature = $options['temperature'] ?? self::DEFAULT_TEMPERATURE;
            $maxTokens = $options['max_tokens'] ?? $this->getDefaultMaxTokens($config);

            // Build the prompt with de-identified data
            $prompt = $this->buildPrompt($deidentifiedData, $providerSpecialty, $timeframe);

            error_log("OpenAIService::generatePatientSummary - Calling " . $this->getProviderName() . " API - model: $model");

            // Call OpenAI API with retry logic
            $result = $this->callOpenAIWithRetry($model, $prompt, $temperature, $maxTokens);

            if ($result['success']) {
                error_log("OpenAIService::generatePatientSummary - Successfully generated summary");
                return SummaryResult::success($result['summary'], date('Y-m-d H:i:s'));
            } else {
                error_log("OpenAIService::generatePatientSummary - Error from " . $this->getProviderName() . " API: " . $this->getErrorLogMessage($result['message'] ?? 'Unknown error'));
                return SummaryResult::failure($result['message'] ?? 'Failed to generate patient summary');
            }
        } catch (\Throwable $e) {
            error_log("OpenAIService::generatePatientSummary - Critical error: " . $this->getErrorLogMessage($e->getMessage()));
            return SummaryResult::failure('Unable to generate the patient summary. Please try again.');
        }
    }

    /**
     * Build the prompt for OpenAI based on patient data, specialty, and timeframe
     *
     * @param PatientChartData $patientData Patient data
     * @param string|null $providerSpecialty Provider specialty
     * @param string $timeframe Time frame for summary
     * @return list<array{role: string, content: string}> Messages array for OpenAI API
     */
    private function buildPrompt(PatientChartData $patientData, $providerSpecialty, $timeframe)
    {
        $patientData = $patientData->toArray();
        $providerSpecialty = $providerSpecialty ?? 'General Medicine';

        // Build context about available data sources
        $dataContext = $this->buildDataSourceContext($patientData);

        // System message with specialty context and data sources
        $systemMessage = "You are a clinical AI assistant helping a " . $providerSpecialty . " provider. " .
                        "Generate a concise, accurate, clinically useful summary of the patient's chart. " .
                        "Use HIPAA-appropriate language. Avoid including patient identifiers. " .
                        "Focus on clinical relevance and actionable insights. " .
                        "Return the summary as Markdown only, using headings, bullet lists, and **bold** emphasis where useful. " .
                        "Do not return HTML, code fences, or scripts.\n\n" .
                        "DATA SOURCES AVAILABLE:\n" . $dataContext;

        // Format patient data into a structured text
        $patientDataText = $this->formatPatientData($patientData, $timeframe);

        // User message with instructions
        $userMessage = "Focus on data from the last $timeframe. " .
                      "Summarize the key problems, medications, allergies, recent diagnostics, recent encounters, clinical trends, and any red flags. " .
                      "Provide actionable next steps or recommendations where appropriate.\n\n" .
                      "Please structure your response with these sections:\n" .
                      "- Problems\n" .
                      "- Medications\n" .
                      "- Allergies\n" .
                      "- Recent Diagnostics\n" .
                      "- Recent Encounters\n" .
                      "- Clinical Trends\n" .
                      "- Assessment & Recommendations\n\n" .
                      "Keep the summary concise (250-500 words). Use Markdown headings, bullet lists, and **bold** text for key terms. " .
                      "Return Markdown only, not HTML.\n\n" .
                      "Patient Data:\n" . $patientDataText;

        return [
            ['role' => 'system', 'content' => $systemMessage],
            ['role' => 'user', 'content' => $userMessage]
        ];
    }

    /**
     * Format patient data into a structured text for the prompt
     *
     * @param array<string, mixed> $patientData Patient data
     * @param string $timeframe Time frame for data
     * @return string Formatted patient data
     */
    private function formatPatientData($patientData, $timeframe)
    {
        $formatted = "";

        // Demographics (no PHI like name, DOB)
        if (!empty($patientData['demographics'])) {
            $demo = $patientData['demographics'];
            $formatted .= "Demographics:\n";
            $formatted .= "- Age: " . ($demo['age'] ?? 'Unknown') . "\n";
            $formatted .= "- Gender: " . ($demo['sex'] ?? 'Unknown') . "\n";
            $formatted .= "\n";
        }

        // Problems
        if (!empty($patientData['problems']) && is_array($patientData['problems'])) {
            $formatted .= "Active Problems:\n";
            foreach ($patientData['problems'] as $problem) {
                $formatted .= "- " . ($problem['title'] ?? $problem['diagnosis'] ?? 'Unknown') . "\n";
            }
            $formatted .= "\n";
        }

        // Medications
        if (!empty($patientData['medications']) && is_array($patientData['medications'])) {
            $formatted .= "Current Medications:\n";
            foreach ($patientData['medications'] as $med) {
                $medName = $med['drug'] ?? $med['title'] ?? 'Unknown';
                $formatted .= "- $medName";
                if (!empty($med['dosage'])) {
                    $formatted .= " " . $med['dosage'];
                }
                $formatted .= "\n";
            }
            $formatted .= "\n";
        }

        // Allergies
        if (!empty($patientData['allergies']) && is_array($patientData['allergies'])) {
            $formatted .= "Allergies:\n";
            foreach ($patientData['allergies'] as $allergy) {
                $formatted .= "- " . ($allergy['title'] ?? 'Unknown') . "\n";
            }
            $formatted .= "\n";
        }

        // Recent Vitals
        if (!empty($patientData['vitals']) && is_array($patientData['vitals'])) {
            $formatted .= "Recent Vital Signs:\n";
            // Get the most recent vital entry
            $vital = $patientData['vitals'][0];
            if (!empty($vital['bps'])) {
                $formatted .= "- Blood Pressure: " . $vital['bps'] . "/" . ($vital['bpd'] ?? '') . "\n";
            }
            if (!empty($vital['pulse'])) {
                $formatted .= "- Pulse: " . $vital['pulse'] . " bpm\n";
            }
            if (!empty($vital['temperature'])) {
                $formatted .= "- Temperature: " . $vital['temperature'] . "°F\n";
            }
            if (!empty($vital['weight'])) {
                $formatted .= "- Weight: " . $vital['weight'] . " lbs\n";
            }
            if (!empty($vital['BMI'])) {
                $formatted .= "- BMI: " . $vital['BMI'] . "\n";
            }
            $formatted .= "\n";
        }

        // Recent Encounters
        if (!empty($patientData['encounters']) && is_array($patientData['encounters'])) {
            $formatted .= "Recent Encounters:\n";
            $encounterCount = 0;
            foreach ($patientData['encounters'] as $encounter) {
                if ($encounterCount >= 5) {
                    break;
                } // Limit to 5 most recent
                $date = $encounter['date'] ?? 'Unknown date';
                $reason = $encounter['reason'] ?? $encounter['pc_catname'] ?? 'Not specified';
                $formatted .= "- $date: $reason\n";
                $encounterCount++;
            }
            $formatted .= "\n";
        }

        // Labs
        if (!empty($patientData['labs']) && is_array($patientData['labs'])) {
            $formatted .= "Recent Lab Results:\n";
            $labCount = 0;
            foreach ($patientData['labs'] as $lab) {
                if ($labCount >= 10) {
                    break;
                } // Limit to 10 most recent
                $formatted .= "- " . ($lab['description'] ?? $lab['title'] ?? 'Unknown') . ": ";
                $formatted .= ($lab['result'] ?? 'Pending') . "\n";
                $labCount++;
            }
            $formatted .= "\n";
        }

        return $formatted;
    }

    /**
     * Build context description of available data sources
     *
     * @param array<string, mixed> $patientData Patient data including metadata
     * @return string Formatted description of data sources
     */
    private function buildDataSourceContext($patientData): string
    {
        $context = [];

        // Check if metadata exists
        if (!empty($patientData['_metadata']['selected_forms'])) {
            $metadata = $patientData['_metadata']['selected_forms'];

            // Check if specific forms were selected or all forms included
            if (isset($metadata['note'])) {
                $context[] = $metadata['note'];
            } else {
                // List registered forms
                if (!empty($metadata['registered_forms'])) {
                    $context[] = "Registered Clinical Forms:";
                    foreach ($metadata['registered_forms'] as $form) {
                        $context[] = "  - " . $form['description'];
                    }
                }

                // List LBF forms
                if (!empty($metadata['lbf_forms'])) {
                    $context[] = "\nLayout-Based Forms (LBF):";
                    foreach ($metadata['lbf_forms'] as $form) {
                        $context[] = "  - " . $form['name'];
                    }
                }
            }
        } else {
            $context[] = "Standard clinical data sources (demographics, problems, medications, allergies, vitals, encounters, labs)";
        }

        $context[] = "\nYou are analyzing clinical documentation from these specific form types. " .
                    "Base your summary on the data provided from these sources.";

        return implode("\n", $context);
    }

    /**
     * Call OpenAI API with exponential backoff retry logic
     *
     * @param string $model Model to use
     * @param list<array{role: string, content: string}> $messages Messages array
     * @param float $temperature Temperature setting
     * @param int $maxTokens Max tokens
     * @return array{success: true, summary: string}|array{success: false, message?: string} Result with summary or error
     */
    private function callOpenAIWithRetry($model, $messages, $temperature, $maxTokens)
    {
        $attempt = 0;

        while ($attempt < self::MAX_RETRIES) {
            try {
                $config = $this->getCurrentConfig();
                $response = $this->client->request('POST', $this->getApiUrl($config), [
                    'headers' => $this->getRequestHeaders($config),
                    'json' => [
                        'model' => $model,
                        'messages' => $messages,
                        'temperature' => $temperature,
                        'max_tokens' => $maxTokens,
                        'top_p' => 1,
                        'presence_penalty' => 0,
                        'frequency_penalty' => 0
                    ]
                ]);

                $body = json_decode($response->getBody()->getContents(), true);

                if (isset($body['choices'][0]['message']['content'])) {
                    return [
                        'success' => true,
                        'summary' => trim($body['choices'][0]['message']['content'])
                    ];
                } else {
                    error_log("OpenAIService::callOpenAIWithRetry - No content in OpenAI response");
                    return ['success' => false, 'message' => 'No content in OpenAI response'];
                }
            } catch (ConnectException $e) {
                error_log(
                    'OpenAIService::callOpenAIWithRetry - Connection failed ('
                    . get_class($e) . ')'
                );
                return [
                    'success' => false,
                    'message' => $this->getConnectionFailureMessage()
                        ?? 'Unable to reach the configured provider. Check the connection settings and try again.'
                ];
            } catch (RequestException $e) {
                $statusCode = $e->hasResponse() ? $e->getResponse()->getStatusCode() : 0;

                // Handle rate limiting (429) with exponential backoff
                if ($statusCode == 429 || $statusCode >= 500) {
                    $attempt++;
                    if ($attempt < self::MAX_RETRIES) {
                        $waitTime = pow(2, $attempt) + rand(0, 1000) / 1000; // Exponential backoff with jitter
                        error_log("OpenAIService::callOpenAIWithRetry - Rate limited or server error (attempt $attempt), waiting {$waitTime}s");
                        sleep((int)$waitTime);
                        continue;
                    }
                }

                $responseBody = $e->hasResponse() ? $e->getResponse()->getBody()->getContents() : '';
                $errorData = json_decode($responseBody, true);
                $errorMessage = is_array($errorData) && isset($errorData['error']['message'])
                    && is_string($errorData['error']['message'])
                    ? $errorData['error']['message']
                    : '';
                error_log(
                    'OpenAIService::callOpenAIWithRetry - Request failed (HTTP '
                    . $statusCode . ')'
                );
                return [
                    'success' => false,
                    'message' => $this->formatApiErrorMessage($statusCode, $errorMessage)
                ];
            } catch (\Exception $e) {
                error_log(
                    'OpenAIService::callOpenAIWithRetry - Request failed ('
                    . get_class($e) . ')'
                );
                return [
                    'success' => false,
                    'message' => 'Unable to complete the provider request. Please try again.'
                ];
            }
        }

        error_log('OpenAIService::callOpenAIWithRetry - Maximum retry attempts exceeded.');
        return ['success' => false, 'message' => $this->getApiLabel() . ' temporarily unavailable. Please try again later.'];
    }
}
