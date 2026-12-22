// Shared DOM adapter for the admin and synthetic student marksheet previews.
export function renderMarksheetPreview(root, sheet) {
    root.querySelector('[data-marksheet-sheet]').hidden = !sheet;
    const body = root.querySelector('[data-sheet-subjects]'); body.replaceChildren();
    const keys = ['exam', 'session', 'name', 'symbol', 'class', 'section', 'roll', 'dob', 'total', 'percentage', 'gpa', 'result'];
    const values = sheet ? { exam: sheet.exam.name, session: sheet.exam.session, name: sheet.student.name, symbol: sheet.symbol ?? 'Not provided', class: sheet.enrollment.class, section: sheet.enrollment.section, roll: sheet.enrollment.roll, dob: sheet.student.dob,
        total: sheet.total, percentage: sheet.percentage ?? 'Not provided', gpa: sheet.gpa, result: sheet.result } : Object.fromEntries(keys.map(key => [key, '']));
    Object.entries(values).forEach(([key, value]) => { root.querySelector(`[data-sheet-${key}]`).textContent = value; });
    if (!sheet) return;
    sheet.subjects.forEach(subject => {
        const row = body.insertRow();
        [subject.code, subject.name, subject.full, subject.marks, subject.grade].forEach((value, index) => {
            const cell = document.createElement(index ? 'td' : 'th'); if (!index) cell.scope = 'row'; cell.textContent = value; row.append(cell);
        });
    });
}
