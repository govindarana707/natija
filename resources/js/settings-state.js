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

export function prepareExamSettingsPreview(draft) {
    const errors = {};
    const seen = new Set();
    const ranges = [];
    draft.bands.forEach((band, index) => {
        const key = field => `band-${index}-${field}`;
        const label = band.label.trim();
        if (!label || label.length > 20 || seen.has(label.toLowerCase())) errors[key('label')] = 'Use a nonempty, unique grade label up to 20 characters.';
        seen.add(label.toLowerCase());
        const fields = ['lower', 'upper', 'gpa'];
        if (fields.every(field => String(band[field]).trim() === '')) return;
        fields.forEach(field => {
            const text = String(band[field]).trim(); const value = Number(text);
            if (!text || !Number.isFinite(value) || value < 0 || (field !== 'gpa' && value > 100)) errors[key(field)] = 'Enter a valid nonnegative value; percentage boundaries must be 0 to 100.';
        });
        if (fields.some(field => errors[key(field)])) return;
        const lower = Number(band.lower); const upper = Number(band.upper);
        if (lower >= upper) errors[key('upper')] = 'Upper boundary must exceed lower boundary.';
        else ranges.push({ lower, upper, index });
    });
    ranges.forEach((range, index) => ranges.slice(index + 1).forEach(other => {
        if (Math.max(range.lower, other.lower) < Math.min(range.upper, other.upper)) {
            errors[`band-${range.index}-lower`] = 'Preview range interiors must not overlap.';
            errors[`band-${other.index}-lower`] = 'Preview range interiors must not overlap.';
        }
    }));
    for (const key of ['showLogo', 'showDob', 'showGrades', 'showSnapshot']) if (typeof draft.preferences[key] !== 'boolean') errors[key] = 'Choose a display preference.';
    return Object.keys(errors).length ? { ok: false, errors, snapshot: null } : { ok: true, errors, snapshot: structuredClone(draft) };
}
