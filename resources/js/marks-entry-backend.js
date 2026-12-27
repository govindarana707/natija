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
