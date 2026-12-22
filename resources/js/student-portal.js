import { exams } from './exam-mocks';
import { portalExamples } from './portal-mocks';
import { lookupStudentPreview } from './student-portal-state';
import { renderMarksheetPreview } from './marksheet-renderer';

const root = document.querySelector('[data-student-portal]');
if (root) {
    const form = root.querySelector('[data-lookup-form]');
    const fields = Object.fromEntries(['exam', 'symbol', 'dob'].map(key => [key, root.querySelector(`#lookup-${key}`)]));
    const feedback = root.querySelector('[data-lookup-feedback]');
    let currentSheet = null;
    function clearResult() {
        currentSheet = null; root.querySelector('[data-portal-result]').hidden = true;
        root.querySelector('[data-portal-marksheet]').hidden = true; renderMarksheetPreview(root, null);
        for (const key of ['student', 'total', 'gpa', 'status']) root.querySelector(`[data-portal-${key}]`).textContent = '';
    }
    function clearErrors() {
        for (const [key, input] of Object.entries(fields)) { input.setAttribute('aria-invalid', 'false'); root.querySelector(`#lookup-${key}-error`).textContent = ''; }
    }
    exams.forEach(exam => fields.exam.add(new Option(`${exam.name} / ${exam.session} / ${exam.class}`, exam.id)));
    form.addEventListener('submit', event => {
        event.preventDefault(); clearResult(); clearErrors();
        const result = lookupStudentPreview({ examId: fields.exam.value, symbol: fields.symbol.value, dob: fields.dob.value });
        feedback.textContent = result.message;
        for (const [key, input] of Object.entries(fields)) {
            input.setAttribute('aria-invalid', String(Boolean(result.errors[key]))); root.querySelector(`#lookup-${key}-error`).textContent = result.errors[key] ?? '';
        }
        const invalid = Object.keys(result.errors)[0]; if (invalid) fields[invalid].focus();
        if (result.state !== 'published') return;
        currentSheet = result.sheet; renderMarksheetPreview(root, currentSheet);
        root.querySelector('[data-portal-result]').hidden = false;
        const values = { student: `${currentSheet.student.id} / ${currentSheet.student.name}`, total: currentSheet.total, gpa: `${currentSheet.gpa} (mock)`, status: currentSheet.result };
        Object.entries(values).forEach(([key, value]) => { root.querySelector(`[data-portal-${key}]`).textContent = value; });
    });
    form.addEventListener('input', () => { clearResult(); clearErrors(); feedback.textContent = ''; });
    fields.exam.addEventListener('change', () => { clearResult(); clearErrors(); feedback.textContent = ''; });
    root.querySelector('[data-load-lookup-example]').addEventListener('click', () => {
        const example = portalExamples.find(item => item.key === root.querySelector('#lookup-example').value);
        fields.exam.value = String(example.examId); fields.symbol.value = example.symbol; fields.dob.value = example.dob;
        clearResult(); clearErrors(); feedback.textContent = 'Synthetic example loaded. Select Look Up Mock Result to preview the response.';
    });
    root.querySelector('[data-view-portal-marksheet]').addEventListener('click', () => {
        if (!currentSheet || currentSheet.publication !== 'Published') return;
        root.querySelector('[data-portal-marksheet]').hidden = false;
    });
    window.addEventListener('pagehide', () => { fields.symbol.value = ''; fields.dob.value = ''; clearResult(); });
}
