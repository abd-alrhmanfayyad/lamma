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
