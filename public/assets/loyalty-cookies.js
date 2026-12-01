(() => {
    const root = document.querySelector('[data-cookie-check]');
    if (!root) return;
    const title = root.querySelector('[data-cookie-title]');
    const message = root.querySelector('[data-cookie-message]');
    const retry = root.querySelector('[data-cookie-retry]');
    const form = root.dataset.inline ? root.closest('form') : null;
    let running = false;
    const show = (heading, explanation) => {
        root.hidden = false;
        title.textContent = heading;
        message.textContent = explanation;
        retry.hidden = false;
    };
    const request = async url => {
        const control = new AbortController();
        const timer = setTimeout(() => control.abort(), 10000);
        try {
            const response = await fetch(url, {
                credentials: 'same-origin', cache: 'no-store',
                headers: { Accept: 'application/json' }, signal: control.signal
            });
            if (!response.ok) throw new Error('server');
            try { return await response.json(); }
            catch (_) { throw new Error('server'); }
        } finally { clearTimeout(timer); }
    };
    const run = async () => {
        if (running) return;
        running = true;
        retry.hidden = true;
        title.textContent = 'Comprobando el navegador...';
        message.textContent = 'Un momento, por favor.';
        try {
            const started = await request(root.dataset.start);
            if (started.status !== 'started') throw new Error('server');
            const result = await request(root.dataset.check);
            if (result.status === 'ok') {
                if (form) {
                    form.dataset.cookieReady = 'true';
                    form.querySelector('button[type=submit]').disabled = false;
                    root.hidden = true;
                } else { location.replace(root.dataset.next); }
                return;
            }
            if (result.status === 'missing') {
                show('Activa las cookies para continuar.', 'ACERCA necesita guardar un acceso seguro en este navegador para que puedas consultar tu tarjeta sin registrarte cada vez.');
            } else {
                show('No pudimos validar la comprobación.', 'La comprobación venció o no es válida. Vuelve a intentarlo.');
            }
        } catch (error) {
            if (error.message === 'server') {
                show('No pudimos completar la comprobación.', 'El servidor no respondió correctamente. Vuelve a intentarlo.');
            } else {
                show('No pudimos comprobar la conexión.', 'Revisa tu conexión y vuelve a intentarlo. Esto no significa que tus cookies estén bloqueadas.');
            }
        } finally { running = false; }
    };
    retry.addEventListener('click', run);
    run();
})();
