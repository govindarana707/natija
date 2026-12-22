export function evaluateLoginPreview({ identifier, passwordPresent, outcome }) {
    const errors = {};
    const value = String(identifier ?? '').trim();
    if (!value || value.length > 100) errors.identifier = 'Enter a username or email, up to 100 characters.';
    else if (value.includes('@') && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) errors.identifier = 'Enter a valid email address or a username.';
    if (passwordPresent !== true) errors.password = 'Enter a made-up password for the preview.';
    if (Object.keys(errors).length) return { ok: false, errors, dashboard: null, message: 'Review the form fields.' };
    const messages = {
        invalid: 'Invalid username/email or password (mock response).',
        unavailable: 'Login unavailable (mock response). No account details are disclosed.',
        admin: 'Administrator success preview only. No session or access permissions were created.',
        teacher: 'Teacher success preview only. No session or access permissions were created.',
    };
    const ok = outcome === 'admin' || outcome === 'teacher';
    return { ok, errors, dashboard: ok ? outcome : null, message: messages[outcome] ?? 'Choose a preview outcome.' };
}
