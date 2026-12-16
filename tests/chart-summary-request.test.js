const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const test = require("node:test");
const vm = require("node:vm");

const source = fs.readFileSync(
    path.join(__dirname, "../public/assets/js/chart-summary-request.js"),
    "utf8",
);
const messages = [];
const context = vm.createContext({
    console: { error: (message) => messages.push(message) },
});
vm.runInContext(source, context);

test("non-JSON session response is replaced with the generic message", async () => {
    const body = "Site ID is missing from session data! secret response detail";

    await assert.rejects(
        context.ChartSummaryRequest.parseJsonResponse({
            ok: true,
            headers: { get: () => "text/plain" },
            text: async () => body,
        }),
        (error) => {
            assert.equal(
                error.message,
                context.ChartSummaryRequest.genericErrorMessage,
            );
            assert.equal(error.message.includes(body), false);
            return true;
        },
    );
    assert.deepEqual(messages, [
        "Chart Summary request returned a session response.",
    ]);
});

test("JSON responses are parsed and network failures remain generic", async () => {
    const result = await context.ChartSummaryRequest.parseJsonResponse({
        ok: true,
        headers: { get: () => "application/json; charset=utf-8" },
        text: async () => '{"success":true}',
    });
    assert.equal(result.success, true);

    await assert.rejects(
        context.ChartSummaryRequest.parseJsonResponse({
            ok: true,
            headers: { get: () => "application/json" },
            text: async () => {
                throw new Error("sensitive network detail");
            },
        }),
        (error) => {
            assert.equal(
                error.message,
                context.ChartSummaryRequest.genericErrorMessage,
            );
            assert.equal(error.message.includes("sensitive"), false);
            return true;
        },
    );
});
