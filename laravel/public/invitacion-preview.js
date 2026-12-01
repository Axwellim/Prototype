// Vista previa de invitaciones: todas las páginas apiladas, como en la revisión de oficios.
const container = document.getElementById('invitation-preview');
if (container) {
    const surface = document.getElementById('invitation-pages');
    const status = document.getElementById('invitation-preview-status');
    const minus = document.getElementById('invitation-zoom-out'), plus = document.getElementById('invitation-zoom-in');
    const fit = document.getElementById('invitation-zoom-fit'), label = document.getElementById('invitation-zoom-label');
    let zoom = 1, version = 0, observer = null;
    const controls = enabled => { minus.disabled = !enabled || zoom <= .5; plus.disabled = !enabled || zoom >= 2; fit.disabled = !enabled; };
    try {
        const pdfjs = await import(container.dataset.pdfjs);
        pdfjs.GlobalWorkerOptions.workerSrc = container.dataset.worker;
        const base = container.dataset.assets;
        const pdf = await pdfjs.getDocument({url: container.dataset.pdf, withCredentials: true, isEvalSupported: false,
            cMapUrl: base + '/cmaps/', cMapPacked: true, standardFontDataUrl: base + '/standard_fonts/', wasmUrl: base + '/wasm/'}).promise;
        const render = async () => {
            const current = ++version;
            observer?.disconnect();
            label.textContent = Math.round(zoom * 100) + ' %';
            controls(true);
            surface.querySelectorAll('canvas').forEach(canvas => { canvas.width = canvas.height = 0; });
            surface.replaceChildren();
            const first = (await pdf.getPage(1)).getViewport({scale: 1});
            if (current !== version) return;
            const width = Math.max(1, container.clientWidth - 32) * zoom;
            const draw = async card => {
                if (card.dataset.rendered === 'true' || current !== version) return;
                card.dataset.rendered = 'true';
                try {
                    const page = await pdf.getPage(Number(card.dataset.page));
                    const raw = page.getViewport({scale: width / page.getViewport({scale: 1}).width});
                    const ratio = Math.min(window.devicePixelRatio || 1, 2);
                    // Limitar el bitmap para no multiplicar memoria con zoom o pantallas densas.
                    const viewport = page.getViewport({scale: raw.scale * Math.min(1, Math.sqrt(6000000 / (raw.width * raw.height * ratio * ratio)))});
                    const canvas = document.createElement('canvas');
                    canvas.setAttribute('role', 'img');
                    canvas.setAttribute('aria-label', 'Página ' + card.dataset.page + ' de la invitación');
                    canvas.width = Math.ceil(viewport.width * ratio); canvas.height = Math.ceil(viewport.height * ratio);
                    canvas.style.width = viewport.width + 'px'; canvas.style.height = viewport.height + 'px';
                    await page.render({canvasContext: canvas.getContext('2d'), viewport, transform: ratio !== 1 ? [ratio, 0, 0, ratio, 0, 0] : null}).promise;
                    if (current !== version) { canvas.width = canvas.height = 0; return; }
                    const slot = card.querySelector('.unified-page-surface');
                    slot.style.minHeight = canvas.style.height; slot.append(canvas);
                } catch (_) {
                    card.querySelector('.unified-page-error').textContent = 'No se pudo mostrar esta página. Puedes abrir el PDF completo.';
                }
            };
            for (let number = 1; number <= pdf.numPages; number++) {
                const card = document.createElement('section');
                card.className = 'unified-page mb-3'; card.dataset.page = String(number); card.id = 'invitation-page-' + number;
                const title = document.createElement('p');
                title.className = 'd-block bg-white p-2 small mb-0'; title.textContent = 'Página ' + number + ' de ' + pdf.numPages;
                const slot = document.createElement('div');
                slot.className = 'unified-page-surface'; slot.style.width = width + 'px'; slot.style.minHeight = (first.height * width / first.width) + 'px';
                const error = document.createElement('p'); error.className = 'unified-page-error small text-danger';
                card.append(title, slot, error); surface.append(card);
            }
            observer = new IntersectionObserver(entries => entries.forEach(entry => { if (entry.isIntersecting) draw(entry.target); }),
                {root: container, rootMargin: '300px 0px'});
            surface.querySelectorAll('.unified-page').forEach(card => observer.observe(card));
            status.textContent = pdf.numPages > 1 ? pdf.numPages + ' páginas. Desplázate para verlas todas.' : '1 página.';
        };
        minus.addEventListener('click', () => { zoom = Math.max(.5, zoom - .25); render().catch(() => {}); });
        plus.addEventListener('click', () => { zoom = Math.min(2, zoom + .25); render().catch(() => {}); });
        fit.addEventListener('click', () => { zoom = 1; render().catch(() => {}); });
        let timer, lastWidth = container.clientWidth;
        window.addEventListener('resize', () => {
            clearTimeout(timer);
            timer = setTimeout(() => { if (container.clientWidth !== lastWidth) { lastWidth = container.clientWidth; render().catch(() => {}); } }, 150);
        });
        await render();
    } catch (_) {
        status.textContent = 'No se pudo cargar la vista previa. Puedes abrir el PDF con el botón superior.';
        controls(false);
    }
}
