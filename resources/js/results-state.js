import { exams, participants } from './exam-mocks.js';
import { enrollments, students } from './student-mocks.js';
import { resultSnapshots, meritPreviews } from './result-mocks.js';

export function selectResultScope(examId, className, section = '') {
    const exam = exams.find(item => item.id === Number(examId));
    if (!exam || exam.class !== className) return { exam, section, rows: [], ready: false, snapshot: null };
    const snapshot = resultSnapshots.find(item => item.examId === exam.id) ?? null;
    const records = snapshot?.rows ?? participants.filter(item => item.examId === exam.id).map(item => ({ enrollmentId: item.enrollmentId, completed: 0, required: null, invalid: 0, score: null }));
    const cohort = records.flatMap(record => {
        const enrollment = enrollments.find(item => item.id === record.enrollmentId);
        const student = students.find(item => item.id === enrollment?.studentId);
        return student && enrollment.session === exam.session && enrollment.class === exam.class ? [{ ...record, enrollment, student }] : [];
    });
    const ready = Boolean(snapshot && cohort.length === records.length && cohort.length && cohort.every(row => Number.isInteger(row.required) && row.required > 0 && row.completed === row.required && row.invalid === 0));
    return { exam, section, snapshot, ready, rows: cohort.filter(row => !section || row.enrollment.section === section) };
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

export function initialReviewPreview(scope) {
    return { examId: scope.exam?.id ?? null, revision: scope.snapshot?.revision ?? null,
        status: scope.snapshot?.status ?? 'Incomplete marks',
        verifiedRevision: scope.snapshot?.status === 'Published' ? scope.snapshot.revision : null };
}

// Pure display-state transition: never mutates exams, snapshots, marks or publication data.
export function reviewResultPreview(scope, state, request) {
    const deny = message => ({ ok: false, state, message });
    if (!request.loaded || !scope.ready || !scope.snapshot || !scope.rows.length) return deny('Load a complete mock snapshot before reviewing results.');
    if (scope.section) return deny('Select All sections; this preview reviews the complete exam/class cohort.');
    if (request.examId !== scope.exam.id || state.examId !== scope.exam.id || request.expectedRevision !== scope.snapshot.revision || state.revision !== scope.snapshot.revision || request.expectedStatus !== state.status) return deny('The selection, snapshot or status changed. Open a new confirmation preview.');
    if (request.operation === 'verify') {
        if (state.status !== 'Awaiting Verification') return deny('Only mock results awaiting verification can be verified.');
        return { ok: true, state: { ...state, status: 'Verified', verifiedRevision: scope.snapshot.revision }, message: 'Mock display status is Verified. No official verification occurred.' };
    }
    if (request.operation === 'publish') {
        if (state.status !== 'Verified' || state.verifiedRevision !== scope.snapshot.revision) return deny('Verify this exact mock snapshot before publication preview.');
        return { ok: true, state: { ...state, status: 'Published' }, message: 'Mock display status is Published. Nothing became public; no official publication occurred.' };
    }
    return deny('Unknown preview action.');
}
