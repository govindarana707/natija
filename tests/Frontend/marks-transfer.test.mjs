import test from 'node:test';
import assert from 'node:assert/strict';
import { createTeacherMarksPreview } from '../../resources/js/teacher-marks-state.js';
import { markEntryKey } from '../../resources/js/marks-entry-state.js';
import { sampleMarksTemplate, simulatedMarksFile, validateMarksImport, applyMarksImport } from '../../resources/js/marks-transfer-state.js';
const scope = () => createTeacherMarksPreview().select(1, 'Class 10', 'A', 'SOC-10');

test('sample pre-fills fixture identity and exports only applicable blank component fields', () => {
    const template = sampleMarksTemplate(scope());
    assert.deepEqual(template.columns, ['Student ID', 'Student Name', 'Theory', 'Absent']);
    assert.deepEqual(template.rows, [{ studentId: 'STU-0011', studentName: 'Sagar Poudel', theory: '', absent: false }]);
    assert.equal(template.scope.theory, 100);
    const practical = sampleMarksTemplate({ ...scope(), configuration: { ...scope().configuration, theory: 75, practical: 25 } });
    assert.ok(practical.columns.includes('Practical')); assert.equal(practical.rows[0].practical, '');
});
test('import matches exact Student ID, ignores supplied names and never submits', () => {
    const current = scope(); const entries = new Map();
    const file = simulatedMarksFile(sampleMarksTemplate(current), 'valid');
    file.rows[0].studentName = 'Different display name';
    const result = applyMarksImport(current, file, entries);
    assert.equal(result.ok, true); assert.equal(result.rows[0].studentName, 'Sagar Poudel');
    assert.deepEqual(entries.get(markEntryKey(1, 'SOC-10', 11)), { theory: '60', practical: '', absent: false });
    assert.equal(current.submitted, false); assert.equal(current.readonly, false);
    file.rows[0].studentId = 'stu-0011'; assert.equal(validateMarksImport(current, file).ok, false);
});
test('all specified invalid fixtures block apply atomically and expose errors', () => {
    const current = scope(); const template = sampleMarksTemplate(current);
    for (const scenario of ['duplicate', 'unknown', 'mismatch', 'invalid', 'maximum', 'missing']) {
        const file = simulatedMarksFile(template, scenario);
        const entries = new Map([['unchanged', { theory: '20' }]]);
        const result = applyMarksImport(current, file, entries);
        assert.equal(result.ok, false, scenario);
        assert.ok(result.errors.length || result.rows.some(row => row.errors.length), scenario);
        assert.deepEqual([...entries], [['unchanged', { theory: '20' }]]);
    }
});
test('scope metadata, limits and columns must match the current template', () => {
    const current = scope(); const template = sampleMarksTemplate(current);
    for (const [key, value] of Object.entries({ examId: 2, session: '2082', class: 'Class 9', section: 'B', subject: 'CMP-10', full: 50, theory: 50, practical: 50 })) {
        const file = simulatedMarksFile(template, 'valid'); file.scope[key] = value;
        assert.equal(validateMarksImport(current, file).ok, false, key);
    }
    const file = simulatedMarksFile(template, 'valid'); file.columns.pop();
    assert.equal(validateMarksImport(current, file).ok, false);
});
test('missing marks, invalid absence and contradictory absent marks fail; zero and explicit absence pass', () => {
    const current = scope(); const template = sampleMarksTemplate(current);
    assert.equal(validateMarksImport(current, template).ok, false);
    const file = simulatedMarksFile(template, 'valid');
    file.rows[0].absent = 'yes'; assert.equal(validateMarksImport(current, file).ok, false);
    file.rows[0].absent = true; assert.equal(validateMarksImport(current, file).ok, false);
    file.rows[0].theory = ''; assert.equal(validateMarksImport(current, file).ok, true);
    file.rows[0].absent = false; file.rows[0].theory = '0'; assert.equal(validateMarksImport(current, file).ok, true);
});
test('submitted and cross-assignment scopes reject export and stale import', () => {
    const state = createTeacherMarksPreview(); const current = state.select(1, 'Class 10', 'A', 'SOC-10');
    const file = simulatedMarksFile(sampleMarksTemplate(current), 'valid');
    const entries = new Map(); applyMarksImport(current, file, entries);
    assert.equal(state.submit(current, entries).ok, true);
    const locked = state.select(1, 'Class 10', 'A', 'SOC-10');
    assert.equal(sampleMarksTemplate(locked), null);
    assert.equal(applyMarksImport(locked, file, entries).ok, false);
    const other = state.select(1, 'Class 10', 'B', 'SOC-10');
    assert.equal(sampleMarksTemplate(other), null); assert.equal(validateMarksImport(other, file).ok, false);
});
