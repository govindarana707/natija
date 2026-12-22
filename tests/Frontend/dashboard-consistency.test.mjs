import test from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { assignments, catalog } from '../../resources/js/assignment-mocks.js';
import { teachers } from '../../resources/js/teacher-mocks.js';
import { exams, examSubjects } from '../../resources/js/exam-mocks.js';

test('dashboard work and activity labels match authoritative assignment and exam fixtures', () => {
    const preview = JSON.parse(execFileSync('php', ['-r', 'echo json_encode(require "resources/data/admin-preview.php");'], { encoding: 'utf8', cwd: new URL('../../', import.meta.url) }));
    const final = exams.find(exam => exam.name === preview.examinations.final.name && exam.class === preview.examinations.final.class);
    const config = examSubjects.find(subject => subject.examId === final.id);
    const assignment = assignments.find(item => item.session === final.session && item.class === final.class && item.subject === config.code);
    const teacher = teachers.find(item => item.id === assignment.teacherId);
    const subject = catalog.find(item => item.session === final.session && item.class === final.class && item.code === config.code);
    assert.equal(preview.pendingWork[0].label, `Enter marks: ${final.class} – ${subject.name}`);
    assert.equal(preview.activities[0].text, `${teacher.name} opened the ${final.name} marks-entry preview for ${assignment.class} – ${subject.name}.`);
    const math = assignments.find(item => item.teacherId === 'TCH-001' && item.session === preview.year);
    const mathTeacher = teachers.find(item => item.id === math.teacherId);
    const mathSubject = catalog.find(item => item.session === math.session && item.class === math.class && item.code === math.subject);
    assert.equal(preview.activities[2].text, `${mathTeacher.name} reviewed her ${math.class} – ${mathSubject.name} teaching assignment.`);
});
