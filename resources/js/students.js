import { academicClasses, students, enrollments } from './student-mocks';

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
            view.dataset.bsToggle = 'modal'; view.dataset.bsTarget = '#preview-notice'; view.dataset.previewTitle = `${student.id} / ${student.name}`;
            view.setAttribute('aria-label', `View student ${student.id}`); cell.append(view);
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
    options(classFilter, academicClasses[year.value], 'All classes'); sections(); render();
}
