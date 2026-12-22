(() => {
    const feedback = document.querySelector('[data-favorite-feedback]');
    if (!feedback) return;

    const message = feedback.querySelector('[role="status"]');
    const undo = feedback.querySelector('[data-favorite-undo]');
    const empty = document.querySelector('[data-favorites-empty]');
    let removed = null;
    let timer;
    const positionKey = empty ? 'lamma-favorites-position' : 'lamma-results-position';
    const cards = document.querySelector('.stay-cards');

    // Remember the card's position so the guest can return to the same spot.
    function rememberPosition(card) {
        if (!card) return;
        try {
            sessionStorage.setItem(positionKey, JSON.stringify({
                id: card.id, top: card.getBoundingClientRect().top, y: scrollY,
            }));
        } catch { /* The fragment still points to the card without storage. */ }
    }

    cards?.addEventListener('click', event => {
        if (event.target.closest('a')) rememberPosition(event.target.closest('.stay-card'));
    });
    if (cards && /^#stay-\d+$/.test(location.hash)) {
        window.addEventListener('pageshow', event => {
            if (event.persisted || performance.getEntriesByType('navigation')[0]?.type !== 'navigate') return;
            try {
                const position = JSON.parse(sessionStorage.getItem(positionKey));
                if (position?.id !== location.hash.slice(1)) return;
                sessionStorage.removeItem(positionKey);
                const card = document.getElementById(position.id);
                const y = card ? scrollY + card.getBoundingClientRect().top - position.top : position.y;
                window.scrollTo({ top: y, behavior: 'instant' });
            } catch { /* Keep native fragment navigation. */ }
        });
    }

    function setSaved(form, saved) {
        form.querySelector('button').setAttribute('aria-pressed', String(saved));
        form.elements.namedItem('action').value = saved ? 'remove' : 'add';
    }

    const channel = 'BroadcastChannel' in window ? new BroadcastChannel('lamma-favorites') : null;
    let syncRequest = null;
    let pending = 0;
    let syncNeeded = false;
    async function syncFavorites() {
        if (!feedback.dataset.syncToken) return;
        // Wait for local changes to finish before syncing with other tabs.
        if (pending) {
            syncNeeded = true;
            return;
        }
        syncNeeded = false;
        syncRequest?.abort();
        const request = new AbortController();
        syncRequest = request;
        try {
            const response = await fetch('favorite.php', {
                method: 'POST', headers: { Accept: 'application/json' }, signal: request.signal,
                body: new URLSearchParams({ action: 'state', csrf: feedback.dataset.syncToken }),
            });
            if (!response.ok) return;
            const result = await response.json();
            if (request.signal.aborted) return;
            const ids = new Set(result.ids.map(String));
            if (empty) {
                const shown = Array.from(cards.querySelectorAll('.stay-card:not([hidden])'), card => card.id.slice(5));
                if (shown.join() !== [...ids].join()) location.reload();
                return;
            }
            document.querySelectorAll('[data-favorite-form]').forEach(form => {
                const saved = ids.has(form.elements.property_id.value);
                setSaved(form, saved);
                if (saved && removed === form) {
                    removed = null;
                    undo.hidden = true;
                    announce('');
                }
            });
        } catch { /* Retry when this tab becomes visible again. */ }
        finally {
            if (request === syncRequest) syncRequest = null;
        }
    }
    channel?.addEventListener('message', syncFavorites);
    window.addEventListener('pageshow', event => {
        if (event.persisted) syncFavorites();
    });
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) syncFavorites();
    });

    function scheduleDismissal() {
        clearTimeout(timer);
        // Keep the message visible while the guest hovers or focuses Undo.
        if (!message.textContent || feedback.matches(':hover') || undo.matches(':focus-visible')) return;
        timer = setTimeout(() => {
            message.textContent = '';
            undo.hidden = true;
            removed = null;
        }, removed ? 8000 : 4200);
    }

    function announce(text) {
        message.textContent = text;
        scheduleDismissal();
    }

    feedback.addEventListener('mouseenter', () => clearTimeout(timer));
    feedback.addEventListener('mouseleave', scheduleDismissal);
    undo.addEventListener('focus', scheduleDismissal);
    undo.addEventListener('blur', scheduleDismissal);
    if (message.textContent) announce(message.textContent);

    async function change(form, action) {
        const button = form.querySelector('button');
        if (button.disabled) return;
        const keyboard = button.matches(':focus-visible');
        if (syncRequest) {
            syncRequest.abort();
            syncNeeded = true;
        }
        pending++;
        const indicator = removed === form && empty ? undo : button;
        // Delay the spinner to avoid a flash on quick requests.
        const loading = setTimeout(() => indicator.setAttribute('aria-busy', 'true'), 300);
        button.disabled = true;
        if (undo) undo.disabled = true;

        try {
            const data = new FormData(form);
            data.set('action', action);
            const response = await fetch(form.getAttribute('action'), {
                method: 'POST',
                headers: { Accept: 'application/json' },
                body: data,
            });
            const result = await response.json();
            if (result.redirect) {
                rememberPosition(form.closest('.stay-card'));
                window.location.assign(result.redirect);
                return;
            }
            if (!response.ok) {
                const error = { expired: 'expired', favorite_unavailable: 'unavailable' }[result.error];
                announce(feedback.dataset[error] || feedback.dataset.failed);
                return;
            }

            setSaved(form, result.saved);
            channel?.postMessage('changed');
            window.dispatchEvent(new Event('notifications:refresh'));
            const restored = result.saved && removed === form;
            const card = form.closest('.stay-card');
            removed = result.saved ? null : form;
            undo.hidden = result.saved;
            if (empty) {
                // Hide the card so Undo can restore it without rebuilding it.
                card.hidden = !result.saved;
                const count = cards.querySelectorAll('.stay-card:not([hidden])').length;
                empty.hidden = count > 0;
                document.querySelector('[data-favorites-count]').textContent = count;
                if (!result.saved) {
                    card.querySelectorAll('.price-alert').forEach(alert => alert.remove());
                }
                if (result.saved) card.parentElement.prepend(card);
                else if (keyboard) {
                    undo.disabled = false;
                    undo.focus();
                }
            }
            if (restored) {
                button.disabled = false;
                button.focus();
            }
            if (!matchMedia('(prefers-reduced-motion: reduce)').matches) {
                button.querySelector('svg').animate(
                    { transform: ['scale(1)', result.saved ? 'scale(1.2)' : 'scale(.78)', 'scale(1)'] },
                    { duration: 260, easing: 'ease-out' }
                );
            }
            announce(result.saved ? feedback.dataset.added : feedback.dataset.removed);
        } catch {
            announce(feedback.dataset.failed);
        } finally {
            clearTimeout(loading);
            indicator.removeAttribute('aria-busy');
            pending--;
            if (!pending && syncNeeded) syncFavorites();
            button.disabled = false;
            if (undo) undo.disabled = false;
        }
    }

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!form.matches('[data-favorite-form]')) return;
        event.preventDefault();
        change(form, form.elements.namedItem('action').value);
    });
    undo?.addEventListener('click', () => {
        if (removed) change(removed, 'add');
    });
})();
