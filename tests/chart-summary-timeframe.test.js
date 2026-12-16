const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const test = require("node:test");
const vm = require("node:vm");

test("retries preserve the selected timeframe after the widget is replaced", () => {
  for (const failure of ["success", "error"]) {
    // Arrange
    const requests = [];
    const alerts = [];
    let retry;
    const element = {
      0: {
        dataset: {
          pid: "123",
          generateUrl: "/generate",
          csrfToken: "test-token",
          timeframeError: "Select a timeframe.",
        },
      },
      val: () => (selectorExists ? "1 year" : undefined),
      addClass() { return this; },
      removeClass() { return this; },
      find() { return this; },
      html() { return this; },
      text() { return this; },
      prop() { return this; },
      on(event, handler) { retry = handler; return this; },
    };
    let selectorExists = true;
    const jquery = (value) => typeof value === "function" ? undefined : element;
    jquery.ajax = (request) => requests.push(request);
    const context = vm.createContext({ $: jquery, console, alert: (message) => alerts.push(message) });
    const requestHelper = fs.readFileSync(
      path.join(__dirname, "../public/assets/js/chart-summary-request.js"),
      "utf8",
    );
    vm.runInContext(requestHelper, context);
    const source = fs.readFileSync(path.join(__dirname, "../public/assets/js/chart-summary.js"), "utf8");
    vm.runInContext(source + "\nglobalThis.chartSummary = ChartSummary;", context);
    context.chartSummary.config.generateSummaryUrl = "/generate";

    // Act
    context.chartSummary.generateSummary(123);
    if (failure === "success") {
      requests[0].success({ success: false, message: "Failed" });
    } else {
      requests[0].error({ responseText: "{}" }, "error", "Failed");
    }
    requests[0].complete();
    retry.call(element);

    // Assert
    assert.equal(requests.length, 2);
    assert.equal(requests[1].data.timeframe, "1 year");
    assert.deepEqual(alerts, []);
  }
});
