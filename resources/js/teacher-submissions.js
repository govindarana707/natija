import { teacherMarksChoices } from './teacher-marks-state';
import { catalog } from './assignment-mocks';
import { filterTeacherSubmissions, selectTeacherSubmission } from './teacher-submissions-state';

const root = document.querySelector('[data-teacher-submissions]');
if (root) {
    const example = root.querySelector('#submission-example');
    const filters = Object.fromEntries(['exam', 'class', 'subject', 'status'].map(key => [key, root.querySelector(`#submission-${key}`)]));
    const dialog = root.querySelector('[data-submission-dialog]');
    const choices = teacherMarksChoices();
    function options(select, values) { select.add(new Option('All', '')); values.forEach(item => select.add(new Option(item.label ?? item, item.value ?? item))); }
    options(filters.exam, choices.exams.map(item => ({ value: item.id, label: `${item.name} / ${item.session}` })));
    const assigned = choices.exams.flatMap(exam => teacherMarksChoices(exam.id).assigned);
    options(filters.class, [...new Set(assigned.map(item => item.class))]);
    options(filters.subject, [...new Set(assigned.map(item => item.subject))].map(code => ({ value: code, label: `${code} / ${catalog.find(item => item.code === code)?.name ?? code}` })));
    options(filters.status, ['Submitted', 'Verified', 'Returned']);
    function row(body, values) { const tr = body.insertRow(); values.forEach(value => { tr.insertCell().textContent = value; }); return tr; }
    function view(id) {
        const record = selectTeacherSubmission(id); if (!record) return;
        root.querySelector('[data-submission-context]').textContent = `${record.scope.exam.name} / ${record.scope.exam.session} / ${record.class} / ${record.section} / ${record.subjectName} / ${record.status}; Submitted ${record.submittedAt}`;
        const remarks = root.querySelector('[data-submission-remarks]'); remarks.hidden = record.status !== 'Returned'; remarks.textContent = record.status === 'Returned' ? `Admin remarks: ${record.remarks}` : '';
        const body = root.querySelector('[data-submission-students]'); body.replaceChildren();
        record.rows.forEach(item => row(body, [item.student.id, item.enrollment.roll, item.student.name, item.entry.theory || (item.entry.absent ? 'Absent' : 'Missing'), record.scope.configuration.practical ? item.entry.practical : 'Not applicable', item.entry.absent ? 'Yes' : 'No']));
        const correction = root.querySelector('[data-correct-marks]'); correction.hidden = record.status !== 'Returned'; correction.removeAttribute('href');
        if (record.status === 'Returned') correction.href = `${root.dataset.correctionUrl}?returned=${encodeURIComponent(record.id)}`;
        dialog.showModal();
    }
    function render() {
        dialog.close();
        const rows = filterTeacherSubmissions(example.value, Object.fromEntries(Object.entries(filters).map(([key, select]) => [key, select.value])));
        root.querySelector('[data-submission-count]').textContent = `${rows.length} entries`;
        const body = root.querySelector('[data-submission-rows]'); body.replaceChildren();
        rows.forEach(record => {
            const tr = row(body, [record.scope.exam.name, record.class, record.section, `${record.subject} / ${record.subjectName}`, record.studentCount, record.submittedAt, record.status]);
            const button = document.createElement('button'); button.type = 'button'; button.className = 'btn btn-sm btn-link p-0'; button.textContent = 'View'; button.addEventListener('click', () => view(record.id)); tr.insertCell().append(button);
        });
        if (!rows.length) { const cell = body.insertRow().insertCell(); cell.colSpan = 8; cell.className = 'text-center text-secondary py-3'; cell.textContent = 'No submitted marks match these filters.'; }
    }
    [...Object.values(filters), example].forEach(select => select.addEventListener('change', render));
    root.querySelector('[data-close-submission]').addEventListener('click', () => dialog.close()); render();
}
