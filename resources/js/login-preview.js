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
