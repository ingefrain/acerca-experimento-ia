(() => {
    const sidebar = document.getElementById('admin-sidebar');
    const feedback = document.getElementById('copy-feedback');
    let drawerTrigger;
    let feedbackTimer;
    const menus = [...document.querySelectorAll('[data-action-menu]')];

    if (matchMedia('(max-width: 600px)').matches) {
        document.querySelectorAll('[data-filter-panel][data-filter-active="false"]').forEach(panel => { panel.open = false; });
    }

    function drawer(open, trigger) {
        if (!sidebar) return;
        sidebar.classList.toggle('open', open);
        document.querySelector('.drawer-overlay')?.classList.toggle('open', open);
        document.querySelectorAll('[data-menu-toggle]').forEach(button => button.setAttribute('aria-expanded', String(open)));
        if (open) {
            drawerTrigger = trigger;
            sidebar.querySelector('a')?.focus();
        } else if (drawerTrigger) {
            drawerTrigger.focus();
            drawerTrigger = null;
        }
    }

    function announce(message) {
        clearTimeout(feedbackTimer);
        feedback.textContent = message;
        feedbackTimer = setTimeout(() => { feedback.textContent = ''; }, 4500);
    }

    function positionMenu(menu) {
        const panel = menu.querySelector('.action-menu-content');
        const rect = menu.querySelector('summary').getBoundingClientRect();
        panel.style.position = 'fixed';
        panel.style.right = 'auto';
        const height = panel.offsetHeight;
        panel.style.left = `${Math.max(12, Math.min(rect.right - panel.offsetWidth, innerWidth - panel.offsetWidth - 12))}px`;
        panel.style.top = `${Math.max(12, rect.bottom + height + 16 > innerHeight ? rect.top - height - 6 : rect.bottom + 6)}px`;
        panel.style.maxHeight = `${innerHeight - 24}px`;
        panel.style.overflowY = 'auto';
    }

    menus.forEach(menu => {
        menu.addEventListener('toggle', () => {
            menu.querySelector('summary').setAttribute('aria-expanded', String(menu.open));
            if (!menu.open) return;
            menus.forEach(other => { if (other !== menu) other.open = false; });
            positionMenu(menu);
        });
    });
    addEventListener('resize', () => menus.forEach(menu => { if (menu.open) positionMenu(menu); }));
    addEventListener('scroll', () => menus.forEach(menu => { if (menu.open) positionMenu(menu); }), true);

    document.addEventListener('click', async event => {
        const copy = event.target.closest('[data-copy]');
        if (copy) {
            try {
                await navigator.clipboard.writeText(copy.dataset.copy);
                announce('Enlace copiado al portapapeles.');
            } catch {
                announce('No se pudo copiar automáticamente. Abre el detalle y selecciona la URL para copiarla.');
            }
        }
        const toggle = event.target.closest('[data-menu-toggle]');
        if (toggle) drawer(!sidebar?.classList.contains('open'), toggle);
        if (event.target.closest('[data-drawer-close]')) drawer(false);
        menus.forEach(menu => { if (!menu.contains(event.target)) menu.open = false; });
    });

    document.querySelectorAll('[data-switch-submit]').forEach(input => {
        const initial = input.checked;
        input.addEventListener('change', () => {
            // requestSubmit preserves native validation and the form's confirmation.
            input.form.requestSubmit();
            input.checked = initial;
        });
    });

    document.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            const menu = menus.find(item => item.open);
            if (menu) {
                menu.open = false;
                menu.querySelector('summary').focus();
            } else drawer(false);
        }
        if (event.key === 'Tab' && sidebar?.classList.contains('open') && matchMedia('(max-width: 800px)').matches) {
            const targets = [...sidebar.querySelectorAll('a[href], button:not(:disabled), summary')].filter(target => target.getClientRects().length && !target.closest('details:not([open]) > :not(summary)'));
            const first = targets[0], last = targets.at(-1);
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        }
    });
})();
