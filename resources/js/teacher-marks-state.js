import { assignments } from './assignment-mocks.js';
import { exams } from './exam-mocks.js';
import { selectMarksScope, prepareMarksAction } from './marks-entry-state.js';

export function teacherMarksChoices(examId, teacherId = 'TCH-005') {
    const assigned = assignments.filter(item => item.teacherId === teacherId);
    const availableExams = exams.filter(exam => assigned.some(item => item.session === exam.session && item.class === exam.class));
    const exam = availableExams.find(item => item.id === Number(examId));
    return { exams: availableExams, assigned: assigned.filter(item => item.session === exam?.session && item.class === exam?.class) };
}
const scopeKey = (examId, className, section, subject) => JSON.stringify([Number(examId), className, section, subject]);
export function createTeacherMarksPreview(teacherId = 'TCH-005') {
    const submitted = new Map();
    return {
        select(examId, className, section, subject) {
            const valid = teacherMarksChoices(examId, teacherId).assigned.some(item => item.class === className && item.section === section && item.subject === subject);
            const scope = selectMarksScope(examId, className, section, subject);
            const locked = submitted.has(scopeKey(examId, className, section, subject));
            return { ...scope, section, readonly: !valid || scope.readonly || locked, rows: valid ? scope.rows : [], submitted: locked };
        },
        submit(scope, entries) {
            const fresh = this.select(scope.exam?.id, scope.exam?.class, scope.section, scope.configuration?.code);
            const result = prepareMarksAction(fresh, entries, true);
            if (result.ok) submitted.set(scopeKey(scope.exam.id, scope.exam.class, scope.section, scope.configuration.code), structuredClone(result.snapshot));
            return result;
        },
    };
}
