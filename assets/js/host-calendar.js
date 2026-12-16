const hostCalendar = document.querySelector('.host-calendar');
if (hostCalendar) {
    const days = hostCalendar.querySelectorAll('[data-day]');
    const groups = hostCalendar.querySelectorAll('[data-bookings]');
    const selectedDate = hostCalendar.querySelector('[data-selected-date]');
    const empty = hostCalendar.querySelector('[data-no-bookings]');
    const languageLink = document.querySelector('.header-actions .language');

    days.forEach((link) => link.addEventListener('click', (event) => {
        if (event.button || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;
        event.preventDefault();
        const date = link.dataset.day;
        days.forEach((day) => day.removeAttribute('aria-current'));
        link.setAttribute('aria-current', 'true');
        selectedDate.textContent = date;
        empty.hidden = Array.from(groups).some((group) => group.dataset.bookings === date);
        groups.forEach((group) => { group.hidden = group.dataset.bookings !== date; });
        document.querySelector('.host-filters input[name="day"]').value = date;
        if (languageLink) {
            const url = new URL(languageLink.href);
            url.searchParams.set('day', date);
            languageLink.href = url;
        }
        history.replaceState(null, '', link.href);
    }));

    const refreshDelay = Number(hostCalendar.dataset.refreshSeconds) * 1000;
    const refreshAt = performance.now() + refreshDelay;
    window.setTimeout(() => window.location.reload(), refreshDelay);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && performance.now() >= refreshAt) window.location.reload();
    });
}
