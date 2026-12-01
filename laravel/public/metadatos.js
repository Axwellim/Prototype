const form = document.getElementById('metadata-form');
const dialog = document.getElementById('metadata-confirm-dialog');
if(form) {
    let changed = false;
    form.addEventListener('input', () => { changed = true; });
    document.querySelectorAll('[data-instance-navigation] a').forEach(link => {
        link.addEventListener('click', event => {
            if(changed && !window.confirm('Hay datos sin guardar. ¿Quieres cambiar de instancia y descartar esos cambios?')) event.preventDefault();
        });
    });
}

if (form && dialog) {
    let confirmed = false;

    form.addEventListener('submit', (event) => {
        if (confirmed) return;
        event.preventDefault();
        dialog.showModal();
    });

    document.getElementById('metadata-cancel').addEventListener('click', () => {
        dialog.close();
    });
    document.getElementById('metadata-confirm').addEventListener('click', () => {
        dialog.close();
        confirmed = true;
        form.requestSubmit();
        confirmed = false;
    });
}
