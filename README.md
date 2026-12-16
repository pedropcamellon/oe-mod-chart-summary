# Patient Chart Summary

## About

Patient Chart Summary adds an AI summary widget to the OpenEMR patient demographics page. It de-identifies chart data before sending it to the selected OpenAI or local OpenAI-compatible provider. This module supports OpenEMR 7.x and 8.x.

![Manage Modules / Patient Chart Summary in OpenEMR](manage_modules_patient_chart_summary.png)

![Patient chart summary](patient-chart-summary.png)

## Key features

- Generate a summary from the patient chart on demand.
- Select a timeframe for the summary request.
- Use the patient's primary provider specialty when available.
- Cache the latest summary for each patient.
- Select registered forms and Layout-Based Forms (LBFs) for chart data collection.

## HIPAA and privacy

The module de-identifies and verifies chart data before any provider request. A local provider sends data to the configured local server; confirm that server's privacy and security controls. A Business Associate Agreement (BAA) is required with any cloud AI provider before sending patient data to it. De-identification does not replace a BAA. Azure AI Foundry and AWS Bedrock integrations are planned.

## Requirements

- OpenEMR 7.x or 8.x with support for custom modules.
- PHP 8.0 or later.
- Composer.
- Either an OpenAI API key and supported model, or an OpenAI-compatible local model server.

## Installation and setup

1. Place the module in OpenEMR's custom modules directory. The module directory name must be `oe-module-chart-summary`:

   ```text
   /path/to/openemr/interface/modules/custom_modules/oe-module-chart-summary/
   ```

2. From that module directory, install its dependencies:

   ```sh
   composer install
   ```

3. In OpenEMR, open **Modules > Manage Modules**. Find **Patient Chart Summary** in the unregistered modules, then register and install it. Enable the module after installation.

4. Review the **Patient Chart Summary** ACL entries. The module adds `chart_summary_configure`, `chart_summary_view`, and `chart_summary_generate`. Grant configuration access only to administrators. Grant view and generate access to the roles that need them.

5. Open the module configuration from its Module Manager setup control. Select **OpenAI** or **Local OpenAI-compatible server**, enter the provider settings, and use **Test Connection**.

## Run with Docker

Docker Compose starts a development OpenEMR 7.0.0 and MariaDB stack with development-only credentials. To use another OpenEMR version, create an untracked `.env` file and set `OPENEMR_TAG` to the desired OpenEMR image tag (for example, `8.0.0` for OpenEMR 8.x). You can also set other variables listed in `compose.yaml`; the defaults work for development.

```sh
docker compose up -d
```

Open [http://localhost:8300](http://localhost:8300) and sign in with the `OE_USER` and `OE_PASS` values from `.env` (defaults: `admin` / `pass`). In **Modules > Manage Modules**, register, install, and enable Patient Chart Summary. The Composer service installs the module dependencies into its bind-mounted directory.

Run the PHPUnit suite in PHP 8.4. The test service uses its own `test_vendor` volume, so development dependencies do not replace the module's production `vendor/` directory:

```sh
docker compose run --rm tests
```

To try a local model, start Ollama and pull a model:

```sh
docker compose --profile local-llm up -d
docker compose exec ollama ollama pull llama3.1
```

In the module configuration, set the local provider base URL to `http://ollama:11434/v1` and the model to `llama3.1`.

Stop the stack with `docker compose down`. To reset the database, OpenEMR data, and downloaded Ollama models, run `docker compose down -v`. This stack is for development only.

### vLLM quick start

The optional `vllm` profile starts the pinned `vllm/vllm-openai:v0.8.5` server with an NVIDIA GPU. It does not run on Apple Silicon; use Ollama on a Mac. Start vLLM with:

```sh
docker compose --profile vllm up -d vllm
```

By default, the service serves `Qwen/Qwen2.5-7B-Instruct` at `http://vllm:8000/v1` for OpenEMR containers (or `http://localhost:8000/v1` from the host). In the module configuration, select **Local OpenAI-compatible server**, use that base URL and model name, and enter the optional API key if you set `VLLM_API_KEY`. Set `VLLM_MODEL`, `VLLM_API_KEY`, and `HF_TOKEN` in an untracked `.env` file to configure the service; `HF_TOKEN` is needed for gated Hugging Face models. The Compose service mounts a named Hugging Face cache volume.

The prompt and `max_tokens` response limit must fit within the model context. The default response limit is 1,800 tokens; vLLM's default context limit is configured by `VLLM_MAX_MODEL_LEN` (default `16384`). Adjust it for your model and available GPU memory.

### Ollama quick start

Start Ollama and download a model:

```sh
ollama serve
ollama pull llama3.1
```

In the module configuration, select **Local OpenAI-compatible server**, set the base URL to `http://localhost:11434/v1`, and enter `llama3.1` as the model. The OpenEMR server must be able to reach the Ollama server at that address.

## Configuration overview

- **Provider**: Select OpenAI or a local OpenAI-compatible server.
- **OpenAI API key and model**: Required only when OpenAI is selected. Enter a model name supported by your provider and verify it with **Test Connection**.
- **Local base URL and model**: Required only for a local provider. A local API key is optional.
- **Cache duration**: Set how long to keep a summary in the cache. The default is 3,600 seconds.
- **Verify SSL certificates**: Enabled by default. Keep it enabled outside local testing.

## Using summaries

1. Open a patient's chart and go to the demographics page.
2. Choose a timeframe in the summary widget and select **Generate Summary**.
3. The summary appears in a styled box in the widget. The latest stored summary is shown when the chart loads.
4. Choose a timeframe and select **Refresh Summary** to generate an updated summary in the same box.

If generation fails, ask your OpenEMR administrator to check the selected provider configuration and connection. Use the summary as an aid, not a replacement for professional judgment. Check important information against the patient's chart.

## Tests

Run the PHPUnit suite from the module root:

```bash
./run-tests.sh
```

Tests use the bootstrap in `tests/bootstrap.php` and reside under `tests/`.
To run the JavaScript tests, use `node --test tests/*.test.js` with Node.js 18 or later.

### Twig formatting

The Twig formatter requires PHP 8.1 or later.
It formats Twig expressions without changing HTML whitespace. Install the isolated formatter and run it from the module root:

```sh
composer install --working-dir=tools/twig
tools/twig/vendor/bin/twig-cs-fixer fix templates
tools/twig/vendor/bin/twig-cs-fixer lint templates
```

## Documentation

- [Summary timeframes](docs/summary-timeframes.md)
- [Using patient summaries](docs/using-patient-summaries.md)
- [Developer guide](docs/developer-guide.md)
- [AI provider architecture](docs/developer-guide.md#ai-providers)
- [Form selection](docs/form-selection-integration.md)
