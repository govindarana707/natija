import test from 'node:test';
import assert from 'node:assert/strict';
import { teacherClassesPreview } from '../../resources/js/teacher-classes-state.js';

test('read-only rows match teacher assignment and active section enrollment fixtures', () => {
    const preview = teacherClassesPreview();
    assert.equal(preview.teacher.id, 'TCH-005');
    assert.deepEqual(preview.classes, ['Class 10']);
    assert.equal(preview.rows.length, 1);
    assert.equal(preview.rows[0].subject, 'SOC-10');
    assert.equal(preview.rows[0].name, 'Social Studies');
    assert.equal(preview.rows[0].totalStudents, 1);
    assert.equal(teacherClassesPreview('2083', 'Class 10').rows.length, 1);
    assert.equal(teacherClassesPreview('2083', 'Class 9').rows.length, 0);
});
test('session and teacher boundaries produce correct empty and historical scopes', () => {
    assert.equal(teacherClassesPreview('2082').rows.length, 0);
    assert.equal(teacherClassesPreview('2084').rows.length, 0);
    assert.equal(teacherClassesPreview('2083', '', 'missing').rows.length, 0);
    const historical = teacherClassesPreview('2082', '', 'TCH-001');
    assert.equal(historical.rows.length, 1);
    assert.equal(historical.rows[0].totalStudents, 1);
    const current = teacherClassesPreview('2083', '', 'TCH-001');
    assert.deepEqual(current.rows.map(row => [row.section, row.totalStudents]), [['A', 2], ['B', 3]]);
});
