import Modal from 'bootstrap/js/dist/modal';

const dialog = document.getElementById('schedule-editor');

if (dialog) {
    const fields = dialog.querySelector('form').elements;
    const title = dialog.querySelector('.modal-title');
    const subject = dialog.querySelector('[data-schedule-subject]');

    dialog.addEventListener('show.bs.modal', (event) => {
        const button = event.relatedTarget;
        if (!button) {
            const previous = [...document.querySelectorAll('[data-subject-id]')]
                .find((item) => item.dataset.subjectId === fields.exam_subject_id.value);
            subject.textContent = previous?.dataset.subjectName ?? '';
            title.textContent = Number(fields.schedule_revision.value) ? 'Edit Schedule' : 'Set Schedule';
            return;
        }

        const data = button.dataset;
        title.textContent = Number(data.revision) ? 'Edit Schedule' : 'Set Schedule';
        subject.textContent = data.subjectName;
        fields.exam_subject_id.value = data.subjectId;
        fields.schedule_revision.value = data.revision;
        fields.exam_date.value = data.startDate || dialog.dataset.defaultDate;
        fields.end_date.value = data.endDate || fields.exam_date.value;
        fields.start_time.value = data.startTime || '';
        fields.end_time.value = data.endTime || '';
        fields.location.value = data.location || '';
    });

    let previousDate = fields.exam_date.value;
    fields.exam_date.addEventListener('change', () => {
        if (!fields.end_date.value || fields.end_date.value === previousDate) {
            fields.end_date.value = fields.exam_date.value;
        }
        previousDate = fields.exam_date.value;
    });
    dialog.addEventListener('shown.bs.modal', () => { previousDate = fields.exam_date.value; });

    if (dialog.dataset.restore === 'true') Modal.getOrCreateInstance(dialog).show();
}
