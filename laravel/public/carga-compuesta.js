(() => {
    const form = document.getElementById('upload-form');
    if (!form) return;
    const fields = document.getElementById('upload-fields');
    const input = document.getElementById('archivo');
    const ocrEnabled = form.dataset.ocrEnabled !== '0';
    const list = document.getElementById('document-parts');
    const button = document.getElementById('upload-button');
    const message = document.getElementById('upload-message');
    const progress = document.getElementById('upload-progress');
    // Todo se carga como un documento; después del OCR el sistema detecta si es un oficio o una invitación.
    let documents = [];
    let busy = false;
    let preparing = false;
    const previews = new Map();
    let previewQueue = Promise.resolve();
    let pdfjsPromise;
    const pdfAssets = new URL('vendor/pdfjs/', document.currentScript.src).href;
    const previewFor = file => {
        if (previews.has(file)) return previews.get(file).ready;
        const entry = {url: null, keep: true}; previews.set(file, entry);
        entry.ready = previewQueue = previewQueue.then(async () => {
            if (!entry.keep) return null;
            let bitmap, pdfTask;
            try {
                // Nunca cargar el original completo en un <img>: una foto de cámara puede ocupar cientos de MB al decodificarse.
                const canvas = document.createElement('canvas'); canvas.width = 96; canvas.height = 128;
                const context = canvas.getContext('2d');
                context.fillStyle = '#fff'; context.fillRect(0, 0, 96, 128);
                if (file.type === 'application/pdf') {
                    pdfjsPromise ||= import(pdfAssets + 'build/pdf.mjs');
                    const pdfjs = await pdfjsPromise;
                    if (!entry.keep) return null;
                    pdfjs.GlobalWorkerOptions.workerSrc = pdfAssets + 'build/pdf.worker.mjs';
                    pdfTask = pdfjs.getDocument({data: new Uint8Array(await file.arrayBuffer()),
                        standardFontDataUrl: pdfAssets + 'standard_fonts/', cMapUrl: pdfAssets + 'cmaps/',
                        cMapPacked: true, wasmUrl: pdfAssets + 'wasm/'});
                    // Un PDF protegido conserva su ficha sin bloquear las demás miniaturas.
                    pdfTask.onPassword = () => { void pdfTask.destroy(); };
                    const pdf = await pdfTask.promise;
                    if (!entry.keep) return null;
                    const page = await pdf.getPage(1), size = page.getViewport({scale: 1});
                    const viewport = page.getViewport({scale: Math.min(96 / size.width, 128 / size.height)});
                    await page.render({canvasContext: context, viewport,
                        transform: [1, 0, 0, 1, (96 - viewport.width) / 2, (128 - viewport.height) / 2]}).promise;
                    page.cleanup();
                } else {
                    if (typeof createImageBitmap !== 'function') return null;
                    bitmap = await createImageBitmap(file, {resizeWidth: 96, resizeQuality: 'low'});
                    const scale = Math.min(96 / bitmap.width, 128 / bitmap.height);
                    const width = bitmap.width * scale, height = bitmap.height * scale;
                    context.drawImage(bitmap, (96 - width) / 2, (128 - height) / 2, width, height);
                }
                const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.65));
                if (!blob || !entry.keep) return null;
                entry.url = URL.createObjectURL(blob); return entry.url;
            } catch (_) { return null; }
            finally {
                if (bitmap) bitmap.close();
                if (pdfTask) await pdfTask.destroy().catch(() => {});
            }
        });
        return entry.ready;
    };
    let restoring = true;
    let draftWrites = Promise.resolve();
    const fileIds = new WeakMap(); let fileCounter = 0, lastDraftSignature = null;
    const draftState = document.getElementById('upload-draft-state');
    const draftKey = form.dataset.draftKey;
    const draftDb = new Promise((resolve, reject) => {
        if (!window.indexedDB || !draftKey) { reject(new Error('No disponible')); return; }
        const request = indexedDB.open('imantag-borradores-carga', 1);
        request.onupgradeneeded = () => request.result.createObjectStore('borradores');
        request.onsuccess = () => { request.result.onversionchange = () => request.result.close(); resolve(request.result); };
        request.onerror = () => reject(request.error);
        request.onblocked = () => reject(new Error('No disponible'));
    });
    const storeDraft = async snapshot => {
        const db = await draftDb;
        await new Promise((resolve, reject) => {
            const transaction = db.transaction('borradores', 'readwrite');
            const store = transaction.objectStore('borradores');
            if (snapshot) store.put(snapshot, draftKey); else store.delete(draftKey);
            transaction.oncomplete = resolve; transaction.onerror = () => reject(transaction.error);
            transaction.onabort = () => reject(transaction.error);
        });
    };
    const persistDraft = () => {
        const identity = file => { if (!fileIds.has(file)) fileIds.set(file, ++fileCounter); return fileIds.get(file); };
        const signature = JSON.stringify(documents.map(identity));
        if (signature === lastDraftSignature) return;
        lastDraftSignature = signature;
        const pack = file => ({name: file.name, type: file.type, modified: file.lastModified, data: file});
        const snapshot = documents.length ? {documents: documents.map(pack)} : null;
        draftWrites = draftWrites.then(() => storeDraft(snapshot)).then(() => {
            draftState.textContent = snapshot ? 'Fotos y archivos conservados en este navegador hasta completar la carga.' : '';
        }).catch(() => { draftState.textContent = snapshot ? 'No se pudo guardar el borrador en este navegador. Mantén esta página abierta hasta completar la carga.' : ''; });
    };
    const action = (label, handler) => {
        const control = document.createElement('button');
        control.type = 'button';
        control.className = 'btn btn-sm btn-outline-secondary ms-2';
        control.disabled = busy || preparing || restoring;
        control.textContent = label;
        control.addEventListener('click', handler);
        return control;
    };
    const render = () => {
        if (!preparing) input.disabled = documents.length >= 19;
        if (!ocrEnabled) document.getElementById('upload-help').textContent = 'Selecciona uno o varios PDF con texto digital. El OCR y la cámara están desactivados.';
        // No deshabilitar el selector mientras se copia una foto temporal de la cámara.
        fields.disabled = busy || restoring;
        button.disabled = busy || preparing || restoring || !documents.length;
        const photos = documents.filter(file => file.type.startsWith('image/')).length;
        document.getElementById('photo-count').textContent = photos ? `${photos} foto(s) adjunta(s) al documento` : '';
        for (const [file, entry] of previews) if (!documents.includes(file)) {
            entry.keep = false; if (entry.url) URL.revokeObjectURL(entry.url); previews.delete(file);
        }
        list.replaceChildren();
        documents.forEach((file, index) => {
            const row = document.createElement('li');
            row.className = 'mb-2 upload-part';
            if (file.type.startsWith('image/') || file.type === 'application/pdf') {
                const holder = document.createElement('span'); holder.className = 'upload-part-placeholder';
                holder.textContent = file.type === 'application/pdf' ? 'PDF' : 'Foto';
                holder.title = 'Generando vista previa'; row.append(holder);
                previewFor(file).then(url => {
                    if (!holder.isConnected) return;
                    if (!url) { holder.title = 'Vista previa no disponible. El archivo sigue adjunto.'; return; }
                    const thumbnail = document.createElement('img');
                    thumbnail.src = url; thumbnail.alt = `Vista previa de ${file.name}`;
                    thumbnail.title = file.type === 'application/pdf' ? 'Primera página del PDF' : 'Imagen adjunta';
                    thumbnail.className = 'upload-part-preview'; holder.replaceWith(thumbnail);
                });
            }
            const name = document.createElement('span'); name.className = 'upload-part-name';
            name.textContent = `${index + 1}. ${file.name}`; row.append(name);
            if (index) row.append(action('Subir', () => {
                [documents[index-1], documents[index]] = [documents[index], documents[index-1]];
                render();
            }));
            if (index < documents.length-1) row.append(action('Bajar', () => {
                [documents[index+1], documents[index]] = [documents[index], documents[index+1]];
                render();
            }));
            row.append(action('Quitar', () => { documents.splice(index, 1); render(); }));
            list.append(row);
        });
        if (!restoring && !preparing && !busy) persistDraft();
    };
    const validate = docs => {
        if (!ocrEnabled && docs.some(file => !/\.pdf$/i.test(file.name))) return 'El OCR está desactivado. Solo se admiten archivos PDF.';
        if (docs.length > 19) return 'El documento admite hasta 19 archivos.';
        if (docs.some(file => !/\.(pdf|jpe?g|png)$/i.test(file.name))) return 'Selecciona archivos PDF, JPG o PNG.';
        if (docs.reduce((sum, file) => sum + file.size, 0) > Number(fields.dataset.maxBytes)) return 'El conjunto supera el tamaño máximo permitido.';
        return '';
    };
    const accept = files => {
        if (!files.length) return;
        const docs = [...documents, ...files];
        const error = validate(docs);
        if (error) { message.textContent = error; return; }
        documents = docs;
        message.textContent = `${documents.length} archivo(s) adjunto(s). Puedes añadir más PDF o imágenes, o pulsar Guardar y procesar.`;
        render();
    };
    const readWithFileReader = file => new Promise((resolve, reject) => {
        const reader = new FileReader(); reader.onload = () => resolve(reader.result); reader.onerror = () => reject(reader.error);
        reader.onabort = () => reject(new Error('Lectura interrumpida'));
        reader.readAsArrayBuffer(file);
    });
    const readFile = async file => {
        if (typeof file.arrayBuffer === 'function') {
            try { const bytes = await file.arrayBuffer(); if (bytes.byteLength) return bytes; } catch (_) {}
        }
        return readWithFileReader(file);
    };
    const fileFormat = bytes => {
        const h = new Uint8Array(bytes, 0, Math.min(bytes.byteLength, 8));
        return h[0] === 0xff && h[1] === 0xd8 && h[2] === 0xff ? ['image/jpeg', 'jpg']
            : h[0] === 0x89 && h[1] === 0x50 && h[2] === 0x4e && h[3] === 0x47 ? ['image/png', 'png']
            : h[0] === 0x25 && h[1] === 0x50 && h[2] === 0x44 && h[3] === 0x46 ? ['application/pdf', 'pdf'] : null;
    };
    const copyCameraFile = async file => {
        for (let attempt = 0; attempt < 3; attempt++) {
            try {
                const bytes = await readFile(file);
                if (bytes.byteLength) return bytes;
            } catch (_) { /* El archivo temporal puede tardar un momento en estar disponible. */ }
            if (attempt < 2) await new Promise(resolve => setTimeout(resolve, 200 * (attempt + 1)));
        }
        throw new Error('No se pudo recuperar la foto de la cámara. Intenta tomarla nuevamente.');
    };
    const receive = async files => {
        if (busy || preparing || restoring || !files.length) return;
        preparing = true; render(); message.textContent = 'Preparando archivos…';
        try {
            const count = documents.length + files.length;
            const size = [...documents, ...files].reduce((sum, file) => sum + file.size, 0);
            if (count > 19) throw new Error('El documento admite hasta 19 archivos.');
            if (size > Number(fields.dataset.maxBytes)) throw new Error('El conjunto supera el tamaño máximo permitido. Quita una foto o utiliza una de menor tamaño.');
            const copies = [];
            for (const file of files) {
                const bytes = await copyCameraFile(file);
                const format = fileFormat(bytes);
                if (!format) throw new Error('No se pudo leer esta foto. Usa una imagen JPG o PNG, o un PDF. Las fotos HEIC deben convertirse a JPG.');
                if (!ocrEnabled && format[1] !== 'pdf') throw new Error('El OCR está desactivado. Selecciona un PDF con texto digital.');
                let name = file.name || `foto-${Date.now()}-${copies.length + 1}`;
                if (!(format[1] === 'jpg' ? /\.jpe?g$/i : new RegExp(`\\.${format[1]}$`, 'i')).test(name)) {
                    name = name.replace(/\.[^.]+$/, '') + '.' + format[1];
                }
                copies.push(new File([bytes], name, {type: format[0], lastModified: file.lastModified || Date.now()}));
            }
            accept(copies);
            persistDraft(); await draftWrites;
        } catch (error) {
            message.textContent = error instanceof Error && error.message ? error.message : 'No se pudo recuperar la foto de la cámara. Intenta tomarla nuevamente.';
        } finally {
            input.value = ''; handledSelection = '';
            preparing = false; render();
        }
    };
    input.addEventListener('click', event => { if (busy || preparing || restoring) event.preventDefault(); });
    input.addEventListener('browser-camera-file', event => {
        if (!input.disabled) receive([event.detail]);
    });
    let handledSelection = '';
    const checkPicker = (recover = false) => {
        if (busy || preparing || restoring || input.disabled) return;
        const files = Array.from(input.files || []); if (!files.length) return;
        const signature = files.map(file => `${file.name}:${file.size}:${file.lastModified}`).join('|');
        if (signature === handledSelection) return;
        handledSelection = signature;
        if (recover && files.every(file => documents.some(
            saved => saved.size === file.size && saved.lastModified === file.lastModified))) return;
        receive(files);
    };
    input.addEventListener('change', () => checkPicker());
    input.addEventListener('input', () => checkPicker());
    let pickerTimer;
    const resumePicker = () => { clearTimeout(pickerTimer); pickerTimer = setTimeout(() => checkPicker(true), 300); };
    window.addEventListener('focus', resumePicker); window.addEventListener('pageshow', resumePicker);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) resumePicker(); });
    const zone = document.getElementById('dropzone');
    for (const event of ['dragover', 'dragleave', 'drop']) zone.addEventListener(event, e => {
        e.preventDefault();
        zone.classList.toggle('dragging', event === 'dragover');
        if (event === 'drop' && !busy && !preparing && !input.disabled) receive(Array.from(e.dataTransfer.files));
    });
    form.addEventListener('submit', e => {
        e.preventDefault();
        if (busy || preparing || restoring || !documents.length) return;
        const error = validate(documents);
        if (error) { message.textContent = error; return; }
        const body = new FormData(form);
        documents.forEach(file => body.append('archivos[]', file));
        busy = true; render();
        progress.classList.remove('d-none');
        progress.firstElementChild.style.width = '0%';
        message.textContent = 'Enviando archivos…';
        const request = new XMLHttpRequest();
        request.open('POST', form.action);
        request.setRequestHeader('Accept', 'application/json');
        request.timeout = 120000;
        request.upload.onprogress = event => {
            if (!event.lengthComputable) return;
            const percent = Math.round(event.loaded / event.total * 100);
            progress.setAttribute('aria-valuenow', percent);
            progress.firstElementChild.style.width = percent + '%';
        };
        const fail = text => { busy = false; render(); message.textContent = text; };
        request.onload = async () => {
            let data = {};
            try { data = JSON.parse(request.responseText); } catch (_) {}
            if (request.status === 201) {
                await draftWrites;
                try { await storeDraft(null); } catch (_) {}
                window.location.assign(data.seguimiento_url); return;
            }
            fail(Object.values(data.errors || {}).flat().join(' ') || data.message || 'No se pudo guardar. Comprueba la sesión y el tamaño de los archivos.');
        };
        request.onerror = () => fail('No hay conexión. Comprueba el historial antes de reintentar.');
        request.ontimeout = () => fail('La carga tardó demasiado. Comprueba el historial antes de reintentar.');
        request.onabort = () => fail('La carga se interrumpió. Las fotos siguen adjuntas; comprueba el historial antes de reintentar.');
        try { request.send(body); } catch (_) { fail('No se pudo iniciar la carga. Las fotos siguen adjuntas. Intenta nuevamente.'); }
    });
    render();
    (async () => {
        try {
            const db = await draftDb;
            const saved = await new Promise((resolve, reject) => {
                const request = db.transaction('borradores').objectStore('borradores').get(draftKey);
                request.onsuccess = () => resolve(request.result); request.onerror = () => reject(request.error);
            });
            if (saved) {
                const unpack = file => new File([file.data], file.name, {type: file.type, lastModified: file.modified});
                // Un borrador anterior podía separar la invitación: sus archivos vuelven como partes del documento.
                const parts = [...(saved.documents || []), ...(saved.invitations || (saved.invitation ? [saved.invitation] : []))];
                documents = parts.slice(0, 19).map(unpack);
                if (documents.length) message.textContent = 'Se recuperaron las fotos y los archivos que habías adjuntado. Puedes continuar añadiendo hojas o guardar el documento.';
            }
        } catch (_) { /* Las fotos nuevas se pueden adjuntar aunque no haya almacenamiento local. */ }
        finally { restoring = false; render(); checkPicker(true); }
    })();
})();
