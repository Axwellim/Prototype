(() => {
    const role=document.getElementById('usuario-rol'), permissions=document.getElementById('usuario-comisiones');
    if(!role || !permissions)return;
    const update=()=>{
        permissions.hidden=permissions.disabled=permissions.dataset.superusuario==='1';
        const selected=document.getElementById('comisiones-seleccionadas').checked;
        document.getElementById('lista-comisiones').hidden=!selected;
        permissions.querySelectorAll('[name="comisiones[]"]').forEach(input=>{input.disabled=!selected;});
    };
    role.addEventListener('change',update);permissions.addEventListener('change',update);update();
})();
