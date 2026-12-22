import test from 'node:test';
import assert from 'node:assert/strict';
import { selectTeacherSubmission, filterTeacherSubmissions, returnedMarksPreview } from '../../resources/js/teacher-submissions-state.js';
import { createTeacherMarksPreview } from '../../resources/js/teacher-marks-state.js';
import { submissionExamples } from '../../resources/js/teacher-submission-mocks.js';

test('alternative snapshots reuse assigned scope, participants and component limits', () => {
    for (const id of ['submitted', 'verified', 'returned']) {
        const row = selectTeacherSubmission(id);
        assert.equal(row.teacherId, 'TCH-005'); assert.equal(row.examId, 1);
        assert.equal(row.class, 'Class 10'); assert.equal(row.section, 'A');
        assert.equal(row.subject, 'SOC-10'); assert.equal(row.studentCount, 1);
        assert.equal(row.rows[0].student.id, 'STU-0011');
        assert.equal(row.rows[0].entry.theory, '60');
        assert.ok(row.submittedAt.slice(0, 10) >= row.scope.exam.end);
    }
    assert.equal(selectTeacherSubmission('submitted').status, 'Submitted');
    assert.equal(selectTeacherSubmission('verified').status, 'Verified');
    assert.equal(selectTeacherSubmission('returned').status, 'Returned');
});
test('filters and missing or cross-teacher records produce empty results', () => {
    assert.equal(filterTeacherSubmissions('submitted', { exam: '1', class: 'Class 10', subject: 'SOC-10', status: 'Submitted' }).length, 1);
    for (const filters of [{ exam: '2' }, { class: 'Class 9' }, { subject: 'CMP-10' }, { status: 'Verified' }]) assert.deepEqual(filterTeacherSubmissions('submitted', filters), []);
    assert.deepEqual(filterTeacherSubmissions('empty'), []);
    assert.equal(selectTeacherSubmission('submitted', 'TCH-001'), null);
    assert.equal(selectTeacherSubmission('unknown'), null);
});
test('returned correction copies marks only into matching editable scope and preserves snapshot', () => {
    const scope = createTeacherMarksPreview().select(1, 'Class 10', 'A', 'SOC-10');
    const correction = returnedMarksPreview('returned', scope);
    assert.match(correction.remarks, /recheck/);
    assert.deepEqual(correction.entries[0][1], { theory: '60', practical: '', absent: false });
    correction.entries[0][1].theory = '70';
    assert.equal(selectTeacherSubmission('returned').rows[0].entry.theory, '60');
    assert.equal(returnedMarksPreview('submitted', scope), null);
    assert.equal(returnedMarksPreview('verified', scope), null);
    assert.equal(returnedMarksPreview('returned', { ...scope, readonly: true }), null);
    assert.equal(returnedMarksPreview('returned', { ...scope, section: 'B' }), null);
    assert.equal(returnedMarksPreview('returned', scope, 'TCH-001'), null);
});
test('stale marks, duplicate student rows and unknown enrollments never display', () => {
    const fixture = submissionExamples[0]; const original = structuredClone(fixture);
    try {
        fixture.marks[0].theory = '101'; assert.equal(selectTeacherSubmission('submitted'), null);
        fixture.marks = [...original.marks, ...original.marks]; assert.equal(selectTeacherSubmission('submitted'), null);
        fixture.marks = [{ ...original.marks[0], enrollmentId: 12 }]; assert.equal(selectTeacherSubmission('submitted'), null);
    } finally { Object.assign(fixture, original); }
});
