(() => {
    'use strict';
    // Formularios de ajustes que se guardan al cambiar el interruptor.
    document.querySelectorAll('form[data-autoguardar]').forEach(form => {
        form.addEventListener('change', event => {
            if (!event.target.matches('[role="switch"]')) return;
            form.setAttribute('aria-busy', 'true');
            form.requestSubmit();
        });
    });
    const account = document.getElementById('account-dropdown');
    if (account) {
        document.addEventListener('click', event => {
            if (!account.contains(event.target)) account.open = false;
        });
        account.addEventListener('keydown', event => {
            if (event.key === 'Escape' && account.open) {
                event.preventDefault();
                account.open = false;
                account.querySelector('summary').focus();
            }
        });
        account.addEventListener('focusout', event => {
            if (!account.contains(event.relatedTarget)) account.open = false;
        });
    }
    const sidebar = document.getElementById('app-sidebar');
    const toggle = document.getElementById('sidebar-toggle');
    const close = document.getElementById('sidebar-close');
    const backdrop = document.getElementById('sidebar-backdrop');
    if (!sidebar || !toggle || !close || !backdrop) return;
    const mobile = window.matchMedia('(max-width: 991px)');
    const main = document.getElementById('main-content');
    const footer = document.getElementById('app-footer');
    let open = false;
    const setOpen = (next, restoreFocus = false) => {
        open = mobile.matches && next;
        if (open && account) account.open = false;
        document.body.classList.toggle('sidebar-is-open', open);
        toggle.setAttribute('aria-expanded', String(open));
        toggle.setAttribute('aria-label', open ? 'Cerrar menú' : 'Abrir menú');
        backdrop.hidden = !open;
        sidebar.inert = mobile.matches && !open;
        main.inert = open;
        footer.inert = open;
        if (open) (sidebar.querySelector('[aria-current="page"]') || close).focus();
        else if (restoreFocus) toggle.focus();
    };
    document.body.classList.add('nav-ready');
    toggle.addEventListener('click', () => setOpen(!open, true));
    close.addEventListener('click', () => setOpen(false, true));
    backdrop.addEventListener('click', () => setOpen(false, true));
    document.addEventListener('keydown', event => {
        if (!open) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            setOpen(false, true);
        } else if (event.key === 'Tab') {
            const targets = [...sidebar.querySelectorAll('a[href], button:not([disabled])')].filter(el => el.getClientRects().length);
            const first = targets[0], last = targets[targets.length - 1];
            if (event.shiftKey && (!sidebar.contains(document.activeElement) || document.activeElement === first)) {
                event.preventDefault(); last.focus();
            } else if (!event.shiftKey && (!sidebar.contains(document.activeElement) || document.activeElement === last)) {
                event.preventDefault(); first.focus();
            }
        }
    });
    mobile.addEventListener('change', () => {
        const focusWasInSidebar = sidebar.contains(document.activeElement);
        setOpen(false, mobile.matches && focusWasInSidebar);
    });
    setOpen(false);
})();
