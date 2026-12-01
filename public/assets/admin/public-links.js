(() => {
    document.querySelectorAll('[data-public-link-actions]').forEach(root => {
        const dialog = root.querySelector('dialog');
        const qr = root.querySelector('[data-public-qr]');
        const download = root.querySelector('[data-public-download]');
        const opener = root.querySelector('[data-public-qr-open]');
        const nfc = root.querySelector('[data-public-nfc]');
        const cancelNfc = root.querySelector('[data-public-nfc-cancel]');
        let variant = '1';
        let operation;
        const announce = message => root.querySelectorAll('.public-link-feedback').forEach(el => { el.textContent = message; });
        const updateQr = () => {
            const url = new URL(qr.dataset.src, location.href);
            url.searchParams.set('logo', variant);
            qr.src = url.href;
            url.searchParams.set('download', '1');
            download.href = url.href;
        };
        const copy = async () => {
            let copied = false;
            try {
                if (!window.isSecureContext || !navigator.clipboard?.writeText) throw new Error('clipboard-unavailable');
                await navigator.clipboard.writeText(root.dataset.url);
                copied = true;
            } catch {}
            if (!copied) {
                const input = document.createElement('textarea');
                input.value = root.dataset.url;
                input.style.cssText = 'position:fixed;opacity:0;left:0;top:0';
                (dialog?.open ? dialog : document.body).append(input);
                const focused = document.activeElement;
                input.select();
                try { copied = document.execCommand?.('copy') === true; } catch {} finally { input.remove(); focused?.focus(); }
            }
            if (!copied) {
                if (dialog && typeof dialog.showModal === 'function' && !dialog.open) { updateQr(); dialog.showModal(); }
                const publicUrl = root.querySelector('[data-public-url]');
                publicUrl?.focus(); publicUrl?.select();
                announce('El navegador no permitió copiar. El enlace quedó seleccionado para copiarlo manualmente.');
                return;
            }
            announce('Enlace copiado.');
        };
        opener?.addEventListener('click', event => {
            if (typeof dialog.showModal !== 'function') return;
            event.preventDefault();
            updateQr();
            document.body.classList.add('public-link-modal-open');
            dialog.showModal();
            root.querySelector('[data-public-close]').focus({ preventScroll: true });
        });
        root.querySelector('[data-public-close]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('close', () => {
            if (!document.querySelector('.public-link-dialog[open]')) document.body.classList.remove('public-link-modal-open');
            opener?.focus();
        });
        dialog.addEventListener('click', event => { if (event.target === dialog) { const box = dialog.getBoundingClientRect(); if (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom) dialog.close(); } });
        root.querySelectorAll('[data-qr-variant]').forEach(button => button.addEventListener('click', () => {
            variant = button.dataset.qrVariant;
            root.querySelectorAll('[data-qr-variant]').forEach(item => item.setAttribute('aria-pressed', String(item === button)));
            updateQr();
        }));
        qr.addEventListener('error', () => announce('No se pudo cargar el QR. Intenta de nuevo o utiliza el enlace.'));
        root.querySelectorAll('[data-public-copy]').forEach(button => button.addEventListener('click', () => copy().catch(() => announce('Selecciona el enlace público para copiarlo manualmente.'))));
        root.querySelectorAll('[data-public-share]').forEach(button => button.addEventListener('click', async () => {
            const data = { title: root.dataset.name, url: root.dataset.url };
            try {
                if (navigator.share && (!navigator.canShare || navigator.canShare(data))) {
                    await navigator.share(data);
                    announce('Enlace compartido.');
                }
                else await copy();
            } catch (error) {
                if (error.name !== 'AbortError') {
                    try { await copy(); } catch { announce('No se pudo compartir. El enlace público está disponible en el cuadro de copia.'); }
                }
            }
        }));
        // Web NFC is a progressive enhancement, only for the five public-link services.
        if (nfc) nfc.hidden = root.hasAttribute('data-hide-nfc') || !(window.isSecureContext && window.top === window && 'NDEFReader' in window);
        cancelNfc?.addEventListener('click', () => operation?.abort());
        nfc?.addEventListener('click', async () => {
            if (operation) return;
            operation = new AbortController();
            const timeout = setTimeout(() => operation?.abort(), 30000);
            nfc.disabled = true;
            if (cancelNfc) cancelNfc.hidden = false;
            announce('Acerca un tag NFC vacío y escribible. No se sobrescriben tags con contenido.');
            try {
                await new NDEFReader().write({ records: [{ recordType: 'url', data: root.dataset.nfcUrl }] }, { overwrite: false, signal: operation.signal });
                announce('Enlace escrito en el tag NFC.');
            } catch (error) {
                announce(error.name === 'AbortError' ? 'Escritura cancelada o tiempo agotado.' : 'No se pudo escribir. Comprueba permiso, NFC activado y un tag vacío compatible con NDEF. También puedes copiar el enlace.');
            } finally {
                clearTimeout(timeout);
                operation = undefined;
                nfc.disabled = false;
                if (cancelNfc) cancelNfc.hidden = true;
            }
        });
        window.addEventListener('pagehide', () => operation?.abort());
    });
})();
