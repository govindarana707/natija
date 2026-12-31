const scope = document.querySelector('[data-marks-scope]');

if (scope) {
    const exam = scope.elements.namedItem('exam_id');
    const schoolClass = scope.elements.namedItem('class_id');
    const subject = scope.elements.namedItem('exam_subject_id');
    const section = scope.elements.namedItem('section_label');
    const initial = subject.value;

    function syncScope() {
        for (const option of subject.options) {
            const wrongExam = exam.value && exam.value !== option.dataset.exam;
            const wrongClass = schoolClass.value && schoolClass.value !== option.dataset.class;
            option.hidden = Boolean(option.value && (wrongExam || wrongClass));
            option.disabled = option.hidden;
        }
        if (subject.selectedOptions[0]?.disabled) subject.value = '';

        const mode = subject.selectedOptions[0]?.dataset.mode ?? schoolClass.selectedOptions[0]?.dataset.mode;
        const sectionless = mode === 'Sectionless';
        // Section choices are authorized for the loaded subject only.
        section.disabled = !subject.value || subject.value !== initial || sectionless;
        section.options[0].textContent = sectionless ? 'Sectionless' : 'Select section';
        if (section.disabled) section.value = '';
    }

    for (const field of [exam, schoolClass, subject]) field.addEventListener('change', syncScope);
    window.addEventListener('pageshow', syncScope);
    syncScope();
}

for (const checkbox of document.querySelectorAll('[data-component-absence]')) {
    checkbox.addEventListener('change', () => {
        const input = document.getElementById(checkbox.dataset.componentAbsence);
        if (!input || checkbox.disabled) return;
        if (checkbox.checked) input.value = '';
        input.readOnly = checkbox.checked;
    });
}
for (const form of document.querySelectorAll('[data-live-marks-form]')) {
    const dirty = () => {
        const submit = document.querySelector('[data-open-live-submit]');
        if (submit) submit.disabled = true;
        const notice = document.querySelector('[data-live-dirty-note]');
        if (notice) notice.textContent = 'Unsaved changes. Save Draft before submitting.';
    };
    form.addEventListener('input', dirty);
    form.addEventListener('change', dirty);
}
