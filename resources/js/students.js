import Modal from 'bootstrap/js/dist/modal';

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

        const sectionless = !Array.from(schoolClass.options).some(option =>
            !option.disabled && option.dataset.mode === 'Sectioned' && (!schoolClass.value || option.selected)
        );
        section.closest('.student-filter-field').hidden = sectionless;
        if (sectionless) section.value = '';
        section.disabled = sectionless;
        }

    filters.addEventListener('change', syncFilters);
    window.addEventListener('pageshow', syncFilters);
    syncFilters();
}

const dialog = document.getElementById('student-details');

if (dialog) {
    const modal = Modal.getOrCreateInstance(dialog);
    const content = dialog.querySelector('.modal-content');
    const current = content.querySelector('[data-student-id]');
    const listUrl = current ? dialog.dataset.listUrl : location.href;
    let opener = current && document.querySelector(`[data-student-view="${current.dataset.studentId}"]`);
    let pending;

    async function openDetails(link) {
        pending?.abort();
        const request = new AbortController();
        pending = request;
        link.setAttribute('aria-busy', 'true');

        try {
            const response = await fetch(link.href, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
                mode: 'same-origin',
                cache: 'no-store',
                signal: request.signal,
            });
            if (!response.ok || response.redirected) throw new Error('Student details unavailable');

            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (request.signal.aborted) return;
            if (!page.querySelector('[data-student-id]')) throw new Error('Missing student details');

            const paging = dialog.contains(link);
            if (!paging) opener = link;
            content.replaceChildren(...page.body.children);
            // Keep a reloadable detail URL and the correct return address for form validation.
            history.replaceState(history.state, '', link.href);
            if (paging) {
                dialog.focus({ preventScroll: true });
                modal.handleUpdate();
            } else {
                modal.show(link);
            }
        } catch (error) {
            if (!request.signal.aborted) location.assign(link.href);
        } finally {
            link.removeAttribute('aria-busy');
        }
    }

    document.addEventListener('click', (event) => {
        const link = event.target.closest('[data-student-view], #student-details nav a');
        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        openDetails(link);
    });

    dialog.addEventListener('hide.bs.modal', () => pending?.abort());
    dialog.addEventListener('hidden.bs.modal', () => {
        history.replaceState(history.state, '', listUrl);
        content.replaceChildren();
        (opener || document.getElementById('main-content')).focus({ preventScroll: true });
    });

    if (current) modal.show(opener);
}
