import Modal from 'bootstrap/js/dist/modal';

const structure = document.querySelector('[data-academic-structure]');
if (structure) {
    structure.querySelectorAll('.modal').forEach(editor => {
        editor.addEventListener('shown.bs.modal', () => editor.querySelector('input:not([type="hidden"]), select')?.focus());
        if (editor.hasAttribute('data-open-academic-form')) Modal.getOrCreateInstance(editor).show();
        editor.querySelector('form').addEventListener('submit', () => { editor.querySelector('[type="submit"]').disabled = true; });
    });
    window.addEventListener('pageshow', () => structure.querySelectorAll('[type="submit"]').forEach(button => { button.disabled = false; }));
}
