(() => {
    const root = document.querySelector('[data-client-activation]');
    if (!root) return;
    const dialog = root.querySelector('dialog');
    const image = root.querySelector('[data-activation-qr]');
    const opener = root.querySelector('[data-activation-open]');
    let expiry;
    let busy = false;
    let unavailable = false;
    const clearQr = () => { image.removeAttribute('src'); image.hidden = true; };
    const announce = message => root.querySelectorAll('[role="status"]').forEach(el => { el.textContent = message; });
    const disable = message => {
        unavailable = true;
        clearQr();
        clearTimeout(expiry);
        root.querySelectorAll('[data-activation-open], [data-activation-copy]').forEach(el => { el.disabled = true; });
        announce(message);
    };
    const request = async mode => {
        const response = await fetch(root.dataset.endpoint, {
            method: mode ? 'POST' : 'GET', cache: 'no-store', credentials: 'same-origin',
            headers: { Accept: 'application/json', ...(mode ? {'Content-Type': 'application/json', 'X-CSRF-TOKEN': root.dataset.csrf} : {}) },
            ...(mode ? {body: JSON.stringify({mode})} : {}),
        });
        const data = await response.json();
        if (!response.ok) {
            if ([404, 410, 403, 401, 419].includes(response.status)) disable(data.message || 'La confirmación ya no está disponible.');
            throw new Error('unavailable');
        }
        if (!unavailable) {
            clearTimeout(expiry);
            expiry = setTimeout(() => disable('La confirmación venció. Utiliza la invitación por correo o solicita otra desde Usuarios.'), data.remaining * 1000);
        }
        return data;
    };
    opener.addEventListener('click', async () => {
        if (busy || unavailable) return;
        busy = true;
        dialog.showModal();
        document.body.classList.add('public-link-modal-open');
        announce('Preparando QR…');
        try {
            const data = await request('qr');
            if (dialog.open && !unavailable) { image.src = data.qr; image.hidden = false; announce('Escanea el QR desde el teléfono del cliente.'); }
        } catch { if (!unavailable) announce('No se pudo preparar el QR. Intenta nuevamente.'); }
        finally { busy = false; }
    });
    root.querySelectorAll('[data-activation-copy]').forEach(button => button.addEventListener('click', async () => {
        if (busy || unavailable) return;
        busy = true;
        try {
            const data = await request('copy');
            if (navigator.clipboard) await navigator.clipboard.writeText(data.url);
            else {
                const input = document.createElement('textarea');
                input.value = data.url;
                input.style.cssText = 'position:fixed;opacity:0;left:0;top:0';
                (dialog.open ? dialog : root).append(input);
                input.select();
                try { if (!document.execCommand('copy')) throw new Error('copy'); }
                finally { input.remove(); button.focus(); }
            }
            announce('Enlace copiado. Compártelo únicamente con el cliente.');
        } catch { if (!unavailable) announce('No se pudo copiar. Puedes utilizar el QR.'); }
        finally { busy = false; }
    }));
    root.querySelector('[data-activation-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => { clearQr(); document.body.classList.remove('public-link-modal-open'); opener.focus(); });
    // Recheck server state while the credential is visible, including consumption on another device.
    const poll = setInterval(() => { if (dialog.open && !busy && !unavailable) request().catch(() => { clearQr(); if (!unavailable) announce('No se pudo verificar la invitación. Cierra y vuelve a abrir el QR.'); }); }, 5000);
    request().catch(() => { if (!unavailable) announce('No se pudo verificar la invitación. Intenta nuevamente.'); });
    window.addEventListener('pagehide', () => { clearQr(); clearInterval(poll); clearTimeout(expiry); });
})();
