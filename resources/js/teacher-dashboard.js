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
        const button = document.createElement('button'); button.type = 'button'; button.className = 'btn btn-sm btn-outline-primary'; button.textContent = item.pending ? 'Enter Marks (Pending UI)' : 'View (Pending UI)';
        button.dataset.bsToggle = 'modal'; button.dataset.bsTarget = '#preview-notice'; button.dataset.previewTitle = 'Teacher marks entry module pending'; tr.insertCell().append(button);
    });
    if (!preview.work.length) row(root.querySelector('[data-teacher-work]'), ['No examination work for these assignments.']);
}
