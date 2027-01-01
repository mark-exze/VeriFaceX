export async function readMonitoringResponse(response) {
    if (response.redirected || response.status === 401 || response.status === 419) {
        const error = new Error('Your sign-in session expired. Refresh this page and sign in again before restarting the cameras.');
        error.sessionExpired = true;
        throw error;
    }
    const type = response.headers.get('content-type') || '';
    if (!type.includes('application/json') && !type.includes('+json')) {
        throw new Error(response.status >= 500
            ? `The monitoring server is temporarily unavailable (${response.status}). Last confirmed counts are preserved. Check the connection and try again.`
            : `The monitoring server returned an unexpected page (${response.status}). Refresh this page before restarting the cameras.`);
    }
    try {
        const payload = await response.json();
        if (!payload || typeof payload !== 'object' || Array.isArray(payload)) throw new Error();
        return payload;
    } catch {
        throw new Error('The monitoring server returned an incomplete response. Last confirmed counts are preserved. Try again when the connection is stable.');
    }
}
