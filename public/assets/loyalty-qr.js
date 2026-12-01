const qrCopy = document.querySelector('[data-copy-loyalty-url]');
const qrLink = document.querySelector('#loyalty-public-url');
const qrCopyStatus = document.querySelector('#qr-copy-status');
if (qrCopy && qrLink && qrCopyStatus) {
    qrCopy.hidden = false;
    qrCopy.addEventListener('click', async () => {
        qrCopy.disabled = true;
        try {
            if (!navigator.clipboard || !navigator.clipboard.writeText) throw new Error('Clipboard unavailable');
            await navigator.clipboard.writeText(qrLink.href);
            qrCopyStatus.textContent = 'Enlace copiado.';
        } catch {
            if (qrLink.hidden) {
                qrCopyStatus.textContent = 'No se pudo copiar automáticamente. Abre la página QR para copiar el enlace manualmente.';
                const manual = document.querySelector('[data-qr-manual]');
                if (manual) { manual.hidden = false; manual.focus(); }
                return;
            }
            qrLink.focus();
            const selection = window.getSelection();
            if (selection) {
                const range = document.createRange();
                range.selectNodeContents(qrLink);
                selection.removeAllRanges();
                selection.addRange(range);
            }
            qrCopyStatus.textContent = 'No se pudo copiar automáticamente. El enlace está seleccionado: usa Copiar en el menú de tu dispositivo o Ctrl+C / ⌘C.';
        } finally {
            qrCopy.disabled = false;
        }
    });
}
