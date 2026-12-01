// La alineación usa los límites de página y el avance dentro de cada página.
// No presupone que el texto y la imagen tengan la misma altura o tipografía.
export function sincronizarPaneles(preview, getText, getPages) {
    let text = null, abort = null, observer = null, frame = 0, driver = null;
    let textStops = [], previewStops = [];
    let paused = false, savedPosition = null, restore = null;
    const expected = new WeakMap();
    const maximum = el => Math.max(0, el.scrollHeight - el.clientHeight);
    const clamp = (n, max) => Math.max(0, Math.min(max, n));
    function mapPosition(position, source, target) {
        if (source.length !== target.length || source.length < 2) return null;
        if (position <= 0) return 0;
        if (position >= source.at(-1) - 0.000001) return target.at(-1);
        let i = 0;
        while (i < source.length - 2 && position >= source[i + 1]) i++;
        const span = source[i + 1] - source[i];
        return target[i] + (span > 0 ? (position - source[i]) / span : 0) * (target[i + 1] - target[i]);
    }
    function sync(source) {
        if (!text) return;
        const target = source === preview ? text : preview;
        const value = mapPosition(source.scrollTop, source === preview ? previewStops : textStops, source === preview ? textStops : previewStops);
        if (value === null) return;
        const next = clamp(value, maximum(target));
        if (Math.abs(target.scrollTop - next) < 1) return;
        expected.set(target, next);
        target.scrollTop = next;
    }
    function scrolled(event) {
        if (paused) return;
        const source = event.currentTarget;
        const pending = expected.get(source);
        expected.delete(source);
        if (pending !== undefined && Math.abs(source.scrollTop - pending) < 2) return;
        driver = source;
        sync(source);
    }
    function measureText(pages) {
        if(text.id==='formatted-transcription'){
            const bounds=text.getBoundingClientRect(),max=maximum(text);
            return [...pages.map((page,i)=>{
                const section=text.querySelector(`[data-transcription-page="${Number(page.numero)}"]`);
                return i===0?0:clamp(section?section.getBoundingClientRect().top-bounds.top+text.scrollTop:0,max);
            }),max];
        }
        const style = getComputedStyle(text);
        const mirror = document.createElement('div');
        for (const key of ['fontFamily','fontSize','fontWeight','fontStyle','lineHeight','letterSpacing','textIndent','tabSize','paddingTop','paddingRight','paddingBottom','paddingLeft','wordBreak']) mirror.style[key] = style[key];
        Object.assign(mirror.style, {position:'fixed',left:'-100000px',top:'0',width:text.clientWidth+'px',boxSizing:'border-box',whiteSpace:'pre-wrap',overflowWrap:'break-word',visibility:'hidden'});
        mirror.setAttribute('aria-hidden','true');
        const value = text.value.replace(/\r\n?/g, '\n');
        const markers = []; let cursor = 0;
        pages.forEach((page, index) => {
            const found = pages.length > 1 ? value.indexOf('Página '+page.numero+'\n\n', cursor) : 0;
            const offset = index === 0 ? 0 : (found >= cursor ? found : cursor);
            mirror.append(document.createTextNode(value.slice(cursor, offset)));
            const marker = document.createElement('span'); marker.textContent = '\u200b';
            mirror.append(marker); markers.push(marker); cursor = offset;
        });
        mirror.append(document.createTextNode(value.slice(cursor)));
        document.body.append(mirror);
        const top = mirror.getBoundingClientRect().top + parseFloat(style.paddingTop || '0');
        const max = maximum(text);
        const stops = markers.map((marker, i) => i === 0 ? 0 : clamp(marker.getBoundingClientRect().top - top, max));
        mirror.remove(); return [...stops, max];
    }
    function measure() {
        frame = 0;
        if (!text || !text.isConnected) return;
        const pages = getPages();
        const cards = [...preview.querySelectorAll('.unified-page')];
        if (!pages.length || (pages.length > 1 && cards.length !== pages.length)) { textStops = []; previewStops = []; return; }
        const max = maximum(preview);
        const bounds = preview.getBoundingClientRect();
        previewStops = [...pages.map((page, i) => i === 0 ? 0 : clamp(cards[i].getBoundingClientRect().top - bounds.top + preview.scrollTop, max)), max];
        textStops = measureText(pages);
        if (restore !== null) {
            const logical = textStops.map((_, i) => i);
            for (const [el, stops] of [[text,textStops],[preview,previewStops]]) {
                const position = mapPosition(restore, logical, stops);
                if (position !== null) { expected.set(el, position); el.scrollTop = position; }
            }
            restore = null;
        } else if (!paused && driver?.isConnected) sync(driver);
        document.dispatchEvent(new Event('revision:desplazamiento-listo'));
    }
    function refresh() {
        const next = getText();
        if (next !== text) {
            abort?.abort(); observer?.disconnect(); text = next;
            expected.delete(preview);
            if (!text) return;
            abort = new AbortController();
            text.addEventListener('scroll', scrolled, {signal:abort.signal, passive:true});
            observer = new ResizeObserver(schedule); observer.observe(text); observer.observe(preview);
            if (driver !== preview) driver = text;
        }
        schedule();
    }
    function schedule() { cancelAnimationFrame(frame); frame = requestAnimationFrame(measure); }
    preview.addEventListener('scroll', scrolled, {passive:true});
    new MutationObserver(schedule).observe(preview, {childList:true,subtree:true,attributes:true,attributeFilter:['style']});
    document.fonts?.ready.then(schedule);
    refresh();
    return {
        refresh,
        pause() {
            if (!paused) savedPosition = text ? mapPosition(text.scrollTop, textStops, textStops.map((_, i) => i)) : null;
            paused = true; return savedPosition;
        },
        resume(position) { paused = false; restore = position; driver = text; schedule(); },
    };
}
