const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const test = require("node:test");
const vm = require("node:vm");

function setup(fetch) {
    const elements = {};
    for (const id of [
        "configForm", "saveBtn", "testConnectionBtn", "resultMessage", "provider",
        "openai-key", "local-key",
    ]) {
        elements[id] = {
            dataset: {}, style: {}, listeners: {}, children: [],
            classList: { add() {}, remove() {} },
            textContent: "",
            attributes: {},
            addEventListener(event, callback) { this.listeners[event] = callback; },
            appendChild(child) { this.children.push(child); },
            setAttribute(name, value) { this.attributes[name] = value; },
        };
    }

    const openaiKey = elements["openai-key"];
    openaiKey.type = "password";
    openaiKey.dataset = { settingType: "secret", required: "1", hasSecret: "0" };
    const openaiModel = {
        dataset: { settingType: "text", required: "1" },
        style: {}, listeners: {},
    };
    const localUrl = {
        dataset: { settingType: "url", required: "1" },
        style: {}, listeners: {},
    };
    const localModel = {
        dataset: { settingType: "text", required: "1" },
        style: {}, listeners: {},
    };
    const localKey = elements["local-key"];
    localKey.type = "password";
    localKey.dataset = { settingType: "secret", required: "0", hasSecret: "1" };

    const openaiSettings = {
        dataset: { provider: "openai" }, style: {},
        querySelectorAll() { return [openaiKey, openaiModel]; },
    };
    const localSettings = {
        dataset: { provider: "local" }, style: {},
        querySelectorAll() { return [localUrl, localModel, localKey]; },
    };
    const toggleSecret = {
        dataset: {
            target: "openai-key",
            showLabel: "Show",
            hideLabel: "Hide",
            showAriaLabel: "Show secret",
            hideAriaLabel: "Hide secret",
        },
        listeners: {},
        textContent: "Show",
        attributes: { "aria-label": "Show secret" },
        addEventListener(event, callback) { this.listeners[event] = callback; },
        setAttribute(name, value) { this.attributes[name] = value; },
    };

    Object.assign(elements.configForm.dataset, {
        saveUrl: "/save?x=1&y=2", testUrl: "/test", saving: "Saving...",
        saveLabel: "Save <configuration>", saveError: "Save failed",
        testing: "Testing...", testLabel: "Test", testError: "Test failed",
    });
    elements.provider.value = "openai";

    const readyListeners = [];
    const document = {
        getElementById(id) { return elements[id]; },
        querySelectorAll(selector) {
            if (selector === ".provider-settings") return [openaiSettings, localSettings];
            if (selector === ".toggle-secret") return [toggleSecret];
            return [];
        },
        createTextNode(text) { return { text }; },
        addEventListener(event, callback) {
            assert.equal(event, "DOMContentLoaded");
            readyListeners.push(callback);
        },
    };
    const context = vm.createContext({
        document, fetch, FormData: class { constructor(form) { this.form = form; } },
        setTimeout() {},
    });
    for (const script of ["config-provider.js", "chart-summary-request.js", "config.js"]) {
        const source = fs.readFileSync(path.join(__dirname, "../public/assets/js", script), "utf8");
        vm.runInContext(source, context);
    }
    readyListeners.forEach((callback) => callback());
    return { elements, openaiSettings, localSettings, openaiKey, localKey, localUrl, localModel, toggleSecret };
}

test("registry-driven provider fields and secret toggles update the form", () => {
    // Arrange
    const form = setup(() => assert.fail("unexpected request"));

    // Assert
    assert.equal(form.openaiKey.required, true);
    assert.equal(form.openaiSettings.style.display, "");
    assert.equal(form.localSettings.style.display, "none");

    // Act
    form.elements.provider.value = "local";
    form.elements.provider.listeners.change();

    // Assert
    assert.equal(form.openaiSettings.style.display, "none");
    assert.equal(form.localSettings.style.display, "");
    assert.equal(form.localUrl.required, true);
    assert.equal(form.localModel.required, true);
    assert.equal(form.localKey.required, false);

    // Act
    form.elements.provider.value = "openai";
    form.openaiKey.dataset.hasSecret = "1";
    form.elements.provider.listeners.change();

    // Assert
    assert.equal(form.openaiKey.required, false);

    // Act
    form.toggleSecret.listeners.click();

    // Assert
    assert.equal(form.openaiKey.type, "text");
    assert.equal(form.toggleSecret.textContent, "Hide");
    assert.equal(form.toggleSecret.attributes["aria-label"], "Hide secret");

    // Act
    form.toggleSecret.listeners.click();

    // Assert
    assert.equal(form.openaiKey.type, "password");
    assert.equal(form.toggleSecret.textContent, "Show");
    assert.equal(form.toggleSecret.attributes["aria-label"], "Show secret");
});

test("save and connection test use configured URLs and safely display results", async () => {
    // Arrange
    const requests = [];
    const { elements } = setup((url, options) => {
        requests.push({ url, options });
        return url === "/test"
            ? Promise.reject(new Error("offline"))
            : Promise.resolve({
                ok: true,
                headers: { get: () => "application/json" },
                text: () => Promise.resolve('{"success":true,"message":"<saved>"}'),
            });
    });
    // Act
    elements.configForm.listeners.submit({ preventDefault() {} });

    // Assert
    assert.equal(elements.saveBtn.disabled, true);

    // Act
    await new Promise(setImmediate);

    // Assert
    assert.equal(requests[0].url, "/save?x=1&y=2");
    assert.equal(requests[0].options.method, "POST");
    assert.equal(elements.saveBtn.disabled, false);
    assert.equal(elements.saveBtn.textContent, "Save <configuration>");
    assert.equal(elements.resultMessage.textContent, "<saved>");

    // Act
    elements.testConnectionBtn.listeners.click();
    await new Promise(setImmediate);

    // Assert
    assert.equal(requests[1].url, "/test");
    assert.equal(elements.testConnectionBtn.disabled, false);
    assert.equal(
        elements.resultMessage.textContent,
        "An error occurred. Please try again. If the problem continues, reload the page or sign in again.",
    );
});
