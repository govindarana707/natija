import { academicClasses, students, enrollments } from './student-mocks';
import Modal from 'bootstrap/js/dist/modal';

const root = document.querySelector('[data-students-ui]');
if (root) {
    const year = root.querySelector('#student-session');
    const classFilter = root.querySelector('#student-class-filter');
    const sectionFilter = root.querySelector('#student-section-filter');
    const statusFilter = root.querySelector('#student-status-filter');
    const search = root.querySelector('#student-search');
    const rows = root.querySelector('[data-student-rows]');
    let page = 1;
    const pageSize = 8;
    function options(select, values, label) {
        select.replaceChildren(new Option(label, ''));
        values.forEach(value => select.add(new Option(value, value)));
    }
    function sections() { options(sectionFilter, academicClasses[year.value].length ? ['A', 'B'] : [], 'All sections'); }
    function render() {
        const term = search.value.trim().toLowerCase();
        const visible = enrollments.filter(item => {
            const student = students.find(person => person.id === item.studentId);
            return item.session === year.value && (!classFilter.value || item.class === classFilter.value) && (!sectionFilter.value || item.section === sectionFilter.value) && (!statusFilter.value || item.status === statusFilter.value) && `${student.id} ${student.name} ${item.roll}`.toLowerCase().includes(term);
        });
        const pages = Math.max(1, Math.ceil(visible.length / pageSize)); page = Math.min(page, pages);
        rows.replaceChildren();
        visible.slice((page - 1) * pageSize, page * pageSize).forEach(item => {
            const student = students.find(person => person.id === item.studentId);
            const row = rows.insertRow();
            [student.id, student.name, item.roll, item.class, item.section, item.status].forEach((value, index) => {
                const cell = document.createElement(index ? 'td' : 'th'); if (!index) cell.scope = 'row';
                cell.textContent = value; row.append(cell);
            });
            const cell = row.insertCell();
            const view = document.createElement('button'); view.type = 'button'; view.className = 'class-edit-action'; view.textContent = 'View';
            view.addEventListener('click', () => details(student));
            view.setAttribute('aria-label', `View student ${student.id}`); cell.append(view);
            const edit = document.createElement('button'); edit.type = 'button'; edit.className = 'class-edit-action'; edit.textContent = 'Edit';
            edit.setAttribute('aria-label', `Edit student ${student.id}`); edit.addEventListener('click', () => editStudent(item)); cell.append(edit);
        });
        if (!visible.length) { const cell = rows.insertRow().insertCell(); cell.colSpan = 7; cell.className = 'text-center text-secondary py-4'; cell.textContent = 'No students match this session and filters.'; }
        root.querySelector('[data-student-count]').textContent = `${visible.length} students`;
        root.querySelector('[data-student-range]').textContent = visible.length ? `${(page - 1) * pageSize + 1}-${Math.min(page * pageSize, visible.length)} of ${visible.length} students` : '0 students';
        root.querySelector('[data-student-page]').textContent = `Page ${page} of ${pages}`;
        root.querySelector('[data-students-prev]').disabled = page === 1;
        root.querySelector('[data-students-next]').disabled = page === pages;
    }
    function resetPage() { page = 1; render(); }
    year.addEventListener('change', () => { options(classFilter, academicClasses[year.value], 'All classes'); sections(); resetPage(); });
    classFilter.addEventListener('change', () => { sections(); resetPage(); });
    [sectionFilter, statusFilter].forEach(select => select.addEventListener('change', resetPage));
    search.addEventListener('input', resetPage);
    root.querySelector('[data-students-prev]').addEventListener('click', () => { page--; render(); });
    root.querySelector('[data-students-next]').addEventListener('click', () => { page++; render(); });
    root.querySelector('[data-reset-students]').addEventListener('click', () => { year.value = '2083'; options(classFilter, academicClasses[year.value], 'All classes'); sections(); statusFilter.value = ''; search.value = ''; resetPage(); });
    const form = root.querySelector('[data-student-form]');
    const editor = root.querySelector('#student-editor');
    const formYear = root.querySelector('#student-form-session');
    const formClass = root.querySelector('#student-form-class');
    const formSection = root.querySelector('#student-form-section');
    const formStatus = root.querySelector('#student-form-status');
    const roll = root.querySelector('#student-roll');
    const identityKeys = ['name', 'dob', 'gender', 'guardian', 'contact', 'address'];
    const fields = Object.fromEntries(identityKeys.map(key => [key, root.querySelector(`#student-${key}`)]));
    let editingEnrollment = null;
    function formClasses() {
        formClass.replaceChildren();
        academicClasses[formYear.value].forEach(value => formClass.add(new Option(value, value)));
        if (!formClass.options.length) formClass.add(new Option('No classes in this session', ''));
    }
    function editStudent(enrollment = null) {
        editingEnrollment = enrollment; form.reset();
        const student = enrollment ? students.find(person => person.id === enrollment.studentId) : null;
        identityKeys.forEach(key => { fields[key].value = student?.[key] ?? ''; fields[key].setCustomValidity(''); });
        roll.setCustomValidity(''); formYear.value = enrollment?.session ?? year.value;
        formYear.disabled = Boolean(enrollment); formClasses();
        formClass.value = enrollment?.class ?? (classFilter.value || formClass.value);
        formSection.value = enrollment?.section ?? (sectionFilter.value || 'A');
        formStatus.value = enrollment?.status ?? 'Active'; roll.value = enrollment?.roll ?? '';
        root.querySelector('#student-editor-title').textContent = enrollment ? `Edit Student / ${student.id}` : 'Add Student';
        fields.dob.max = new Date().toISOString().slice(0, 10);
        form.querySelector('[type=submit]').disabled = true;
        Modal.getOrCreateInstance(editor).show();
    }
    function details(student) {
        const identity = root.querySelector('[data-student-identity]'); identity.replaceChildren();
        [['Student ID', student.id], ['Name', student.name], ['Date of birth (AD)', student.dob], ['Gender', student.gender], ['Guardian', student.guardian], ['Contact', student.contact], ['Address', student.address]].forEach(([label, value]) => {
            const term = document.createElement('dt'); term.className = 'col-sm-4'; term.textContent = label;
            const description = document.createElement('dd'); description.className = 'col-sm-8 text-break'; description.textContent = value;
            identity.append(term, description);
        });
        const history = root.querySelector('[data-student-history]'); history.replaceChildren();
        enrollments.filter(item => item.studentId === student.id).forEach(item => {
            const row = history.insertRow(); [item.session, item.class, item.section, item.roll, item.status].forEach(value => { row.insertCell().textContent = value; });
        });
        Modal.getOrCreateInstance(root.querySelector('#student-details')).show();
    }
    formYear.addEventListener('change', formClasses);
    form.addEventListener('input', () => { roll.setCustomValidity(''); identityKeys.forEach(key => fields[key].setCustomValidity('')); });
    editor.addEventListener('shown.bs.modal', () => { form.querySelector('[type=submit]').disabled = false; fields.name.focus(); });
    [editor, root.querySelector('#student-details')].forEach(modal => modal.addEventListener('hidden.bs.modal', () => root.querySelector('[data-add-student]').focus()));
    form.addEventListener('submit', event => {
        event.preventDefault();
        identityKeys.filter(key => key !== 'dob').forEach(key => fields[key].setCustomValidity(fields[key].value.trim() ? '' : 'Enter a value.'));
        roll.setCustomValidity(enrollments.some(item => item.id !== editingEnrollment?.id && item.session === formYear.value && item.class === formClass.value && item.section === formSection.value && Number(item.roll) === Number(roll.value)) ? 'This roll number is already used in the selected session, class and section.' : '');
        if (!form.reportValidity() || !academicClasses[formYear.value].includes(formClass.value)) return;
        let student = editingEnrollment ? students.find(person => person.id === editingEnrollment.studentId) : null;
        if (!student) { student = { id: `STU-${String(students.length + 1).padStart(4, '0')}` }; students.push(student); }
        identityKeys.forEach(key => { student[key] = fields[key].value.trim(); });
        const values = { studentId: student.id, session: formYear.value, class: formClass.value, section: formSection.value, roll: roll.value, status: formStatus.value };
        if (editingEnrollment) Object.assign(editingEnrollment, values);
        else enrollments.push({ id: Math.max(...enrollments.map(item => item.id)) + 1, ...values });
        year.value = values.session; options(classFilter, academicClasses[year.value], 'All classes'); classFilter.value = values.class;
        sections(); sectionFilter.value = values.section; statusFilter.value = ''; search.value = ''; page = 1; render();
        root.querySelector('[data-student-feedback]').textContent = `${student.id} ${editingEnrollment ? 'updated' : 'added'} in this preview only.`;
        Modal.getOrCreateInstance(editor).hide();
    });
    root.querySelector('[data-add-student]').addEventListener('click', () => editStudent());
    options(classFilter, academicClasses[year.value], 'All classes'); sections(); render();
}
