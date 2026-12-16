/**
 * OpenEMR Patient Chart Summary dashboard
 *
 * @package   OpenEMR
 * @link      http://www.open-emr.org
 * @author    Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

const ChartSummary = (function () {
  function init(config) {
    this.config = config || this.config || {};
    const widget = document.querySelector(".chart-summary-page");
    if (!widget) {
      return;
    }

    $(".generate-summary-btn").on("click", function () {
      const pid = widget.dataset.pid;
      const timeframe = $("#summary-timeframe").val();
      generateSummary(pid, true, timeframe);
    });
  }

  function generateSummary(pid, forceRefresh = false, selectedTimeframe = null) {
    if (!pid) {
      return;
    }

    const $summaryWidget = $(".chart-summary-page");
    const timeframe = selectedTimeframe || $("#summary-timeframe").val();
    const $error = $summaryWidget.find(".summary-error");
    if (!timeframe) {
      $error
        .text($summaryWidget[0].dataset.timeframeError)
        .removeClass("d-none");
      return;
    }

    $summaryWidget.find(".summary-status").removeClass("d-none");
    $summaryWidget.find(".generate-summary-btn").prop("disabled", true);
    $error.addClass("d-none");

    const csrfToken = $summaryWidget[0].dataset.csrfToken;
    $.ajax({
      url: $summaryWidget[0].dataset.generateUrl || ChartSummary.config.generateSummaryUrl,
      type: "POST",
      data: {
        pid: pid,
        timeframe: timeframe,
        force_refresh: forceRefresh ? 1 : 0,
        csrf_token_form: csrfToken,
      },
      dataType: "json",
      success: function (response) {
        if (response.success && typeof response.summary_html === "string") {
          $summaryWidget.find(".summary-content")
            .html(response.summary_html)
            .removeClass("d-none");
          $summaryWidget.find(".summary-placeholder").addClass("d-none");
          $summaryWidget.find(".summary-timestamp").text(response.timestamp || "just now");
          return;
        }

        ChartSummaryRequest.logFailure("application error");
        $error
          .text(ChartSummaryRequest.genericErrorMessage)
          .removeClass("d-none");
        $(".generate-summary-btn").on("click", function () {
          generateSummary(pid, forceRefresh, timeframe);
        });
      },
      error: function () {
        ChartSummaryRequest.logFailure();
        $error
          .text(ChartSummaryRequest.genericErrorMessage)
          .removeClass("d-none");
        $(".generate-summary-btn").on("click", function () {
          generateSummary(pid, forceRefresh, timeframe);
        });
      },
      complete: function () {
        $summaryWidget.find(".summary-status").addClass("d-none");
        $summaryWidget.find(".generate-summary-btn").prop("disabled", false);
      },
    });
  }

  return {
    init: init,
    config: {},
    generateSummary: generateSummary,
  };
})();

$(function () {
  ChartSummary.init();
});
