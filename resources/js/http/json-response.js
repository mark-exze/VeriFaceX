export const readJsonResponse = async (response) => {
    const rawBody = await response.text();

    try {
        return JSON.parse(rawBody);
    } catch {
        // Some local PHP configurations print diagnostic markup before the
        // controller's JSON. Recover the trailing JSON without exposing
        // server markup in the interface.
        const objectStarts = [...rawBody.matchAll(/\{/g)].map((match) => match.index);
        for (const start of objectStarts) {
            try {
                return JSON.parse(rawBody.slice(start).trim());
            } catch {
                // Try the next object boundary.
            }
        }

        if (response.status === 419) {
            throw new Error('Your session expired. Refresh the page, then enroll again.');
        }

        throw new Error(`The server returned an invalid response (HTTP ${response.status}). Refresh the page and try again.`);
    }
};
