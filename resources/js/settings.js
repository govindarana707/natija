import { validateSchoolProfile, validateLogoFile } from './settings-state';

const root = document.querySelector('[data-settings-ui]');
if (root) {
    const form = root.querySelector('[data-school-form]');
    const fields = Object.fromEntries(['name', 'address', 'contact', 'email', 'principal'].map(key => [key, root.querySelector(`#school-${key}`)]));
    const fileInput = root.querySelector('#school-logo');
    const image = root.querySelector('[data-school-logo]');
    const feedback = root.querySelector('[data-school-feedback]');
    const save = form.querySelector('[type=submit]');
    const profile = () => Object.fromEntries(Object.entries(fields).map(([key, input]) => [key, input.value.trim()]));
    let saved = profile();
    let savedLogo = image.src;
    let draftLogo = savedLogo;
    let generation = 0;
    const urls = new Set();
    function releaseUnused() { urls.forEach(url => { if (url !== savedLogo && url !== draftLogo) { URL.revokeObjectURL(url); urls.delete(url); } }); }
    fileInput.addEventListener('change', () => {
        const token = ++generation; const file = fileInput.files?.[0];
        fileInput.setCustomValidity(''); save.disabled = false;
        if (!file) return;
        const error = validateLogoFile(file);
        if (error) { fileInput.setCustomValidity(error); feedback.textContent = error; fileInput.reportValidity(); return; }
        const url = URL.createObjectURL(file); urls.add(url); save.disabled = true;
        fileInput.setCustomValidity('Wait for the image preview to load.');
        const candidate = new Image();
        candidate.onload = () => {
            if (token !== generation) { URL.revokeObjectURL(url); urls.delete(url); return; }
            draftLogo = url; image.src = url; save.disabled = false; fileInput.setCustomValidity('');
            feedback.textContent = 'Local logo preview loaded. Nothing was uploaded.'; releaseUnused();
        };
        candidate.onerror = () => {
            URL.revokeObjectURL(url); urls.delete(url);
            if (token !== generation) return;
            save.disabled = false; fileInput.setCustomValidity('This image could not be decoded. Choose another image or cancel.'); feedback.textContent = fileInput.validationMessage;
        };
        candidate.src = url;
    });
    form.addEventListener('input', () => { Object.values(fields).forEach(input => input.setCustomValidity('')); });
    form.addEventListener('submit', event => {
        event.preventDefault(); const next = profile();
        const errors = validateSchoolProfile(next);
        Object.entries(fields).forEach(([key, input]) => input.setCustomValidity(errors[key] ?? ''));
        if (!form.reportValidity() || save.disabled) return;
        saved = next; savedLogo = draftLogo; releaseUnused();
        root.dispatchEvent(new CustomEvent('school-profile-preview-saved', { detail: { name: saved.name, logo: savedLogo } }));
        feedback.textContent = 'School profile saved in this page memory only. Other pages and app branding are unchanged.';
    });
    root.querySelector('[data-cancel-school]').addEventListener('click', () => {
        generation++; save.disabled = false;
        Object.entries(fields).forEach(([key, input]) => { input.value = saved[key]; input.setCustomValidity(''); });
        draftLogo = savedLogo; image.src = savedLogo; fileInput.value = ''; fileInput.setCustomValidity(''); releaseUnused();
        feedback.textContent = 'Unsaved school changes cancelled. Last in-memory preview restored.';
    });
    window.addEventListener('pagehide', () => urls.forEach(url => URL.revokeObjectURL(url)));
}
