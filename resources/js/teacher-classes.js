import { teacherClassesPreview, teacherSessions } from './teacher-classes-state';
const root = document.querySelector('[data-teacher-classes]');
if (root) {
    const session = root.querySelector('#teacher-session');
    const classFilter = root.querySelector('#teacher-class');
    teacherSessions.forEach(value => session.add(new Option(value, value)));
    session.value = '2083';
    function render() {
        const preview = teacherClassesPreview(session.value, classFilter.value);
        root.querySelector('[data-teacher-identity]').textContent = `${preview.teacher.name} / ${preview.teacher.id}`;
        root.querySelector('[data-assignment-count]').textContent = `${preview.rows.length} assignment${preview.rows.length === 1 ? '' : 's'}`;
        const body = root.querySelector('[data-assignment-rows]'); body.replaceChildren();
        preview.rows.forEach(item => {
            const row = body.insertRow();
            [item.class, item.section, item.subject, item.name, item.totalStudents].forEach((value, index) => {
                const cell = document.createElement(index ? 'td' : 'th'); if (!index) cell.scope = 'row'; if (index === 4) cell.className = 'text-end'; cell.textContent = value; row.append(cell);
            });
        });
        if (!preview.rows.length) { const cell = body.insertRow().insertCell(); cell.colSpan = 5; cell.className = 'text-center text-secondary py-3'; cell.textContent = 'No assigned classes or subjects for these filters.'; }
    }
    function sessionChanged() {
        classFilter.replaceChildren(new Option('All assigned classes', ''));
        teacherClassesPreview(session.value).classes.forEach(value => classFilter.add(new Option(value, value)));
        render();
    }
    session.addEventListener('change', sessionChanged); classFilter.addEventListener('change', render); sessionChanged();
}
