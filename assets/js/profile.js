for (const button of document.querySelectorAll('[data-password-toggle]')) {
    const field = document.getElementById(button.getAttribute('aria-controls'));
    const label = button.querySelector('span');

    button.hidden = false;
    button.addEventListener('click', () => {
        const reveal = field.type === 'password';
        field.type = reveal ? 'text' : 'password';
        label.textContent = reveal ? button.dataset.hide : button.dataset.show;
    });
}

document.getElementById('password-change-status')?.focus();
