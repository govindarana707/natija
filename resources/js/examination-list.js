import Modal from 'bootstrap/js/dist/modal';

const dialog = document.getElementById('create-examination');
if (dialog) {
    const session = dialog.querySelector('#create-session');
    const classes = dialog.querySelector('#create-classes');
    const syncClasses = (changed = false) => {
        for (const option of classes.options) {
            const otherSession = Boolean(session.value && option.dataset.session !== session.value);
            if (changed && otherSession) option.selected = false;
            const unavailable = otherSession && !option.selected;
            option.hidden = unavailable;
            option.disabled = unavailable;
        }
    };
    syncClasses();
    session.addEventListener('change', () => syncClasses(true));
    dialog.addEventListener('shown.bs.modal', () => {
        (dialog.querySelector('.is-invalid') ?? dialog.querySelector('#exam-name')).focus();
    });
    if (dialog.dataset.openOnLoad === 'true') {
        dialog.addEventListener('hidden.bs.modal', () => document.getElementById('add-examination')?.focus(), { once: true });
        Modal.getOrCreateInstance(dialog).show();
    }
}
