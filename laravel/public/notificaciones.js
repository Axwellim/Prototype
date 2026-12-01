(() => {
    const center = document.querySelector('[data-notifications]');
    if (!center) return;
    const bell = center.querySelector('summary'), badge = center.querySelector('.notification-badge');
    const list = center.querySelector('ul'), status = center.querySelector('[data-notification-status]');
    const all = center.querySelector('[data-read-all]');
    let items = [], loading = false, rendered = '';
    async function mark(ids) {
        const r = await fetch(center.dataset.readUrl, {method:'POST', credentials:'same-origin', headers:{
            'Content-Type':'application/json','Accept':'application/json',
            'X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content
        }, body:JSON.stringify({ids})});
        if (!r.ok) throw new Error();
    }
    async function refresh() {
        if (loading || document.hidden) return;
        loading = true;
        try {
            const r = await fetch(center.dataset.url, {headers:{Accept:'application/json'},cache:'no-store'});
            if (!r.ok) throw new Error();
            const data = await r.json(); items = data.items;
            badge.hidden = !data.pendientes; badge.textContent = data.pendientes > 99 ? '99+' : data.pendientes;
            bell.setAttribute('aria-label', `Notificaciones: ${data.pendientes} sin leer`);
            all.hidden = !data.pendientes;
            status.textContent = items.length ? '' : 'No tienes avisos nuevos. Aquí aparecerán los documentos cuando estén listos.';
            const signature = JSON.stringify(items);
            if (signature === rendered) return;
            rendered = signature;
            list.replaceChildren();
            items.forEach(item => {
                const li = document.createElement('li'), a = document.createElement('a');
                a.href = item.url; a.classList.toggle('is-unread', !item.leido);
                const title = document.createElement('strong'); title.textContent = item.documento;
                const message = document.createElement('span'); message.textContent = 'Listo para la búsqueda inteligente';
                const date = document.createElement('small');
                // El servidor entrega su hora local, sin convertirla a UTC.
                date.textContent = item.fecha;
                a.append(title, message, date); li.append(a); list.append(li);
                a.addEventListener('click', async event => {
                    if (item.leido || event.ctrlKey || event.metaKey || event.shiftKey) return;
                    event.preventDefault();
                    try { await mark([item.id]); } catch (_) { /* Abrir el documento sigue disponible. */ }
                    location.assign(item.url);
                });
            });
        } catch (_) { status.textContent = 'No se pudieron consultar los avisos. Se reintentará automáticamente.'; }
        finally { loading = false; }
    }
    all.addEventListener('click', async () => {
        all.disabled = true;
        try { await mark(items.filter(i=>!i.leido).map(i=>i.id)); await refresh(); }
        catch (_) { status.textContent = 'No se pudieron marcar los avisos. Intenta nuevamente.'; }
        finally { all.disabled = false; }
    });
    center.addEventListener('toggle', () => { if(center.open) refresh(); });
    document.addEventListener('click', e => { if(!center.contains(e.target)) center.open=false; });
    document.addEventListener('keydown', e => { if(e.key==='Escape' && center.open){center.open=false;bell.focus();} });
    document.addEventListener('visibilitychange', () => { if(!document.hidden) refresh(); });
    refresh(); setInterval(refresh, 15000);
})();
