(() => {
    'use strict';
    const root = document.documentElement;
    const key = 'imantag.apariencia' + (root.dataset.preferencesUser ? '.' + root.dataset.preferencesUser : '');
    let pendingSave = Promise.resolve();
    window.guardarPreferenciaInterfaz = (field, value) => {
        const url = root.dataset.preferencesUrl;
        if (!url) return Promise.resolve();
        pendingSave = pendingSave.catch(() => {}).then(async () => {
            const response = await fetch(url, {
                method: 'PATCH', credentials: 'same-origin', keepalive: true,
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content},
                body: JSON.stringify({[field]: value})
            });
            if (!response.ok) throw new Error('No se pudo guardar la preferencia.');
            root.dataset[field === 'prefiere_modo_oscuro' ? 'savedDark' : 'savedSmart'] = value ? '1' : '0';
        });
        return pendingSave;
    };
    function apply(value) {
        const dark = value === 'oscuro';
        root.dataset.bsTheme = dark ? 'dark' : 'light';
        const toggle = document.getElementById('modo-oscuro');
        if (toggle) toggle.checked = dark;
        window.dispatchEvent(new Event('apariencia:cambio'));
    }
    let saved;
    try { saved = localStorage.getItem(key) ?? localStorage.getItem('imantag.apariencia'); } catch {}
    if (root.dataset.savedDark === '1' || root.dataset.savedDark === '0') {
        saved = root.dataset.savedDark === '1' ? 'oscuro' : 'claro';
    }
    try { if (saved) localStorage.setItem(key, saved); } catch {}
    apply(saved);
    document.addEventListener('DOMContentLoaded', () => {
        if (root.dataset.preferencesUrl && root.dataset.savedDark === '' && saved) {
            window.guardarPreferenciaInterfaz('prefiere_modo_oscuro', saved === 'oscuro').catch(() => {});
        }
        const toggle = document.getElementById('modo-oscuro');
        if (toggle) {
            toggle.checked = root.dataset.bsTheme === 'dark';
            toggle.addEventListener('change', async () => {
                const value = toggle.checked ? 'oscuro' : 'claro';
                apply(value);
                let message = toggle.checked ? 'Modo oscuro activado.' : 'Modo claro activado.';
                try { localStorage.setItem(key, value); }
                catch { message += ' No se pudo guardar la preferencia en este navegador.'; }
                try { await window.guardarPreferenciaInterfaz('prefiere_modo_oscuro', value === 'oscuro'); }
                catch { message += ' No se pudo guardar en tu cuenta; vuelve a intentarlo.'; }
                document.getElementById('apariencia-estado').textContent = message;
            });
        }
    });
    window.addEventListener('storage', event => { if (event.key === key || event.key === null) apply(event.newValue); });
    window.addEventListener('pageshow', () => {
        try { apply(localStorage.getItem(key)); } catch {}
    });
})();
