import { exams } from './exam-mocks.js';
import { resultSnapshots } from './result-mocks.js';
import { selectMarksheetPreview } from './marksheets-state.js';
import { portalRecords } from './portal-mocks.js';

export function lookupStudentPreview({ examId, symbol, dob }) {
    const exam = exams.find(item => item.id === Number(examId));
    const errors = {};
    const identifier = String(symbol ?? '').trim();
    const birthDate = String(dob ?? '').trim();
    if (!exam) errors.exam = 'Select an examination.';
    if (!identifier || identifier.length > 40) errors.symbol = 'Enter a mock symbol number up to 40 characters.';
    const date = new Date(`${birthDate}T00:00:00Z`);
    if (!/^\d{4}-\d{2}-\d{2}$/.test(birthDate) || !Number.isFinite(date.getTime()) || date.toISOString().slice(0, 10) !== birthDate) errors.dob = 'Enter a valid date of birth using the AD calendar.';
    if (Object.keys(errors).length) return { state: 'validation', errors, message: 'Review the lookup fields.' };
    const snapshot = resultSnapshots.find(item => item.examId === exam.id);
    if (!snapshot) return { state: 'empty', errors, message: 'No mock result snapshot is available for this examination.' };
    // Publication state depends only on the public exam selection, never on an identifier match.
    if (snapshot.status !== 'Published') return { state: 'unpublished', errors, message: 'No published mock results are available for this examination.' };
    const record = portalRecords.find(item => item.examId === exam.id && item.symbol === identifier);
    const sheet = record ? selectMarksheetPreview(exam.id, record.enrollmentId) : null;
    if (!sheet || sheet.publication !== 'Published' || sheet.student.dob !== birthDate) return { state: 'invalid', errors, message: 'No published mock result matches those details.' };
    return { state: 'published', errors, message: 'Published mock result loaded. This is synthetic demonstration data only.', sheet };
}
