import test from 'node:test';
import assert from 'node:assert/strict';
import { teacherProfilePreview, validatePasswordPreview } from '../../resources/js/teacher-profile-state.js';

test('profile uses existing teacher identity and assignment data without invented employment details', () => {
    const profile = teacherProfilePreview();
    assert.equal(profile.personal.name, 'Anita Thapa');
    assert.equal(profile.personal.email, 'anita.thapa@example.test');
    assert.equal(profile.personal.contact, '+977-9800000105');
    assert.equal(profile.professional.id, 'TCH-005');
    assert.equal(profile.professional.status, 'Active');
    assert.equal(profile.professional.teaching, 'Class 10 / A / SOC-10 — Social Studies');
    assert.equal(profile.account.role, 'Teacher');
    assert.equal(teacherProfilePreview('unknown'), null);
    assert.equal(teacherProfilePreview('TCH-005', '2084').professional.teaching, 'No assignments for this session.');
});
test('empty password preview reports all required fields', () => {
    const result = validatePasswordPreview({});
    assert.equal(result.ok, false);
    assert.deepEqual(Object.keys(result.errors), ['current', 'new', 'confirm']);
});
test('preview rejects unchanged new password and mismatched confirmation', () => {
    const result = validatePasswordPreview({ currentPresent: true, newPresent: true, confirmationPresent: true, confirmationMatches: false, newDiffers: false });
    assert.equal(result.ok, false);
    assert.deepEqual(Object.keys(result.errors), ['new', 'confirm']);
    assert.equal(validatePasswordPreview({ currentPresent: true, newPresent: true, confirmationPresent: false, confirmationMatches: false, newDiffers: true }).errors.confirm, 'Confirm the made-up new password.');
});
test('valid flags produce a simulated response without credential data or account mutation', () => {
    const before = teacherProfilePreview();
    const result = validatePasswordPreview({ currentPresent: true, newPresent: true, confirmationPresent: true, confirmationMatches: true, newDiffers: true });
    assert.equal(result.ok, true); assert.deepEqual(result.errors, {});
    assert.match(result.message, /Current password was not verified/);
    assert.match(result.message, /no credentials or account were changed/);
    assert.deepEqual(Object.keys(result), ['ok', 'errors', 'message']);
    assert.deepEqual(teacherProfilePreview(), before);
});
