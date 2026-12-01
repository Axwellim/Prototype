const surface=document.getElementById('archive-preview');
if(surface){
    const status=document.getElementById('archive-preview-status');
    const minus=document.getElementById('archive-zoom-out'),plus=document.getElementById('archive-zoom-in');
    let zoom=1,task=null,sequence=0;
    try{
        const pdfjs=await import(surface.dataset.pdfjs);
        pdfjs.GlobalWorkerOptions.workerSrc=surface.dataset.worker;
        const base=surface.dataset.assets;
        const pdf=await pdfjs.getDocument({url:surface.dataset.pdf,withCredentials:true,isEvalSupported:false,cMapUrl:base+'/cmaps/',cMapPacked:true,standardFontDataUrl:base+'/standard_fonts/',wasmUrl:base+'/wasm/'}).promise;
        const page=await pdf.getPage(Number(surface.dataset.page));
        const canvas=surface.querySelector('canvas');
        const render=async()=>{
            const ticket=++sequence;
            if(task){const previous=task;previous.cancel();try{await previous.promise;}catch(_){}if(ticket!==sequence)return;}
            const original=page.getViewport({scale:1});
            const scale=Math.min(1.5,Math.max(.2,(surface.clientWidth-32)/original.width))*zoom;
            const viewport=page.getViewport({scale});
            // Limitar el bitmap para no multiplicar memoria con zoom o pantallas densas.
            const ratio=Math.min(window.devicePixelRatio||1,2,Math.sqrt(12000000/(viewport.width*viewport.height)));
            canvas.width=Math.ceil(viewport.width*ratio);canvas.height=Math.ceil(viewport.height*ratio);
            canvas.style.width=viewport.width+'px';canvas.style.height=viewport.height+'px';
            document.getElementById('archive-zoom-label').textContent=Math.round(zoom*100)+' %';
            minus.disabled=zoom<=.5;plus.disabled=zoom>=2;
            task=page.render({canvasContext:canvas.getContext('2d'),viewport,transform:ratio===1?null:[ratio,0,0,ratio,0,0]});
            try{await task.promise;if(ticket===sequence)status.textContent='Página '+surface.dataset.page+' de '+pdf.numPages;}catch(error){if(error.name!=='RenderingCancelledException')throw error;}
        };
        minus.addEventListener('click',()=>{zoom=Math.max(.5,zoom-.25);render().catch(()=>status.textContent='No se pudo actualizar la vista.');});
        plus.addEventListener('click',()=>{zoom=Math.min(2,zoom+.25);render().catch(()=>status.textContent='No se pudo actualizar la vista.');});
        let timer;window.addEventListener('resize',()=>{clearTimeout(timer);timer=setTimeout(()=>render().catch(()=>{}),150);});
        await render();
    }catch(_){status.textContent='No se pudo cargar la vista previa. Puedes abrir el PDF con el enlace inferior.';minus.disabled=true;plus.disabled=true;}
}
