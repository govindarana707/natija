import test from 'node:test';
import assert from 'node:assert/strict';
import { selectResultScope, processingPreview, selectMeritPreview } from '../../resources/js/results-state.js';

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

test('merit preview requires a complete loaded snapshot', () => {
    assert.deepEqual(selectMeritPreview(selectResultScope(1, 'Class 10'), true), []);
    assert.deepEqual(selectMeritPreview(selectResultScope(2, 'Class 9'), false), []);
    assert.deepEqual(selectMeritPreview(selectResultScope(2, 'Class 9', 'Z'), true), []);
});

test('mock merit order and ranks are explicit fixtures and are not recalculated by filters', () => {
    const all = selectMeritPreview(selectResultScope(2, 'Class 9'), true);
    assert.deepEqual(all.map(row => [row.enrollmentId, row.rank]), [[6, 1], [8, 2], [7, 3], [10, 4]]);
    const section = selectMeritPreview(selectResultScope(2, 'Class 9', 'A'), true);
    assert.deepEqual(section.map(row => [row.enrollmentId, row.rank]), [[7, 3]]);
    assert.equal(section[0].score, '648 / 900');
});
