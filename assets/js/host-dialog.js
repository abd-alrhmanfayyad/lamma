// Loads a part of another host page into an open dialog. The booking and the payment dialog use it.
// `selector` finds the part in the answer, and `show` receives it with the address of the answer.
async function loadIntoDialog({body, loading, error}, url, request, selector, show) {
    if (isDialogBusy(body)) return;
    loading.hidden = false;
    error.hidden = true;
    body.setAttribute('aria-busy', 'true');
    try {
        const response = await fetch(url, request);
        if (!response.ok) throw new Error('Dialog request failed');
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const part = page.querySelector(selector);
        if (!part) throw new Error('Dialog content unavailable');
        show(part, response.url);
    } catch {
        error.hidden = false;
        // The booking dialog has a button to try again, and the payment dialog a link to the payment page.
        error.querySelector('button, a').focus();
    } finally {
        body.removeAttribute('aria-busy');
        loading.hidden = true;
    }
}

// A dialog must not close or send twice while it waits for an answer.
function isDialogBusy(body) {
    return body.hasAttribute('aria-busy');
}
