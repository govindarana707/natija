import { inspectMarkEntry, markEntryKey } from './marks-entry-state.js';

export function sampleMarksTemplate(scope) {
    if (scope.readonly || !scope.configuration || !scope.rows.length || inspectMarkEntry({}, scope.configuration).errors.configuration) return null;
    const configuration = scope.configuration;
    return {
        scope: { examId: scope.exam.id, session: scope.exam.session, class: scope.exam.class, section: scope.section, subject: configuration.code, full: configuration.full, theory: configuration.theory, practical: configuration.practical },
        columns: ['Student ID', 'Student Name', ...(configuration.theory > 0 ? ['Theory'] : []), ...(configuration.practical > 0 ? ['Practical'] : []), 'Absent'],
        rows: scope.rows.map(({ student }) => ({ studentId: student.id, studentName: student.name, ...(configuration.theory > 0 ? { theory: '' } : {}), ...(configuration.practical > 0 ? { practical: '' } : {}), absent: false })),
    };
}
export function simulatedMarksFile(template, scenario) {
    const file = structuredClone(template);
    file.rows.forEach(row => { for (const component of ['theory', 'practical']) if (component in row) row[component] = String(Math.min(60, file.scope[component])); });
    const row = file.rows[0];
    if (scenario === 'duplicate') file.rows.push(structuredClone(row));
    if (scenario === 'unknown') row.studentId = 'UNKNOWN-STUDENT';
    if (scenario === 'mismatch') file.scope.subject = 'WRONG-SUBJECT';
    if (scenario === 'invalid') row.theory = 'not a number';
    if (scenario === 'maximum') row.theory = String(file.scope.theory + 1);
    if (scenario === 'missing') file.rows.pop();
    if (scenario === 'absent') { row.absent = true; for (const component of ['theory', 'practical']) if (component in row) row[component] = ''; }
    return file;
}
export function validateMarksImport(scope, file) {
    const template = sampleMarksTemplate(scope);
    const errors = [];
    const rows = [];
    if (!template) return { ok: false, errors: ['This scope is empty, invalid or read-only.'], rows };
    if (!file || JSON.stringify(file.scope) !== JSON.stringify(template.scope) || JSON.stringify(file.columns) !== JSON.stringify(template.columns) || !Array.isArray(file.rows)) {
        return { ok: false, errors: ['Template does not match the selected examination, class, section, subject or component limits.'], rows };
    }
    const ids = new Set();
    file.rows.forEach((row, index) => {
        const rowErrors = [];
        const participant = scope.rows.find(item => item.student.id === row.studentId);
        if (ids.has(row.studentId)) rowErrors.push('Duplicate Student ID.');
        ids.add(row.studentId);
        if (!participant) rowErrors.push('Unknown Student ID in this scope.');
        if (typeof row.absent !== 'boolean') rowErrors.push('Absent must be a boolean preview value.');
        const entry = { theory: row.theory ?? '', practical: row.practical ?? '', absent: row.absent === true };
        const state = inspectMarkEntry(entry, scope.configuration);
        rowErrors.push(...Object.values(state.errors), ...state.missing.map(component => `Missing ${component} marks.`));
        rows.push({ row: index + 1, studentId: row.studentId, studentName: participant?.student.name ?? 'Unknown student', entry, enrollmentId: participant?.enrollment.id, errors: rowErrors });
    });
    template.rows.filter(row => !ids.has(row.studentId)).forEach(row => errors.push(`Missing student: ${row.studentId}.`));
    return { ok: errors.length === 0 && rows.every(row => !row.errors.length), errors, rows };
}
export function applyMarksImport(scope, file, entries) {
    const result = validateMarksImport(scope, file);
    if (!result.ok) return result;
    result.rows.forEach(row => entries.set(markEntryKey(scope.exam.id, scope.configuration.code, row.enrollmentId), { ...row.entry }));
    return result;
}
