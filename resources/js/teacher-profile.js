import { teacherProfilePreview, validatePasswordPreview } from './teacher-profile-state';
const root = document.querySelector('[data-teacher-profile]');
if (root) {
    const profile = teacherProfilePreview(undefined, root.dataset.session);
    Object.entries(profile).forEach(([group, values]) => Object.entries(values).forEach(([key, value]) => { root.querySelector(`[data-profile="${group}.${key}"]`).textContent = value; }));
    const form = root.querySelector('[data-password-form]');
    const fields = Object.fromEntries(['current', 'new', 'confirm'].map(key => [key, root.querySelector(`#profile-password-${key}`)]));
    const feedback = root.querySelector('[data-password-feedback]');
    const toggles = root.querySelectorAll('[data-password-toggle]');
    function clearPasswords() {
        Object.values(fields).forEach(input => { input.value = ''; input.type = 'password'; });
        toggles.forEach(button => { button.textContent = 'Show'; button.setAttribute('aria-pressed', 'false'); });
    }
    function clearErrors() {
        Object.entries(fields).forEach(([key, input]) => { input.removeAttribute('aria-invalid'); root.querySelector(`#profile-password-${key}-error`).textContent = ''; });
        feedback.textContent = '';
    }
    toggles.forEach(button => button.addEventListener('click', () => {
        const input = fields[button.dataset.passwordToggle]; const show = input.type === 'password';
        input.type = show ? 'text' : 'password'; button.textContent = show ? 'Hide' : 'Show'; button.setAttribute('aria-pressed', String(show));
    }));
    form.addEventListener('submit', event => {
        event.preventDefault(); clearErrors();
        const result = validatePasswordPreview({ currentPresent: fields.current.value.length > 0, newPresent: fields.new.value.length > 0, confirmationPresent: fields.confirm.value.length > 0, confirmationMatches: fields.new.value === fields.confirm.value, newDiffers: fields.current.value !== fields.new.value });
        clearPasswords();
        Object.entries(result.errors).forEach(([key, message]) => { fields[key].setAttribute('aria-invalid', 'true'); root.querySelector(`#profile-password-${key}-error`).textContent = message; });
        feedback.textContent = result.message;
        if (!result.ok) fields[Object.keys(result.errors)[0]].focus();
    });
    form.addEventListener('input', clearErrors);
    root.querySelector('[data-cancel-password]').addEventListener('click', () => { clearPasswords(); clearErrors(); });
    window.addEventListener('pagehide', () => { clearPasswords(); clearErrors(); });
}
