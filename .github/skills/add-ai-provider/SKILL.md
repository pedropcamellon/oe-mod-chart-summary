---
name: add-ai-provider
description: Use when adding or changing an AI summary provider in this module.
---

# Add an AI summary provider

Use this skill to add or change a provider in the Patient Chart Summary module.

## Workflow

1. Read `SummaryProviderInterface`, `AbstractSummaryProvider`, `ProviderSetting`, `ProviderRegistry`, and `ProviderFactory` in `src/Services/Providers/`. Also review `src/Services/OpenAIService.php`, `src/Services/ConfigService.php`, and the related tests.
2. Create the provider class in `src/Services/Providers/`. Extend `OpenAIService` for an OpenAI-compatible chat-completions API. Extend `AbstractSummaryProvider` for a different API and implement the full `SummaryProviderInterface`.
3. Define the provider's `getId()`, `getLabel()`, and `getSettingDefinitions()` methods. Return `ProviderSetting` objects from `getSettingDefinitions()`. The interface also requires `validateSettings()`, `testConnection()`, and `generatePatientSummary()`. `AbstractSummaryProvider::validateSettings()` checks common setting types. Override `validateProviderSpecificSettings()` to add provider-specific checks.
4. Implement `testConnection()` and `generatePatientSummary(PatientChartData $patientData, ?string $providerSpecialty, string $timeframe, array $options = []): SummaryResult`. A provider extending `OpenAIService` can reuse its request flow. `LocalOpenAIProvider` shows the available hooks: `getApiKey()`, `getModel()`, `getApiUrl()`, `getRequestTimeout()`, `getDefaultMaxTokens()`, `getProviderName()`, `getApiLabel()`, and `requiresApiKey()`.
5. Register the provider in `ProviderRegistry::__construct()`. The registry's `register()` method reads its id and serves typed `ProviderDefinition` objects to configuration handling. `ProviderFactory` creates providers from the registered classes. Use `ProviderSetting` getters and `ProviderDefinition::findSettingByKey()` rather than converting setting metadata to arrays.
6. Add focused tests for setting definitions, validation, connection results, summary generation, and error handling. `tests/ProviderFactoryTest.php` includes `FakeSummaryProvider` and verifies that a provider can be registered and created. `tests/LocalOpenAIProviderTest.php` demonstrates request and de-identification tests.
7. Update `docs/developer-guide.md` with the provider's behavior and setup details.

## Rules

- Accept `PatientChartData` and return `SummaryResult` from `generatePatientSummary()`. Construct chart data with `PatientChartData::fromArray()` when needed; invalid input throws `InvalidPatientChartDataException`.
- De-identify and verify patient data before any provider call. `OpenAIService::generatePatientSummary()` uses `PatientDataDeidentifier::deidentify()` and `PatientDataDeidentifier::verify()`; reject the request if verification reports unsafe data.
- Never log secrets or PHI.
- Use the `secret` setting type for API keys, tokens, and other secret values.
- Cloud providers require a BAA.
- Keep PHP compatible with PHP 8.0 through 8.x. Do not use PHP 8.1+ features such as enums, `readonly` properties, or the `never` return type.
- Provider-specific settings use `module_chart_summary_provider_settings`; they do not need a schema change.

## Checks

Run these commands from the module root.

Tests:

```sh
docker compose run --rm tests
```

PHPStan:

```sh
composer phpstan
docker compose run --rm --entrypoint sh tests -c './vendor/bin/phpstan analyse --configuration=phpstan.neon --no-progress --memory-limit=512M'
```

PHP 8.0 lint:

```sh
docker compose run --build --rm --entrypoint sh tests-php80 -c 'find . -type d \( -name vendor -o -name node_modules -o -name tools \) -prune -o -type f -name "*.php" -print0 | xargs -0 -n1 php -l'
```

PHP 8.4 lint:

```sh
docker run --rm -v "$PWD":/app -w /app php:8.4-cli sh -c 'find . -type d \( -name vendor -o -name node_modules \) -prune -o -type f -name "*.php" -print0 | xargs -0 -n1 php -d error_reporting=E_ALL -d display_errors=1 -l' | awk '!/^No syntax errors/ { print; found=1 } END { if (found) exit 1 }'
```

## Done checklist

- [ ] The provider exposes its settings, validation, connection test, and summary generation.
- [ ] The registry selects the provider and focused tests cover its behavior.
- [ ] The developer guide describes the provider and its setup.
- [ ] Tests and both PHP lint commands pass.
