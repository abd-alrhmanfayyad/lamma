(() => {
    const menu = document.querySelector('.host-side-menu');
    if (!menu) return;

    const mobile = window.matchMedia('(max-width: 940px)');
    const showMenu = () => {
        // Move focus out of the links before the menu folds up.
        if (mobile.matches && menu.querySelector('nav').contains(document.activeElement)) {
            menu.querySelector('summary').focus();
        }
        menu.open = !mobile.matches;
    };

    showMenu();
    menu.addEventListener('keydown', event => {
        if (event.key === 'Escape' && mobile.matches && menu.open) {
            menu.open = false;
            menu.querySelector('summary').focus();
        }
    });
    mobile.addEventListener('change', showMenu);
})();
