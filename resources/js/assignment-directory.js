const dialog = document.getElementById('assignment-change');
if (dialog) {
    const form = dialog.querySelector('form');
    const fields = form.elements;
    const candidate = form.querySelector('#assignment-candidate');
    const submit = form.querySelector('[type="submit"]');

    dialog.addEventListener('show.bs.modal', event => {
        const trigger = event.relatedTarget;
        if (!trigger?.dataset.operation) {
            event.preventDefault();
            return;
        }

        const data = trigger.dataset;
        const appoint = data.operation === 'appoint';
        const replacing = data.operation === 'reassign';
        form.reset();
        form.setAttribute('action', data.url);
        dialog.querySelector('#change-heading').textContent = trigger.textContent.trim() + (appoint ? ' · Class Teacher' : ' assignment');
        dialog.querySelector('[data-context]').textContent = data.context;
        form.querySelector('[data-appointment]').disabled = !appoint;
        form.querySelector('[data-lifecycle]').disabled = appoint;
        fields.session_id.value = data.session || '';
        fields.class_id.value = data.class || '';
        fields.section_label.value = data.section || '';
        fields.section_label.required = data.custom === '1';
        fields.section_label.parentElement.hidden = !fields.section_label.required;
        fields.action.value = data.operation;
        fields.expected_updated_at.value = data.version || '';

        candidate.disabled = candidate.parentElement.hidden = !appoint && !replacing;
        candidate.name = appoint ? 'teacher_user_id' : 'replacement_teacher_user_id';
        for (const option of candidate.options) {
            option.disabled = option.value === data.current || (data.classDuty === '1' && option.dataset.active === '0');
        }
        submit.disabled = false;
        submit.textContent = trigger.textContent.trim();
        submit.classList.toggle('btn-danger', ['end', 'cancel'].includes(data.operation));
        submit.classList.toggle('btn-primary', !submit.classList.contains('btn-danger'));
    });

    dialog.addEventListener('shown.bs.modal', () => {
        const first = fields.section_label.required ? fields.section_label : (candidate.disabled ? fields.reason : candidate);
        first.focus();
    });
    form.addEventListener('submit', () => { submit.disabled = true; });
}
