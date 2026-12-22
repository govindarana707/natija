import { portalRecords } from './portal-mocks.js';
import { exams } from './exam-mocks.js';
import { selectResultScope } from './results-state.js';
import { marksheetExamples, marksheetSubjects } from './marksheet-mocks.js';

export function selectMarksheetPreview(examId, enrollmentId) {
    const exam = exams.find(item => item.id === Number(examId));
    if (!exam) return null;
    const scope = selectResultScope(exam.id, exam.class);
    if (!scope.ready) return null;
    const row = scope.rows.find(item => item.enrollmentId === Number(enrollmentId));
    const sheet = marksheetExamples.find(item => item.examId === exam.id && item.enrollmentId === row?.enrollmentId);
    if (!sheet || sheet.revision !== scope.snapshot.revision || sheet.total !== row.score || sheet.marks.length !== marksheetSubjects.length || sheet.grades.length !== marksheetSubjects.length) return null;
    return { exam, student: row.student, enrollment: row.enrollment, revision: sheet.revision,
        symbol: portalRecords.find(item => item.examId === exam.id && item.enrollmentId === row.enrollmentId)?.symbol,
        percentage: sheet.percentage, publication: scope.snapshot.status, total: sheet.total, gpa: sheet.gpa, result: sheet.result,
        subjects: marksheetSubjects.map((subject, index) => ({ ...subject, marks: sheet.marks[index], grade: sheet.grades[index] })) };
}
