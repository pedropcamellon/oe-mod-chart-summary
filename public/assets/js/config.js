document.addEventListener("DOMContentLoaded", function () {
    const form = document.getElementById("configForm");
    const saveBtn = document.getElementById("saveBtn");
    const testBtn = document.getElementById("testConnectionBtn");
    const resultDiv = document.getElementById("resultMessage");

    function setButtonLabel(button, label) {
        button.textContent = label;
    }

    form.addEventListener("submit", function (e) {
        e.preventDefault();
        saveBtn.disabled = true;
        setButtonLabel(saveBtn, form.dataset.saving);

        const formData = new FormData(form);
        fetch(form.dataset.saveUrl, {
            method: "POST",
            body: formData,
        })
            .then(ChartSummaryRequest.parseJsonResponse)
            .then((data) => {
                showMessage(data.success, data.message);
                saveBtn.disabled = false;
                setButtonLabel(saveBtn, form.dataset.saveLabel);
            })
            .catch(() => {
                ChartSummaryRequest.logFailure();
                showMessage(false, ChartSummaryRequest.genericErrorMessage);
                saveBtn.disabled = false;
                setButtonLabel(saveBtn, form.dataset.saveLabel);
            });
    });

    testBtn.addEventListener("click", function () {
        testBtn.disabled = true;
        setButtonLabel(testBtn, form.dataset.testing);
        const formData = new FormData(form);
        fetch(form.dataset.testUrl, {
            method: "POST",
            body: formData,
        })
            .then(ChartSummaryRequest.parseJsonResponse)
            .then((data) => {
                showMessage(data.success, data.message);
                testBtn.disabled = false;
                setButtonLabel(testBtn, form.dataset.testLabel);
            })
            .catch(() => {
                ChartSummaryRequest.logFailure();
                showMessage(false, ChartSummaryRequest.genericErrorMessage);
                testBtn.disabled = false;
                setButtonLabel(testBtn, form.dataset.testLabel);
            });
    });

    function showMessage(success, message) {
        resultDiv.style.display = "block";
        resultDiv.className = "alert " + (success ? "alert-success" : "alert-danger");
        resultDiv.textContent = String(message || "");

        setTimeout(function () {
            resultDiv.style.display = "none";
        }, 5000);
    }
});
