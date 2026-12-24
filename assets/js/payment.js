let refreshingHoldList = false;
document.querySelectorAll('[data-hold-seconds]').forEach((hold) => {
    const countdown = hold.querySelector('[data-countdown]');
    const action = hold.querySelector('[data-hold-action]');
    const duration = Number(hold.dataset.holdSeconds) * 1000;
    const responseStart = performance.getEntriesByType('navigation')[0]?.responseStart || 0;
    const monotonicDeadline = responseStart + duration;
    const wallDeadline = performance.timeOrigin + monotonicDeadline;
    // Use the shorter time left so sleep or a clock change cannot extend the hold.
    const remainingSeconds = () => Math.max(0, Math.ceil(Math.min(
        monotonicDeadline - performance.now(), wallDeadline - Date.now()
    ) / 1000));

    const updateCountdown = () => {
        const seconds = remainingSeconds();
        countdown.textContent = [Math.floor(seconds / 60), seconds % 60]
            .map((part) => String(part).padStart(2, '0')).join(':');
        if (seconds === 0) {
            clearInterval(timer);
            hold.querySelector('[data-hold-timer]').hidden = true;
            const expired = hold.querySelector('[data-hold-expired]');
            const status = document.getElementById(hold.dataset.holdStatus);
            if (status) {
                status.textContent = expired.textContent;
                status.dataset.status = 'expired';
                status.setAttribute('role', 'status');
            } else {
                expired.hidden = false;
            }
            action.hidden = true;
            if (hold.hasAttribute('data-hold-refresh') && !refreshingHoldList) {
                refreshingHoldList = true;
                // Keep an open review intact when a different booking expires.
                const review = document.querySelector('.rv-dialog[open]');
                if (review) review.addEventListener('close', () => window.location.reload(), { once: true });
                else window.location.reload();
            }
        }
    };
    const timer = setInterval(updateCountdown, 250);
    updateCountdown();
    window.addEventListener('pageshow', (event) => {
        // Refresh a restored page before allowing payment on an old hold.
        if (event.persisted) {
            action.hidden = true;
            window.location.reload();
        }
        updateCountdown();
    });
    document.addEventListener('visibilitychange', updateCountdown);
    action.addEventListener(action.matches('form') ? 'submit' : 'click', (event) => {
        if (!remainingSeconds()) {
            event.preventDefault();
            updateCountdown();
        }
    });
});

document.querySelectorAll('input[name="payment_type"]').forEach((option) => {
    option.addEventListener('change', () => {
        document.querySelector('[data-payment-due]').textContent = option.dataset.due;
        document.querySelector('[data-payment-usd]').textContent = option.dataset.dueUsd;
        document.querySelector('[data-payment-balance]').textContent = option.dataset.balance;
    });
});
