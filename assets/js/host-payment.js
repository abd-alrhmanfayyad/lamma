function initializeHostPaymentEntry(root) {
    const form = root.querySelector('[data-host-payment-entry]');
    if (!form) return;

    const partial = form.querySelector('[data-partial-payment]');
    const reference = form.querySelector('[data-payment-reference]');
    function updateFields() {
        // Disable hidden fields so their old values stay out of the request.
        partial.hidden = form.elements.mode.value !== 'partial';
        form.elements.amount.disabled = partial.hidden;
        form.elements.amount.required = !partial.hidden;
        reference.hidden = form.elements.method.value === 'cash';
        form.elements.reference.disabled = reference.hidden;
    }
    form.addEventListener('change', updateFields);
    updateFields();
}

initializeHostPaymentEntry(document);

const hostPaymentDialog = document.querySelector('[data-host-payment-dialog]');
if (hostPaymentDialog && typeof hostPaymentDialog.showModal === 'function') {
    const body = hostPaymentDialog.querySelector('[data-payment-dialog-body]');
    const loading = hostPaymentDialog.querySelector('[data-payment-dialog-loading]');
    const error = hostPaymentDialog.querySelector('[data-payment-dialog-error]');
    const fallback = error.querySelector('[data-payment-dialog-fallback]');
    const footer = hostPaymentDialog.querySelector('[data-payment-dialog-footer]');
    const heading = hostPaymentDialog.querySelector('h2');
    let opener;
    let busy = false;
    let saved = false;

    function refreshCards(panel) {
        const cardSelector = `[data-host-payment-card="${CSS.escape(panel.dataset.reservation)}"]`;
        const totals = {
            total_price: panel.dataset.totalPrice,
            paid_amount: panel.dataset.paidAmount,
            remaining_amount: panel.dataset.remainingAmount,
        };
        // Update every card for this reservation with the totals from the server.
        document.querySelectorAll(cardSelector).forEach((card) => {
            for (const [field, value] of Object.entries(totals)) {
                const target = card.querySelector(`[data-payment-total="${field}"]`);
                if (target) target.textContent = value;
            }
            const recordLink = card.querySelector('[data-host-payment-open="record"]');
            if (recordLink) recordLink.hidden = panel.dataset.canRecord !== '1';
        });
    }

    async function loadPanel(url, options) {
        if (busy) return;
        busy = true;
        loading.hidden = false;
        error.hidden = true;
        body.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(url, options);
            if (!response.ok) throw new Error('Payment panel unavailable');
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const panel = page.querySelector('[data-host-payment-panel]');
            if (!panel) throw new Error('Payment panel unavailable');
            saved = panel.hasAttribute('data-payment-recorded');
            refreshCards(panel);
            heading.textContent = panel.dataset.paymentTitle;
            body.replaceChildren(panel);
            initializeHostPaymentEntry(body);
            footer.hidden = !saved;
            body.scrollTop = 0;
            const focus = panel.querySelector('[role="status"], [role="alert"]') || heading;
            if (!showFormError(panel)) focus.focus({preventScroll: true});
        } catch {
            error.hidden = false;
            fallback.focus();
        } finally {
            busy = false;
            body.removeAttribute('aria-busy');
            loading.hidden = true;
        }
    }

    document.addEventListener('click', (event) => {
        const link = event.target.closest('[data-host-payment-open]');
        if (!link || event.defaultPrevented || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        opener = link;
        heading.textContent = link.dataset.hostPaymentOpen === 'record'
            ? heading.dataset.paymentEntryTitle : link.textContent.trim();
        // Keep a direct link to the payment page if the dialog fails to load.
        fallback.href = link.href;
        const url = new URL(link.href);
        url.searchParams.set('view', 'fragment');
        hostPaymentDialog.showModal();
        document.documentElement.classList.add('host-payment-modal-open');
        loadPanel(url);
    });

    hostPaymentDialog.addEventListener('submit', (event) => {
        const form = event.target;
        if (form.getAttribute('method') === 'dialog' && !busy) return;
        event.preventDefault();
        if (busy) return;
        const url = new URL(form.getAttribute('action'), window.location.href);
        const data = new FormData(form, event.submitter);
        loadPanel(url, {method: 'POST', body: new URLSearchParams(data)});
    });
    hostPaymentDialog.addEventListener('cancel', (event) => {
        if (busy) event.preventDefault();
    });
    hostPaymentDialog.addEventListener('close', () => {
        document.documentElement.classList.remove('host-payment-modal-open');
        if (saved && document.querySelector('[data-host-dashboard]')) {
            window.location.reload();
            return;
        }
        saved = false;
        body.replaceChildren();
        error.hidden = true;
        footer.hidden = true;
        // A final payment can hide the original button, so focus the history link instead.
        const focus = opener.hidden ? opener.parentElement.querySelector('[data-host-payment-open="history"]') : opener;
        focus?.focus();
    });
}
