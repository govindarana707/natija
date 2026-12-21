import { selectMarksheetPreview } from './marksheets-state';
import { prepareExamSettingsPreview } from './settings-state';

const root = document.querySelector('[data-settings-ui]');
const form = root?.querySelector('[data-exam-settings-form]');
if (form) {
    const sample = selectMarksheetPreview(3, 6);
    let saved = { bands: [...new Set(sample?.subjects.map(subject => subject.grade) ?? [])].map(label => ({ label, lower: '', upper: '', gpa: '' })), preferences: { showLogo: false, showDob: true, showGrades: true, showSnapshot: true } };
    let draft = structuredClone(saved);
    const body = form.querySelector('[data-grade-bands]');
    const feedback = form.querySelector('[data-exam-settings-feedback]');
    const error = form.querySelector('[data-exam-settings-error]');
    const inputs = new Map();
    const controls = [...form.querySelectorAll('[data-display-preference]')];
    function preview() {
        form.querySelector('[data-preference-logo]').hidden = !draft.preferences.showLogo;
        form.querySelector('[data-preference-dob]').hidden = !draft.preferences.showDob;
        form.querySelector('[data-preference-grades]').hidden = !draft.preferences.showGrades;
        form.querySelector('[data-preference-snapshot]').hidden = !draft.preferences.showSnapshot;
        form.querySelector('[data-preference-student]').textContent = sample ? `${sample.student.id} / ${sample.student.name} (mock)` : 'No authored marksheet sample.';
        form.querySelector('[data-preference-dob]').textContent = sample ? `Date of birth (AD): ${sample.student.dob}` : '';
        form.querySelector('[data-preference-grades]').textContent = sample ? `Example grade: ${sample.subjects[0].grade} / GPA: ${sample.gpa} (fixed mock values)` : '';
        form.querySelector('[data-preference-snapshot]').textContent = sample ? `Snapshot status: ${sample.publication} (mock)` : '';
    }
    function render() {
        body.replaceChildren(); inputs.clear();
        draft.bands.forEach((band, index) => {
            const row = body.insertRow(); const state = document.createElement('span');
            function updateLabel() { state.textContent = ['lower', 'upper', 'gpa'].every(key => String(band[key]).trim() === '') ? 'Unconfigured' : 'Entered preview only'; }
            for (const key of ['label', 'lower', 'upper', 'gpa']) {
                const input = document.createElement('input'); input.className = 'form-control form-control-sm'; input.value = band[key];
                input.type = key === 'label' ? 'text' : 'number';
                if (key === 'label') { input.maxLength = 20; input.required = true; }
                else { input.min = '0'; input.step = 'any'; input.placeholder = 'Not set'; if (key !== 'gpa') input.max = '100'; }
                input.setAttribute('aria-label', `${{ label: 'Grade label', lower: 'Lower boundary (%)', upper: 'Upper boundary (%)', gpa: 'GPA value' }[key]} for band ${index + 1}`);
                input.addEventListener('input', () => { band[key] = input.value; updateLabel(); });
                inputs.set(`band-${index}-${key}`, input); row.insertCell().append(input);
            }
            updateLabel(); row.insertCell().append(state);
        });
        controls.forEach(input => { input.checked = draft.preferences[input.dataset.displayPreference]; }); preview();
    }
    controls.forEach(input => input.addEventListener('change', () => { draft.preferences[input.dataset.displayPreference] = input.checked; preview(); }));
    form.addEventListener('input', () => { inputs.forEach(input => input.setCustomValidity('')); error.textContent = ''; feedback.textContent = ''; });
    form.addEventListener('submit', event => {
        event.preventDefault(); const result = prepareExamSettingsPreview(draft);
        inputs.forEach((input, key) => input.setCustomValidity(result.errors[key] ?? ''));
        error.textContent = Object.values(result.errors).join(' ');
        if (!form.reportValidity() || !result.ok) return;
        saved = result.snapshot;
        feedback.textContent = 'Examination settings saved in this page memory only. No grading policy or marksheet settings were applied elsewhere.';
    });
    form.querySelector('[data-cancel-exam-settings]').addEventListener('click', () => {
        draft = structuredClone(saved); error.textContent = ''; render(); feedback.textContent = 'Unsaved examination changes cancelled. Last in-memory preview restored.';
    });
    root.addEventListener('school-profile-preview-saved', event => {
        form.querySelector('[data-preference-school]').textContent = event.detail.name;
        form.querySelector('[data-preference-logo]').src = event.detail.logo;
    });
    render();
}
