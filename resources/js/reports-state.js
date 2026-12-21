import { selectResultScope } from './results-state.js';
import { reportSnapshots } from './report-mocks.js';

export function selectReportPreview(session, examId, className, section = '', subjectCode = '') {
    const scope = selectResultScope(examId, className, section);
    const empty = { scope, summary: null, classRows: [], subjectRows: [] };
    if (!scope.ready || scope.exam?.session !== session || !scope.rows.length) return empty;
    const report = reportSnapshots.find(item => item.examId === scope.exam.id);
    if (!report) return empty;
    const selected = section ? report.sections.find(item => item.section === section) : report;
    return {
        scope,
        summary: selected ? { students: selected.students, mean: selected.mean, status: scope.snapshot.status, revision: scope.snapshot.revision } : null,
        classRows: report.sections.filter(item => !section || item.section === section),
        subjectRows: report.subjects.filter(item => (!section || item.section === section) && (!subjectCode || item.code === subjectCode)),
    };
}
