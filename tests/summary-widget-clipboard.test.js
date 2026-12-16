const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const test = require("node:test");
const vm = require("node:vm");

function setup(clipboard) {
  const messages = [];
  const context = vm.createContext({
    window: {},
    navigator: { clipboard },
    alert: (message) => messages.push(message),
  });
  const source = fs.readFileSync(
    path.join(__dirname, "../public/assets/js/summary-widget.js"),
    "utf8",
  );
  vm.runInContext(source, context);
  return { copy: context.copyPatientSummaryToClipboard, messages };
}

test("copies the summary before showing success", async () => {
  // Arrange
  let resolveCopy;
  let copiedText;
  const { copy, messages } = setup({
    writeText(text) {
      copiedText = text;
      return new Promise((resolve) => { resolveCopy = resolve; });
    },
  });
  // Act
  const copying = copy("Example summary");

  // Assert
  assert.equal(copiedText, "Example summary");
  assert.deepEqual(messages, []);

  // Act
  resolveCopy();
  await copying;

  // Assert
  assert.deepEqual(messages, ["Copied to clipboard!"]);
});

test("reports clipboard rejection without claiming success", async () => {
  // Arrange
  const { copy, messages } = setup({
    writeText: () => Promise.reject(new Error("Permission denied")),
  });

  // Act
  await copy("Example summary");

  // Assert
  assert.deepEqual(messages, ["Could not copy the summary. Select and copy it manually."]);
});

test("explains manual copying when clipboard access is unavailable", async () => {
  // Arrange
  const { copy, messages } = setup(undefined);

  // Act
  await copy("Example summary");

  // Assert
  assert.match(messages[0], /HTTPS or localhost/);
  assert.match(messages[0], /copy the summary manually/);
});

test("does nothing when there is no summary", async () => {
  // Arrange
  const { copy, messages } = setup({
    writeText: () => assert.fail("unexpected clipboard write"),
  });

  // Act
  await copy("");

  // Assert
  assert.deepEqual(messages, []);
});
