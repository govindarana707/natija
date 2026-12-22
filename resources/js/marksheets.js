import { exams } from './exam-mocks';
import { selectResultScope } from './results-state';
import { selectMarksheetPreview } from './marksheets-state';
import { renderMarksheetPreview } from './marksheet-renderer';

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
        renderMarksheetPreview(root, sheet);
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
