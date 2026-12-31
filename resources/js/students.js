const filters = document.querySelector('[data-student-filters]');

if (filters) {
    const session = filters.elements.namedItem('session_id');
    const schoolClass = filters.elements.namedItem('class_id');
    const section = filters.elements.namedItem('section_label');

    function syncFilters() {
        for (const option of schoolClass.options) {
            option.hidden = Boolean(session.value && option.value && option.dataset.session !== session.value);
            option.disabled = option.hidden;
        }
        if (schoolClass.selectedOptions[0]?.disabled) schoolClass.value = '';

        const sectionless = schoolClass.selectedOptions[0]?.dataset.mode === 'Sectionless';
        if (sectionless) section.value = '';
        section.disabled = sectionless;
        section.placeholder = sectionless ? 'Sectionless' : 'All sections';
    }

    filters.addEventListener('change', syncFilters);
    window.addEventListener('pageshow', syncFilters);
    syncFilters();
}
