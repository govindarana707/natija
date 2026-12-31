import Modal from 'bootstrap/js/dist/modal';

const overview = document.querySelector('[data-marks-overview]');
if (overview) {
    const exam = overview.elements.namedItem('exam_id');
    const schoolClass = overview.elements.namedItem('class_id');
    const subject = overview.elements.namedItem('subject_id');
    const section = overview.elements.namedItem('section_label');

    // The server supplies only classes and subjects belonging to the selected exam.
    exam.addEventListener('change', () => {
        schoolClass.value = '';
        subject.value = '';
        if (section) section.value = '';
        overview.requestSubmit();
    });
    schoolClass.addEventListener('change', () => {
        subject.value = '';
        if (section) section.value = '';
        overview.requestSubmit();
    });
}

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
        section.parentElement.hidden = sectionless;
        section.disabled = !subject.value || subject.value !== initial || sectionless;
        section.options[0].textContent = sectionless ? 'Sectionless' : 'Select section';
        if (section.disabled) section.value = '';
    }

    for (const field of [exam, schoolClass, subject]) field.addEventListener('change', syncScope);
    window.addEventListener('pageshow', syncScope);
    syncScope();
}

function bindMarks(root) {
    for (const checkbox of root.querySelectorAll('[data-component-absence]')) {
        checkbox.addEventListener('change', () => {
            const input = document.getElementById(checkbox.dataset.componentAbsence);
            if (!input || checkbox.disabled) return;
            if (checkbox.checked) input.value = '';
            input.readOnly = checkbox.checked;
        });
    }
    for (const form of root.querySelectorAll('[data-live-marks-form]')) {
        const dirty = () => {
            const submit = root.querySelector('[data-open-live-submit]');
            if (submit) submit.disabled = true;
            const notice = root.querySelector('[data-live-dirty-note]');
            if (notice) notice.textContent = 'Unsaved changes. Save Draft before submitting.';
        };
        form.addEventListener('input', dirty);
        form.addEventListener('change', dirty);
    }
}

const dialog = document.getElementById('marks-roster');
if (!dialog) {
    bindMarks(document);
} else {
    const modal = Modal.getOrCreateInstance(dialog);
    const body = dialog.querySelector('.modal-body');
    const initial = dialog.hasAttribute('data-open-roster');
    const listUrl = initial ? dialog.dataset.overviewUrl : location.href;
    let pending;
    let opener;

    async function loadRoster(link) {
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
            if (!response.ok || response.redirected) throw new Error('Could not open the selected roster.');
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (request.signal.aborted) return;
            const roster = page.querySelector('[data-roster-subject]');
            if (!roster) throw new Error('Missing roster.');

            const paging = dialog.contains(link);
            if (!paging) opener = link;
            body.replaceChildren(roster);
            body.scrollTop = 0;
            bindMarks(body);
            // A validation redirect must reopen the same authorized scope.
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

    document.addEventListener('click', (event) => {
        const link = event.target.closest('[data-view-marks], #marks-roster nav a');
        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        loadRoster(link);
    });

    dialog.addEventListener('hide.bs.modal', () => pending?.abort());
    dialog.addEventListener('hidden.bs.modal', () => {
        history.replaceState(history.state, '', listUrl);
        body.replaceChildren();
        (opener ?? overview.querySelector('button')).focus({ preventScroll: true });
    });

    if (initial) {
        bindMarks(body);
        modal.show();
    }
}
