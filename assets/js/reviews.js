(() => {
    function shorten(root) {
        root.querySelectorAll('[data-expand]').forEach(button => {
            const comment = button.previousElementSibling;
            const more = button.textContent;
            comment.classList.add('rv-short');
            const checkOverflow = () => {
                if (comment.classList.contains('rv-short')) {
                    button.hidden = comment.scrollHeight <= comment.clientHeight;
                }
            };
            // Check again after resizing because the same comment may now fit.
            new ResizeObserver(checkOverflow).observe(comment);
            button.onclick = () => {
                const collapsed = comment.classList.toggle('rv-short');
                button.textContent = collapsed ? more : button.dataset.less;
                button.setAttribute('aria-expanded', String(!collapsed));
            };
        });
    }
    shorten(document);

    const more = document.querySelector('#reviews [data-more]');
    more?.addEventListener('click', async event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        if (more.hasAttribute('aria-busy')) return;
        const error = document.querySelector('[data-load-error]');
        error.textContent = '';
        more.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(more.href);
            if (!response.ok) throw Error();
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const list = page.querySelector('[data-review-list]');
            if (!list?.firstElementChild) throw Error();
            const first = list.firstElementChild;
            shorten(list);
            document.querySelector('[data-review-list]').append(...list.children);
            // Move focus to the first newly loaded review.
            first.focus();
            const next = page.querySelector('#reviews [data-more]');
            if (next) more.href = next.getAttribute('href');
            else more.remove();
        } catch {
            error.textContent = error.dataset.loadError;
        } finally {
            more.removeAttribute('aria-busy');
        }
    });

    const notice = document.querySelector('[data-notice]');
    if (notice) document.getElementById('review-' + notice.dataset.notice)?.prepend(notice);

    document.querySelectorAll('.rv-dialog').forEach(dialog => {
        const form = dialog.querySelector('form');
        const picker = form.querySelector('.rv-picker');
        const stars = form.elements.stars;
        const comment = form.elements.comment;
        const submit = form.querySelector('[type=submit]');
        const error = form.querySelector('[data-error]');
        const missing = form.querySelector('[data-stars-error]');
        const initial = [stars.value, comment.value];
        const opener = dialog.previousElementSibling;
        if (opener.hasAttribute('data-edit-seconds')) {
            const remaining = Math.max(0, Number(opener.dataset.editSeconds) * 1000 - performance.now());
            setTimeout(() => {
                opener.hidden = true;
                opener.previousElementSibling.hidden = true;
            }, remaining);
        }
        form.noValidate = true;

        function paint(value) {
            for (const radio of stars) {
                radio.parentElement.classList.toggle('rv-filled', Number(radio.value) <= Number(value));
            }
            form.querySelector('output').textContent = stars[Number(value) - 1]?.dataset.label || '';
        }
        function count() {
            // Count Unicode code points so a single emoji like a smiley counts once.
            const length = Array.from(comment.value).length;
            form.querySelector('.rv-counter span').textContent = length;
            error.textContent = length > 1000 ? form.dataset.long : '';
            return length;
        }
        function open() {
            dialog.showModal();
            (form.querySelector(':checked') || stars[0]).focus();
        }
        function close() {
            if (submit.disabled) return;
            const changed = initial[0] !== stars.value || initial[1] !== comment.value;
            if (changed && !confirm(form.dataset.discard)) return;
            form.reset();
            paint(stars.value);
            count();
            missing.textContent = '';
            dialog.close();
        }
        opener.onclick = open;
        dialog.oncancel = event => { event.preventDefault(); close(); };
        form.querySelectorAll('[data-close]').forEach(button => button.onclick = close);
        picker.onpointerover = event => {
            const radio = event.target.closest('label')?.querySelector('input');
            if (event.pointerType === 'mouse' && radio) paint(radio.value);
        };
        // Restore the chosen rating when the mouse leaves the stars.
        picker.onpointerleave = () => paint(stars.value);
        picker.onchange = () => {
            missing.textContent = '';
            paint(stars.value);
        };
        comment.oninput = count;
        paint(stars.value);
        if (dialog.hasAttribute('data-draft')) open();

        form.onsubmit = async event => {
            event.preventDefault();
            if (submit.disabled) return;
            if (!stars.value) {
                missing.textContent = form.dataset.missing;
                stars[0].focus();
                return;
            }
            if (count() > 1000) {
                comment.focus();
                return;
            }
            const label = submit.textContent;
            // Collect the rating before disabling the controls during submission.
            const data = new FormData(form);
            submit.disabled = true;
            submit.textContent = form.dataset.busy;
            form.setAttribute('aria-busy', 'true');
            comment.readOnly = true;
            picker.parentElement.disabled = true;
            try {
                const response = await fetch(form.action, {
                    method: 'POST', body: data, headers: { Accept: 'application/json' },
                    signal: AbortSignal.timeout(20000)
                });
                const result = await response.json();
                if (result.success || ['review_exists', 'review_edit_closed'].includes(result.key)) {
                    location.reload();
                    return;
                }
                error.textContent = result.message || form.dataset.failed;
            } catch {
                error.textContent = form.dataset.failed;
            } finally {
                submit.disabled = false;
                submit.textContent = label;
                form.removeAttribute('aria-busy');
                comment.readOnly = false;
                picker.parentElement.disabled = false;
            }
        };
    });
})();
