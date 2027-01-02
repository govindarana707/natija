import test from 'node:test';
import assert from 'node:assert/strict';
import { componentApplies, decimalCents, fullMarksPreview } from '../../resources/js/examination-subject-values.js';

test('component selection and exact full marks preview', () => {
    assert.equal(componentApplies('Theory', 'Theory'), true);
    assert.equal(componentApplies('Theory', 'Practical'), false);
    assert.equal(componentApplies('Practical', 'Theory'), false);
    assert.equal(componentApplies('Both', 'Practical'), true);
    assert.equal(fullMarksPreview(['75.25', '24.75']), '100.00');
    assert.equal(fullMarksPreview(['0.01']), '0.01');
    assert.equal(fullMarksPreview(['75', '']), null);
    assert.equal(fullMarksPreview(['0']), null);
    assert.equal(decimalCents('1e2'), null);
    assert.equal(decimalCents('1.001'), null);
});
