<?php

/**
 * OpenEMR Patient Chart Summary - Configuration Controller
 *
 * @package   OpenEMR
 * @link      http://www.open-emr.org
 * @author    Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary\Controllers;

use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Common\Logging\SystemLogger;
use OpenEMR\Common\Twig\TwigContainer;
use OpenEMR\Core\Kernel;
use OpenEMR\Modules\ChartSummary\Routes;
use OpenEMR\Modules\ChartSummary\Services\ConfigService;
use OpenEMR\Modules\ChartSummary\Services\Providers\ProviderFactory;
use OpenEMR\Modules\ChartSummary\Services\Providers\ProviderRegistry;
use OpenEMR\Modules\ChartSummary\Services\Providers\ProviderSetting;
use OpenEMR\Modules\ChartSummary\Services\Providers\SummaryProviderInterface;

class ConfigController
{
    private SystemLogger $logger;
    private ConfigService $configService;
    private ?SummaryProviderInterface $connectionTestProvider;
    private TemplateController $templateController;
    private ProviderRegistry $providerRegistry;

    /**
     * ConfigController constructor.
     *
     * @param ConfigService|null $configService Optional config service
     * @param SummaryProviderInterface|null $connectionTestProvider Optional connection-test provider
     */
    public function __construct(
        ?ConfigService $configService = null,
        ?SummaryProviderInterface $connectionTestProvider = null
    ) {
        $this->logger = new SystemLogger();
        $this->configService = $configService ?? new ConfigService();
        $this->connectionTestProvider = $connectionTestProvider;
        $this->templateController = new TemplateController($this->configService);
        $this->providerRegistry = ProviderRegistry::defaults();
    }

    /**
     * Render the configuration page.
     *
     * @return string Rendered HTML
     */
    public function render(): string
    {
        try {
            if (!$this->isAuthorized()) {
                return $this->renderUnauthorized();
            }

            /** @var array{provider?: string, provider_settings?: array<string, mixed>, ...} $config */
            $config = $this->configService->getConfig();
            $providerId = $config['provider'] ?? ConfigService::DEFAULT_PROVIDER;
            $providerSettings = [];
            $secretMasks = [];
            foreach ($this->providerRegistry->ids() as $id) {
                $maskedSettings = $this->configService->maskProviderSettings(
                    $id,
                    $id === $providerId ? ($config['provider_settings'] ?? []) : $this->configService->getProviderSettings($id)
                );
                $providerSettings[$id] = $maskedSettings['settings'];
                $secretMasks[$id] = $maskedSettings['masks'];
            }
            $config['provider_settings'] = $providerSettings[$providerId] ?? [];

            $templateVars = [
                'csrf_token' => CsrfUtils::collectCsrfToken(),
                'config' => $config,
                'secret_masks' => $secretMasks,
                'provider_settings' => $providerSettings,
                'provider_definitions' => $this->providerRegistry->definitions(),
                'available_providers' => $this->providerRegistry->ids(),
                'saveConfigUrl' => Routes::getActionUrl('save-config'),
                'testConnectionUrl' => Routes::getActionUrl('test-connection'),
                'dashboardUrl' => Routes::getActionUrl('home')
            ];

            return $this->templateController->render('config.html.twig', $templateVars);
        } catch (\Throwable $exception) {
            $this->logger->error('Error rendering config page (' . get_class($exception) . ')');
            return "<div class='alert alert-danger'>An error occurred. Please try again.</div>";
        }
    }

    /**
     * Save configuration.
     *
     * @return array{success: bool, message: string} Result of the save operation
     */
    public function saveConfig(): array
    {
        try {
            if (!$this->isAuthorized()) {
                return ['success' => false, 'message' => 'Administrator access required'];
            }
            $csrfToken = $_POST['csrf_token'] ?? $_POST['csrf_token_form'] ?? null;
            if (empty($csrfToken) || !CsrfUtils::verifyCsrfToken($csrfToken)) {
                return ['success' => false, 'message' => 'Invalid CSRF token'];
            }

            $provider = $this->postString('provider', ConfigService::DEFAULT_PROVIDER);
            if (!in_array($provider, $this->providerRegistry->ids(), true)) {
                return ['success' => false, 'message' => 'Invalid provider selected'];
            }
            $postedSettings = $_POST['provider_settings'][$provider] ?? [];
            $postedSettings = is_array($postedSettings) ? $postedSettings : [];
            $settings = $this->configService->getProviderSettings($provider);
            $settings = $this->mergePostedSettings($provider, $settings, $postedSettings);
            $config = [
                'provider' => $provider,
                'provider_settings' => $settings,
                'cache_ttl' => intval($_POST['cache_ttl'] ?? 3600),
                'verify_ssl' => isset($_POST['verify_ssl']) ? 1 : 0
            ];

            if (!$this->configService->validateConfig($config)) {
                return ['success' => false, 'message' => 'The selected provider settings are incomplete or invalid'];
            }

            $result = $this->configService->saveConfig($config);
            if ($result) {
                return ['success' => true, 'message' => 'Configuration saved successfully'];
            }

            return ['success' => false, 'message' => 'Failed to save configuration'];
        } catch (\Throwable $exception) {
            $this->logger->error('Error saving config (' . get_class($exception) . ')');
            return ['success' => false, 'message' => 'An error occurred. Please try again.'];
        }
    }

    /**
     * Test connection to the selected provider.
     *
     * @return array{success: bool, message: string} Result of the connection test
     */
    public function testConnection(): array
    {
        try {
            if (!$this->isAuthorized()) {
                return ['success' => false, 'message' => 'Administrator access required'];
            }
            $csrfToken = $_POST['csrf_token']
                ?? $_POST['csrf_token_form']
                ?? $_GET['csrf_token']
                ?? $_GET['csrf_token_form']
                ?? null;
            if (empty($csrfToken) || !CsrfUtils::verifyCsrfToken($csrfToken)) {
                return ['success' => false, 'message' => 'Invalid CSRF token'];
            }

            $provider = $this->postString('provider');
            /** @var array{provider?: string, ...} $existingConfig */
            $existingConfig = $this->configService->getConfig();
            if ($provider === '') {
                $provider = $existingConfig['provider'] ?? ConfigService::DEFAULT_PROVIDER;
            }
            if (!in_array($provider, $this->providerRegistry->ids(), true)) {
                return ['success' => false, 'message' => 'Invalid provider selected'];
            }
            $settings = $this->configService->getProviderSettings($provider);
            $postedSettings = $_POST['provider_settings'][$provider] ?? [];
            $settings = $this->mergePostedSettings($provider, $settings, is_array($postedSettings) ? $postedSettings : []);
            $config = [
                'provider' => $provider,
                'provider_settings' => $settings,
                'verify_ssl' => isset($_POST['verify_ssl']) ? 1 : 0
            ];
            if (!$this->configService->isConfigured($config)) {
                return ['success' => false, 'message' => 'The selected provider configuration is incomplete or invalid'];
            }

            $provider = $this->connectionTestProvider
                ?? ProviderFactory::create($this->configService, $config, $this->providerRegistry);
            return $provider->testConnection();
        } catch (\Throwable $exception) {
            $this->logger->error('Error testing connection (' . get_class($exception) . ')');
            return ['success' => false, 'message' => 'An error occurred. Please try again.'];
        }
    }

    private function isAuthorized(): bool
    {
        return AclMain::aclCheckCore('admin', 'super');
    }

    private function postString(string $key, string $default = ''): string
    {
        $value = $_POST[$key] ?? $default;
        return is_scalar($value) ? trim((string) $value) : $default;
    }

    /**
     * @param array<string, string|int|float|bool|null> $existingProviderSettings
     * @param array<string, mixed> $postedProviderSettings
     * @return array<string, string|int|float|bool|null>
     */
    private function mergePostedSettings(
        string $providerId,
        array $existingProviderSettings,
        array $postedProviderSettings
    ): array {
        $providerDefinition = $this->providerRegistry->definitions()[$providerId] ?? null;
        if ($providerDefinition === null) {
            return $existingProviderSettings;
        }
        foreach ($providerDefinition->getSettings() as $providerSettingDefinition) {
            $settingKey = $providerSettingDefinition->getKey();
            if ($providerSettingDefinition->getType() === ProviderSetting::TYPE_BOOL
                && !array_key_exists($settingKey, $postedProviderSettings)) {
                $existingProviderSettings[$settingKey] = '0';
                continue;
            }
            if (!array_key_exists($settingKey, $postedProviderSettings)) {
                continue;
            }
            $settingValue = is_scalar($postedProviderSettings[$settingKey])
                ? trim((string) $postedProviderSettings[$settingKey])
                : '';
            if ($providerSettingDefinition->isSecret() && $settingValue === '') {
                continue;
            }
            $existingProviderSettings[$settingKey] = $settingValue;
        }
        return $existingProviderSettings;
    }

    private function renderUnauthorized(): string
    {
        $twig = (new TwigContainer(null, $GLOBALS['kernel'] ?? new Kernel()))->getTwig();

        return $twig->render('core/unauthorized.html.twig', [
            'pageTitle' => xl('Administrator Access Required')
        ]);
    }
}
