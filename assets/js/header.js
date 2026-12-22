const themeButton = document.getElementById('theme');
themeButton.setAttribute('aria-pressed', page.dataset.theme === 'dark');

themeButton.onclick = function () {
    page.dataset.theme = page.dataset.theme === 'light' ? 'dark' : 'light';
    themeButton.setAttribute('aria-pressed', page.dataset.theme === 'dark');
    try {
        localStorage.setItem('lamma-theme', page.dataset.theme);
    } catch {
        // Keep the selected theme on this page even if storage is blocked.
    }
};

const menu = document.querySelector('.navbar .menu');
if (menu) {
    const summary = menu.querySelector('summary');
    document.addEventListener('click', event => {
        if (!menu.contains(event.target)) menu.open = false;
    });
    document.addEventListener('focusin', event => {
        if (!menu.contains(event.target)) menu.open = false;
    });
    menu.addEventListener('keydown', event => {
        if (event.key === 'Escape' && menu.open) {
            event.preventDefault();
            menu.open = false;
            // Return focus to the menu button after Escape.
            summary.focus();
        }
    });
}
