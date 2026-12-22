const bookingForm = document.querySelector('.stay-booking');

if (bookingForm) {
    const price = bookingForm.querySelector('[data-booking-price]');
    const deposit = bookingForm.querySelector('[data-booking-deposit]');
    const totals = bookingForm.querySelector('[data-booking-totals]');
    const calendar = bookingForm.querySelector('.stay-calendar');
    const nativeDate = bookingForm.querySelector('[data-native-date]');
    const dateInput = nativeDate.querySelector('input');
    const message = bookingForm.querySelector('[data-calendar-message]');
    const monthLabel = calendar.querySelector('[data-calendar-month]');
    const selectionLabel = calendar.querySelector('[data-calendar-selection]');
    const returnButton = calendar.querySelector('[data-calendar-return]');
    const grid = calendar.querySelector('[data-calendar-days]');
    const previous = calendar.querySelector('[data-calendar-prev]');
    const next = calendar.querySelector('[data-calendar-next]');
    const locale = document.documentElement.lang === 'ar' ? 'ar-JO' : 'en-JO';
    const monthFormat = new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric', timeZone: 'UTC' });
    const weekdayFormat = new Intl.DateTimeFormat(locale, { weekday: locale === 'ar-JO' ? 'narrow' : 'short', timeZone: 'UTC' });
    const fullWeekdayFormat = new Intl.DateTimeFormat(locale, { weekday: 'long', timeZone: 'UTC' });
    const dateFormat = new Intl.DateTimeFormat(locale, { dateStyle: 'full', timeZone: 'UTC' });
    const dayFormat = new Intl.NumberFormat(locale);
    const selectedRate = bookingForm.querySelector('input[name="type"]:checked');
    let type = selectedRate?.value ?? '';
    let month = dateInput.min.slice(0, 7);
    let availability = {};
    let request;
    let loading = false;
    let validatedDate = '';

    function showTotals(rate) {
        price.textContent = rate.dataset.price;
        deposit.textContent = rate.dataset.deposit;
        totals.hidden = false;
    }

    function utcDate(date) {
        return new Date(date + 'T00:00:00Z');
    }

    function say(text) {
        const failed = [calendar.dataset.error, calendar.dataset.required, calendar.dataset.lost].includes(text);
        message.setAttribute('role', failed ? 'alert' : 'status');
        message.textContent = text;
        message.hidden = text === '';
    }

    function monthForSelection() {
        if (dateInput.value && dateInput.value >= dateInput.min && dateInput.value <= dateInput.max) {
            return dateInput.value.slice(0, 7);
        }
        dateInput.value = '';
        return dateInput.min.slice(0, 7);
    }

    function updateHeading() {
        monthLabel.textContent = monthFormat.format(utcDate(month + '-01'));
        previous.disabled = month <= dateInput.min.slice(0, 7);
        next.disabled = month >= dateInput.max.slice(0, 7);
    }

    function updateSelection() {
        selectionLabel.textContent = validatedDate ? dateFormat.format(utcDate(validatedDate)) : '';
        returnButton.hidden = !validatedDate || validatedDate.startsWith(month + '-');
    }

    function renderDays() {
        const display = document.createDocumentFragment();
        for (let weekday = 0; weekday < 7; weekday++) {
            const label = document.createElement('span');
            const date = new Date(Date.UTC(2024, 0, 1 + weekday));
            label.className = 'stay-calendar-weekday';
            label.textContent = weekdayFormat.format(date);
            label.title = fullWeekdayFormat.format(date);
            label.setAttribute('aria-label', label.title);
            display.append(label);
        }

        // Shift the first day into a grid that starts on Monday.
        const offset = (utcDate(month + '-01').getUTCDay() + 6) % 7;
        for (const [date, status] of Object.entries(availability)) {
            const day = Number(date.slice(-2));
            const button = document.createElement('button');
            button.className = 'stay-calendar-' + status;
            button.type = 'button';
            button.dataset.date = date;
            button.disabled = status !== 'available';
            button.textContent = dayFormat.format(day);
            button.setAttribute('aria-label', dateFormat.format(utcDate(date)) + ' · ' + calendar.dataset[status]);
            if (status === 'available') {
                button.setAttribute('aria-pressed', String(date === dateInput.value));
            }
            if (day === 1) {
                button.style.gridColumnStart = offset + 1;
            }
            display.append(button);
        }
        grid.replaceChildren(display);
    }

    async function loadMonth(newMonth, focusSelection = false) {
        // Cancel the previous request when the guest switches months.
        request?.abort();
        const current = new AbortController();
        request = current;
        month = newMonth;
        loading = true;
        availability = {};
        grid.replaceChildren();
        updateHeading();
        updateSelection();
        calendar.setAttribute('aria-busy', 'true');
        say(calendar.dataset.loading);

        try {
            const query = new URLSearchParams({ id: calendar.dataset.property, type, month });
            const response = await fetch('availability.php?' + query, { signal: current.signal });
            if (!response.ok) {
                throw new Error('Availability request failed');
            }
            const data = await response.json();
            if (request !== current) {
                return;
            }
            dateInput.min = data.today;
            dateInput.max = data.lastDate;
            if (month < data.today.slice(0, 7) || month > data.lastDate.slice(0, 7)) {
                validatedDate = '';
                // Keep the old value until the replacement month can report a lost selection.
                const target = dateInput.value >= dateInput.min && dateInput.value <= dateInput.max
                    ? dateInput.value : dateInput.min;
                loadMonth(target.slice(0, 7), focusSelection);
                return;
            }
            availability = data.days;
            const hadDate = Boolean(dateInput.value);
            if (dateInput.value && (dateInput.value < data.today || dateInput.value > data.lastDate)) {
                dateInput.value = '';
                validatedDate = '';
            }
            if (dateInput.value.startsWith(month + '-')) {
                if (availability[dateInput.value] === 'available') {
                    validatedDate = dateInput.value;
                } else {
                    dateInput.value = '';
                    validatedDate = '';
                }
            }
            nativeDate.hidden = true;
            dateInput.required = false;
            calendar.hidden = false;
            updateHeading();
            updateSelection();
            renderDays();
            say(hadDate && !dateInput.value ? calendar.dataset.lost : '');
            if (focusSelection) {
                (grid.querySelector('[aria-pressed="true"]') || grid.querySelector('button:enabled')
                    || calendar.querySelector('[data-calendar-refresh]')).focus();
            }
        } catch (error) {
            if (request !== current) {
                return;
            }
            // Fall back to the browser's date field if the calendar fails to load.
            calendar.hidden = true;
            nativeDate.hidden = false;
            dateInput.required = true;
            say(calendar.dataset.error);
            if (focusSelection) dateInput.focus();
        } finally {
            if (request === current) {
                loading = false;
                calendar.removeAttribute('aria-busy');
            }
        }
    }

    function moveMonth(offset) {
        const date = utcDate(month + '-01');
        date.setUTCMonth(date.getUTCMonth() + offset);
        loadMonth(date.toISOString().slice(0, 7));
    }

    previous.addEventListener('click', () => moveMonth(-1));
    next.addEventListener('click', () => moveMonth(1));
    returnButton.addEventListener('click', () => loadMonth(monthForSelection(), true));
    calendar.querySelector('[data-calendar-refresh]').addEventListener('click', () => loadMonth(month));
    grid.addEventListener('click', (event) => {
        const date = event.target.dataset.date;
        if (availability[date] !== 'available') {
            return;
        }
        grid.querySelector('[aria-pressed="true"]')?.setAttribute('aria-pressed', 'false');
        event.target.setAttribute('aria-pressed', 'true');
        validatedDate = dateInput.value = date;
        updateSelection();
        say('');
    });

    bookingForm.addEventListener('change', (event) => {
        if (event.target.name === 'type') {
            showTotals(event.target);
            type = event.target.value;
            validatedDate = '';
            if (typeof fetch === 'function' && typeof AbortController === 'function') {
                loadMonth(monthForSelection());
            }
        }
    });

    bookingForm.addEventListener('submit', (event) => {
        // Only submit the date that the visible calendar has verified.
        if (!calendar.hidden && (loading || !validatedDate || validatedDate !== dateInput.value)) {
            event.preventDefault();
            say(loading ? calendar.dataset.loading : calendar.dataset.required);
            if (!loading) {
                grid.querySelector('button:not(:disabled)')?.focus();
            }
        }
    });

    if (selectedRate) {
        showTotals(selectedRate);
    }
    if (typeof fetch === 'function' && typeof AbortController === 'function') {
        if (type) {
            loadMonth(monthForSelection());
        }
        document.addEventListener('visibilitychange', () => {
            if (type && !document.hidden && !loading) {
                loadMonth(calendar.hidden ? monthForSelection() : month);
            }
        });
    }
}
