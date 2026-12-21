// Explicit scores are display fixtures, never calculated from marks or grading rules.
export const resultSnapshots = [
    { examId: 2, revision: 'mock-second-v1', status: 'Awaiting Verification', rows: [
        { enrollmentId: 6, completed: 9, required: 9, invalid: 0, score: '702 / 900' },
        { enrollmentId: 8, completed: 9, required: 9, invalid: 0, score: '675 / 900' },
        { enrollmentId: 7, completed: 9, required: 9, invalid: 0, score: '648 / 900' },
        { enrollmentId: 10, completed: 9, required: 9, invalid: 0, score: '621 / 900' },
    ] },
    { examId: 3, revision: 'mock-first-v1', status: 'Published', rows: [
        { enrollmentId: 6, completed: 9, required: 9, invalid: 0, score: '711 / 900' },
        { enrollmentId: 8, completed: 9, required: 9, invalid: 0, score: '702 / 900' },
        { enrollmentId: 7, completed: 9, required: 9, invalid: 0, score: '666 / 900' },
        { enrollmentId: 10, completed: 9, required: 9, invalid: 0, score: '630 / 900' },
    ] },
];

// Deliberately authored presentation order/ranks; not an ordering or tie policy.
export const meritPreviews = [
    { examId: 2, rows: [{ enrollmentId: 6, rank: 1 }, { enrollmentId: 8, rank: 2 }, { enrollmentId: 7, rank: 3 }, { enrollmentId: 10, rank: 4 }] },
    { examId: 3, rows: [{ enrollmentId: 6, rank: 1 }, { enrollmentId: 8, rank: 2 }, { enrollmentId: 7, rank: 3 }, { enrollmentId: 10, rank: 4 }] },
];
