import { students } from './student-mocks.js';

// These identifiers exist only in the synthetic portal demo; no symbol allocation occurs.
export const portalRecords = [
    { examId: 3, enrollmentId: 6, symbol: 'MOCK-000006' },
    { examId: 2, enrollmentId: 6, symbol: 'MOCK-000006' },
];
const dob = students.find(student => student.id === 'STU-0006').dob;
export const portalExamples = [
    { key: 'published', examId: 3, symbol: 'MOCK-000006', dob },
    { key: 'invalid', examId: 3, symbol: 'NO-MATCH', dob },
    { key: 'unpublished', examId: 2, symbol: 'MOCK-000006', dob },
    { key: 'empty', examId: 1, symbol: 'MOCK-EMPTY', dob },
];
