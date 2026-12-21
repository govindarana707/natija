import Modal from 'bootstrap/js/dist/modal';

const root = document.querySelector('[data-subjects-ui]');
if (root) {
    // Same sample class/session scopes as Classes & Sections; no cross-page persistence.
    const classes = { '2083': ['Class 8', 'Class 9', 'Class 10'], '2082': ['Class 9', 'Class 10'], '2084': [] };
    const subjects = [
        { id: 1, code: 'NEP-08', name: 'Nepali', class: 'Class 8', session: '2083', status: 'Active' },
        { id: 2, code: 'ENG-08', name: 'English', class: 'Class 8', session: '2083', status: 'Active' },
        { id: 3, code: 'MAT-09', name: 'Mathematics', class: 'Class 9', session: '2083', status: 'Active' },
        { id: 4, code: 'SCI-09', name: 'Science and Technology', class: 'Class 9', session: '2083', status: 'Active' },
        { id: 5, code: 'SOC-10', name: 'Social Studies', class: 'Class 10', session: '2083', status: 'Active' },
        { id: 6, code: 'CMP-10', name: 'Computer Science', class: 'Class 10', session: '2083', status: 'Inactive' },
        { id: 7, code: 'MAT-09', name: 'Mathematics', class: 'Class 9', session: '2082', status: 'Active' },
        { id: 8, code: 'SCI-10', name: 'Science and Technology', class: 'Class 10', session: '2082', status: 'Active' },
    ];
    const year = root.querySelector('#subject-session');
    const classFilter = root.querySelector('#subject-class-filter');
    const search = root.querySelector('#subject-search');
    const rows = root.querySelector('[data-subject-rows]');
    const editor = root.querySelector('#subject-editor');
    const form = root.querySelector('[data-subject-form]');
    const code = root.querySelector('#subject-code');
    const name = root.querySelector('#subject-name');
    const status = root.querySelector('#subject-status');
    const formYear = root.querySelector('#subject-year');
    const formClass = root.querySelector('#subject-class');
    let editingId = null;
    let trigger = null;
    const normalize = value => value.trim().toLowerCase();
    function classOptions(select, session, all = false) {
        select.replaceChildren();
        if (all) select.add(new Option('All classes', ''));
        classes[session].forEach(value => select.add(new Option(value, value)));
        if (!all && !classes[session].length) select.add(new Option('No classes in this session', ''));
    }
    function render() {
        const term = normalize(search.value);
        const visible = subjects.filter(item => item.session === year.value && (!classFilter.value || item.class === classFilter.value) && normalize(`${item.code} ${item.name}`).includes(term));
        rows.replaceChildren();
        visible.forEach(item => {
            const row = rows.insertRow();
            [item.code, item.name, item.class, item.status].forEach((value, index) => {
                const cell = document.createElement(index ? 'td' : 'th');
                if (!index) cell.scope = 'row';
                if (index === 3) {
                    const label = document.createElement('span');
                    label.className = `session-status${value === 'Active' ? ' session-status-active' : ''}`;
                    label.textContent = value; cell.append(label);
                } else cell.textContent = value;
                row.append(cell);
            });
            const edit = document.createElement('button');
            edit.type = 'button'; edit.className = 'class-edit-action'; edit.textContent = 'Edit';
            edit.setAttribute('aria-label', `Edit subject ${item.code}`);
            edit.addEventListener('click', () => openEditor(item, edit));
            row.insertCell().append(edit);
        });
        if (!visible.length) {
            const cell = rows.insertRow().insertCell(); cell.colSpan = 5;
            cell.className = 'text-center text-secondary py-4';
            cell.textContent = classes[year.value].length ? 'No subjects match these filters. Try another class or search.' : 'No classes or subjects in this session. Add classes in Classes & Sections first.';
        }
        root.querySelector('[data-subject-count]').textContent = `${visible.length} subjects`;
    }
    function openEditor(item = null, button = null) {
        editingId = item?.id ?? null; trigger = button;
        form.reset(); code.setCustomValidity(''); name.setCustomValidity('');
        code.value = item?.code ?? ''; name.value = item?.name ?? '';
        status.value = item?.status ?? 'Active'; formYear.value = item?.session ?? year.value;
        classOptions(formClass, formYear.value);
        if (item) formClass.value = item.class;
        else if (classFilter.value) formClass.value = classFilter.value;
        root.querySelector('#subject-editor-title').textContent = item ? 'Edit Subject' : 'Add Subject';
        form.querySelector('[type=submit]').disabled = true;
        Modal.getOrCreateInstance(editor).show();
    }
    editor.addEventListener('shown.bs.modal', () => { form.querySelector('[type=submit]').disabled = false; code.focus(); });
    editor.addEventListener('hidden.bs.modal', () => (trigger?.isConnected ? trigger : root.querySelector('[data-add-subject]')).focus());
    form.addEventListener('input', () => { code.setCustomValidity(''); name.setCustomValidity(''); });
    formYear.addEventListener('change', () => classOptions(formClass, formYear.value));
    form.addEventListener('submit', event => {
        event.preventDefault();
        code.setCustomValidity(!code.value.trim() ? 'Enter a subject code.' : subjects.some(item => item.id !== editingId && item.session === formYear.value && item.class === formClass.value && normalize(item.code) === normalize(code.value)) ? 'This code already exists in the selected session and class.' : '');
        name.setCustomValidity(name.value.trim() ? '' : 'Enter a subject name.');
        if (!form.reportValidity() || !classes[formYear.value].includes(formClass.value)) return;
        const values = { code: code.value.trim(), name: name.value.trim(), status: status.value, session: formYear.value, class: formClass.value };
        if (editingId === null) subjects.push({ id: Math.max(...subjects.map(item => item.id)) + 1, ...values });
        else Object.assign(subjects.find(item => item.id === editingId), values);
        year.value = values.session; classOptions(classFilter, year.value, true); classFilter.value = values.class; search.value = ''; render();
        root.querySelector('[data-subject-feedback]').textContent = `Subject ${values.code} ${editingId === null ? 'added' : 'updated'} in this preview only.`;
        Modal.getOrCreateInstance(editor).hide();
    });
    root.querySelector('[data-add-subject]').addEventListener('click', () => openEditor());
    root.querySelector('[data-reset-subjects]').addEventListener('click', () => { year.value = '2083'; classOptions(classFilter, year.value, true); search.value = ''; render(); });
    year.addEventListener('change', () => { classOptions(classFilter, year.value, true); render(); });
    classFilter.addEventListener('change', render); search.addEventListener('input', render);
    classOptions(classFilter, year.value, true); render();
}
