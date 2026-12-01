(() => {
    'use strict';
    let cleanup = () => {}, currentHash = '', reached = false;
    function bind() {
        cleanup();
        const gate = document.getElementById('transcription-gate');
        const text = document.getElementById('extracted-text');
        if (!gate || !text) return;
        const form = document.getElementById('transcription-review-form');
        const save = document.getElementById('transcription-review-save');
        const dialog = document.getElementById('transcription-review-dialog');
        const state = document.getElementById('transcription-scroll-state');
        if (form.elements.huella.value !== currentHash) { currentHash = form.elements.huella.value; reached = false; }
        let sending = false, confirmed = false, timer = null;
        const events = new AbortController(); const options = {signal:events.signal};
        const update = () => {
            const atEnd = text.scrollTop + text.clientHeight >= text.scrollHeight - 3;
            reached ||= atEnd && text.value.trim().length > 0;
            form.elements.recorrido.value = reached ? '1' : '0';
            save.disabled = !reached || save.hasAttribute('data-processing') || sending;
            state.textContent = reached ? 'Llegaste al final. Pulsa Guardar para confirmar si la lectura es correcta.' : 'Recorre la transcripción hasta el final para continuar.';
        };
        text.addEventListener('scroll', update, options);
        text.addEventListener('keydown', event => {
            if (event.key === 'End' && (event.ctrlKey || event.metaKey)) {
                event.preventDefault(); text.scrollTop = text.scrollHeight; update();
            }
        }, options);
        const size = new ResizeObserver(update); size.observe(text);
        document.addEventListener('revision:desplazamiento-listo', update, options);
        update();
        form.addEventListener('submit', event => {
            if (!reached || save.disabled || sending) { event.preventDefault(); return; }
            if (!confirmed) { event.preventDefault(); dialog.showModal(); return; }
            sending = true; save.disabled = true; save.textContent = 'Continuando…';
        }, options);
        document.getElementById('transcription-review-cancel').addEventListener('click', () => dialog.close(), options);
        function submit(decision) {
            if (!reached || sending) return;
            form.elements.decision.value = decision;
            confirmed = true; dialog.close(); form.requestSubmit();
        }
        document.getElementById('transcription-review-confirm').addEventListener('click', () => submit('correcta'), options);
        document.getElementById('transcription-review-improve').addEventListener('click', () => submit('mejorar'), options);
        const poll = async () => {
            try {
                const response = await fetch(gate.dataset.statusUrl, {headers:{Accept:'application/json'},credentials:'same-origin',signal:AbortSignal.any([events.signal,AbortSignal.timeout(15000)])});
                if (!response.ok) { state.textContent = 'No se pudo consultar la nueva lectura. Recarga la página para comprobar su estado.'; return; }
                const data = await response.json();
                if (!['en_cola','procesando'].includes(data.estado)) { location.reload(); return; }
            } catch {
                if (events.signal.aborted) return;
                state.textContent = 'Se perdió la conexión. Volveremos a comprobar el estado de la lectura.';
            }
            timer = setTimeout(poll, 5000);
        };
        if (gate.dataset.statusUrl) timer = setTimeout(poll, 5000);
        cleanup = () => { events.abort(); size.disconnect(); clearTimeout(timer); };
    }
    document.addEventListener('revision:panel-listo', bind);
    window.addEventListener('pageshow', bind);
    bind();
})();
