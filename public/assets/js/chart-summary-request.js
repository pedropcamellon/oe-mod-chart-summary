(function (global) {
    const genericErrorMessage =
        "An error occurred. Please try again. If the problem continues, reload the page or sign in again.";

    function isJsonContentType(contentType) {
        return /(?:^|\/|\+)json(?:\s*;|$)/i.test(contentType || "");
    }

    async function parseJsonResponse(response) {
        let responseBody;
        try {
            responseBody = await response.text();
        } catch (_error) {
            logFailure();
            throw new Error(genericErrorMessage);
        }

        const contentType = response.headers && response.headers.get
            ? response.headers.get("content-type")
            : "";
        const isJson = isJsonContentType(contentType);
        const looksLikeSessionFailure =
            !isJson && /session|site id/i.test(responseBody);

        if (!response.ok || !isJson) {
            logFailure(looksLikeSessionFailure ? "session response" : "invalid response");
            throw new Error(genericErrorMessage);
        }

        try {
            return JSON.parse(responseBody);
        } catch (_error) {
            logFailure("invalid JSON");
            throw new Error(genericErrorMessage);
        }
    }

    function logFailure(reason) {
        const note = reason === "session response"
            ? "Chart Summary request returned a session response."
            : "Chart Summary request failed.";
        console.error(note);
    }

    global.ChartSummaryRequest = {
        genericErrorMessage,
        parseJsonResponse,
        logFailure,
    };
})(typeof window !== "undefined" ? window : globalThis);
