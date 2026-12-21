import Modal from 'bootstrap/js/dist/modal';
import { teachers } from './teacher-mocks';

const root = document.querySelector('[data-teachers-ui]');
if (root) {
    const search = root.querySelector('#teacher-search');
    const filter = root.querySelector('#teacher-filter');
    const rows = root.querySelector('[data-teacher-rows]');
    const editor = root.querySelector('#teacher-editor');
    const form = root.querySelector('[data-teacher-form]');
    const fields = Object.fromEntries(['name', 'contact', 'email', 'status'].map(key => [key, root.querySelector(`#teacher-${key}`)]));
    let editingId = null;
    const normalize = value => value.trim().toLowerCase();
    function render() {
        const term = normalize(search.value);
        const visible = teachers.filter(item => (!filter.value || item.status === filter.value) && normalize(`${item.id} ${item.name} ${item.contact} ${item.email}`).includes(term));
        rows.replaceChildren();
        visible.forEach(item => {
            const row = rows.insertRow();
            [item.id, item.name, item.contact, item.email, item.status].forEach((value, index) => {
                const cell = document.createElement(index ? 'td' : 'th'); if (!index) cell.scope = 'row';
                cell.textContent = value; row.append(cell);
            });
            const actions = row.insertCell();
            ['View', 'Edit'].forEach(label => {
                const button = document.createElement('button'); button.type = 'button'; button.className = 'class-edit-action'; button.textContent = label;
                button.setAttribute('aria-label', `${label} teacher ${item.id}`);
                button.addEventListener('click', () => label === 'Edit' ? edit(item) : details(item)); actions.append(button);
            });
        });
        if (!visible.length) { const cell = rows.insertRow().insertCell(); cell.colSpan = 6; cell.className = 'text-center text-secondary py-4'; cell.textContent = 'No teachers match your search and status filter.'; }
        root.querySelector('[data-teacher-count]').textContent = `${visible.length} teachers`;
    }
    function edit(item = null) {
        editingId = item?.id ?? null; form.reset();
        Object.entries(fields).forEach(([key, field]) => { field.value = item?.[key] ?? (key === 'status' ? 'Active' : ''); field.setCustomValidity(''); });
        root.querySelector('#teacher-editor-title').textContent = item ? `Edit Teacher / ${item.id}` : 'Add Teacher';
        form.querySelector('[type=submit]').disabled = true; Modal.getOrCreateInstance(editor).show();
    }
    function details(item) {
        const list = root.querySelector('[data-teacher-details]'); list.replaceChildren();
        [['Teacher ID', item.id], ['Name', item.name], ['Contact', item.contact], ['Email', item.email], ['Status', item.status]].forEach(([label, value]) => {
            const term = document.createElement('dt'); term.className = 'col-4'; term.textContent = label;
            const description = document.createElement('dd'); description.className = 'col-8 text-break'; description.textContent = value; list.append(term, description);
        });
        Modal.getOrCreateInstance(root.querySelector('#teacher-details')).show();
    }
    editor.addEventListener('shown.bs.modal', () => { form.querySelector('[type=submit]').disabled = false; fields.name.focus(); });
    [editor, root.querySelector('#teacher-details')].forEach(modal => modal.addEventListener('hidden.bs.modal', () => root.querySelector('[data-add-teacher]').focus()));
    form.addEventListener('input', () => Object.values(fields).forEach(field => field.setCustomValidity('')));
    form.addEventListener('submit', event => {
        event.preventDefault();
        ['name', 'contact'].forEach(key => fields[key].setCustomValidity(fields[key].value.trim() ? '' : 'Enter a value.'));
        fields.email.setCustomValidity(teachers.some(item => item.id !== editingId && normalize(item.email) === normalize(fields.email.value)) ? 'This email is already used by another sample teacher.' : '');
        if (!form.reportValidity()) return;
        const values = Object.fromEntries(Object.entries(fields).map(([key, field]) => [key, field.value.trim()]));
        if (editingId) Object.assign(teachers.find(item => item.id === editingId), values);
        else teachers.push({ id: `TCH-${String(teachers.length + 1).padStart(3, '0')}`, ...values });
        search.value = ''; filter.value = ''; render();
        root.querySelector('[data-teacher-feedback]').textContent = `Teacher ${editingId ? 'updated' : 'added'} in this preview only.`;
        Modal.getOrCreateInstance(editor).hide();
    });
    root.querySelector('[data-add-teacher]').addEventListener('click', () => edit());
    root.querySelector('[data-reset-teachers]').addEventListener('click', () => { search.value = ''; filter.value = ''; render(); });
    search.addEventListener('input', render); filter.addEventListener('change', render); render();
}
