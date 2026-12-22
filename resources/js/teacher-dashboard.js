import { teacherDashboardPreview } from './teacher-dashboard-state';
const root = document.querySelector('[data-teacher-dashboard]');
if (root) {
    const preview = teacherDashboardPreview();
    root.querySelector('[data-teacher-name]').textContent = `${preview.teacher.name} / ${preview.teacher.id} / Synthetic preview`;
    Object.entries(preview.counts).forEach(([key, value]) => { root.querySelector(`[data-teacher-count="${key}"]`).textContent = value; });
    function row(body, values) { const tr = body.insertRow(); values.forEach(value => { tr.insertCell().textContent = value; }); return tr; }
    preview.assigned.forEach(item => row(root.querySelector('[data-teacher-assignments]'), [item.class, item.section, `${item.subject} / ${item.name}`, item.session]));
    root.querySelector('[data-teacher-empty]').hidden = preview.assigned.length > 0;
    preview.work.forEach(item => {
        const tr = row(root.querySelector('[data-teacher-work]'), [item.exam.name, `${item.assignment.class} / ${item.assignment.section}`, item.assignment.name, item.status]);
        const link = document.createElement('a'); link.className = 'btn btn-sm btn-outline-primary'; link.textContent = item.pending ? 'Enter Marks' : 'View Marks';
        link.href = root.dataset.marksUrl; tr.insertCell().append(link);
    });
    if (!preview.work.length) row(root.querySelector('[data-teacher-work]'), ['No examination work for these assignments.']);
}
