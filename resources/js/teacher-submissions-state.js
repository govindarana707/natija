import { submissionExamples } from './teacher-submission-mocks.js';
import { assignments, catalog } from './assignment-mocks.js';
import { selectMarksScope, inspectMarkEntry, markEntryKey } from './marks-entry-state.js';

export function selectTeacherSubmission(id, teacherId = 'TCH-005') {
    const snapshot = submissionExamples.find(item => item.id === id && item.teacherId === teacherId);
    if (!snapshot || !assignments.some(item => item.teacherId === teacherId && item.class === snapshot.class && item.section === snapshot.section && item.subject === snapshot.subject)) return null;
    const scope = selectMarksScope(snapshot.examId, snapshot.class, snapshot.section, snapshot.subject);
    if (!scope.configuration || !scope.rows.length || !assignments.some(item => item.teacherId === teacherId && item.session === scope.exam.session && item.class === snapshot.class && item.section === snapshot.section && item.subject === snapshot.subject)) return null;
    if (snapshot.marks.length !== scope.rows.length || new Set(snapshot.marks.map(item => item.enrollmentId)).size !== scope.rows.length) return null;
    const rows = scope.rows.map(row => ({ ...row, entry: snapshot.marks.find(item => item.enrollmentId === row.enrollment.id) }));
    if (rows.some(row => !row.entry || !inspectMarkEntry(row.entry, scope.configuration).complete)) return null;
    return { ...snapshot, scope, rows, studentCount: rows.length, subjectName: catalog.find(item => item.session === scope.exam.session && item.class === snapshot.class && item.code === snapshot.subject)?.name ?? snapshot.subject };
}
export function filterTeacherSubmissions(example, filters = {}, teacherId = 'TCH-005') {
    const record = selectTeacherSubmission(example, teacherId);
    return record && (!filters.exam || Number(filters.exam) === record.examId) && (!filters.class || filters.class === record.class) && (!filters.subject || filters.subject === record.subject) && (!filters.status || filters.status === record.status) ? [record] : [];
}
export function returnedMarksPreview(id, scope, teacherId = 'TCH-005') {
    const record = selectTeacherSubmission(id, teacherId);
    if (!record || record.status !== 'Returned' || scope.readonly || record.examId !== scope.exam?.id || record.class !== scope.exam?.class || record.section !== scope.section || record.subject !== scope.configuration?.code) return null;
    return { remarks: record.remarks, entries: record.rows.map(row => [markEntryKey(record.examId, record.subject, row.enrollment.id), { theory: row.entry.theory, practical: row.entry.practical, absent: row.entry.absent }]) };
}
