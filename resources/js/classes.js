import Modal from 'bootstrap/js/dist/modal';

const root = document.querySelector('[data-classes-ui]');
if (root) {
    const classes = [
        { id: 1, name: 'Class 8', session: '2083' },
        { id: 2, name: 'Class 9', session: '2083' },
        { id: 3, name: 'Class 10', session: '2083' },
        { id: 4, name: 'Class 9', session: '2082' },
        { id: 5, name: 'Class 10', session: '2082' },
    ];
    const sections = [
        { id: 1, classId: 1, name: 'A' }, { id: 2, classId: 1, name: 'B' },
        { id: 3, classId: 2, name: 'A' }, { id: 4, classId: 2, name: 'B' },
        { id: 5, classId: 3, name: 'A' }, { id: 6, classId: 3, name: 'B' },
        { id: 7, classId: 4, name: 'A' }, { id: 8, classId: 5, name: 'A' },
    ];
    const year = root.querySelector('#class-session');
    const search = root.querySelector('#class-search');
    const classRows = root.querySelector('[data-class-rows]');
    const sectionRows = root.querySelector('[data-section-rows]');
    const classForm = root.querySelector('[data-class-form]');
    const sectionForm = root.querySelector('[data-section-form]');
    const className = root.querySelector('#class-name');
    const classYear = root.querySelector('#class-year');
    const sectionName = root.querySelector('#section-name');
    const sectionClass = root.querySelector('#section-class');
    let classId = null;
    let sectionId = null;
    const normalized = value => value.trim().toLowerCase();

    function appendRow(body, values, action, label) {
        const row = body.insertRow();
        values.forEach((value, index) => {
            const cell = document.createElement(index ? 'td' : 'th');
            if (!index) cell.scope = 'row';
            cell.textContent = value;
            row.append(cell);
        });
        const button = document.createElement('button');
        button.type = 'button'; button.className = 'btn btn-sm btn-outline-secondary';
        button.textContent = 'Edit'; button.setAttribute('aria-label', label);
        button.addEventListener('click', action);
        row.insertCell().append(button);
    }
    function empty(body, text) {
        if (body.children.length) return;
        const cell = body.insertRow().insertCell(); cell.colSpan = 4;
        cell.className = 'text-center text-secondary py-4'; cell.textContent = text;
    }
    function render() {
        const term = normalized(search.value);
        const scoped = classes.filter(item => item.session === year.value);
        const visible = scoped.filter(item => normalized(item.name).includes(term) || sections.some(section => section.classId === item.id && normalized(section.name).includes(term)));
        classRows.replaceChildren(); sectionRows.replaceChildren();
        visible.forEach(item => appendRow(classRows, [item.name, item.session, sections.filter(section => section.classId === item.id).map(section => section.name).join(', ') || 'No sections'], () => editClass(item), `Edit ${item.name}`));
        const visibleSections = sections.filter(section => scoped.some(item => item.id === section.classId && (normalized(item.name).includes(term) || normalized(section.name).includes(term))));
        visibleSections.forEach(section => {
            const parent = classes.find(item => item.id === section.classId);
            appendRow(sectionRows, [section.name, parent.name, parent.session], () => editSection(section), `Edit section ${section.name} of ${parent.name}`);
        });
        empty(classRows, scoped.length ? 'No classes match your search.' : 'No classes in this session. Add a class to get started.');
        empty(sectionRows, 'No sections match this session and search.');
        root.querySelector('[data-class-count]').textContent = `${visible.length} classes`;
        root.querySelector('[data-section-count]').textContent = `${visibleSections.length} sections`;
    }
    function editClass(item = null) {
        classId = item?.id ?? null; classForm.reset(); className.setCustomValidity('');
        classForm.querySelector('[type=submit]').disabled = true;
        className.value = item?.name ?? ''; classYear.value = item?.session ?? year.value;
        root.querySelector('#class-editor-title').textContent = item ? 'Edit Class' : 'Add Class';
        Modal.getOrCreateInstance(root.querySelector('#class-editor')).show();
    }
    function editSection(item = null) {
        sectionId = item?.id ?? null; sectionForm.reset(); sectionName.setCustomValidity('');
        sectionForm.querySelector('[type=submit]').disabled = true;
        sectionClass.replaceChildren();
        classes.forEach(parent => sectionClass.add(new Option(`${parent.name} / ${parent.session}`, parent.id)));
        sectionClass.value = String(item?.classId ?? classes.find(parent => parent.session === year.value)?.id ?? classes[0].id);
        sectionName.value = item?.name ?? '';
        root.querySelector('#section-editor-title').textContent = item ? 'Edit Section' : 'Add Section';
        Modal.getOrCreateInstance(root.querySelector('#section-editor')).show();
    }
    function saved(message, session, modal) {
        year.value = session; search.value = ''; render();
        root.querySelector('[data-class-feedback]').textContent = `${message} in this preview only.`;
        Modal.getOrCreateInstance(root.querySelector(modal)).hide();
    }
    classForm.addEventListener('input', () => className.setCustomValidity(''));
    sectionForm.addEventListener('input', () => sectionName.setCustomValidity(''));
    classForm.addEventListener('submit', event => {
        event.preventDefault(); const name = className.value.trim();
        className.setCustomValidity(!name ? 'Enter a class name.' : classes.some(item => item.id !== classId && item.session === classYear.value && normalized(item.name) === normalized(name)) ? 'This class already exists in the selected session.' : '');
        if (!classForm.reportValidity()) return;
        if (classId === null) classes.push({ id: Math.max(...classes.map(item => item.id)) + 1, name, session: classYear.value });
        else Object.assign(classes.find(item => item.id === classId), { name, session: classYear.value });
        saved(`${name} ${classId === null ? 'added' : 'updated'}`, classYear.value, '#class-editor');
    });
    sectionForm.addEventListener('submit', event => {
        event.preventDefault(); const name = sectionName.value.trim(); const parent = classes.find(item => item.id === Number(sectionClass.value));
        sectionName.setCustomValidity(!name ? 'Enter a section name.' : sections.some(item => item.id !== sectionId && item.classId === parent?.id && normalized(item.name) === normalized(name)) ? 'This section already exists in the selected class.' : '');
        if (!parent || !sectionForm.reportValidity()) return;
        if (sectionId === null) sections.push({ id: Math.max(...sections.map(item => item.id)) + 1, name, classId: parent.id });
        else Object.assign(sections.find(item => item.id === sectionId), { name, classId: parent.id });
        saved(`Section ${name} ${sectionId === null ? 'added' : 'updated'}`, parent.session, '#section-editor');
    });
    [['#class-editor', className, '[data-add-class]'], ['#section-editor', sectionName, '[data-add-section]']].forEach(([selector, input, trigger]) => {
        root.querySelector(selector).addEventListener('shown.bs.modal', () => { input.form.querySelector('[type=submit]').disabled = false; input.focus(); });
        root.querySelector(selector).addEventListener('hidden.bs.modal', () => root.querySelector(trigger).focus());
    });
    root.querySelector('[data-add-class]').addEventListener('click', () => editClass());
    root.querySelector('[data-add-section]').addEventListener('click', () => editSection());
    year.addEventListener('change', render); search.addEventListener('input', render);
    root.querySelector('[data-reset-classes]').addEventListener('click', () => { year.value = '2083'; search.value = ''; render(); });
    render();
}
