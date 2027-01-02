import Modal from 'bootstrap/js/dist/modal';
import { componentApplies, decimalCents, fullMarksPreview } from './examination-subject-values.js';

document.querySelectorAll('.exam-subject-modal').forEach((dialog) => {
    const form = dialog.querySelector('[data-subject-form]');
    const mode = form.querySelector('[name="mode"]');
    const preview = form.querySelector('[data-full-marks]');
    const sections = [...form.querySelectorAll('[data-assessment]')];

    const update = () => {
        const maxima = [];
        for (const section of sections) {
            const applies = componentApplies(mode.value, section.dataset.assessment);
            section.hidden = !applies;
            const [maximum, pass] = section.querySelectorAll('input');
            maximum.disabled = pass.disabled = !applies;
            maximum.required = pass.required = applies;
            maximum.setCustomValidity('');
            pass.setCustomValidity('');
            if (!applies) continue;

            maxima.push(maximum.value);
            const max = decimalCents(maximum.value);
            const threshold = decimalCents(pass.value);
            if (maximum.value && max === null) maximum.setCustomValidity('Use a plain decimal with at most two decimal places.');
            if (pass.value && threshold === null) pass.setCustomValidity('Use a plain decimal with at most two decimal places.');
            else if (threshold !== null && max !== null && threshold > max) {
                pass.setCustomValidity('Pass marks cannot exceed maximum marks.');
            }
        }
        preview.textContent = fullMarksPreview(maxima) ?? '—';
    };

    mode.addEventListener('change', update);
    form.addEventListener('input', update);
    update();
    if (dialog.dataset.openOnLoad === 'true') Modal.getOrCreateInstance(dialog).show();
    if (dialog.id === 'edit-exam-subject') {
        dialog.addEventListener('hidden.bs.modal', () => {
            const url = new URL(window.location.href);
            url.searchParams.delete('edit_subject');
            window.history.replaceState({}, '', url);
        });
    }
});
