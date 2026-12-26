const root = document.querySelector('[data-staff-login]');
if (root) {
    const password = root.querySelector('#login-password');
    const toggle = root.querySelector('[data-toggle-password]');
    function hidePassword() {
        password.type = 'password';
        toggle.textContent = 'Show';
        toggle.setAttribute('aria-pressed', 'false');
    }
    toggle.addEventListener('click', () => {
        const show = password.type === 'password';
        password.type = show ? 'text' : 'password';
        toggle.textContent = show ? 'Hide' : 'Show';
        toggle.setAttribute('aria-pressed', String(show));
    });
    window.addEventListener('pagehide', () => { password.value = ''; hidePassword(); });
}

document.querySelectorAll('[data-staff-password-toggle]').forEach(button => {
    const input = document.getElementById(button.dataset.staffPasswordToggle);
    button.addEventListener('click', () => {
        const show = input.type === 'password'; input.type = show ? 'text' : 'password';
        button.textContent = show ? 'Hide' : 'Show'; button.setAttribute('aria-pressed', String(show));
    });
    window.addEventListener('pagehide', () => { input.value = ''; input.type = 'password'; });
});

document.querySelectorAll('[data-staff-confirm]').forEach(button => {
    button.closest('form').addEventListener('submit', event => {
        if (!window.confirm(button.dataset.staffConfirm)) event.preventDefault();
    });
});
