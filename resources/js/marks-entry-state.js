import { exams, examSubjects, participants } from './exam-mocks.js';
import { enrollments, students } from './student-mocks.js';

export function selectMarksScope(examId, className, section, subjectCode) {
    const exam = exams.find(item => item.id === Number(examId));
    const configuration = examSubjects.find(item => item.examId === exam?.id && item.code === subjectCode);
    const readonly = !exam || exam.status !== 'Marks Entry Pending';
    if (!exam || exam.class !== className || !configuration) return { exam, configuration, readonly, rows: [] };
    const rows = participants.filter(item => item.examId === exam.id).flatMap(participant => {
        const enrollment = enrollments.find(item => item.id === participant.enrollmentId);
        const student = students.find(item => item.id === enrollment?.studentId);
        if (!student || enrollment.session !== exam.session || enrollment.class !== className || (section && enrollment.section !== section)) return [];
        return [{ student, enrollment, participant }];
    });
    return { exam, configuration, readonly, rows };
}

export const markEntryKey = (examId, subjectCode, enrollmentId) => JSON.stringify([Number(examId), subjectCode, enrollmentId]);

export function inspectMarkEntry(entry, configuration) {
    const errors = {};
    const missing = [];
    if (!configuration || ![configuration.full, configuration.theory, configuration.practical].every(Number.isFinite) || configuration.full <= 0 || configuration.theory < 0 || configuration.practical < 0 || Math.abs(configuration.theory + configuration.practical - configuration.full) > 1e-9) {
        return { complete: false, invalid: true, errors: { configuration: 'Invalid component limits. Review the exam configuration.' }, missing, label: 'Invalid configuration' };
    }
    if (entry.absent) {
        if (String(entry.theory ?? '').trim() || String(entry.practical ?? '').trim()) errors.absent = 'Absent students must have blank marks.';
    } else {
        for (const component of ['theory', 'practical']) {
            const text = String(entry[component] ?? '').trim();
            const limit = configuration[component];
            if (limit === 0) {
                if (text !== '') errors[component] = 'This component is not applicable; leave it blank.';
            } else if (text === '') missing.push(component);
            else if (!/^(?:\d+(?:\.\d*)?|\.\d+)$/.test(text) || !Number.isFinite(Number(text)) || Number(text) > limit) errors[component] = `Enter a number from 0 to ${limit}.`;
        }
    }
    const invalid = Object.keys(errors).length > 0;
    const complete = !invalid && missing.length === 0;
    return { complete, invalid, errors, missing, label: invalid ? 'Invalid' : entry.absent ? 'Absent' : complete ? 'Complete' : 'Incomplete' };
}

export function prepareMarksAction(scope, entries, submit = false) {
    if (scope.readonly || !scope.configuration || !scope.rows.length) return { ok: false, message: 'Choose an editable exam, configured subject and participant scope.', snapshot: [], complete: 0, absent: 0, invalid: 0, total: scope.rows.length };
    const snapshot = scope.rows.map(({ enrollment }) => {
        const entry = entries.get(markEntryKey(scope.exam.id, scope.configuration.code, enrollment.id)) ?? {};
        return { enrollmentId: enrollment.id, theory: entry.theory ?? '', practical: entry.practical ?? '', absent: entry.absent === true };
    });
    const states = snapshot.map(entry => inspectMarkEntry(entry, scope.configuration));
    const complete = states.filter(state => state.complete).length;
    const absent = snapshot.filter((entry, index) => entry.absent && states[index].complete).length;
    const invalid = states.filter(state => state.invalid).length;
    const ok = invalid === 0 && (!submit || complete === snapshot.length);
    return { ok, snapshot, complete, absent, invalid, total: snapshot.length,
        message: invalid ? 'Correct invalid marks before saving or previewing submission.' : submit && !ok ? 'Complete all applicable marks or mark students absent before previewing submission.' : '' };
}
