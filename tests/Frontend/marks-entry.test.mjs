import test from 'node:test';
import assert from 'node:assert/strict';
import { selectMarksScope } from '../../resources/js/marks-entry-state.js';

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
