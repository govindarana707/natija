export function validateSchoolProfile(profile) {
    const errors = {};
    for (const key of ['name', 'address', 'contact', 'email', 'principal']) {
        const text = String(profile[key] ?? '').trim();
        if (!text) errors[key] = 'Enter a value.';
        else if (text.length > (key === 'address' ? 200 : 100)) errors[key] = 'This value is too long.';
    }
    if (!errors.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(profile.email.trim())) errors.email = 'Enter a valid email address.';
    if (!errors.contact && (!/^[+\d().\s-]+$/.test(profile.contact.trim()) || profile.contact.replace(/\D/g, '').length < 6)) errors.contact = 'Enter a contact number with at least six digits.';
    return errors;
}

export function validateLogoFile(file) {
    if (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type)) return 'Choose a PNG, JPEG or WebP image.';
    if (!Number.isFinite(file.size) || file.size <= 0 || file.size > 2 * 1024 * 1024) return 'Choose a nonempty image up to 2 MiB.';
    return '';
}
