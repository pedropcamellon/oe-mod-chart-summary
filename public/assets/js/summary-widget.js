/**
 * OpenEMR Patient Chart Summary dashboard
 *
 * @package   OpenEMR
 * @link      http://www.open-emr.org
 * @author    Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

async function copyPatientSummaryToClipboard(summary) {
  if (!summary) {
    return;
  }

  if (!navigator.clipboard || typeof navigator.clipboard.writeText !== "function") {
    alert("Clipboard access is unavailable. Use HTTPS or localhost, or select and copy the summary manually.");
    return;
  }

  try {
    await navigator.clipboard.writeText(summary);
    alert("Copied to clipboard!");
  } catch (error) {
    alert("Could not copy the summary. Select and copy it manually.");
  }
}

function initPatientSummaryWidget(config) {
  const widget =
    document.getElementById((config && config.containerId) || "chart-summary-summary-widget") ||
    document.querySelector(".chart-summary-widget");
  if (!widget) {
    return;
  }

  const generateButton = widget.querySelector(".generate-summary-btn");
  const timeframeSelect = widget.querySelector("#summary-timeframe");
  const summaryContent = widget.querySelector(".summary-content");
  const summaryPlaceholder = widget.querySelector(".summary-placeholder");
  const summaryMetadata = widget.querySelector(".summary-metadata");
  const summaryGeneratedAt = widget.querySelector(".summary-generated-at");
  const loadingStatus = widget.querySelector(".summary-status");
  const errorMessage = widget.querySelector(".summary-error");

  if (!generateButton || !timeframeSelect || !summaryContent || !loadingStatus || !errorMessage) {
    return;
  }

  generateButton.addEventListener("click", async function () {
    const timeframe = timeframeSelect.value;
    if (!timeframe) {
      errorMessage.textContent =
        widget.dataset.timeframeError || "Select a timeframe before generating a summary.";
      errorMessage.classList.remove("d-none");
      return;
    }

    generateButton.disabled = true;
    loadingStatus.classList.remove("d-none");
    errorMessage.classList.add("d-none");

    const formData = new FormData();
    formData.append("pid", widget.dataset.pid || "");
    formData.append("timeframe", timeframe);
    formData.append("force_refresh", "1");
    formData.append("csrf_token_form", widget.dataset.csrfToken || "");

    try {
      const response = await fetch(widget.dataset.generateUrl, {
        method: "POST",
        headers: { "X-Requested-With": "XMLHttpRequest" },
        body: formData,
      });
      const responseData = await ChartSummaryRequest.parseJsonResponse(response);

      if (!responseData.success || typeof responseData.summary_html !== "string") {
        ChartSummaryRequest.logFailure("application error");
        throw new Error(ChartSummaryRequest.genericErrorMessage);
      }

      summaryContent.innerHTML = responseData.summary_html;
      summaryContent.classList.remove("d-none");
      if (summaryPlaceholder) {
        summaryPlaceholder.classList.add("d-none");
      }
      if (summaryMetadata) {
        summaryMetadata.classList.remove("d-none");
      }
      if (summaryGeneratedAt) {
        summaryGeneratedAt.textContent = new Date().toLocaleString();
      }
    } catch (error) {
      errorMessage.textContent =
        error.message === ChartSummaryRequest.genericErrorMessage
          ? error.message
          : ChartSummaryRequest.genericErrorMessage;
      errorMessage.classList.remove("d-none");
    } finally {
      loadingStatus.classList.add("d-none");
      generateButton.disabled = false;
    }
  });
}

if (typeof document !== "undefined") {
  const initializeWidgets = function () {
    document.querySelectorAll(".chart-summary-widget").forEach(function (widget) {
      initPatientSummaryWidget({ containerId: widget.id });
    });
  };
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", initializeWidgets);
  } else {
    initializeWidgets();
  }
}

if (typeof window !== "undefined") {
  window.initPatientSummaryWidget = initPatientSummaryWidget;
}
