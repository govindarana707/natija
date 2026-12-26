import Modal from 'bootstrap/js/dist/modal';

const editor = document.querySelector('[data-sessions-ui] #session-editor');

if (editor) {
    editor.addEventListener('shown.bs.modal', () => editor.querySelector('#session-name').focus());
    if (editor.hasAttribute('data-open-session-editor')) Modal.getOrCreateInstance(editor).show();
    editor.querySelector('form').addEventListener('submit', () => {
        // UX only: the server and unique label remain the duplicate-submission authority.
        editor.querySelector('[type="submit"]').disabled = true;
    });
    window.addEventListener('pageshow', () => { editor.querySelector('[type="submit"]').disabled = false; });
}
