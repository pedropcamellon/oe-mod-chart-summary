# Developer Guide: Patient Chart Summary Module

This guide describes the Patient Chart Summary module, its main components, and ways to extend it.

## Module architecture

The module uses controllers, services, models, and Twig templates:

- `src/Controllers/` handles requests and pages.
- `src/Services/` contains configuration, patient data, and summary services.
- `src/Models/ModuleSchema.php` checks the module's database tables.
- `templates/` contains the Twig views.
- `public/index.php` handles module actions.
- `table.sql` defines the module tables.
- `tests/` contains PHPUnit tests and mocks in `tests/mocks/`.

The namespace is `OpenEMR\Modules\ChartSummary`. Styles and scripts use `public/assets/css/chart-summary.css` and `public/assets/js/chart-summary.js`.

OpenEMR uses `table.sql` for the install and upgrade schema. `Setup` checks that the expected tables exist, and the module manager install action sets up ACL permissions and module state.

## Typed chart data and static analysis

Summary generation follows this request flow:

1. The browser sends a `generate-summary` request. The action checks its CSRF token and turns the request values into a validated `SummaryGenerationRequest`.
2. `SummaryService` asks `PatientDataService` for chart data for the requested timeframe.
3. The service validates the fetched data and returns a typed `PatientChartData`. Invalid data or missing required demographics stops generation with an error.
4. The selected provider de-identifies the chart data and verifies it before sending it to a model.
5. The provider generates a summary. The module supports OpenAI and local OpenAI-compatible servers, including vLLM.
6. The service saves a successful summary to the database and filesystem cache, then returns a typed `SummaryResult`.
7. The action serializes the result to JSON with the existing response fields and adds server-rendered, sanitized Markdown HTML for the widget.

### Static analysis

PHPStan checks `src/` using the settings in `phpstan.neon`; run it with `composer phpstan` or in the default PHP 8.4 test container:

```sh
docker compose run --rm --entrypoint sh tests -c './vendor/bin/phpstan analyse --configuration=phpstan.neon --no-progress --memory-limit=512M'
```

The project has no PHPStan baseline.

### Docker test matrix

Run PHPUnit on PHP 8.4 and 8.0 with `composer test:matrix`. Run PHPStan on both versions with `composer phpstan:matrix`. The `tests` service defaults to PHP 8.4; `tests-php80` uses PHP 8.0. Both use the `test` profile and are built from the same Dockerfile with the `PHP_VERSION` build argument. CI runs the same PHP 8.0 and 8.4 matrix and checks formatting on PHP 8.0.

The OpenEMR image defaults to version 7.0.0. Set `OPENEMR_TAG` when running `docker compose up` to try another tag. Database, site, and log volumes include that tag so separate versions do not share data.

The OpenEMR container copies the module from a read-only checkout into a tag-specific runtime volume and assigns it to the Apache user each time it starts. The image's first-run setup changes permissions across its application tree, so this avoids changing permissions in the host checkout while keeping module files readable by Apache. The Composer service still writes `vendor/` to the checkout; restart or recreate `openemr` to sync code or dependency changes into the runtime volume.

### PHP formatting

Format first-party PHP files with `composer format`. Run `composer format:check` to find style differences without rewriting files. Both commands run in the PHP 8.0 `tests-php80` container so formatting never introduces syntax newer than the minimum. Rules are defined in `.php-cs-fixer.dist.php`; the formatter skips dependencies, tools, and the Twig fixer configuration.

Composer requires PHP 8.0 or later and sets `config.platform.php` to `8.0.30`, so dependencies resolve for the minimum supported version.

## Theme colors

Edit the CSS variables in [`public/assets/css/theme.css`](../public/assets/css/theme.css) to change the module palette. For example, change the muted text color:

```css
--chart-summary-muted: #385778;
```

- `--chart-summary-border` and `--chart-summary-shadow` control widget borders and shadows.
- `--chart-summary-muted` controls muted text in the widget and configuration page.
- `--chart-summary-success-*`, `--chart-summary-danger-*`, `--chart-summary-warning-*`, and `--chart-summary-info-*` control the text, background, and border of the corresponding `chart-alert-*` styles.

The summary and configuration stylesheets import the shared theme. Reload the page after changes and check the widget, configuration page, and alert styles. Keep text readable against its background; aim for at least 4.5:1 contrast for normal text and 3:1 for large text.

OpenEMR and Bootstrap styles, including `bg-primary` headers and Bootstrap alerts, use their own theme colors. Changing these variables does not change those styles.

## Main services

- `ConfigService` reads and saves provider settings.
- `PatientDataService` collects patient chart data.
- `OpenAIService` currently sends de-identified chart data to OpenAI.
- `SummaryService` checks the summary cache and database, then calls the selected summary provider.
- `ConfigController` renders and saves settings. It also tests the selected provider connection.

Shared configuration values are `provider`, `cache_ttl`, and `verify_ssl`. `ConfigService::getConfig()` returns these values plus a `provider_settings` array keyed by each selected provider's normalized setting ids. The settings table is `module_chart_summary_provider_settings`; its key/value rows let providers add settings without schema changes.

## AI providers

### Current state

`SummaryService` selects a provider through `ProviderFactory` and `ProviderRegistry`. The local OpenAI-compatible provider is the default. `LocalOpenAIProvider` reuses the OpenAI-compatible chat-completions request and prompt flow with a configured base URL, model, optional bearer key, and response token limit. It supports servers such as Ollama, LM Studio, vLLM, llama.cpp server, and LocalAI. Local requests use a 180-second timeout.

Summary generation requires a supported timeframe. `SummaryService::getPatientSummary()` returns a stored summary and does not generate one.

The public entry point creates the configured provider and injects it into `SummaryService` as a `SummaryProviderInterface`. The service also accepts this interface when constructed directly, so providers do not need to extend `OpenAIService`.

OpenAI model names are entered as free text (up to 64 characters) and are required only when OpenAI is selected. Use **Test Connection** to confirm that the selected provider accepts the model name. The local provider first checks `GET {base_url}/models` and confirms the configured model is served; when that endpoint returns 404, it falls back to the minimal chat-completions check for servers that do not implement model listing. Connection errors include server messages, and context-length errors suggest reducing the timeframe or selecting a model with a larger context.

`SummaryService` uses a filesystem cache under the OpenEMR site's cache directory when available, with site-directory and system-temp fallbacks. It also stores generated summaries in `module_chart_summary_summaries`. The `cache_ttl` setting controls summary expiration and cache duration.

`OpenAIService` performs de-identification and verification before any model request, including requests made by the local provider. Never log API keys, access tokens, or patient data. The OpenAI connection test sends a minimal chat-completions request. Local connection testing checks the served model first and uses the minimal chat request only when `/models` is unavailable. Local connection failures during either request or summary generation show start and reachability guidance without exposing transport details. Both use the configured timeouts and SSL verification.

### vLLM local server

The Compose file includes an optional vLLM service. Start it with an NVIDIA GPU using:

```sh
docker compose --profile vllm up -d vllm
```

By default, it serves `Qwen/Qwen2.5-7B-Instruct` at `http://vllm:8000/v1` inside the Compose network (`http://localhost:8000/v1` from the host). Configure the local provider with that base URL and model name. Set `VLLM_MODEL`, optional `VLLM_API_KEY`, and `HF_TOKEN` in `.env`; if an API key is set, enter the same value in the local provider settings. `HF_TOKEN` is needed for gated Hugging Face models. Model names should match the value passed to `--served-model-name`, or the Hugging Face model ID if no served name is set.

The service uses the pinned `vllm/vllm-openai:v0.8.5` image, a named Hugging Face cache volume, and an NVIDIA GPU reservation. The official image requires an NVIDIA GPU and does not run on Apple Silicon; use Ollama on a Mac. vLLM's `VLLM_MAX_MODEL_LEN` controls `--max-model-len` (default `16384`). Ensure the prompt tokens plus configured `max_tokens` fit within this context and available GPU memory; reduce the summary timeframe or response token limit if a request exceeds the context.

### Provider interface

Providers implement `SummaryProviderInterface`. Each provider declares its identity, label, settings, settings validation, connection test, and summary generation. Generation receives typed chart data, an optional specialty, a required timeframe, and optional settings; it returns a `SummaryResult`. Use `ProviderSetting` to describe each setting. The registry makes those definitions available to the configuration page.

Providers receive normalized setting values in the `provider_settings` array, such as `api_key`, `model`, and `base_url`.

### Adding another provider

Add providers through `ProviderRegistry`, which drives provider selection and setting configuration. Provider-specific settings use `ProviderSetting` definitions and do not require a schema change. Follow the [Add AI Provider skill](../.github/skills/add-ai-provider/SKILL.md) when adding or changing a provider.

The current OpenAI connection test uses the action URL `public/index.php?action=test-connection`. Generate the URL with `Routes` rather than hard-coding the full OpenEMR installation path.

### Future provider notes

- **Azure AI Foundry.** A future provider may need an endpoint, deployment or model name, and API key or Microsoft Entra ID authentication.
- **Later: AWS Bedrock.** Plan for a region, model ID, AWS credentials, and SigV4 request signing.

These cloud providers are not available in the current module.

## Routes

`src/Routes.php` builds URLs for module actions. The connection-test action is `test-connection`. The configuration page and summary actions also use `public/index.php`.

## Security

- Verify CSRF tokens on writes and connection-test requests.
- Check user permissions with OpenEMR ACL functions.
- Validate configuration values before saving them.
- Use parameterized database queries.
- Keep Twig auto-escaping enabled.
- De-identify and verify patient data before any provider call.
- Do not write secrets to logs.
- Store provider output as Markdown. Render it with League CommonMark using `html_input => strip` and `allow_unsafe_links => false`; raw HTML is not trusted, and unsafe links are disabled before rendering.
- Only render CommonMark-produced HTML as markup. Keep older stored summaries on the same safe rendering path.
- AJAX failures show a generic message; never display raw response bodies, exception text, URLs, or status details to users.
- Log only non-sensitive diagnostic context server-side; exclude patient data, credentials, response bodies, and exception text that may contain them.

