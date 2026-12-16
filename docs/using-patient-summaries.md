# Using Patient Summaries

Patient Chart Summary adds an AI summary widget to the patient demographics page.

## Configure a provider

An administrator can choose OpenAI or a local OpenAI-compatible server in the module configuration.

- **OpenAI** requires an API key and one of the supported models.
- **Local** requires a base URL and model name. An API key is optional. Ollama commonly uses `http://localhost:11434/v1`.
- **Verify SSL certificates** is honored for either provider. Keep it enabled unless the local endpoint uses a certificate that cannot be verified.

The module de-identifies and verifies patient data before sending a request. With a local provider, the request goes to the configured server. Confirm that server is secured and reachable from the OpenEMR server.

If the local AI service is unavailable, start your local AI server and check that its configured base URL is reachable from OpenEMR. Then use **Test Connection** and try again.

## Generate a summary

1. Open a patient's chart and go to the demographics page.
2. Choose a timeframe in the summary widget.
3. Select **Generate Summary**. The latest stored summary is shown inline when the widget loads.
4. To update it, choose a timeframe and select **Refresh Summary**.
For timeframe options and cache behavior, see [Choose a timeframe for a summary](summary-timeframes.md).

Summary output is an aid for clinical review, not a replacement for professional judgment. Verify important details against the patient's chart.
