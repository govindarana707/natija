import test from 'node:test';
import assert from 'node:assert/strict';
import { appointmentMode } from '../../resources/js/teacher-appointment.js';

test('appointment and takeover select distinct operations', () => {
    assert.equal(appointmentMode('new-14'), 'appoint');
    assert.equal(appointmentMode('take-22'), 'take');
    assert.equal(appointmentMode(''), '');
});

test('current duties require an explicit handoff or removal', () => {
    assert.equal(appointmentMode('manage-17'), '');
    assert.equal(appointmentMode('manage-17', 'activate'), '');
    assert.equal(appointmentMode('manage-17', 'reassign'), 'reassign');
    assert.equal(appointmentMode('manage-17', 'end'), 'end');
});
