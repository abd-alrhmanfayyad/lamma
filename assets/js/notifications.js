(() => {
    const bell = document.querySelector('[data-notification-bell]');
    if (!bell) return;

    const text = JSON.parse(bell.dataset.text);
    const base = bell.dataset.base;
    const locale = document.documentElement.lang;
    const dateLocale = document.documentElement.dataset.dateLocale;
    const dateOptions = { timeZone: 'Asia/Amman' };
    const dayKey = new Intl.DateTimeFormat('en-CA', {
        ...dateOptions, year: 'numeric', month: '2-digit', day: '2-digit',
    });
    const timeLabel = new Intl.DateTimeFormat(dateLocale, {
        ...dateOptions, dateStyle: 'medium', timeStyle: 'short',
    });
    const number = new Intl.NumberFormat(dateLocale);
    const amount = new Intl.NumberFormat(dateLocale, {
        style: 'currency', currency: 'JOD', maximumFractionDigits: 3, minimumFractionDigits: 0,
    });
    const trigger = bell.querySelector('[data-bell-button]');
    const badge = bell.querySelector('[data-unread-count]');
    const dialog = bell.querySelector('dialog');
    const close = bell.querySelector('[data-bell-close]');
    const narrow = matchMedia('(max-width: 640px)');
    let snapshot = '0';
    let latestRequest = 0;
    let latestStatus = 0;
    let busy = false;

    const views = Array.from(document.querySelectorAll('[data-notification-view]'), root => ({
        root, kind: root.dataset.notificationView, state: 'all', group: 'all', items: [], next: null, version: 0,
        list: root.querySelector('[data-notification-list]'),
        status: root.querySelector('[data-view-status]'),
        retry: root.querySelector('[data-retry]'),
        more: root.querySelector('[data-more]'),
        markAll: root.querySelector('[data-mark-all]'),
    }));
    const preview = views.find(view => view.kind === 'preview');
    const inbox = views.find(view => view.kind === 'page');

    const interpolate = (message, values) => message.replace(/\{(\w+)\}/g, (_, key) => values[key]);

    function showUnread({ unread, snapshot: boundary }, request) {
        // Ignore a late response if a newer request already updated the badge.
        if (request < latestStatus) return;
        latestStatus = request;
        snapshot = boundary;
        badge.hidden = unread === 0;
        badge.textContent = unread > 99 ? '99+' : number.format(unread);
        trigger.setAttribute('aria-label', unread > 0
            ? text.title + ' · ' + interpolate(text.unreadCount, { count: number.format(unread) }) : text.title);
        views.forEach(view => { view.markAll.disabled = busy || unread === 0; });
    }

    async function request(query, change) {
        const version = ++latestRequest;
        const params = new URLSearchParams({ lang: locale, ...query });
        const options = { headers: { Accept: 'application/json' }, cache: 'no-store' };
        if (change) {
            options.method = 'POST';
            options.body = new URLSearchParams({ ...change, csrf: bell.dataset.csrf });
        }
        const response = await fetch(base + 'notification-feed.php?' + params, options);
        if (!response.ok) {
            throw new Error(response.status === 401 || response.status === 403 ? 'signIn' : 'error');
        }
        const result = await response.json();
        showUnread(result, version);
        return result;
    }

    function make(tag, className, value) {
        const element = document.createElement(tag);
        element.className = className;
        if (value !== undefined) element.textContent = value;
        return element;
    }

    function icon(name) {
        const ns = 'http://www.w3.org/2000/svg';
        const svg = document.createElementNS(ns, 'svg');
        const use = document.createElementNS(ns, 'use');
        svg.setAttribute('class', 'icon');
        svg.setAttribute('aria-hidden', 'true');
        use.setAttribute('href', base + 'assets/images/icons.svg#' + name);
        svg.append(use);
        return svg;
    }

    function row(view, item) {
        const li = make('li', 'notification-row');
        li.dataset.read = String(item.read);
        const content = make('button', 'notification-entry');
        content.type = 'button';
        content.dataset.notificationId = item.id;
        content.addEventListener('click', () => update(view, 'open', item.id));

        const heading = make('span', 'notification-entry-title fw-bold', text.events[item.type] || text.title);
        heading.append(make('span', 'notification-sr', ' · ' + text[item.read ? 'read' : 'unread']));
        const details = make('span', 'notification-entry-details');
        details.append(heading);
        if (item.property) {
            details.append(make('bdi', 'notification-property', item.property));
        }
        if (item.stars) {
            details.append(make('span', 'notification-detail', interpolate(text.starRating, { stars: number.format(item.stars) })));
        }
        if (item.price) {
            details.append(make('span', 'notification-detail', interpolate(text.priceChange, {
                option: text[item.price.option], old: amount.format(item.price.old), new: amount.format(item.price.new),
            })));
        }
        if (!item.available) {
            details.append(make('span', 'notification-detail', text.stale));
        }
        const time = make('time', 'notification-time', timeLabel.format(new Date(item.created)));
        time.dateTime = item.created;
        details.append(time);
        content.append(icon(item.type === 'price_drop' ? 'heart' : item.type === 'review_received' ? 'star' : 'bell'), details);
        li.append(content);

        const toggleLabel = text[item.read ? 'unreadItem' : 'readItem'];
        const toggle = make('button', 'notification-action notification-toggle');
        toggle.append(icon(item.read ? 'mark-unread' : 'check'));
        toggle.dataset.tooltip = toggleLabel;
        toggle.type = 'button';
        toggle.dataset.notificationId = item.id;
        toggle.dataset.toggleItem = 'true';
        toggle.setAttribute('aria-label', toggleLabel + ' · ' + heading.firstChild.textContent);
        toggle.addEventListener('click', () => update(view, item.read ? 'unread' : 'read', item.id));
        li.append(toggle);
        return li;
    }

    function render(view) {
        const active = document.activeElement;
        const restore = view.list.contains(active) ? active.dataset.notificationId : null;
        const toggle = active.dataset.toggleItem;
        const groups = new Map();
        const now = Date.now();
        const today = dayKey.format(now);
        const yesterday = dayKey.format(now - 86400000);
        const fragment = document.createDocumentFragment();
        for (const item of view.items) {
            const date = dayKey.format(new Date(item.created));
            const key = view.kind === 'preview' ? 'all' : date === today ? 'today' : date === yesterday ? 'yesterday' : 'earlier';
            if (!groups.has(key)) {
                const list = make('ul', 'notification-list');
                if (key !== 'all') fragment.append(make('h2', 'notification-group', text[key]));
                fragment.append(list);
                groups.set(key, list);
            }
            groups.get(key).append(row(view, item));
        }
        view.list.replaceChildren(fragment);
        // Restore keyboard focus after rebuilding the list.
        if (restore) {
            const matches = view.list.querySelectorAll('[data-notification-id]');
            const current = Array.from(matches).find(item => item.dataset.notificationId === restore && item.dataset.toggleItem === toggle);
            (current || view.list.querySelector('button') || view.root.querySelector('[data-state][aria-pressed="true"]')).focus();
        }
        if (view.more) view.more.hidden = !view.next;
    }

    async function load(view, append = false, background = false) {
        if (background && view.list.getAttribute('aria-busy') === 'true') return;
        const version = ++view.version;
        const before = append ? view.next : null;
        const query = { view: view.kind, state: view.state, group: view.group };
        if (before) query.before = before;
        if (!background) {
            view.retry.hidden = true;
            view.status.textContent = text.loading;
            view.list.setAttribute('aria-busy', 'true');
            if (view.more) view.more.disabled = true;
        }
        try {
            const result = await request(query);
            if (version !== view.version) return;
            const oldItems = append ? view.items : [];
            // Skip notifications already shown when loading another page.
            const oldIds = new Set(oldItems.map(item => item.id));
            view.items = [...oldItems, ...result.items.filter(item => !oldIds.has(item.id))];
            view.next = result.next;
            render(view);
            view.status.textContent = view.items.length ? '' : text[view.state === 'unread' ? 'emptyUnread' : 'empty'];
        } catch (error) {
            if (version !== view.version || background) return;
            view.status.textContent = text[error.message === 'signIn' ? 'signIn' : 'error'];
            view.retry.hidden = false;
        } finally {
            if (version === view.version) {
                view.list.removeAttribute('aria-busy');
                if (view.more) view.more.disabled = false;
            }
        }
    }

    async function update(view, action, id) {
        if (busy || (action === 'read_all' && snapshot === '0')) return;
        busy = true;
        views.forEach(item => { item.markAll.disabled = true; });
        // Mark only the notifications known at the time of the click as read.
        const boundary = snapshot;
        view.retry.hidden = true;
        try {
            const result = await request({}, action === 'read_all' ? { action, snapshot: boundary } : { action, id });
            if (action === 'open' && result.url) {
                window.location.assign(base + result.url);
                return;
            }
            for (const current of views) {
                current.version++;
                current.list.removeAttribute('aria-busy');
                if (current.more) current.more.disabled = false;
                current.items = current.items.map(item => {
                    const affected = action === 'read_all' ? BigInt(item.id) <= BigInt(boundary) : item.id === id;
                    return affected ? { ...item, read: action !== 'unread' } : item;
                }).filter(item => current.state !== 'unread' || !item.read);
                render(current);
            }
            const status = action === 'open' ? 'stale' : action === 'read_all' ? 'allRead' : 'itemUpdated';
            view.status.textContent = text[status];
            if (action === 'open' || (view.state === 'unread' && view.next && view.items.length < (view.kind === 'preview' ? 5 : 20))) {
                await load(view);
                if (action === 'open') view.status.textContent = text.stale;
            }
        } catch (error) {
            view.status.textContent = text[error.message === 'signIn' ? 'signIn' : 'updateError'];
        } finally {
            busy = false;
            views.forEach(item => { item.markAll.disabled = snapshot === '0'; });
        }
    }

    function loadState(view, state) {
        view.state = state;
        view.root.querySelectorAll('[data-state]').forEach(tab => {
            tab.setAttribute('aria-pressed', String(tab.dataset.state === state));
        });
        view.items = [];
        view.next = null;
        render(view);
        load(view);
    }

    for (const view of views) {
        view.root.querySelectorAll('[data-state]').forEach(button => {
            button.addEventListener('click', () => {
                if (busy || view.state === button.dataset.state) return;
                loadState(view, button.dataset.state);
            });
        });
        view.root.querySelector('[data-group]')?.addEventListener('change', event => {
            if (busy) {
                event.target.value = view.group;
                return;
            }
            view.group = event.target.value;
            view.items = [];
            view.next = null;
            render(view);
            load(view);
        });
        view.retry.addEventListener('click', () => load(view));
        view.markAll.addEventListener('click', () => update(view, 'read_all'));
        view.more?.addEventListener('click', () => load(view, true));
    }

    trigger.hidden = false;
    bell.querySelector('[data-bell-link]').hidden = true;
    let hoverPreview = false;
    let leaveTimer;

    function openPreview(onHover) {
        hoverPreview = onHover;
        document.querySelector('.navbar .menu')?.removeAttribute('open');
        // A passive preview must not move focus away from the current field.
        if (onHover) dialog.open = true;
        else if (narrow.matches) dialog.showModal();
        else dialog.show();
        trigger.setAttribute('aria-expanded', 'true');
        if (!onHover) close.focus();
        loadState(preview, onHover ? 'unread' : 'all');
    }

    bell.addEventListener('pointerenter', event => {
        clearTimeout(leaveTimer);
        if (event.pointerType === 'mouse' && !narrow.matches && !dialog.open) openPreview(true);
    });
    bell.addEventListener('pointerleave', () => {
        if (!hoverPreview) return;
        leaveTimer = setTimeout(() => {
            if (hoverPreview && dialog.open && !dialog.matches(':has(:focus-visible)')) dialog.close();
        }, 220);
    });
    trigger.addEventListener('click', () => {
        if (!dialog.open) openPreview(false);
        else if (hoverPreview) {
            hoverPreview = false;
            close.focus();
            loadState(preview, 'all');
        } else dialog.close();
    });
    close.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        if (dialog.open) return;
        clearTimeout(leaveTimer);
        trigger.setAttribute('aria-expanded', 'false');
        if ((!hoverPreview && document.activeElement === document.body) || dialog.contains(document.activeElement)) trigger.focus();
        hoverPreview = false;
    });
    narrow.addEventListener('change', () => { if (dialog.open) dialog.close(); });
    document.addEventListener('click', event => {
        if (!dialog.open) return;
        if (!bell.contains(event.target)) dialog.close();
        else if (narrow.matches && event.target === dialog && event.clientY < dialog.getBoundingClientRect().top) dialog.close();
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && dialog.open) dialog.close();
    });

    function refresh() {
        if (document.hidden || busy) return;
        // Avoid replacing a list while someone is using it or reading older pages.
        if (dialog.open && !preview.list.contains(document.activeElement)) load(preview, false, true);
        else if (inbox && !dialog.open && inbox.items.length <= 20 && !inbox.list.contains(document.activeElement)) {
            load(inbox, false, true);
        } else request({ view: 'count' }).catch(() => {});
    }

    if (inbox) load(inbox);
    else refresh();
    document.addEventListener('visibilitychange', refresh);
    window.addEventListener('pageshow', event => { if (event.persisted) refresh(); });
    window.addEventListener('notifications:refresh', refresh);
    setInterval(refresh, 30000);
})();
