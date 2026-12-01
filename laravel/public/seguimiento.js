(() => {
    const target = document.getElementById('processing-followup');
    if (!target) return;
    const poll = async () => {
        if (document.hidden) { setTimeout(poll, 2500); return; }
        try {
            if (target.dataset.readingUrl) {
                const reading = await fetch(target.dataset.readingUrl, {headers: {Accept: 'application/json'}, cache: 'no-store'});
                if (reading.status === 401) { window.location.reload(); return; }
                if (!reading.ok) throw new Error();
                const result = await reading.json();
                if (!['en_cola', 'procesando'].includes(result.estado)) { window.location.reload(); return; }
                setTimeout(poll, 2500); return;
            }
            const url = new URL(target.dataset.statusUrl);
            url.searchParams.append('uuids[]', target.dataset.uuid);
            const response = await fetch(url, {headers: {Accept: 'application/json'}, cache: 'no-store'});
            if (response.status === 401) { window.location.reload(); return; }
            if (!response.ok) throw new Error();
            const data = await response.json();
            const item = data.documentos.find(item => item.uuid === target.dataset.uuid);
            if (!item || ['error','ilegible'].includes(item.estado) || item.listo_revision) { window.location.reload(); return; }
        } catch (_) { /* Un fallo transitorio no interrumpe el seguimiento. */ }
        setTimeout(poll, 2500);
    };
    setTimeout(poll, 1500);
})();
