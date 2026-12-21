import { exams } from './exam-mocks';
import { selectResultScope, processingPreview, selectMeritPreview } from './results-state';

const root = document.querySelector('[data-results-ui]');
if (root) {
    const selects = Object.fromEntries(['exam', 'class', 'section'].map(key => [key, root.querySelector(`#results-${key}`)]));
    const loaded = new Set();
    const rows = root.querySelector('[data-result-rows]');
    const feedback = root.querySelector('[data-results-feedback]');
    const scope = () => selectResultScope(selects.exam.value, selects.class.value, selects.section.value);
    function options(select, values, placeholder = null) {
        select.replaceChildren(); if (placeholder) select.add(new Option(placeholder, ''));
        values.forEach(value => select.add(new Option(value.label ?? value, value.value ?? value)));
    }
    function render() {
        const current = scope();
        const status = current.snapshot?.status ?? 'Incomplete marks';
        root.querySelector('[data-results-context]').textContent = `${current.exam.name} / ${current.exam.session} / ${current.exam.class} / ${status} (mock). ${current.ready ? 'Complete marks snapshot available.' : 'Marks completion check not satisfied.'}`;
        root.querySelector('[data-result-count]').textContent = `${current.rows.length} students`;
        rows.replaceChildren();
        current.rows.forEach(row => {
            const tr = rows.insertRow();
            [row.student.id, row.student.name, row.enrollment.roll, row.enrollment.section, row.required ? `${row.completed}/${row.required} subjects / ${row.invalid} invalid` : 'Marks pending', loaded.has(current.exam.id) && current.ready ? row.score : 'Not loaded', `${status} (mock)`].forEach((value, index) => {
                const cell = document.createElement(index ? 'td' : 'th'); if (!index) cell.scope = 'row'; cell.textContent = value; tr.append(cell);
            });
        });
        if (!current.rows.length) { const cell = rows.insertRow().insertCell(); cell.colSpan = 7; cell.className = 'text-center text-secondary py-4'; cell.textContent = 'No mock result participants in this scope.'; }
        const merit = selectMeritPreview(current, loaded.has(current.exam.id));
        const meritBody = root.querySelector('[data-merit-rows]'); meritBody.replaceChildren();
        merit.forEach(row => {
            const tr = meritBody.insertRow();
            [row.rank, row.student.id, row.student.name, row.enrollment.roll, row.enrollment.section, row.score].forEach((value, index) => {
                const cell = document.createElement(index ? 'td' : 'th'); if (!index) cell.scope = 'row'; cell.textContent = value; tr.append(cell);
            });
        });
        if (!merit.length) { const cell = meritBody.insertRow().insertCell(); cell.colSpan = 6; cell.className = 'text-center text-secondary py-4'; cell.textContent = 'No mock merit rows. Load a complete processing preview for this scope.'; }
        root.querySelector('[data-merit-count]').textContent = `${merit.length} mock ranks`;
    }
    function changeExam() {
        const exam = exams.find(item => item.id === Number(selects.exam.value));
        options(selects.class, [exam.class]);
        const sections = [...new Set(selectResultScope(exam.id, exam.class).rows.map(row => row.enrollment.section))];
        options(selects.section, sections, 'All sections'); feedback.textContent = ''; render();
    }
    root.querySelector('[data-process-preview]').addEventListener('click', () => {
        const current = scope(); const result = processingPreview(current);
        if (result.ok) loaded.add(current.exam.id);
        feedback.textContent = result.message; render();
    });
    options(selects.exam, exams.map(exam => ({ value: exam.id, label: `${exam.name} / ${exam.session} / ${exam.class}` })));
    selects.exam.addEventListener('change', changeExam);
    ['class', 'section'].forEach(key => selects[key].addEventListener('change', () => { feedback.textContent = ''; render(); }));
    changeExam();
}
