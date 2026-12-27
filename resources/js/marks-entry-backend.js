for (const checkbox of document.querySelectorAll('[data-component-absence]')) {
    checkbox.addEventListener('change', () => {
        const input = document.getElementById(checkbox.dataset.componentAbsence);
        if (!input || checkbox.disabled) return;
        if (checkbox.checked) input.value = '';
        input.readOnly = checkbox.checked;
    });
}
