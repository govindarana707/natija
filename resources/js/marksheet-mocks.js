// Historical subject labels belong to authored snapshots, not current catalog setup.
export const marksheetSubjects = [
    { code: 'NEP-09', name: 'Nepali', full: '100' },
    { code: 'ENG-09', name: 'English', full: '100' },
    { code: 'MAT-09', name: 'Mathematics', full: '100' },
    { code: 'SCI-09', name: 'Science and Technology', full: '100' },
    { code: 'SOC-09', name: 'Social Studies', full: '100' },
    { code: 'HPE-09', name: 'Health and Physical Education', full: '100' },
    { code: 'CMP-09', name: 'Computer Science', full: '100' },
    { code: 'OMT-09', name: 'Optional Mathematics', full: '100' },
    { code: 'MOR-09', name: 'Moral Education', full: '100' },
];
// No thresholds, averaging, grade-point mapping or GPA formulas are implemented.
export const marksheetExamples = [
    { examId: 2, enrollmentId: 6, revision: 'mock-second-v1', total: '702 / 900', gpa: '3.30', result: 'Pass (mock)',
        marks: ['80', '78', '82', '76', '79', '73', '81', '77', '76'], grades: ['A', 'B+', 'A', 'B+', 'B+', 'B+', 'A', 'B+', 'B+'] },
    { examId: 3, enrollmentId: 6, revision: 'mock-first-v1', total: '711 / 900', gpa: '3.30', result: 'Pass (mock)',
        marks: ['89', '78', '82', '76', '79', '73', '81', '77', '76'], grades: ['A', 'B+', 'A', 'B+', 'B+', 'B+', 'A', 'B+', 'B+'] },
];
