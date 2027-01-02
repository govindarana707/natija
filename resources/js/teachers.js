import Modal from 'bootstrap/js/dist/modal';
import { appointmentMode } from './teacher-appointment';

function bindAppointment(content, modal) {
    const profile = content.querySelector('[data-teacher-profile]');
    const footer = content.querySelector('[data-profile-footer]');
    const appointment = content.querySelector('#teacher-appointment');
    if (!appointment) return;
    const form = appointment.querySelector('form');
    const body = content.querySelector('.modal-body');
    let trigger;
    let previousScroll;

    function showPane(editing) {
        profile.hidden = footer.hidden = editing;
        appointment.hidden = !editing;
        body.scrollTop = editing ? 0 : previousScroll;
        const target = editing ? appointment.querySelector('h3') : trigger;
        target?.focus({ preventScroll: true });
        modal.handleUpdate();
    }

    function open(button) {
        trigger = button;
        previousScroll = body.scrollTop;
        if (form) {
            form.reset();
            scope.value = button?.dataset.duty || '';
            update();
        }
        showPane(true);
    }

    profile.querySelectorAll('[data-open-duty]').forEach(button => {
        button.addEventListener('click', () => open(button));
    });
    appointment.querySelector('[data-duty-back]').addEventListener('click', () => showPane(false));
    if (!form) return;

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

    form.addEventListener('submit', () => { submit.disabled = true; });
    scope.addEventListener('change', () => {
        fields.action.value = '';
        fields.section_label.value = '';
        fields.replacement_teacher_user_id.value = '';
        update();
    });
    fields.action.addEventListener('change', update);
    fields.replacement_teacher_user_id.addEventListener('change', () => { fields.confirmed.checked = false; });
    fields.section_label.addEventListener('input', () => { fields.confirmed.checked = false; });
    if (appointment.hasAttribute('data-reopen')) open(profile.querySelector('[data-open-duty]'));
}

const dialog = document.getElementById('teacher-details');

if (dialog) {
    const modal = Modal.getOrCreateInstance(dialog);
    const content = dialog.querySelector('.modal-content');
    const initial = content.querySelector('[data-teacher-code]');
    const listUrl = initial ? dialog.dataset.listUrl : location.href;
    let opener = initial && document.querySelector(`[data-teacher-view="${initial.dataset.teacherCode}"]`);
    let pending;

    async function display(link) {
        pending?.abort();
        const request = new AbortController();
        pending = request;
        link.setAttribute('aria-busy', 'true');
        const paging = dialog.contains(link);
        try {
            const response = await fetch(link.href, {
                mode: 'same-origin',
                cache: 'no-store',
                signal: request.signal,
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
            });
            if (!response.ok || response.redirected) throw new Error('Teacher details unavailable');
            const fragment = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (request.signal.aborted) return;
            if (!fragment.querySelector('[data-teacher-code]')) throw new Error('Unexpected profile response');

            if (!paging) opener = link;
            content.replaceChildren(...fragment.body.children);
            bindAppointment(content, modal);
            history.replaceState(history.state, '', link.href);
            if (paging) {
                dialog.focus({ preventScroll: true });
                modal.handleUpdate();
            } else {
                modal.show(link);
            }
        } catch {
            if (!request.signal.aborted) location.assign(link.href);
        } finally {
            link.removeAttribute('aria-busy');
        }
    }

    document.addEventListener('click', event => {
        const link = event.target.closest('[data-teacher-view], #teacher-details nav a');
        if (!link || event.defaultPrevented || event.button !== 0 || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
        event.preventDefault();
        display(link);
    });
    dialog.addEventListener('hide.bs.modal', () => pending?.abort());
    dialog.addEventListener('hidden.bs.modal', () => {
        history.replaceState(history.state, '', listUrl);
        content.replaceChildren();
        (opener || document.getElementById('teacher-search')).focus({ preventScroll: true });
    });

    if (initial) {
        bindAppointment(content, modal);
        modal.show(opener);
    }
}
