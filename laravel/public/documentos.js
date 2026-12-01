


(() => {
    const list = document.getElementById('document-list');
    if (!list) return;
    const rows = Array.from(list.querySelectorAll('tr[data-uuid]'));
    const selectPage = document.getElementById('select-page');
    const selections = Array.from(list.querySelectorAll('[data-select-document]'));
    const bulkForm = document.getElementById('bulk-delete-form');
    const deleteDialog = document.getElementById('delete-confirm-dialog');
    let pendingDeletion = null;
    let confirmedForm = null;
    const confirmDeletion = (event, description) => {
        if (confirmedForm === event.currentTarget) return;
        event.preventDefault();
        pendingDeletion = {form: event.currentTarget, submitter: event.submitter};
        const retiring = event.currentTarget.hasAttribute('data-retire-illegible');
        document.getElementById('delete-confirm-title').textContent = retiring ? 'Retirar carga ilegible' : 'Eliminar del historial';
        document.getElementById('delete-confirm').textContent = retiring ? 'Retirar de la cola' : 'Limpiar historial';
        document.getElementById('delete-confirm-target').textContent = description;
        deleteDialog.showModal();
    };
    document.getElementById('delete-cancel').addEventListener('click', () => deleteDialog.close());
    deleteDialog.addEventListener('close', () => { pendingDeletion = null; });
    document.getElementById('delete-confirm').addEventListener('click', () => {
        if (!pendingDeletion) return;
        const {form, submitter} = pendingDeletion;
        // El estado pudo cambiar mientras el modal estaba abierto.
        if (submitter?.disabled) { deleteDialog.close(); return; }
        confirmedForm = form;
        form.querySelector('[name=confirmacion]').value = '1';
        form.requestSubmit(submitter);
        confirmedForm = null;
        deleteDialog.close();
    });
    const selectionMode = enabled => {
        list.classList.toggle('selecting-documents', enabled);
        if (bulkForm) bulkForm.hidden = !enabled;
        if (!enabled) selections.forEach(input => { input.checked = false; });
        list.querySelector('.history-menu')?.removeAttribute('open');
        updateSelection();
    };
    const updateSelection = () => {
        if (!selectPage) return;
        const available = selections.filter(input => !input.disabled);
        const selected = available.filter(input => input.checked).length;
        selectPage.checked = available.length > 0 && selected === available.length;
        selectPage.indeterminate = selected > 0 && selected < available.length;
        selectPage.disabled = available.length === 0;
        document.getElementById('selection-count').textContent = selected + ' seleccionados';
        document.getElementById('delete-selected').disabled = selected === 0;
    };
    selectPage?.addEventListener('change', () => {
        selections.filter(input => !input.disabled).forEach(input => { input.checked = selectPage.checked; });
        updateSelection();
    });
    selections.forEach(input => input.addEventListener('change', updateSelection));
    list.querySelectorAll('[data-retire-illegible]').forEach(form => {
        form.addEventListener('submit', event => confirmDeletion(event, '¿Retirar esta carga ilegible de la cola? Su archivo se conservará.'));
    });
    document.getElementById('toggle-selection')?.addEventListener('click', () => selectionMode(true));
    document.getElementById('cancel-selection')?.addEventListener('click', () => selectionMode(false));
    bulkForm?.addEventListener('submit', event => {
        const all = event.submitter?.value === 'todos';
        const count = selections.filter(input => input.checked && !input.disabled).length;
        const message = all ? '¿Quitar del historial los documentos ya archivados?' : `¿Quitar ${count} registro(s) seleccionados del historial?`;
        confirmDeletion(event, message + ' Los documentos sin archivar y los que tengan revisiones pendientes permanecerán visibles. Los archivos se conservarán en Gestión documental.');
    });
    updateSelection();
    const message = document.getElementById('processing-message');
    const colors = {pendiente:'text-bg-warning', procesando:'text-bg-primary', completado:'text-bg-success', error:'text-bg-danger',ilegible:'text-bg-danger'};
    const poll = async () => {
        if (document.hidden) { setTimeout(poll, 4000); return; }
        if (!rows.length) return;
        const url = new URL(list.dataset.statusUrl);
        rows.forEach(row => url.searchParams.append('uuids[]', row.dataset.uuid));
        try {
            const response = await fetch(url, {headers:{Accept:'application/json'}, credentials:'same-origin', cache:'no-store'});
            if (response.status === 401) { message.textContent = 'La sesión terminó. Recarga la página para ingresar.'; return; }
            if (!response.ok) throw new Error();
            const data = await response.json();
            for (const item of data.documentos) {
                const row = rows.find(row => row.dataset.uuid === item.uuid);
                if (!row) continue;
                const state = item.estado_general;
                row.dataset.state = state;
                const selection = row.querySelector('[data-select-document]');
                selection.disabled = !item.puede_quitar_historial;
                if (selection.disabled) selection.checked = false;
                row.querySelector('[data-review]').hidden = !item.listo_revision;
                const recapture = row.querySelector('[data-recapture]');
                if (recapture) recapture.hidden = !item.requiere_nueva_captura;
                const retireForm = row.querySelector('[data-retire-illegible]');
                if (retireForm) retireForm.hidden = !item.requiere_nueva_captura;
                const reviewLink = row.querySelector('[data-review]');
                reviewLink.textContent = item.archivado ? 'Archivado' : 'Revisar';
                reviewLink.classList.toggle('btn-outline-success', !!item.archivado);
                reviewLink.classList.toggle('btn-outline-primary', !item.archivado);
                row.querySelector('[data-pdf]').hidden = !item.pdf_disponible;
                const badge = row.querySelector('[data-badge]');
                badge.textContent = item.estado_etiqueta;
                const identity = row.querySelector('[data-document-code]');
                if(identity)identity.textContent=item.codigo_visible;
                selection.setAttribute('aria-label','Seleccionar '+item.codigo_visible);
                badge.className = 'badge ' + (colors[state] || 'text-bg-secondary');
                row.querySelector('[data-pages]').textContent = item.numero_paginas ?? 'Por determinar';
                row.querySelector('[data-method]').textContent = item.sin_transcripcion ? 'Sin transcripción' : (item.metodo_etiqueta || 'Lectura automática');
                row.querySelector('[data-duration]').textContent = item.duracion_ms === null ? '' : (item.duracion_ms / 1000).toFixed(2) + ' s';
                row.querySelector('[data-error]').textContent = item.error_publico ?? item.error ?? '';
                row.querySelector('[data-retry-classification]').hidden = !item.puede_reintentar_clasificacion;
                row.querySelector('[data-retry-classification] button').textContent = item.accion_clasificacion;
                const retry = row.querySelector('[data-retry]');
                retry.hidden = !item.puede_encolar;
                retry.querySelector('button').textContent = item.estado === 'error' ? 'Reintentar' : 'Procesar';
            }
            updateSelection();
            const active = rows.some(row => ['pendiente','procesando'].includes(row.dataset.state));
            message.textContent = active ? 'Los documentos se procesan por orden. Puedes seguir su avance aquí.' : 'Estados actualizados.';
        } catch (_) { message.textContent = 'No se pudo actualizar el estado. Se volverá a intentar.'; }
        setTimeout(poll, 4000);
    };
    setTimeout(poll, 1000);
})();
