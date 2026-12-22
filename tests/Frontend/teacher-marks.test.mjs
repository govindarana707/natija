import test from 'node:test';
import assert from 'node:assert/strict';
import { createTeacherMarksPreview, teacherMarksChoices } from '../../resources/js/teacher-marks-state.js';
import { markEntryKey, prepareMarksAction } from '../../resources/js/marks-entry-state.js';

const key = markEntryKey(1, 'SOC-10', 11);
test('teacher choices and roster stay within existing assignment scope', () => {
    assert.deepEqual(teacherMarksChoices().exams.map(item => item.id), [1]);
    assert.deepEqual(teacherMarksChoices(1).assigned.map(item => [item.class, item.section, item.subject]), [['Class 10', 'A', 'SOC-10']]);
    const state = createTeacherMarksPreview();
    const scope = state.select(1, 'Class 10', 'A', 'SOC-10');
    assert.deepEqual(scope.rows.map(item => item.enrollment.id), [11]);
    for (const args of [[1, 'Class 10', 'B', 'SOC-10'], [1, 'Class 10', '', 'SOC-10'], [1, 'Class 10', 'A', 'CMP-10'], [2, 'Class 9', 'A', 'MAT-09']]) {
        const blocked = state.select(...args);
        assert.equal(blocked.readonly, true); assert.equal(blocked.rows.length, 0);
    }
});
test('draft validation preserves incomplete marks but invalid marks cannot submit or lock', () => {
    const state = createTeacherMarksPreview();
    const scope = state.select(1, 'Class 10', 'A', 'SOC-10');
    assert.equal(prepareMarksAction(scope, new Map()).ok, true);
    for (const entry of [{}, { theory: '101' }, { theory: '-1' }, { theory: 'abc' }, { theory: '80', practical: '1' }, { absent: true, theory: '20' }]) {
        assert.equal(state.submit(scope, new Map([[key, entry]])).ok, false);
        assert.equal(state.select(1, 'Class 10', 'A', 'SOC-10').readonly, false);
    }
});
test('confirmed complete, zero or absent submission locks only this in-memory assignment', () => {
    for (const entry of [{ theory: '100' }, { theory: '0' }, { absent: true }]) {
        const state = createTeacherMarksPreview();
        const scope = state.select(1, 'Class 10', 'A', 'SOC-10');
        const entries = new Map([[key, entry]]);
        assert.equal(state.submit(scope, entries).ok, true);
        const locked = state.select(1, 'Class 10', 'A', 'SOC-10');
        assert.equal(locked.submitted, true); assert.equal(locked.readonly, true);
        assert.equal(prepareMarksAction(locked, entries).ok, false);
        assert.equal(state.submit(scope, entries).ok, false);
        assert.equal(createTeacherMarksPreview().select(1, 'Class 10', 'A', 'SOC-10').submitted, false);
    }
});
test('forged submission scope is checked against fresh assignment data', () => {
    const state = createTeacherMarksPreview();
    const scope = state.select(1, 'Class 10', 'A', 'SOC-10');
    assert.equal(state.submit({ ...scope, section: 'B', readonly: false }, new Map([[key, { theory: '90' }]])).ok, false);
});
