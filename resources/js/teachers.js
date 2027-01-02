import Modal from 'bootstrap/js/dist/modal';
import { appointmentMode } from './teacher-appointment';

const dialog = document.getElementById('teacher-appointment');
const form = dialog?.querySelector('form');

if (form) {
    const scope = form.querySelector('#duty-scope');
    const fields = form.elements;
    const submit = form.querySelector('button[type="submit"]');
    const appoint = form.getAttribute('action');
    const labels = {
        appoint: 'Appoint as Class Teacher',
        take: 'Confirm reassignment',
        reassign: 'Reassign',
        end: 'Remove Class Teacher',
    };

    function show(control, visible) {
        control.disabled = !visible;
        control.closest('[data-duty-field]').hidden = !visible;
    }

    function update() {
        const option = scope.selectedOptions[0];
        const manage = scope.value.startsWith('manage-');
        const mode = appointmentMode(scope.value, fields.action.value);
        const adding = mode === 'appoint';

        form.setAttribute('action', option.dataset.route || appoint);
        fields.teacher_user_id.disabled = fields.session_id.disabled = fields.class_id.disabled = !adding;
        fields.class_id.value = option.dataset.class || '';
        fields.expected_updated_at.disabled = adding || !mode;
        fields.expected_updated_at.value = option.dataset.version || '';

        show(fields.section_label, adding && option.hasAttribute('data-sectioned'));
        fields.section_label.required = !fields.section_label.disabled;
        show(fields.action, manage);
        if (!manage) fields.action.value = mode === 'take' ? 'reassign' : '';
        fields.action.disabled = adding || !scope.value;
        show(fields.replacement_teacher_user_id, mode === 'reassign');
        if (mode === 'take') {
            fields.replacement_teacher_user_id.disabled = false;
            fields.replacement_teacher_user_id.value = fields.teacher_user_id.value;
        }
        fields.confirmed.checked = false;
        submit.textContent = labels[mode] || 'Confirm';
        submit.disabled = !mode;
        submit.classList.toggle('btn-danger', mode === 'end');
        submit.classList.toggle('btn-primary', mode !== 'end');
    }

    dialog.addEventListener('show.bs.modal', event => {
        form.reset();
        scope.value = event.relatedTarget?.dataset.duty || '';
        update();
    });
    scope.addEventListener('change', () => {
        fields.action.value = '';
        fields.section_label.value = '';
        fields.replacement_teacher_user_id.value = '';
        update();
    });
    fields.action.addEventListener('change', update);
    fields.replacement_teacher_user_id.addEventListener('change', () => { fields.confirmed.checked = false; });
    fields.section_label.addEventListener('input', () => { fields.confirmed.checked = false; });
}

if (dialog?.hasAttribute('data-reopen')) Modal.getOrCreateInstance(dialog).show();
