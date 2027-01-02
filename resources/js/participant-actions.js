import Modal from 'bootstrap/js/dist/modal';

const dialog = document.getElementById('participant-action');

if (dialog) {
    const form = dialog.querySelector('form');
    const action = form.elements.action;
    const participant = form.elements.participant_id;
    const reason = form.elements.reason;
    const labels = {
        exclude: 'Exclude',
        restore: 'Restore',
        finalize: 'Finalize Participants',
    };
    const help = {
        exclude: 'This student will be excluded from this examination.',
        restore: 'This student will be restored if still eligible.',
        finalize: 'Finalizing freezes the participant list for this class.',
    };

    const render = (key, name = '') => {
        const needsReason = key === 'exclude' || key === 'restore';
        dialog.querySelector('[data-reason-field]').hidden = !needsReason;
        reason.disabled = !needsReason;
        reason.required = needsReason;
        dialog.querySelector('.modal-title').textContent = labels[key] ?? 'Confirm participant action';
        const nameField = dialog.querySelector('[data-participant-name]');
        nameField.textContent = name;
        nameField.hidden = !name;
        dialog.querySelector('[data-participant-help]').textContent = help[key] ?? '';
        dialog.querySelector('[data-confirm-participant]').textContent = 'Confirm ' + (labels[key] ?? 'action');
    };

    dialog.addEventListener('show.bs.modal', (event) => {
        const trigger = event.relatedTarget;
        if (trigger) {
            action.value = trigger.dataset.action;
            participant.value = trigger.dataset.participantId ?? '';
            reason.value = '';
        }
        render(action.value, trigger?.dataset.student ?? '');
    });

    if (dialog.dataset.restoreAction) {
        action.value = dialog.dataset.restoreAction;
        Modal.getOrCreateInstance(dialog).show();
    }
}
