export const examClasses = { '2083': ['Class 8', 'Class 9', 'Class 10'], '2082': ['Class 9', 'Class 10'], '2084': [] };
export const exams = [
    { id: 1, name: 'Final Examination', session: '2083', class: 'Class 10', type: 'Final', start: '2026-12-14', end: '2026-12-22', status: 'Marks Entry Pending' },
    { id: 2, name: 'Second Terminal', session: '2083', class: 'Class 9', type: 'Term', start: '2026-09-10', end: '2026-09-17', status: 'Awaiting Verification' },
    { id: 3, name: 'First Terminal', session: '2083', class: 'Class 9', type: 'Term', start: '2026-06-10', end: '2026-06-17', status: 'Published' },
];

// Incomplete illustrative configuration: pass marks need an approved value.
export const examSubjects = [
    { id: 1, examId: 1, code: 'SOC-10', full: 100, pass: null, theory: 100, practical: 0 },
];

export const schedules = [
    { id: 1, examId: 1, code: 'SOC-10', date: '2026-12-16', start: '09:00', end: '11:00', room: 'Room A1' },
];
// Explicit sample participation, not automatic enrollment eligibility.
export const participants = [
    { examId: 1, enrollmentId: 11, symbol: 'DEMO-0011' },
    { examId: 1, enrollmentId: 12, symbol: 'DEMO-0012' },
    { examId: 1, enrollmentId: 14, symbol: '' },
];
