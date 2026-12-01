document.querySelectorAll('[data-retirar-captura]').forEach(form => {
    form.addEventListener('submit', event => {
        if (!window.confirm('¿Retirar esta carga ilegible de la cola? Su archivo se conservará.')) event.preventDefault();
    });
});
