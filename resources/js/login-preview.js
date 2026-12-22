import { evaluateLoginPreview } from './login-preview-state';

const root = document.querySelector('[data-login-preview]');
if (root) {
    const form = root.querySelector('[data-login-form]');
    const identifier = root.querySelector('#login-identifier');
    const password = root.querySelector('#login-password');
    const toggle = root.querySelector('[data-toggle-password]');
    const feedback = root.querySelector('[data-login-feedback]');
    const teacherLink = root.querySelector('[data-teacher-preview-link]');
    const adminLink = root.querySelector('[data-admin-preview-link]');
    function hidePassword() { password.type = 'password'; toggle.textContent = 'Show'; toggle.setAttribute('aria-pressed', 'false'); }
    toggle.addEventListener('click', () => {
        const show = password.type === 'password'; password.type = show ? 'text' : 'password';
        toggle.textContent = show ? 'Hide' : 'Show'; toggle.setAttribute('aria-pressed', String(show));
    });
    form.addEventListener('submit', event => {
        event.preventDefault();
        const result = evaluateLoginPreview({ identifier: identifier.value, passwordPresent: password.value.length > 0, outcome: root.querySelector('#login-outcome')?.value ?? 'invalid' });
        password.value = ''; hidePassword();
        for (const [key, input] of [['identifier', identifier], ['password', password]]) {
            input.setAttribute('aria-invalid', String(Boolean(result.errors[key])));
            root.querySelector(`#login-${key}-error`).textContent = result.errors[key] ?? '';
        }
        feedback.textContent = result.message;
        teacherLink.hidden = result.dashboard !== 'teacher';
        adminLink.hidden = result.dashboard !== 'admin';
        if (result.errors.identifier) identifier.focus(); else if (result.errors.password) password.focus();
    });
    root.addEventListener('input', () => { feedback.textContent = ''; teacherLink.hidden = true; adminLink.hidden = true; });
    window.addEventListener('pagehide', () => { password.value = ''; hidePassword(); teacherLink.hidden = true; adminLink.hidden = true; });
}
