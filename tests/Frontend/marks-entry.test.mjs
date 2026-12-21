import test from 'node:test';
import assert from 'node:assert/strict';
import { selectMarksScope, inspectMarkEntry, prepareMarksAction, markEntryKey } from '../../resources/js/marks-entry-state.js';

test('roster uses explicit exam participation and stable enrollment identities', () => {
    const scope = selectMarksScope(1, 'Class 10', '', 'SOC-10');
    assert.deepEqual(scope.rows.map(row => row.enrollment.id), [11, 12, 14]);
    assert.equal(scope.readonly, false);
    assert.equal(scope.rows[2].student.id, 'STU-0014');
});

test('section filtering and cross-scope requests cannot mix students', () => {
    assert.deepEqual(selectMarksScope(1, 'Class 10', 'A', 'SOC-10').rows.map(row => row.enrollment.id), [11]);
    assert.deepEqual(selectMarksScope(1, 'Class 10', 'B', 'SOC-10').rows.map(row => row.enrollment.id), [12, 14]);
    assert.equal(selectMarksScope(1, 'Class 9', '', 'SOC-10').rows.length, 0);
    assert.equal(selectMarksScope(1, 'Class 10', '', 'MAT-09').rows.length, 0);
    assert.equal(selectMarksScope(999, 'Class 10', '', 'SOC-10').rows.length, 0);
});

test('processed and published examinations remain read-only', () => {
    assert.equal(selectMarksScope(2, 'Class 9', '', 'MAT-09').readonly, true);
    assert.equal(selectMarksScope(3, 'Class 9', '', 'MAT-09').readonly, true);
});

const components = { full: 100, theory: 75, practical: 25, pass: null };

test('blank marks stay incomplete while numeric zero is complete', () => {
    assert.equal(inspectMarkEntry({ theory: '', practical: '' }, components).complete, false);
    assert.equal(inspectMarkEntry({ theory: '0', practical: '0' }, components).complete, true);
    assert.equal(inspectMarkEntry({ theory: '75', practical: '' }, components).complete, false);
    assert.equal(inspectMarkEntry({ theory: '75', practical: '25' }, components).complete, true);
});

test('component bounds reject malformed, negative and excessive values without clamping', () => {
    for (const theory of ['-1', '76', '75.01', 'abc', '1e2', 'Infinity', 'NaN']) {
        assert.equal(inspectMarkEntry({ theory, practical: '0' }, components).invalid, true, theory);
    }
    assert.equal(inspectMarkEntry({ theory: '0', practical: '25.01' }, components).invalid, true);
    assert.equal(inspectMarkEntry({ theory: '74.125', practical: '.5' }, components).complete, true);
});

test('absence is explicit, complete and requires blank marks', () => {
    assert.equal(inspectMarkEntry({ absent: true, theory: '', practical: '' }, components).label, 'Absent');
    assert.equal(inspectMarkEntry({ absent: true, theory: '', practical: '' }, components).complete, true);
    assert.equal(inspectMarkEntry({ absent: true, theory: '0', practical: '' }, components).invalid, true);
});

test('zero-maximum components are not missing and must stay blank', () => {
    const theoryOnly = { full: 100, theory: 100, practical: 0 };
    assert.equal(inspectMarkEntry({ theory: '0', practical: '' }, theoryOnly).complete, true);
    assert.equal(inspectMarkEntry({ theory: '0', practical: '1' }, theoryOnly).invalid, true);
    const practicalOnly = { full: 25, theory: 0, practical: 25 };
    assert.equal(inspectMarkEntry({ theory: '', practical: '25' }, practicalOnly).complete, true);
});

test('invalid component configurations block entries without inventing pass criteria', () => {
    assert.equal(inspectMarkEntry({ theory: '0', practical: '0' }, { ...components, theory: -1 }).invalid, true);
    assert.equal(inspectMarkEntry({}, { ...components, full: 90 }).invalid, true);
    assert.equal(inspectMarkEntry({}, { ...components, full: Infinity }).invalid, true);
    assert.equal(inspectMarkEntry({ theory: '0', practical: '0' }, components).complete, true);
});

test('drafts preserve blanks and decimal strings; incomplete submission is rejected', () => {
    const scope = selectMarksScope(1, 'Class 10', '', 'SOC-10');
    const entries = new Map([[markEntryKey(1, 'SOC-10', 11), { theory: '74.125', practical: '', absent: false }]]);
    const draft = prepareMarksAction(scope, entries);
    assert.equal(draft.ok, true);
    assert.equal(draft.complete, 1);
    assert.equal(draft.snapshot[0].theory, '74.125');
    assert.equal(draft.snapshot[1].theory, '');
    assert.equal(prepareMarksAction(scope, entries, true).ok, false);
    entries.get(markEntryKey(1, 'SOC-10', 11)).theory = '50';
    assert.equal(draft.snapshot[0].theory, '74.125');
});

test('submission readiness counts absence and zero without computing results', () => {
    const scope = selectMarksScope(1, 'Class 10', '', 'SOC-10');
    const entries = new Map([
        [markEntryKey(1, 'SOC-10', 11), { theory: '0', practical: '', absent: false }],
        [markEntryKey(1, 'SOC-10', 12), { theory: '100', practical: '', absent: false }],
        [markEntryKey(1, 'SOC-10', 14), { theory: '', practical: '', absent: true }],
    ]);
    const preview = prepareMarksAction(scope, entries, true);
    assert.equal(preview.ok, true);
    assert.equal(preview.complete, 3);
    assert.equal(preview.absent, 1);
    assert.equal(preview.invalid, 0);
    assert.deepEqual(preview.snapshot.map(entry => entry.enrollmentId), [11, 12, 14]);
    entries.get(markEntryKey(1, 'SOC-10', 12)).theory = '101';
    assert.equal(prepareMarksAction(scope, entries).ok, false);
    assert.equal(prepareMarksAction(scope, entries, true).invalid, 1);
});

test('draft snapshots and actions stay scoped to exam, subject and section', () => {
    const entries = new Map([
        [markEntryKey(1, 'SOC-10', 11), { theory: '20', practical: '', absent: false }],
        [markEntryKey(2, 'SOC-10', 11), { theory: '90', practical: '', absent: false }],
        [markEntryKey(1, 'CMP-10', 11), { theory: '80', practical: '', absent: false }],
    ]);
    const scope = selectMarksScope(1, 'Class 10', 'A', 'SOC-10');
    const result = prepareMarksAction(scope, entries, true);
    assert.equal(result.ok, true);
    assert.equal(result.snapshot.length, 1);
    assert.equal(result.snapshot[0].theory, '20');
    assert.equal(prepareMarksAction({ ...scope, readonly: true }, entries, true).ok, false);
    assert.equal(prepareMarksAction({ ...scope, rows: [] }, entries, true).ok, false);
});
