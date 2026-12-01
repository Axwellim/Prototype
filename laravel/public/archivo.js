(() => {
    'use strict';
    const searchMode = document.getElementById('archive-mode');
    const smartToggle = document.getElementById('archive-smart-toggle');
    const preferencesRoot = document.documentElement;
    const smartPreferenceKey = 'imantag.busqueda-inteligente.' + (preferencesRoot.dataset.preferencesUser || 'invitado');
    function restoreSmartPreference() {
        if (!smartToggle || !searchMode) return;
        let saved = preferencesRoot.dataset.savedSmart;
        if (saved !== '1' && saved !== '0') {
            try { saved = localStorage.getItem(smartPreferenceKey); } catch {}
        }
        if (saved === '1' || saved === '0') searchMode.value = saved === '1' ? 'inteligente' : 'normal';
    }
    restoreSmartPreference();
    function updateSearchFilters() {
        const smart = searchMode?.value === 'inteligente';
        if (smartToggle) smartToggle.checked = smart;
        smartToggle?.setAttribute('aria-expanded', String(smart));
        const searchForm = document.querySelector('.archive-filters');
        searchForm?.classList.toggle('archive-filters-smart', smart);
        searchForm?.querySelector('[data-smart-panel]')?.classList.toggle('d-none', !smart);
        document.querySelector('[data-archive-folders]')?.classList.toggle('d-none', smart && !searchForm?.hasAttribute('data-direct-search'));
        document.querySelector('[data-smart-results]')?.classList.toggle('d-none', !smart);
        searchForm?.querySelectorAll('[data-smart-query], [data-smart-search]').forEach(control => {
            const visible = smart || searchForm.hasAttribute('data-normal-search');
            control.classList.toggle('d-none', !visible);
            if (control.matches('button')) control.disabled = !visible;
            control.querySelectorAll('input').forEach(input => { input.disabled = !visible; });
        });
        searchForm?.querySelectorAll('[data-folder-filter]').forEach(input => {
            input.disabled = searchForm.classList.contains('archive-filters-root') && !smart;
        });
        document.querySelectorAll('[data-smart-filter]').forEach(group => {
            const enabled = smart || group.hasAttribute('data-always-filter');
            group.classList.toggle('d-none', !enabled);
            group.querySelector('select').disabled = !enabled;
        });
        const editableScope = smart || !!searchForm?.querySelector('[data-always-filter]');
        document.querySelectorAll('[data-folder-scope]').forEach(input => { input.disabled = editableScope; });
    }
    searchMode?.addEventListener('change', updateSearchFilters);
    smartToggle?.addEventListener('change', () => {
        searchMode.value = smartToggle.checked ? 'inteligente' : 'normal';
        const saved = smartToggle.checked ? '1' : '0';
        preferencesRoot.dataset.savedSmart = saved;
        try { localStorage.setItem(smartPreferenceKey, saved); } catch {}
        window.guardarPreferenciaInterfaz?.('prefiere_busqueda_inteligente', smartToggle.checked).catch(() => {
            smartToggle.setAttribute('title', 'La preferencia se conservó en este navegador, pero no se pudo guardar en tu cuenta.');
        });
        updateSearchFilters();
    });
    window.addEventListener('pageshow', () => { restoreSmartPreference(); updateSearchFilters(); });
    updateSearchFilters();
    const locationForm = document.querySelector('[data-archive-location]');
    locationForm?.querySelector('select').addEventListener('change', () => locationForm.requestSubmit());
    const files=[...document.querySelectorAll('[data-file]')];
    const checks=[...document.querySelectorAll('[data-archive-check]:not(:disabled)')];
    const selectAll=document.querySelector('[data-archive-select-all]');
    function updateSelection(){
        const selected=checks.filter(input=>input.checked).length;
        const count=document.querySelector('[data-archive-selection-count]');
        if(count){count.textContent=selected+' seleccionados';count.hidden=selected===0;}
        const button=document.querySelector('[data-archive-trash-selected]');
        if(button){button.disabled=selected===0;button.hidden=selected===0;}
        if(selectAll){selectAll.disabled=!checks.length;selectAll.checked=!!checks.length&&selected===checks.length;selectAll.indeterminate=selected>0&&selected<checks.length;}
    }
    checks.forEach(input=>input.addEventListener('change',updateSelection));
    selectAll?.addEventListener('change',()=>{checks.forEach(input=>input.checked=selectAll.checked);updateSelection();});
    window.addEventListener('pageshow',updateSelection);
    updateSelection();
    document.querySelectorAll('[data-folder]').forEach(folder=>{
        let touch=false;
        folder.addEventListener('pointerdown',event=>touch=event.pointerType==='touch');
        folder.addEventListener('click',event=>{
            if(event.detail===0||touch||event.ctrlKey||event.metaKey||event.shiftKey||event.altKey||!window.matchMedia('(hover: hover)').matches)return;
            event.preventDefault();
            document.querySelectorAll('[data-folder]').forEach(el=>el.classList.toggle('is-selected',el===folder));
        });
        folder.addEventListener('dblclick',event=>{event.preventDefault();window.location.assign(folder.href);});
    });
    function select(file){files.forEach(el=>{el.classList.toggle('is-selected',el===file);el.setAttribute('aria-label',el.querySelector('h2').textContent+(el===file?' · seleccionado':''));});}
    function open(file){if(file.dataset.preview) window.location.assign(file.dataset.preview);}
    files.forEach(file=>{
        file.addEventListener('click',event=>{if(!event.target.closest('a,button,summary,form,input,label')) select(file);});
        file.addEventListener('dblclick',event=>{if(!event.target.closest('a,button,summary,form,input,label')) open(file);});
        file.addEventListener('contextmenu',event=>{
            if(event.target.closest('a,input,textarea'))return;
            event.preventDefault();select(file);
            document.querySelectorAll('.archive-actions[open]').forEach(el=>el.open=false);
            const menu=file.querySelector('details');menu.open=true;menu.querySelector('a,button')?.focus();
        });
        file.addEventListener('keydown',event=>{
            if(event.target!==file)return;
            if(event.key==='Enter'){event.preventDefault();open(file);}
            if(event.key===' '){event.preventDefault();select(file);}
            if(event.key==='ContextMenu'||(event.shiftKey&&event.key==='F10')){
                event.preventDefault();select(file);const menu=file.querySelector('details');menu.open=true;menu.querySelector('a,button')?.focus();
            }
        });
    });
    document.addEventListener('click',event=>document.querySelectorAll('.archive-actions[open]').forEach(el=>{if(!el.contains(event.target))el.open=false;}));
    document.addEventListener('keydown',event=>{if(event.key==='Escape') document.querySelectorAll('.archive-actions[open]').forEach(el=>{el.open=false;el.querySelector('summary').focus();});});
    document.querySelectorAll('[data-archive-confirm]').forEach(form=>form.addEventListener('submit',event=>{if(!window.confirm(form.dataset.archiveConfirm))event.preventDefault();}));
})();
