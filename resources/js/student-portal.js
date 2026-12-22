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
        currentSheet = null; document.body.classList.remove('portal-marksheet-print');
        root.querySelector('[data-lookup-panel]').hidden = false;
        root.querySelector('[data-portal-pdf-feedback]').textContent = '';
        root.querySelector('[data-portal-marksheet]').hidden = true; renderMarksheetPreview(root, null);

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
        root.querySelector('[data-lookup-panel]').hidden = true;
        root.querySelector('[data-portal-marksheet]').hidden = false;
        document.body.classList.add('portal-marksheet-print');
    });
    form.addEventListener('input', () => { clearResult(); clearErrors(); feedback.textContent = ''; });
    fields.exam.addEventListener('change', () => { clearResult(); clearErrors(); feedback.textContent = ''; });
    root.querySelector('[data-load-lookup-example]').addEventListener('click', () => {
        const example = portalExamples.find(item => item.key === root.querySelector('#lookup-example').value);
        fields.exam.value = String(example.examId); fields.symbol.value = example.symbol; fields.dob.value = example.dob;
        clearResult(); clearErrors(); feedback.textContent = 'Synthetic example loaded. Select View Result to preview the response.';
    });
    root.querySelector('[data-print-portal]').addEventListener('click', () => { if (currentSheet) window.print(); });
    root.querySelector('[data-pdf-portal]').addEventListener('click', () => {
        if (currentSheet) root.querySelector('[data-portal-pdf-feedback]').textContent = 'PDF preview only. No PDF file is generated or downloaded.';
    });
    root.querySelector('[data-search-again]').addEventListener('click', () => {
        clearResult(); clearErrors(); feedback.textContent = ''; fields.symbol.value = ''; fields.dob.value = ''; fields.symbol.focus();
    });
    window.addEventListener('pagehide', () => { fields.symbol.value = ''; fields.dob.value = ''; clearResult(); });
}
