function initializeCalendarForms(root) {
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

initializeCalendarForms(document);

const bookingDialog = document.querySelector('[data-manual-dialog]');
if (bookingDialog && typeof bookingDialog.showModal === 'function') {
    const trigger = document.querySelector('[data-manual-dialog-trigger]');
    const body = bookingDialog.querySelector('[data-manual-dialog-body]');
    const loading = bookingDialog.querySelector('[data-manual-dialog-loading]');
    const error = bookingDialog.querySelector('[data-manual-dialog-error]');
    const footer = bookingDialog.querySelector('[data-manual-dialog-footer]');
    let entryUrl;
    let currentUrl;
    let busy = false;
    let booked = false;

    async function loadBooking(url, request = {}) {
        if (busy) return;
        busy = true;
        loading.hidden = false;
        error.hidden = true;
        body.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(url, request);
            if (!response.ok) throw new Error('Booking request failed');
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const fragment = page.querySelector('[data-manual-booking-fragment]');
            if (!fragment) throw new Error('Booking form unavailable');
            currentUrl = response.url;
            booked = fragment.hasAttribute('data-manual-booking-success');
            body.replaceChildren(fragment);
            initializeNumberSteps(body);
            footer.hidden = !booked;
            initializeCalendarForms(body);
            body.scrollTop = 0;
            const focus = body.querySelector('[role="alert"], [role="status"][tabindex]') ||
                body.querySelector('.host-manual-review-title') ||
                body.querySelector('[name="booking_day"]') || body.querySelector('[name="property"]');
            if (!showFormError(body)) focus?.focus({preventScroll: true});
        } catch {
            error.hidden = false;
            error.querySelector('button').focus();
        } finally {
            busy = false;
            body.removeAttribute('aria-busy');
            loading.hidden = true;
        }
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
        if (event.target.closest('[data-manual-dialog-close]') && !busy) bookingDialog.close();
    });
    bookingDialog.addEventListener('cancel', (event) => {
        if (busy) event.preventDefault();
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

let monthly = document.querySelector('[data-host-monthly]');
if (monthly) {
    let data;
    let drafts = [];
    let loadingMonth = false;
    const propertyFilter = document.querySelector('[data-calendar-property-filter]');
    const propertySelect = propertyFilter?.elements.property;
    const savedRanges = () => data.blocks.map((block) => ({
        ...block, start: block.start_datetime, end: block.end_datetime
    }));
    // Two periods can meet at the same time without overlapping.
    const overlaps = (range, candidate) => range.start < candidate.end && range.end > candidate.start;
    const dbTime = (value) => value.replace('T', ' ').padEnd(19, ':00');
    const inputTime = (value) => value.replace(' ', 'T');
    const dayAfter = (value) => {
        const date = new Date(value + 'T00:00:00Z');
        if (Number.isNaN(date.getTime())) return '';
        date.setUTCDate(date.getUTCDate() + 1);
        return date.toISOString().slice(0, 10);
    };

    function virtualBlocks() {
        let ranges = savedRanges();
        drafts.forEach(({fields, range}) => {
            if (fields.action === 'close') {
                ranges.push({...range, reason: fields.reason});
                return;
            }
            ranges = ranges.flatMap((block) => {
                if (String(block.id) !== fields.closure) return [block];
                // Keep the closed parts on either side of the reopened period.
                const kept = [];
                if (block.start < range.start) kept.push({...block, id: null, end: range.start});
                if (range.end < block.end) kept.push({...block, id: null, start: range.end});
                return kept;
            });
        });
        return ranges;
    }

    function slotStatus(slot, blocks) {
        return ['available', 'outside', 'blocked'].includes(slot.fixed) && blocks.some((block) => overlaps(slot, block))
            ? 'blocked' : slot.fixed;
    }

    function notify(key) {
        const message = monthly.querySelector('[data-monthly-error]');
        message.textContent = key ? data.labels[key] : '';
        if (key) message.scrollIntoView({block: 'nearest'});
    }

    function node(tag, text = '') {
        const element = document.createElement(tag);
        element.textContent = text;
        return element;
    }

    function renderClosures(blocks) {
        const container = monthly.querySelector('[data-monthly-closures]');
        container.replaceChildren();
        const day = monthly.dataset.day;
        const overnight = data.days[day].overnight;
        const selection = {start: day + ' 00:00:00', end: overnight?.end || dayAfter(day) + ' 00:00:00'};
        blocks.filter((block) => overlaps(block, selection)).forEach((block) => {
            const article = node('div');
            article.className = 'monthly-block';
            const range = node('bdi', block.start.slice(0, 16) + ' – ' + block.end.slice(0, 16));
            article.append(node('p', data.labels.blocked), range);
            if (block.reason) article.append(node('p', block.reason));
            if (block.id && block.end > data.now && container.dataset.canEdit === '1') {
                const details = node('details');
                details.append(node('summary', data.labels.split));
                const form = node('form');
                form.dataset.stageReopen = String(block.id);
                const mode = node('select');
                mode.name = 'reopen_mode';
                for (const key of ['whole', 'partial']) {
                    const option = node('option', data.labels[key]);
                    option.value = key;
                    mode.append(option);
                }
                const typeLabel = node('label');
                typeLabel.className = 'monthly-wide';
                typeLabel.append(node('span', data.labels.open), mode);
                form.append(typeLabel);
                for (const [name, title, value] of [['open_start', 'from', block.start], ['open_end', 'until', block.end]]) {
                    const label = node('label');
                    const input = node('input');
                    input.type = 'datetime-local';
                    input.step = '1';
                    input.name = name;
                    input.value = inputTime(value);
                    label.hidden = true;
                    label.append(node('span', data.labels[title]), input);
                    mode.addEventListener('change', () => { label.hidden = mode.value !== 'partial'; });
                    form.append(label);
                }
                form.append(node('button', data.labels.stage));
                details.append(form);
                article.append(details);
            }
            container.append(article);
        });
    }

    function renderDraft() {
        const blocks = virtualBlocks();
        monthly.querySelectorAll('[data-monthly-day]').forEach((cell) => {
            const day = cell.dataset.monthlyDay;
            const description = [day];
            cell.querySelectorAll('[data-marker]').forEach((marker) => {
                const slot = data.days[day][marker.dataset.marker];
                marker.dataset.status = slotStatus(slot, blocks);
                description.push(data.types[marker.dataset.marker] + ' ' + data.labels[marker.dataset.status]);
            });
            cell.setAttribute('aria-label', description.join(' · '));
        });
        const day = monthly.dataset.day;
        monthly.querySelectorAll('[data-slot-label]').forEach((status) => {
            const slot = data.days[day][status.dataset.slotLabel];
            const state = slotStatus(slot, blocks);
            status.dataset.status = state;
            status.querySelector('i').dataset.status = state;
            status.querySelector('span').textContent = data.labels[state];
        });
        monthly.querySelectorAll('[data-slot-action]').forEach((button) => {
            const slot = data.days[day][button.dataset.slotAction];
            const matching = blocks.filter((block) => overlaps(slot, block));
            const fixed = ['available', 'outside'].includes(slot.fixed);
            const canOpen = fixed && matching.length === 1 && Boolean(matching[0].id);
            button.hidden = !fixed || (matching.length > 0 && !canOpen);
            button.dataset.reopen = canOpen ? String(matching[0].id) : '';
            button.textContent = data.labels[canOpen ? 'open' : 'close'];
            button.setAttribute('aria-label', button.textContent + ' ' + data.types[button.dataset.slotAction]);
        });
        renderClosures(blocks);
        const draft = monthly.querySelector('[data-monthly-draft]');
        if (draft) {
            draft.hidden = drafts.length === 0;
            draft.textContent = drafts.length + ' · ' + data.labels.draft;
            monthly.querySelector('[data-monthly-save]').disabled = drafts.length === 0;
            monthly.querySelector('[data-monthly-undo]').hidden = drafts.length === 0;
        }
    }

    function stage(fields, range) {
        if (!range.start || !range.end || range.start >= range.end || range.end <= data.now ||
            (fields.reopen_mode !== 'whole' && range.start < data.now)) {
            notify('invalid');
            return;
        }
        if (drafts.length >= 100) {
            notify('limit');
            return;
        }
        if (fields.action === 'close' && [...virtualBlocks(), ...data.busy.map((period) => ({
            start: period.start_datetime, end: period.end_datetime
        }))].some((block) => overlaps(range, block))) {
            notify('conflict');
            return;
        }
        if (fields.action === 'reopen' && drafts.some((entry) => entry.fields.closure === fields.closure)) {
            notify('changed');
            return;
        }
        drafts.push({fields, range});
        notify('');
        renderDraft();
        monthly.querySelector('[data-monthly-draft]')?.focus({preventScroll: true});
    }

    function reopen(id, start, end) {
        const block = savedRanges().find((candidate) => String(candidate.id) === id);
        if (!block || start < block.start || end > block.end) {
            notify('invalid');
            return;
        }
        const whole = start === block.start && end === block.end;
        stage({action: 'reopen', closure: id, original_start: block.start, original_end: block.end,
            reopen_mode: whole ? 'whole' : 'partial', open_start: inputTime(start), open_end: inputTime(end)}, {start, end});
    }

    function setMonth(element) {
        data = JSON.parse(element.querySelector('[data-monthly-data]').textContent);
        monthly = element;
        renderDraft();
    }

    async function loadMonth(url, {saving = false, property = monthly.dataset.property} = {}) {
        if (loadingMonth) return;
        loadingMonth = true;
        if (propertySelect) propertySelect.disabled = true;
        monthly.setAttribute('aria-busy', 'true');
        try {
            const request = saving
                ? {method: 'POST', body: new URLSearchParams({csrf: monthly.dataset.csrf, action: 'save_calendar',
                    changes: JSON.stringify(drafts.map((entry) => entry.fields))})} : {};
            const response = await fetch(url, request);
            if (!response.ok) throw new Error('Calendar request failed');
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const replacement = page.querySelector('[data-host-monthly]');
            const result = replacement?.querySelector('[data-monthly-result]');
            if (!replacement || replacement.dataset.property !== property || (saving && !result)) {
                throw new Error('Incorrect calendar response');
            }
            // Keep drafts across months until a save succeeds or the property changes.
            if (result?.dataset.monthlyResult === 'saved' || property !== monthly.dataset.property) drafts = [];
            monthly.replaceWith(replacement);
            setMonth(replacement);
            const trigger = document.querySelector('[data-manual-dialog-trigger]');
            const newTrigger = page.querySelector('[data-manual-dialog-trigger]');
            if (trigger && newTrigger) trigger.setAttribute('href', newTrigger.getAttribute('href'));
            if (propertyFilter) {
                for (const name of ['month', 'day']) {
                    propertyFilter.elements[name].value = monthly.dataset[name];
                }
            }
            const languageLink = document.querySelector('.header-actions .language');
            const newLanguageLink = page.querySelector('.header-actions .language');
            if (languageLink && newLanguageLink) languageLink.setAttribute('href', newLanguageLink.getAttribute('href'));
            history.replaceState(history.state, '', response.url);
            (result || monthly.querySelector('[aria-current="date"]'))?.focus({preventScroll: result?.dataset.monthlyResult !== 'error'});
        } catch {
            notify('failed');
        } finally {
            loadingMonth = false;
            if (propertySelect) {
                propertySelect.value = monthly.dataset.property;
                propertySelect.disabled = false;
            }
            monthly.removeAttribute('aria-busy');
        }
    }

    setMonth(monthly);
    propertyFilter?.addEventListener('submit', (event) => {
        event.preventDefault();
        const property = propertySelect.value;
        if (loadingMonth || property === monthly.dataset.property) return;
        if (drafts.length && !window.confirm(propertyFilter.dataset.discardMessage)) {
            propertySelect.value = monthly.dataset.property;
            return;
        }
        const url = new URL(window.location.href);
        url.search = new URLSearchParams(new FormData(propertyFilter));
        url.hash = '';
        loadMonth(url, {property});
    });
    propertySelect?.addEventListener('change', () => propertyFilter.requestSubmit());
    document.addEventListener('click', (event) => {
        if (!monthly.contains(event.target)) return;
        const link = event.target.closest('[data-calendar-link]');
        if (link) {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            loadMonth(link.href);
            return;
        }
        if (loadingMonth) return;
        if (event.target.closest('[data-monthly-save]') && drafts.length) {
            loadMonth(monthly.dataset.saveUrl, {saving: true});
        } else if (event.target.closest('[data-monthly-undo]')) {
            drafts = [];
            notify('');
            renderDraft();
        } else {
            const button = event.target.closest('[data-slot-action]');
            if (!button) return;
            const slot = data.days[monthly.dataset.day][button.dataset.slotAction];
            const block = savedRanges().find((candidate) => String(candidate.id) === button.dataset.reopen);
            if (block) {
                reopen(String(block.id), block.start > slot.start ? block.start : slot.start, block.end < slot.end ? block.end : slot.end);
            } else {
                stage({action: 'close', close_mode: 'option', first_day: monthly.dataset.day, type: button.dataset.slotAction,
                    range_start: inputTime(slot.start), range_end: inputTime(slot.end)}, slot);
            }
        }
    });
    document.addEventListener('submit', (event) => {
        if (!monthly.contains(event.target)) return;
        const form = event.target;
        if (!form.dataset.stageClosure && !form.dataset.stageReopen) return;
        event.preventDefault();
        if (loadingMonth) return;
        const fields = Object.fromEntries(new FormData(form));
        if (form.dataset.stageReopen) {
            const block = savedRanges().find((candidate) => String(candidate.id) === form.dataset.stageReopen);
            if (!block) return;
            const partial = fields.reopen_mode === 'partial';
            if (partial && (!fields.open_start || !fields.open_end)) {
                notify('invalid');
                return;
            }
            reopen(form.dataset.stageReopen, partial ? dbTime(fields.open_start) : block.start,
                partial ? dbTime(fields.open_end) : block.end);
        } else {
            const mode = form.dataset.stageClosure;
            // End a full-day closure at midnight after the last selected day.
            const range = mode === 'days'
                ? {start: fields.first_day + ' 00:00:00', end: dayAfter(fields.last_day) + ' 00:00:00'}
                : {start: dbTime(fields.range_start), end: dbTime(fields.range_end)};
            stage({...fields, action: 'close', close_mode: mode}, range);
        }
    });
    window.addEventListener('beforeunload', (event) => {
        if (drafts.length) event.preventDefault();
    });
}
