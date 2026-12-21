import test from 'node:test';
import assert from 'node:assert/strict';
import { selectResultScope, processingPreview, selectMeritPreview, initialReviewPreview, reviewResultPreview } from '../../resources/js/results-state.js';
import { resultSnapshots } from '../../resources/js/result-mocks.js';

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

const request = (scope, state, operation, overrides = {}) => ({ operation, examId: scope.exam.id, expectedRevision: scope.snapshot?.revision, expectedStatus: state.status, loaded: true, ...overrides });

test('verification and publication preview follow exact snapshot status without mutating fixtures', () => {
    const scope = selectResultScope(2, 'Class 9');
    const original = structuredClone(resultSnapshots);
    const initial = initialReviewPreview(scope);
    assert.equal(reviewResultPreview(scope, initial, request(scope, initial, 'publish')).ok, false);
    const verified = reviewResultPreview(scope, initial, request(scope, initial, 'verify'));
    assert.equal(verified.ok, true);
    assert.equal(verified.state.status, 'Verified');
    assert.equal(initial.status, 'Awaiting Verification'); // Preflight/cancel does not apply state.
    const published = reviewResultPreview(scope, verified.state, request(scope, verified.state, 'publish'));
    assert.equal(published.ok, true);
    assert.equal(published.state.status, 'Published');
    assert.equal(reviewResultPreview(scope, published.state, request(scope, published.state, 'publish')).ok, false);
    assert.deepEqual(resultSnapshots, original);
});

test('incomplete, unloaded and partial-cohort review attempts are denied', () => {
    const complete = selectResultScope(2, 'Class 9');
    const state = initialReviewPreview(complete);
    assert.equal(reviewResultPreview(complete, state, request(complete, state, 'verify', { loaded: false })).ok, false);
    const partial = selectResultScope(2, 'Class 9', 'A');
    assert.equal(reviewResultPreview(partial, state, request(partial, state, 'verify')).ok, false);
    const incomplete = selectResultScope(1, 'Class 10');
    const pending = initialReviewPreview(incomplete);
    assert.equal(reviewResultPreview(incomplete, pending, request(incomplete, pending, 'verify')).ok, false);
});

test('changed exam, revision, verification or status invalidates confirmation previews', () => {
    const scope = selectResultScope(2, 'Class 9'); const state = initialReviewPreview(scope);
    for (const changes of [{ examId: 3 }, { expectedRevision: 'stale' }, { expectedStatus: 'Verified' }]) {
        assert.equal(reviewResultPreview(scope, state, request(scope, state, 'verify', changes)).ok, false);
    }
    const verified = reviewResultPreview(scope, state, request(scope, state, 'verify')).state;
    assert.equal(reviewResultPreview(scope, { ...verified, verifiedRevision: 'stale' }, request(scope, verified, 'publish')).ok, false);
    assert.equal(reviewResultPreview(scope, { ...state, revision: 'stale' }, request(scope, state, 'verify')).ok, false);
});

test('published fixtures remain published and review state is isolated by exam', () => {
    const published = selectResultScope(3, 'Class 9'); const state = initialReviewPreview(published);
    assert.equal(state.status, 'Published');
    assert.equal(reviewResultPreview(published, state, request(published, state, 'verify')).ok, false);
    const other = selectResultScope(2, 'Class 9');
    assert.equal(initialReviewPreview(other).status, 'Awaiting Verification');
    assert.equal(reviewResultPreview(other, state, request(other, state, 'verify')).ok, false);
});

test('incomplete or invalid snapshot marks block the whole cohort despite section filtering', () => {
    const record = resultSnapshots[0].rows[0];
    const original = { ...record };
    try {
        record.completed = 8;
        assert.equal(selectResultScope(2, 'Class 9', 'A').ready, false);
        assert.equal(processingPreview(selectResultScope(2, 'Class 9')).ok, false);
        record.completed = 9; record.invalid = 1;
        assert.equal(selectResultScope(2, 'Class 9').ready, false);
        record.invalid = 0; record.required = 0;
        assert.equal(selectResultScope(2, 'Class 9').ready, false);
    } finally {
        Object.assign(record, original);
    }
});
