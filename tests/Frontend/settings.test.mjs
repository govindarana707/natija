import test from 'node:test';
import assert from 'node:assert/strict';
import { validateSchoolProfile, validateLogoFile } from '../../resources/js/settings-state.js';

const profile = { name: 'Sample School', address: 'Sample address', contact: '+977-01-0000000', email: 'school@example.test', principal: 'Sample Principal' };
test('school profile validates required text, email and basic contact format', () => {
    assert.deepEqual(validateSchoolProfile(profile), {});
    assert.ok(validateSchoolProfile({ ...profile, name: '  ' }).name);
    assert.ok(validateSchoolProfile({ ...profile, email: 'invalid' }).email);
    assert.ok(validateSchoolProfile({ ...profile, contact: 'phone' }).contact);
    assert.ok(validateSchoolProfile({ ...profile, address: 'x'.repeat(201) }).address);
});
test('temporary logo preview accepts only bounded nonempty raster images', () => {
    assert.equal(validateLogoFile({ type: 'image/png', size: 100 }), '');
    assert.equal(validateLogoFile({ type: 'image/webp', size: 2 * 1024 * 1024 }), '');
    assert.ok(validateLogoFile({ type: 'image/svg+xml', size: 100 }));
    assert.ok(validateLogoFile({ type: 'image/jpeg', size: 2 * 1024 * 1024 + 1 }));
    assert.ok(validateLogoFile({ type: 'image/png', size: 0 }));
});
