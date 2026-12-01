// En el móvil, la pestaña de ingreso puede quedar abierta mucho tiempo y su token de
// seguridad caduca. Antes de enviar se pide la página de nuevo para usar un token vigente.
const form = document.getElementById('login-form');
if (form) {
    let sending = false;
    form.addEventListener('submit', async event => {
        if (sending) return;
        event.preventDefault();
        sending = true;
        const button = form.querySelector('button');
        if (button) button.disabled = true;
        try {
            const controller = new AbortController();
            const timer = setTimeout(() => controller.abort(), 8000);
            const response = await fetch(new URL(form.dataset.refreshUrl, location.href).pathname, {credentials: 'same-origin', cache: 'no-store', signal: controller.signal, headers: {'Accept': 'text/html'}});
            clearTimeout(timer);
            const sameForm = new URL(response.url).pathname === new URL(form.dataset.refreshUrl, location.href).pathname;
            if (response.ok && sameForm) {
                const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                const token = page.querySelector('#login-form input[name="_token"]')?.value;
                if (token) form.querySelector('input[name="_token"]').value = token;
            } else if (response.ok) {
                // La sesión ya está iniciada (por ejemplo, en otra pestaña): ir directamente al sistema.
                window.location.assign(response.url);
                return;
            }
        } catch (_) { /* Sin respuesta: se envía con el token actual; el servidor avisará si caducó. */ }
        form.submit();
    });
    // Al volver a una pestaña restaurada desde la caché, reactivar el botón.
    window.addEventListener('pageshow', () => { sending = false; const button = form.querySelector('button'); if (button) button.disabled = false; });
}
