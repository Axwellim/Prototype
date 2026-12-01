(() => {
    'use strict';
    document.querySelectorAll('[data-profile-editor]').forEach(editor => {
        const form = editor.querySelector('form');
        const fields = [...form.querySelectorAll('input:not([type="hidden"]), button')];
        const sync = () => fields.forEach(field => { field.disabled = !editor.open; });
        editor.addEventListener('toggle', () => {
            sync();
            if (editor.open) form.querySelector('input:not([type="hidden"])')?.focus();
        });
        editor.querySelector('[data-profile-cancel]').addEventListener('click', () => {
            form.reset();
            editor.open = false;
            sync();
            editor.querySelector('summary').focus();
        });
        sync();
    });
})();
