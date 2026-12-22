// Shared DOM adapter for the admin and synthetic student marksheet previews.
export function renderMarksheetPreview(root, sheet) {
    root.querySelector('[data-marksheet-sheet]').hidden = !sheet;
    const body = root.querySelector('[data-sheet-subjects]'); body.replaceChildren();
    const values = sheet ? { exam: sheet.exam.name, session: sheet.exam.session, name: sheet.student.name, id: sheet.student.id, class: `${sheet.enrollment.class} / ${sheet.enrollment.section}`, roll: sheet.enrollment.roll, dob: sheet.student.dob,
        publication: `${sheet.publication} (mock)`, total: sheet.total, gpa: sheet.gpa, result: sheet.result, revision: sheet.revision } : { exam: '', session: '', name: '', id: '', class: '', roll: '', dob: '', publication: '', total: '', gpa: '', result: '', revision: '' };
    Object.entries(values).forEach(([key, value]) => { root.querySelector(`[data-sheet-${key}]`).textContent = value; });
    if (!sheet) return;
    sheet.subjects.forEach(subject => {
        const row = body.insertRow();
        [subject.code, subject.name, subject.full, subject.marks, subject.grade].forEach((value, index) => {
            const cell = document.createElement(index ? 'td' : 'th'); if (!index) cell.scope = 'row'; cell.textContent = value; row.append(cell);
        });
    });
}
