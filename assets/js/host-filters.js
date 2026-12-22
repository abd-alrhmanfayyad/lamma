const hostFilters = document.querySelector('[data-host-filters]');
if (hostFilters) {
    const {period, month} = hostFilters.elements;
    hostFilters.addEventListener('change', ({target}) => {
        if (target === month) {
            if (!month.validity.valid) return;
            period.value = month.value ? 'custom' : 'all';
        } else if (target === period) {
            // Wait for a month before submitting a custom period.
            if (period.value === 'custom' && !month.value) {
                month.focus();
                return;
            }
            if (period.value !== 'custom') month.value = '';
        }
        hostFilters.requestSubmit();
    });
}
