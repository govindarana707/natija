export function decimalCents(value) {
    if (!/^\d{1,6}(?:\.\d{1,2})?$/.test(value)) return null;
    const [whole, fraction = ''] = value.split('.');
    return Number(whole) * 100 + Number(fraction.padEnd(2, '0'));
}

export function componentApplies(mode, component) {
    return mode === 'Both' || mode === component;
}

export function fullMarksPreview(maxima) {
    const cents = maxima.map(decimalCents);
    if (!cents.length || cents.some(value => value === null || value <= 0)) return null;
    const total = cents.reduce((sum, value) => sum + value, 0);
    return (total / 100).toFixed(2);
}
