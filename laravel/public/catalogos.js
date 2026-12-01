(() => {
    const type = document.getElementById('cat-tipo');
    if (!type) return;
    const update = () => {
        const documental = type.value === 'tipo_documental';
        document.querySelectorAll('[data-institutional-field]').forEach(group => {
            group.hidden = documental;
            group.querySelectorAll('input,textarea').forEach(input => { input.disabled = documental; });
        });
        document.getElementById('cat-document-type-help').hidden = !documental;
        document.getElementById('cat-nombre').maxLength = documental ? 100 : 150;
    };
    type.addEventListener('change', update);
    window.addEventListener('pageshow', update);
    update();
})();
