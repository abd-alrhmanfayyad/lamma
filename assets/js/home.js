function initializeHero(carousel) {
    const slides = carousel.querySelectorAll('.hero-slide');
    if (slides.length < 2) return;

    const controls = carousel.querySelector('[data-hero-controls]');
    const indicators = [...controls.querySelectorAll('[data-hero-index]')];
    const toggle = controls.querySelector('[data-hero-rotation]');
    const icon = toggle.querySelector('use');
    const iconUrl = icon.getAttribute('href').split('#')[0];
    const announcement = carousel.querySelector('[data-hero-announcement]');
    const captions = carousel.querySelectorAll('[data-hero-caption]');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const direction = getComputedStyle(carousel).direction === 'rtl' ? -1 : 1;
    const interval = 6000;
    const images = new Map();
    let current = 0;
    let requested = 0;
    let playing = !reducedMotion.matches;
    let hovered = window.matchMedia('(hover: hover)').matches && carousel.matches(':hover');
    let gesture = null;
    let pending = null;
    let advanceTimer;
    let preloadTimer;

    const wrap = (index) => (index + slides.length) % slides.length;
    const canRotate = () => playing && !hovered && !gesture && !document.hidden;

    function loadImage(index, priority = 'low') {
        if (!images.has(index)) {
            const slide = slides[index];
            let image = slide.querySelector('img');
            if (!image) {
                // Template images stay inert until this frame is needed.
                image = slide.querySelector('template').content.firstElementChild.cloneNode(true);
                image.fetchPriority = priority;
                slide.append(image);
            }
            images.set(index, image.decode().then(() => true, () => image.complete && image.naturalWidth > 0));
        }
        return images.get(index);
    }

    function updateRotation() {
        const label = playing ? toggle.dataset.pauseLabel : toggle.dataset.playLabel;
        toggle.setAttribute('aria-label', label);
        toggle.title = label;
        icon.setAttribute('href', iconUrl + '#' + (playing ? 'pause' : 'play'));
        announcement.setAttribute('aria-live', playing ? 'off' : 'polite');
    }

    function schedule() {
        clearTimeout(advanceTimer);
        clearTimeout(preloadTimer);
        if (!canRotate()) {
            // A load started by the timer must not change the slide after rotation is suspended.
            if (pending && !pending.manual) {
                pending = null;
                requested = current;
            }
            return;
        }
        if (pending) return;

        const next = wrap(requested + 1);
        preloadTimer = setTimeout(() => loadImage(next), interval - 1800);
        advanceTimer = setTimeout(() => show(next, false), interval);
    }

    function setPlaying(value) {
        playing = value;
        updateRotation();
        schedule();
    }

    async function show(index, manual) {
        if (manual) setPlaying(false);
        const target = wrap(index);
        requested = target;
        const request = {manual};
        pending = request;
        schedule();

        if (target !== current) {
            const ready = await loadImage(target, manual ? 'auto' : 'low');
            if (pending !== request) return;
            if (ready) {
                slides[current].classList.remove('is-current');
                indicators[current].removeAttribute('aria-current');
                current = target;
                slides[current].classList.add('is-current');
                indicators[current].setAttribute('aria-current', 'true');
                announcement.textContent = indicators[current].getAttribute('aria-label');
                captions.forEach((caption, i) => { caption.hidden = i !== current; });
            }
        }
        pending = null;
        schedule();
    }

    controls.querySelectorAll('[data-hero-step]').forEach((button) => {
        button.addEventListener('click', () => show(requested + Number(button.dataset.heroStep), true));
    });
    indicators.forEach((button, index) => button.addEventListener('click', () => show(index, true)));
    toggle.addEventListener('click', () => {
        if (!playing) hovered = false;
        setPlaying(!playing);
    });
    controls.addEventListener('focusin', (event) => {
        if (event.target.matches(':focus-visible')) setPlaying(false);
    });
    // Keep a caption in place while it has keyboard focus.
    captions.forEach((caption) => caption.addEventListener('focus', () => setPlaying(false)));
    controls.addEventListener('keydown', (event) => {
        if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey ||
            !['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
        event.preventDefault();
        show(requested + (event.key === 'ArrowRight' ? direction : -direction), true);
    });

    carousel.addEventListener('pointerenter', (event) => {
        if (event.pointerType !== 'mouse') return;
        hovered = true;
        schedule();
    });
    carousel.addEventListener('pointerleave', (event) => {
        if (event.pointerType !== 'mouse') return;
        hovered = false;
        schedule();
    });
    carousel.addEventListener('pointerdown', (event) => {
        if (event.pointerType !== 'touch' || !event.isPrimary || event.target.closest('button, a')) return;
        gesture = {id: event.pointerId, x: event.clientX, y: event.clientY};
        schedule();
    });
    carousel.addEventListener('pointerup', (event) => {
        if (gesture?.id !== event.pointerId) return;
        const dx = event.clientX - gesture.x;
        const dy = event.clientY - gesture.y;
        gesture = null;
        // Only a clear horizontal swipe should change the slide.
        if (Math.abs(dx) >= 45 && Math.abs(dx) > Math.abs(dy) * 1.25) {
            show(requested + (dx < 0 ? direction : -direction), true);
        } else {
            schedule();
        }
    });
    carousel.addEventListener('pointercancel', (event) => {
        if (gesture?.id !== event.pointerId) return;
        gesture = null;
        schedule();
    });

    document.addEventListener('visibilitychange', schedule);
    reducedMotion.addEventListener('change', () => {
        if (reducedMotion.matches) setPlaying(false);
    });
    controls.hidden = false;
    carousel.classList.add('is-enhanced');
    setPlaying(playing);
}

const heroCarousel = document.querySelector('[data-hero-carousel]');
if (heroCarousel) initializeHero(heroCarousel);

const dateInput = document.querySelector('.date-field input');
function displayDate() {
    dateInput.parentElement.classList.toggle('has-date', dateInput.value !== '');
}
displayDate();
dateInput.onchange = displayDate;

const stayType = document.querySelector('select[name="type"]');
function displayType() {
    const icon = stayType.parentElement.querySelector('use');
    const name = stayType.value === 'overnight' ? 'moon' : 'sun';
    icon.setAttribute('href', 'assets/images/icons.svg#' + name);
}
displayType();
stayType.onchange = displayType;

// Show the new order as soon as it is chosen.
const sortMenu = document.querySelector('select[name="sort"]');
sortMenu.onchange = () => sortMenu.form.requestSubmit();

function initializeDestinations(form) {
    const input = form.elements.city;
    const menu = form.querySelector('.destination-menu');
    const list = menu.querySelector('[role="listbox"]');
    const empty = menu.querySelector('[role="status"]');
    const pin = menu.querySelector('template');
    const lang = document.documentElement.lang;
    let catalog = null;
    let matches = [];
    let active = -1;
    let request;
    let dismissed = false;

    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-controls', list.id);
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('aria-autocomplete', 'list');

    // Ignore the same Arabic spelling differences as Property::plainArabic(). NFKD splits أ إ آ into ا and a mark.
    function normalize(text) {
        return text.normalize('NFKD').replace(/[\p{M}\u0640]/gu, '').replace(/ى/g, 'ي').replace(/ة/g, 'ه')
            .toLowerCase().trim().replace(/[\s-]+/g, ' ');
    }

    function close() {
        dismissed = true;
        menu.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
    }

    function addGroup(title, items) {
        if (!items.length) return;
        const group = document.createElement('div');
        group.setAttribute('role', 'group');
        group.setAttribute('aria-label', title);
        const heading = document.createElement('div');
        heading.className = 'destination-heading';
        heading.textContent = title;
        heading.setAttribute('aria-hidden', 'true');
        group.append(heading);
        for (const item of items) {
            const option = document.createElement('div');
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');
            option.id = 'destination-' + matches.length;
            option.dataset.index = matches.length;
            matches.push(item);
            if (item.image) {
                const image = new Image();
                image.alt = '';
                image.loading = 'lazy';
                image.onerror = () => image.replaceWith(pin.content.cloneNode(true));
                image.src = item.image;
                option.append(image);
            } else {
                option.append(pin.content.cloneNode(true));
            }
            const label = document.createElement('bdi');
            label.textContent = item.title;
            if (item.id) {
                const city = document.createElement('small');
                city.textContent = item.city;
                label.append(city);
            }
            option.append(label);
            group.append(option);
        }
        list.append(group);
    }

    function render() {
        const query = normalize(input.value);
        active = -1;
        matches = [];
        list.replaceChildren();
        input.removeAttribute('aria-activedescendant');
        if (!query || !catalog || dismissed || document.activeElement !== input) {
            menu.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            return;
        }
        const results = catalog.filter(item => item.keys.some(key => key.includes(query)));
        // Rank exact matches first, then prefixes, then matches inside a name.
        const rank = item => item.keys.includes(query) ? 0 : item.keys.some(key => key.startsWith(query)) ? 1 : 2;
        results.sort((a, b) => rank(a) - rank(b));
        addGroup(list.dataset.cities, results.filter(item => !item.id));
        addGroup(list.dataset.stays, results.filter(item => item.id));
        empty.hidden = matches.length !== 0;
        menu.hidden = false;
        menu.scrollTop = 0;
        input.setAttribute('aria-expanded', 'true');
    }

    // Refresh public destinations on focus, then match locally as the user types.
    input.addEventListener('focus', async () => {
        dismissed = false;
        request?.abort();
        const current = new AbortController();
        request = current;
        catalog = null;
        matches = [];
        try {
            const response = await fetch('destinations.php', {signal: current.signal});
            if (!response.ok) return;
            const rows = await response.json();
            if (current.signal.aborted) return;
            const cities = new Map();
            const stays = rows.map(row => {
                const city = row['city_' + lang];
                cities.set(city, {title: city, keys: [normalize(row.city_ar), normalize(row.city_en)]});
                return {id: row.id, title: row['name_' + lang], city, image: row.image_path,
                    keys: [normalize(row.name_ar), normalize(row.name_en)]};
            });
            catalog = [...cities.values(), ...stays];
            render();
        } catch {
            // The regular city form still works when suggestions are unavailable.
        }
    });
    input.addEventListener('input', () => { dismissed = false; render(); });
    input.addEventListener('blur', close);
    input.addEventListener('click', () => { if (dismissed) { dismissed = false; render(); } });

    function choose(item) {
        close();
        // Open a property directly and use the search form for cities.
        if (item.id) {
            if (!form.reportValidity()) return;
            const params = new URLSearchParams(new FormData(form));
            params.delete('city');
            params.set('id', item.id);
            location.assign('property.php?' + params);
        } else {
            input.value = item.title;
            form.requestSubmit();
        }
    }
    menu.addEventListener('mousedown', event => event.preventDefault());
    list.addEventListener('click', event => {
        const option = event.target.closest('[role="option"]');
        if (option) choose(matches[Number(option.dataset.index)]);
    });
    input.addEventListener('keydown', event => {
        if (event.isComposing) return;
        if (event.key === 'Escape') {
            close();
        } else if (event.key === 'Enter' && !menu.hidden && active >= 0) {
            event.preventDefault();
            choose(matches[active]);
        } else if (['ArrowDown', 'ArrowUp'].includes(event.key) && matches.length) {
            event.preventDefault();
            if (menu.hidden) { dismissed = false; render(); }
            if (!matches.length) return;
            const options = list.querySelectorAll('[role="option"]');
            options[active]?.setAttribute('aria-selected', 'false');
            if (event.key === 'ArrowDown') active = (active + 1) % matches.length;
            else active = active <= 0 ? matches.length - 1 : active - 1;
            options[active].setAttribute('aria-selected', 'true');
            input.setAttribute('aria-activedescendant', options[active].id);
            options[active].scrollIntoView({block: 'nearest'});
        }
    });
    form.addEventListener('submit', event => {
        const query = normalize(input.value);
        if (!query) return;
        const exact = catalog?.find(item => item.keys.includes(query));
        if (exact?.id) {
            event.preventDefault();
            choose(exact);
        } else if (exact) {
            input.value = exact.title;
        }
    });
}

if (window.fetch && window.AbortController) initializeDestinations(document.querySelector('form.search'));
