import test from 'node:test';
import assert from 'node:assert/strict';
import { evaluateLoginPreview } from '../../resources/js/login-preview-state.js';

test('login preview validates identifier and password presence without credentials', () => {
    assert.ok(evaluateLoginPreview({ identifier: '', passwordPresent: false }).errors.identifier);
    assert.ok(evaluateLoginPreview({ identifier: 'bad@email', passwordPresent: true }).errors.identifier);
    assert.ok(evaluateLoginPreview({ identifier: 'sample', passwordPresent: false }).errors.password);
});
test('selected mock outcomes never authenticate or disclose account existence', () => {
    const request = { identifier: 'sample@example.test', passwordPresent: true };
    assert.equal(evaluateLoginPreview({ ...request, outcome: 'invalid' }).ok, false);
    assert.equal(evaluateLoginPreview({ ...request, outcome: 'admin' }).ok, true);
    assert.match(evaluateLoginPreview({ ...request, outcome: 'teacher' }).message, /No session or access permissions/);
    assert.match(evaluateLoginPreview({ ...request, outcome: 'unavailable' }).message, /No account details/);
    assert.equal(evaluateLoginPreview({ ...request, outcome: 'unknown' }).ok, false);
});

test('only validated successful outcomes expose their matching dashboard preview', () => {
    const request = { identifier: 'sample', passwordPresent: true };
    for (const outcome of ['admin', 'teacher']) {
        assert.equal(evaluateLoginPreview({ ...request, outcome }).dashboard, outcome);
        assert.equal(evaluateLoginPreview({ ...request, outcome, passwordPresent: false }).dashboard, null);
        assert.equal(evaluateLoginPreview({ ...request, outcome, identifier: '' }).dashboard, null);
    }
    for (const outcome of ['invalid', 'unavailable', 'unknown']) assert.equal(evaluateLoginPreview({ ...request, outcome }).dashboard, null);
});
