// The dialog where a host adds a manual booking. The forms come from host/calendar.php?view=manual.
function initializeBookingForms(root) {
    root.querySelectorAll('[data-mode-form]').forEach((form) => {
        const mode = form.querySelector('[data-mode]');
        const update = () => {
            form.querySelectorAll('[data-modes]').forEach((field) => {
                field.hidden = !field.dataset.modes.split(' ').includes(mode.value);
                field.querySelectorAll('input, select, textarea').forEach((input) => {
                    input.disabled = field.hidden;
                    if (input.hasAttribute('data-required')) input.required = !field.hidden;
                });
            });
        };
        mode.addEventListener('change', update);
        update();
    });

    const placeForm = root.querySelector('[data-manual-place-form]');
    if (!placeForm) return;

    const bookingForm = placeForm.closest('#host-manual-booking').querySelector('[data-manual-booking-form]');
    // Carry the selected day and booking type over when switching properties.
    placeForm.addEventListener('submit', () => {
        if (!bookingForm) return;
        const date = bookingForm.elements.booking_day.value;
        if (date) {
            placeForm.elements.day.value = date;
            placeForm.elements.month.value = date.slice(0, 7);
        }
        placeForm.elements.type.value = bookingForm.elements.type.value;
    });
    placeForm.elements.property.addEventListener('change', () => placeForm.requestSubmit());
}

const bookingDialog = document.querySelector('[data-manual-dialog]');
if (bookingDialog && typeof bookingDialog.showModal === 'function') {
    const trigger = document.querySelector('[data-manual-dialog-trigger]');
    const body = bookingDialog.querySelector('[data-manual-dialog-body]');
    const loading = bookingDialog.querySelector('[data-manual-dialog-loading]');
    const error = bookingDialog.querySelector('[data-manual-dialog-error]');
    const footer = bookingDialog.querySelector('[data-manual-dialog-footer]');
    let entryUrl;
    let currentUrl;
    let booked = false;

    function loadBooking(url, request) {
        loadIntoDialog({body, loading, error}, url, request, '[data-manual-booking-fragment]', (fragment, address) => {
            currentUrl = address;
            booked = fragment.hasAttribute('data-manual-booking-success');
            body.replaceChildren(fragment);
            initializeNumberSteps(body);
            footer.hidden = !booked;
            initializeBookingForms(body);
            body.scrollTop = 0;
            const focus = body.querySelector('[role="alert"], [role="status"][tabindex]') ||
                body.querySelector('.host-manual-review-title') ||
                body.querySelector('[name="booking_day"]') || body.querySelector('[name="property"]');
            if (!showFormError(body)) focus?.focus({preventScroll: true});
        });
    }

    trigger.addEventListener('click', (event) => {
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        const url = new URL(trigger.href);
        url.hash = '';
        url.searchParams.set('view', 'manual');
        entryUrl = url;
        currentUrl = url.href;
        bookingDialog.showModal();
        document.documentElement.classList.add('host-booking-modal-open');
        loadBooking(url);
    });

    bookingDialog.addEventListener('submit', (event) => {
        event.preventDefault();
        const form = event.target;
        const url = new URL(form.getAttribute('action'), currentUrl);
        if (url.origin !== window.location.origin) return;
        url.hash = '';
        const data = new URLSearchParams(new FormData(form));
        if (form.method === 'get') {
            url.search = data;
            loadBooking(url);
        } else {
            loadBooking(url, {method: 'POST', body: data});
        }
    });

    bookingDialog.addEventListener('click', (event) => {
        if (event.target.closest('[data-manual-dialog-retry]')) loadBooking(entryUrl);
        if (event.target.closest('[data-manual-edit]')) {
            body.querySelector('[data-manual-review]').hidden = true;
            const bookingForm = body.querySelector('[data-manual-booking-form]');
            bookingForm.hidden = false;
            bookingForm.elements.booking_day.focus();
        }
        if (event.target.closest('[data-manual-dialog-close]') && !isDialogBusy(body)) bookingDialog.close();
    });
    bookingDialog.addEventListener('cancel', (event) => {
        if (isDialogBusy(body)) event.preventDefault();
    });
    bookingDialog.addEventListener('close', () => {
        document.documentElement.classList.remove('host-booking-modal-open');
        if (booked) {
            window.location.reload();
            return;
        }
        body.replaceChildren();
        error.hidden = true;
        trigger.focus();
    });
    if (trigger.hasAttribute('data-manual-dialog-auto')) {
        const currentPage = new URL(window.location.href);
        currentPage.searchParams.delete('open');
        if (currentPage.hash === '#host-manual-booking') currentPage.hash = '';
        window.history.replaceState(window.history.state, '', currentPage);
        trigger.click();
    }
}
