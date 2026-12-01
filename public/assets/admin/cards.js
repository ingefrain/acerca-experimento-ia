(() => {
    const panel = document.getElementById('card-panel');
    if (!panel) return;
    const body = panel.querySelector('[data-panel-body]');
    let busy = false;
    let sequence = 0;
    const error = message => {
        body.querySelector('.cards-panel-error')?.remove();
        const box = document.createElement('div');
        box.className = 'cards-panel-error'; box.setAttribute('role', 'alert');
        box.textContent = message; body.prepend(box);
    };
    async function load(url, options = {}) {
        const token = ++sequence;
        busy = true;
        body.querySelectorAll('button').forEach(button => button.disabled = true);
        body.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(url, {...options, headers: {Accept: 'application/json', ...options.headers}});
            if (!response.ok) {
                let message = response.status === 409 ? 'La tarjeta cambió. Cierra el panel y vuelve a abrirla.' : 'No se pudo completar la operación. Cierra el panel y vuelve a intentarlo.';
                if (response.status === 422) {
                    const data = await response.json();
                    message = Object.values(data.errors || {}).flat().join(' ') || message;
                }
                throw new Error(message);
            }
            if (response.headers.get('content-type')?.includes('application/json')) {
                const data = await response.json();
                if (data.saved) { window.location.reload(); return; }
            } else {
                const documentResponse = new DOMParser().parseFromString(await response.text(), 'text/html');
                const content = documentResponse.querySelector('[data-card-panel]');
                if (!content) throw new Error('La sesión puede haber caducado. Recarga la página e inicia sesión nuevamente.');
                if (token !== sequence || !panel.open) return;
                body.replaceChildren(content);
                const heading = body.querySelector('h2');
                if (heading) { heading.tabIndex = -1; heading.focus(); }
            }
        } catch (e) { if (token === sequence && panel.open) error(e.message); }
        finally {
            if (token === sequence) {
                busy = false; body.removeAttribute('aria-busy');
                body.querySelectorAll('button').forEach(button => button.disabled = false);
            }
        }
    }
    document.addEventListener('click', event => {
        const link = event.target.closest('[data-card-open]');
        if (link && !event.ctrlKey && !event.metaKey && !event.shiftKey) {
            event.preventDefault(); if (busy) return;
            body.textContent = 'Cargando tarjeta…';
            if (!panel.open) panel.showModal();
            load(link.href);
        }
        if (event.target.closest('[data-create-cards]')) document.getElementById('create-card-links')?.showModal();
        const close = event.target.closest('[data-close-cards]');
        if (close) close.closest('dialog').close();
    });
    panel.addEventListener('close', () => { sequence++; busy = false; });
    panel.addEventListener('submit', event => {
        const form = event.target.closest('[data-card-flow]');
        if (!form) return;
        event.preventDefault(); if (busy) return;
        load(form.action, {method: 'POST', body: new FormData(form)});
    });
    if (window.location.hash === '#create-card-links') document.getElementById('create-card-links')?.showModal();
})();
