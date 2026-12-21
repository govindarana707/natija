import Modal from 'bootstrap/js/dist/modal';
import { teachers } from './teacher-mocks';
import { catalog, assignments } from './assignment-mocks';

const root = document.querySelector('[data-assignments-ui]');
if (root) {
    const keys = ['session', 'teacher', 'class', 'section', 'subject'];
    const filters = Object.fromEntries(keys.map(key => [key, root.querySelector(`#assignment-filter-${key}`)]));
    const fields = Object.fromEntries(keys.map(key => [key, root.querySelector(`#assignment-${key}`)]));
    const editor = root.querySelector('#assignment-editor');
    const form = root.querySelector('[data-assignment-form]');
    const rows = root.querySelector('[data-assignment-rows]');
    const error = root.querySelector('[data-assignment-error]');
    let editingId = null;
    function options(select, values, placeholder = null) {
        select.replaceChildren();
        if (placeholder) select.add(new Option(placeholder, ''));
        values.forEach(value => select.add(new Option(value.label ?? value, value.value ?? value)));
        if (!select.options.length) select.add(new Option('No options in this scope', ''));
    }
    function scope(selects, all) {
        const list = catalog.filter(item => item.session === selects.session.value);
        options(selects.class, [...new Set(list.map(item => item.class))], all ? 'All classes' : null);
        subjects(selects, all);
    }
    function subjects(selects, all) {
        const list = catalog.filter(item => item.session === selects.session.value && (!selects.class.value || item.class === selects.class.value));
        options(selects.subject, list.map(item => ({ value: item.code, label: `${item.code} / ${item.name}` })), all ? 'All subjects' : null);
        options(selects.section, list.length ? ['A', 'B'] : [], all ? 'All sections' : null);
    }
    function value(selects) { return { session: selects.session.value, teacherId: selects.teacher.value, class: selects.class.value, section: selects.section.value, subject: selects.subject.value }; }
    function render() {
        const query = value(filters);
        const visible = assignments.filter(item => Object.entries(query).every(([key, selected]) => !selected || item[key] === selected));
        rows.replaceChildren();
        visible.forEach(item => {
            const teacher = teachers.find(person => person.id === item.teacherId);
            const subject = catalog.find(subject => subject.session === item.session && subject.class === item.class && subject.code === item.subject);
            const row = rows.insertRow();
            [item.session, `${teacher.name} / ${teacher.id}`, item.class, item.section, `${subject.code} / ${subject.name}`].forEach((text, index) => {
                const cell = document.createElement(index ? 'td' : 'th'); if (!index) cell.scope = 'row'; cell.textContent = text; row.append(cell);
            });
            const button = document.createElement('button'); button.type = 'button'; button.className = 'class-edit-action'; button.textContent = 'Edit';
            button.setAttribute('aria-label', `Edit assignment ${item.id}`); button.addEventListener('click', () => edit(item)); row.insertCell().append(button);
        });
        if (!visible.length) { const cell = rows.insertRow().insertCell(); cell.colSpan = 6; cell.className = 'text-center text-secondary py-4'; cell.textContent = 'No assignments match this scope. Adjust filters or add an assignment.'; }
        root.querySelector('[data-assignment-count]').textContent = `${visible.length} assignments`;
    }
    function edit(item = null) {
        editingId = item?.id ?? null; error.textContent = ''; form.reset();
        fields.session.value = item?.session ?? filters.session.value; scope(fields, false);
        fields.teacher.value = item?.teacherId ?? (filters.teacher.value || teachers[0].id);
        if (item) { fields.class.value = item.class; subjects(fields, false); fields.section.value = item.section; fields.subject.value = item.subject; }
        else if (filters.class.value) { fields.class.value = filters.class.value; subjects(fields, false); }
        root.querySelector('#assignment-editor-title').textContent = item ? 'Edit Assignment' : 'Add Assignment';
        form.querySelector('[type=submit]').disabled = true; Modal.getOrCreateInstance(editor).show();
    }
    [filters, fields].forEach((selects, index) => {
        options(selects.session, ['2083', '2082', '2084']);
        options(selects.teacher, teachers.map(item => ({ value: item.id, label: `${item.name} / ${item.id}` })), index === 0 ? 'All teachers' : null);
        scope(selects, index === 0);
        selects.session.addEventListener('change', () => { scope(selects, index === 0); if (index === 0) render(); });
        selects.class.addEventListener('change', () => { subjects(selects, index === 0); if (index === 0) render(); });
    });
    ['teacher', 'section', 'subject'].forEach(key => filters[key].addEventListener('change', render));
    form.addEventListener('change', () => { error.textContent = ''; });
    editor.addEventListener('shown.bs.modal', () => { form.querySelector('[type=submit]').disabled = false; fields.session.focus(); });
    editor.addEventListener('hidden.bs.modal', () => root.querySelector('[data-add-assignment]').focus());
    form.addEventListener('submit', event => {
        event.preventDefault(); error.textContent = '';
        if (!form.reportValidity()) return;
        const candidate = value(fields);
        if (!teachers.some(item => item.id === candidate.teacherId) || !['A', 'B'].includes(candidate.section) || !catalog.some(item => item.session === candidate.session && item.class === candidate.class && item.code === candidate.subject)) { error.textContent = 'Select a valid teacher and academic scope.'; return; }
        if (assignments.some(item => item.id !== editingId && Object.entries(candidate).every(([key, selected]) => item[key] === selected))) { error.textContent = 'This teacher already has this subject assignment for the selected session, class and section.'; return; }
        if (editingId) Object.assign(assignments.find(item => item.id === editingId), candidate);
        else assignments.push({ id: Math.max(...assignments.map(item => item.id)) + 1, ...candidate });
        filters.session.value = candidate.session; scope(filters, true); filters.teacher.value = ''; render();
        root.querySelector('[data-assignment-feedback]').textContent = `Assignment ${editingId ? 'updated' : 'added'} in this preview only.`;
        Modal.getOrCreateInstance(editor).hide();
    });
    root.querySelector('[data-add-assignment]').addEventListener('click', () => edit());
    root.querySelector('[data-reset-assignments]').addEventListener('click', () => { filters.session.value = '2083'; filters.teacher.value = ''; scope(filters, true); render(); });
    render();
}
