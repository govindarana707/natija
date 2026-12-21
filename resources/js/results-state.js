import { exams, participants } from './exam-mocks.js';
import { enrollments, students } from './student-mocks.js';
import { resultSnapshots, meritPreviews } from './result-mocks.js';

export function selectResultScope(examId, className, section = '') {
    const exam = exams.find(item => item.id === Number(examId));
    if (!exam || exam.class !== className) return { exam, rows: [], ready: false, snapshot: null };
    const snapshot = resultSnapshots.find(item => item.examId === exam.id) ?? null;
    const records = snapshot?.rows ?? participants.filter(item => item.examId === exam.id).map(item => ({ enrollmentId: item.enrollmentId, completed: 0, required: null, invalid: 0, score: null }));
    const cohort = records.flatMap(record => {
        const enrollment = enrollments.find(item => item.id === record.enrollmentId);
        const student = students.find(item => item.id === enrollment?.studentId);
        return student && enrollment.session === exam.session && enrollment.class === exam.class ? [{ ...record, enrollment, student }] : [];
    });
    const ready = Boolean(snapshot && cohort.length === records.length && cohort.length && cohort.every(row => Number.isInteger(row.required) && row.required > 0 && row.completed === row.required && row.invalid === 0));
    return { exam, snapshot, ready, rows: cohort.filter(row => !section || row.enrollment.section === section) };
}

export function processingPreview(scope) {
    if (!scope.ready || !scope.rows.length) return { ok: false, message: 'Processing preview blocked: marks are incomplete or no complete mock snapshot exists.' };
    return { ok: true, message: `Loaded precomputed mock snapshot ${scope.snapshot.revision}. No grades or results were calculated.` };
}

export function selectMeritPreview(scope, loaded) {
    if (!loaded || !scope.ready || !scope.rows.length) return [];
    const preview = meritPreviews.find(item => item.examId === scope.exam.id);
    return (preview?.rows ?? []).flatMap(item => {
        const row = scope.rows.find(row => row.enrollmentId === item.enrollmentId);
        return row ? [{ ...row, rank: item.rank }] : [];
    });
}
