// Alternative snapshots of one synthetic submission, not a transition history.
export const submissionExamples = [
    { id: 'submitted', teacherId: 'TCH-005', examId: 1, class: 'Class 10', section: 'A', subject: 'SOC-10', submittedAt: '2026-12-23 10:15', status: 'Submitted', remarks: '', marks: [{ enrollmentId: 11, theory: '60', practical: '', absent: false }] },
    { id: 'verified', teacherId: 'TCH-005', examId: 1, class: 'Class 10', section: 'A', subject: 'SOC-10', submittedAt: '2026-12-23 10:15', status: 'Verified', remarks: '', marks: [{ enrollmentId: 11, theory: '60', practical: '', absent: false }] },
    { id: 'returned', teacherId: 'TCH-005', examId: 1, class: 'Class 10', section: 'A', subject: 'SOC-10', submittedAt: '2026-12-23 10:15', status: 'Returned', remarks: 'Sample review: recheck the theory entry against the marked answer sheet before resubmitting.', marks: [{ enrollmentId: 11, theory: '60', practical: '', absent: false }] },
];
