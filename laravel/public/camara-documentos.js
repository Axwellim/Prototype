(() => {
    const input = document.getElementById('archivo');
    const dialog = document.getElementById('mobile-file-picker');
    if (!input || !dialog) return;
    const find = name => dialog.querySelector(`[data-camera-${name}]`);
    const video = find('video'), photo = find('photo'), status = find('status');
    const capture = find('capture'), use = find('use'), retake = find('retake');
    let stream = null, blob = null, photoUrl = null, nativePicker = false, generation = 0;
    const stop = () => {
        if (stream) stream.getTracks().forEach(track => track.stop());
        stream = null; video.srcObject = null;
    };
    const clearPhoto = () => {
        if (photoUrl) URL.revokeObjectURL(photoUrl);
        photoUrl = null; blob = null; photo.removeAttribute('src'); photo.hidden = true;
    };
    const cleanup = () => { generation++; stop(); clearPhoto(); capture.disabled = true; };
    const start = async () => {
        cleanup();
        const current = generation;
        status.textContent = 'Abriendo cámara…';
        find('view').hidden = false; video.hidden = false;
        capture.hidden = false; use.hidden = true; retake.hidden = true;
        if (!navigator.mediaDevices?.getUserMedia || !window.isSecureContext) {
            status.textContent = 'La cámara del navegador necesita una conexión HTTPS. Puedes elegir un archivo guardado.';
            return;
        }
        try {
            const opened = await navigator.mediaDevices.getUserMedia({audio:false,video:{
                facingMode:{ideal:'environment'},width:{ideal:1920},height:{ideal:1440},frameRate:{ideal:15,max:20}
            }});
            if (current !== generation || !dialog.open) { opened.getTracks().forEach(track=>track.stop()); return; }
            stream = opened; video.srcObject = opened;
            await video.play();
            if (current !== generation) return;
            capture.disabled = !video.videoWidth;
            status.textContent = 'Enfoca la hoja y espera a que el texto se vea nítido.';
        } catch (error) {
            if (current !== generation) return;
            stop();
            status.textContent = error.name === 'NotAllowedError'
                ? 'Permite el acceso a la cámara en el navegador o elige un archivo guardado.'
                : 'No se pudo abrir la cámara. Cierra otras aplicaciones que la estén usando o elige un archivo.';
        }
    };
    video.addEventListener('loadeddata', () => { if (stream && video.videoWidth) capture.disabled = false; });
    input.addEventListener('click', event => {
        if (nativePicker || event.defaultPrevented || input.disabled || !matchMedia('(pointer:coarse)').matches) return;
        event.preventDefault(); cleanup();
        find('view').hidden = true; status.textContent = '';
        if (!dialog.open) dialog.showModal();
    });
    find('browse').addEventListener('click', () => {
        cleanup(); dialog.close(); nativePicker = true;
        try { input.click(); } finally { nativePicker = false; }
    });
    find('open').addEventListener('click', start);
    retake.addEventListener('click', start);
    find('close').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', cleanup);
    dialog.addEventListener('cancel', cleanup);
    capture.addEventListener('click', async () => {
        if (!stream || !video.videoWidth || capture.disabled) return;
        capture.disabled = true; status.textContent = 'Preparando foto…';
        const current = generation;
        const canvas = document.createElement('canvas');
        const scale = Math.min(1,2200/Math.max(video.videoWidth,video.videoHeight));
        canvas.width = Math.round(video.videoWidth*scale); canvas.height = Math.round(video.videoHeight*scale);
        try {
            canvas.getContext('2d').drawImage(video,0,0,canvas.width,canvas.height);
            const captured = await new Promise(resolve=>canvas.toBlob(resolve,'image/jpeg',.9));
            if (current !== generation || !dialog.open) return;
            if (!captured?.size) throw new Error('empty');
            blob = captured; stop(); video.hidden = true;
            photoUrl = URL.createObjectURL(blob); photo.src = photoUrl; photo.hidden = false;
            capture.hidden = true; use.hidden = false; retake.hidden = false;
            status.textContent = 'Comprueba que la hoja se vea completa y legible.';
        } catch (_) {
            if (current === generation) { status.textContent = 'No se pudo tomar la foto. Inténtalo nuevamente.'; capture.disabled = false; }
        } finally { canvas.width = canvas.height = 0; }
    });
    use.addEventListener('click', () => {
        if (!blob || input.disabled) return;
        const file = new File([blob],`hoja-${Date.now()}.jpg`,{type:'image/jpeg',lastModified:Date.now()});
        dialog.close(); cleanup();
        input.dispatchEvent(new CustomEvent('browser-camera-file',{detail:file}));
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden && stream) {
            cleanup(); find('view').hidden = true;
            status.textContent = 'La cámara se cerró al salir de la página. Puedes volver a abrirla.';
        }
    });
    window.addEventListener('pagehide',cleanup);
})();
