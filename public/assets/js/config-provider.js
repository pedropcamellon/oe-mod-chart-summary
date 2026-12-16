document.addEventListener("DOMContentLoaded", function () {
    const providerSelect = document.getElementById("provider");
    const providerFieldsets = document.querySelectorAll(".provider-settings");
    const secretToggles = document.querySelectorAll(".toggle-secret");

    function updateProviderFields() {
        providerFieldsets.forEach(function (fieldset) {
            const selected = fieldset.dataset.provider === providerSelect.value;
            fieldset.style.display = selected ? "" : "none";
            fieldset.querySelectorAll(".provider-setting").forEach(function (input) {
                const hasSecret = input.dataset.settingType === "secret" && input.dataset.hasSecret === "1";
                input.required = selected && input.dataset.required === "1" && !hasSecret;
            });
        });
    }

    providerSelect.addEventListener("change", updateProviderFields);
    updateProviderFields();

    secretToggles.forEach(function (button) {
        button.addEventListener("click", function () {
            const input = document.getElementById(button.dataset.target);
            if (!input) {
                return;
            }
            const showSecret = input.type === "password";
            input.type = showSecret ? "text" : "password";
            button.textContent = showSecret ? button.dataset.hideLabel : button.dataset.showLabel;
            button.setAttribute(
                "aria-label",
                showSecret ? button.dataset.hideAriaLabel : button.dataset.showAriaLabel,
            );
        });
    });
});
