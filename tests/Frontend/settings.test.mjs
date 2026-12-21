import test from 'node:test';
import assert from 'node:assert/strict';
import { validateSchoolProfile, validateLogoFile, prepareExamSettingsPreview } from '../../resources/js/settings-state.js';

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

const preferences = { showLogo: false, showDob: true, showGrades: true, showSnapshot: true };
test('unconfigured grading previews can save preferences without assuming official boundaries', () => {
    const draft = { bands: [{ label: 'A', lower: '', upper: '', gpa: '' }], preferences };
    const result = prepareExamSettingsPreview(draft);
    assert.equal(result.ok, true);
    assert.equal(result.snapshot.bands[0].lower, '');
    draft.bands[0].label = 'Changed';
    assert.equal(result.snapshot.bands[0].label, 'A');
    assert.equal(result.snapshot.preferences.showLogo, false);
});
test('grading preview rejects partial, reversed, invalid and overlapping input ranges', () => {
    const check = bands => prepareExamSettingsPreview({ bands, preferences }).ok;
    assert.equal(check([{ label: 'A', lower: '80', upper: '', gpa: '3.6' }]), false);
    assert.equal(check([{ label: 'A', lower: '100', upper: '80', gpa: '3.6' }]), false);
    assert.equal(check([{ label: 'A', lower: '-1', upper: '100', gpa: '3.6' }]), false);
    assert.equal(check([{ label: 'A', lower: '0', upper: '101', gpa: '3.6' }]), false);
    assert.equal(check([{ label: 'A', lower: '0', upper: '100', gpa: 'Infinity' }]), false);
    assert.equal(check([{ label: 'A', lower: '60', upper: '90', gpa: '3' }, { label: 'B', lower: '50', upper: '70', gpa: '2' }]), false);
    assert.equal(check([{ label: 'A', lower: '', upper: '', gpa: '' }, { label: 'a', lower: '', upper: '', gpa: '' }]), false);
});
test('preview validation does not assume GPA maximum or boundary endpoint inclusion', () => {
    const result = prepareExamSettingsPreview({ bands: [{ label: 'X', lower: '0', upper: '50', gpa: '5' }, { label: 'Y', lower: '50', upper: '100', gpa: '10' }], preferences });
    assert.equal(result.ok, true);
    assert.equal(result.snapshot.bands[1].gpa, '10');
    assert.equal(prepareExamSettingsPreview({ bands: [], preferences: { ...preferences, showDob: 'yes' } }).ok, false);
});
