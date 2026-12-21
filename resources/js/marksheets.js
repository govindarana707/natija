import { exams } from './exam-mocks';
import { selectResultScope } from './results-state';
import { selectMarksheetPreview } from './marksheets-state';

const root = document.querySelector('[data-marksheets-ui]');
if (root) {
    document.body.classList.add('marksheet-print');
    const examSelect = root.querySelector('#marksheet-exam');
    const studentSelect = root.querySelector('#marksheet-student');
    const paper = root.querySelector('[data-marksheet-sheet]');
    const print = root.querySelector('[data-print-marksheet]');
    const pdf = root.querySelector('[data-pdf-preview]');
    const feedback = root.querySelector('[data-marksheet-feedback]');
    function render() {
        const sheet = selectMarksheetPreview(examSelect.value, studentSelect.value);
        paper.hidden = !sheet; root.querySelector('[data-marksheet-empty]').hidden = Boolean(sheet);
        print.disabled = !sheet; pdf.disabled = !sheet; feedback.textContent = '';
        root.querySelector('[data-sheet-subjects]').replaceChildren();
        if (!sheet) return;
        const values = { exam: sheet.exam.name, session: sheet.exam.session, name: sheet.student.name, id: sheet.student.id, class: `${sheet.enrollment.class} / ${sheet.enrollment.section}`, roll: sheet.enrollment.roll, dob: sheet.student.dob,
            publication: `${sheet.publication} (mock)`, total: sheet.total, gpa: sheet.gpa, result: sheet.result, revision: sheet.revision };
        Object.entries(values).forEach(([key, value]) => { root.querySelector(`[data-sheet-${key}]`).textContent = value; });
        sheet.subjects.forEach(subject => {
            const row = root.querySelector('[data-sheet-subjects]').insertRow();
            [subject.code, subject.name, subject.full, subject.marks, subject.grade].forEach((value, index) => {
                const cell = document.createElement(index ? 'td' : 'th'); if (!index) cell.scope = 'row'; cell.textContent = value; row.append(cell);
            });
        });
    }
    function examChanged() {
        const exam = exams.find(item => item.id === Number(examSelect.value));
        const scope = selectResultScope(exam.id, exam.class); studentSelect.replaceChildren();
        if (scope.ready) scope.rows.forEach(row => studentSelect.add(new Option(`${row.student.id} / ${row.student.name} / ${row.enrollment.section}`, row.enrollmentId)));
        if (!studentSelect.options.length) studentSelect.add(new Option('No complete mock results', ''));
        render();
    }
    exams.forEach(exam => examSelect.add(new Option(`${exam.name} / ${exam.session} / ${exam.class}`, exam.id)));
    examSelect.value = String(exams.find(exam => exam.status === 'Published')?.id ?? exams[0].id);
    examSelect.addEventListener('change', examChanged); studentSelect.addEventListener('change', render);
    print.addEventListener('click', () => { if (selectMarksheetPreview(examSelect.value, studentSelect.value)) window.print(); });
    pdf.addEventListener('click', () => { feedback.textContent = 'PDF download preview only. No PDF file is generated or downloaded.'; });
    examChanged();
}
