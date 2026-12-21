import test from 'node:test';
import assert from 'node:assert/strict';
import { selectResultScope, processingPreview } from '../../resources/js/results-state.js';

test('incomplete final exam cannot load mock results', () => {
    const scope = selectResultScope(1, 'Class 10');
    assert.deepEqual(scope.rows.map(row => row.enrollment.id), [11, 12, 14]);
    assert.equal(scope.ready, false);
    assert.equal(processingPreview(scope).ok, false);
    assert(scope.rows.every(row => row.score === null));
});

test('complete snapshots load only explicit display scores without calculation', () => {
    const scope = selectResultScope(2, 'Class 9');
    assert.equal(processingPreview(scope).ok, true);
    assert.equal(scope.rows[0].score, '702 / 900');
    assert.equal(scope.snapshot.status, 'Awaiting Verification');
    assert.equal(selectResultScope(3, 'Class 9').snapshot.status, 'Published');
});

test('result filters preserve academic scope and empty states', () => {
    assert.deepEqual(selectResultScope(2, 'Class 9', 'A').rows.map(row => row.enrollment.id), [7]);
    assert.equal(selectResultScope(2, 'Class 10').rows.length, 0);
    assert.equal(selectResultScope(99, 'Class 9').rows.length, 0);
    assert.equal(processingPreview(selectResultScope(2, 'Class 9', 'Z')).ok, false);
});
