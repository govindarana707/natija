import Modal from 'bootstrap/js/dist/modal';
import { examClasses, exams } from './exam-mocks';

const root = document.querySelector('[data-exams-ui]');
if (root) {
    const year = root.querySelector('#exam-session');
    const classFilter = root.querySelector('#exam-class-filter');
    const rows = root.querySelector('[data-exam-rows]');
    const form = root.querySelector('[data-exam-form]');
    const editor = root.querySelector('#exam-editor');
    const fields = Object.fromEntries(['name', 'year', 'class', 'type', 'status', 'start', 'end'].map(key => [key, root.querySelector(`#exam-${key}`)]));
    const error = root.querySelector('[data-exam-error]');
    const locked = exam => ['Published', 'Awaiting Verification'].includes(exam.status);
    let editingId = null;
    function options(select, values, placeholder = null) {
        select.replaceChildren();
        if (placeholder) select.add(new Option(placeholder, ''));
        values.forEach(value => select.add(new Option(value.label ?? value, value.value ?? value)));
        if (!select.options.length) select.add(new Option('No classes in this session', ''));
    }
    function render() {
        rows.replaceChildren();
        const visible = exams.filter(exam => exam.session === year.value && (!classFilter.value || exam.class === classFilter.value));
        visible.forEach(exam => {
            const row = rows.insertRow();
            [exam.name, exam.session, exam.class, exam.type, `${exam.start} to ${exam.end}`, exam.status].forEach((value, index) => {
                const cell = document.createElement(index ? 'td' : 'th'); if (!index) cell.scope = 'row'; cell.textContent = value; row.append(cell);
            });
            const button = document.createElement('button'); button.type = 'button'; button.className = 'class-edit-action'; button.textContent = 'Edit';
            button.disabled = locked(exam); button.setAttribute('aria-label', `Edit ${exam.name}`); button.addEventListener('click', () => edit(exam)); row.insertCell().append(button);
        });
        if (!visible.length) { const cell = rows.insertRow().insertCell(); cell.colSpan = 7; cell.className = 'text-center text-secondary py-4'; cell.textContent = 'No examinations in this session and class.'; }
        root.querySelector('[data-exam-count]').textContent = `${visible.length} examinations`;
    }
    function edit(exam = null) {
        if (exam && locked(exam)) return;
        editingId = exam?.id ?? null; form.reset(); error.textContent = '';
        fields.year.value = exam?.session ?? year.value; options(fields.class, examClasses[fields.year.value]);
        ['name', 'type', 'status', 'start', 'end'].forEach(key => { fields[key].value = exam?.[key] ?? ({ type: 'Term', status: 'Draft' }[key] ?? ''); });
        if (exam) fields.class.value = exam.class;
        else if (classFilter.value) fields.class.value = classFilter.value;
        fields.year.disabled = Boolean(exam); fields.class.disabled = Boolean(exam);
        root.querySelector('#exam-editor-title').textContent = exam ? 'Edit Examination' : 'Add Examination';
        form.querySelector('[type=submit]').disabled = true; Modal.getOrCreateInstance(editor).show();
    }
    editor.addEventListener('shown.bs.modal', () => { form.querySelector('[type=submit]').disabled = false; fields.name.focus(); });
    editor.addEventListener('hidden.bs.modal', () => root.querySelector('[data-add-exam]').focus());
    form.addEventListener('input', () => { error.textContent = ''; });
    fields.year.addEventListener('change', () => options(fields.class, examClasses[fields.year.value]));
    form.addEventListener('submit', event => {
        event.preventDefault(); if (!form.reportValidity()) return;
        const candidate = { name: fields.name.value.trim(), session: fields.year.value, class: fields.class.value, type: fields.type.value, status: fields.status.value, start: fields.start.value, end: fields.end.value };
        if (!candidate.name || !examClasses[candidate.session].includes(candidate.class)) { error.textContent = 'Enter a name and select a valid academic class.'; return; }
        if (candidate.end < candidate.start) { error.textContent = 'End date must be on or after the start date.'; return; }
        if (exams.some(exam => exam.id !== editingId && exam.session === candidate.session && exam.class === candidate.class && exam.name.toLowerCase() === candidate.name.toLowerCase())) { error.textContent = 'This examination already exists in the selected session and class.'; return; }
        if (editingId) Object.assign(exams.find(exam => exam.id === editingId), candidate);
        else exams.push({ id: Math.max(...exams.map(exam => exam.id)) + 1, ...candidate });
        year.value = candidate.session; options(classFilter, examClasses[year.value], 'All classes'); render();
        root.querySelector('[data-exam-feedback]').textContent = `Examination ${editingId ? 'updated' : 'added'} in this preview only.`;
        Modal.getOrCreateInstance(editor).hide();
    });
    year.addEventListener('change', () => { options(classFilter, examClasses[year.value], 'All classes'); render(); });
    classFilter.addEventListener('change', render);
    root.querySelector('[data-reset-exams]').addEventListener('click', () => { year.value = '2083'; options(classFilter, examClasses[year.value], 'All classes'); render(); });
    root.querySelector('[data-add-exam]').addEventListener('click', () => edit());
    options(classFilter, examClasses[year.value], 'All classes'); render();
}
