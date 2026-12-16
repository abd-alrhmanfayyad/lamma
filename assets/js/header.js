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
document.addEventListener('click', function (event) {
    if (!menu.contains(event.target)) menu.open = false;
});

const hostMenu = document.querySelector('.host-side-menu');
if (hostMenu) {
    const compact = window.matchMedia('(max-width: 940px)');
    const resizeMenu = () => { hostMenu.open = !compact.matches; };
    resizeMenu();
    compact.addEventListener('change', resizeMenu);
    hostMenu.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && compact.matches && hostMenu.open) {
            hostMenu.open = false;
            hostMenu.querySelector('summary').focus();
        }
    });
}
document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && menu.open) {
        menu.open = false;
        menu.querySelector('summary').focus();
    }
});
