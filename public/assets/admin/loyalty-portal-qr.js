(() => {
    const dialog = document.querySelector('[data-portal-qr-dialog]');
    const opener = document.querySelector('[data-portal-qr-open]');
    if (!dialog || !opener || dialog.dataset.initialized || typeof dialog.showModal !== 'function') return;
    dialog.dataset.initialized = '1';
    const root = dialog.closest('[data-loyalty-inbox]');
    opener.hidden = false;
    document.querySelector('[data-portal-qr-fallback]').hidden = true;
    let previousOverflow, scrollX = 0, scrollY = 0;
    opener.addEventListener('click', () => {
        if (dialog.open) return;
        scrollX = window.scrollX; scrollY = window.scrollY;
        previousOverflow = document.documentElement.style.overflow;
        dialog.dataset.previousOverflow = previousOverflow;
        document.documentElement.style.overflow = 'hidden';
        dialog.showModal();
        dialog.scrollTop = 0;
        dialog.querySelector('[data-dialog-cancel]').focus({preventScroll:true});
        root.dispatchEvent(new CustomEvent('loyalty:qr-open'));
    });
    // Keep keyboard cycling inside the dialog, including at the browser-chrome boundary.
    dialog.addEventListener('keydown', event => {
        if (event.key !== 'Tab') return;
        const items = [...dialog.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), [tabindex="0"]')]
            .filter(item => !item.closest('[hidden]') && item.getClientRects().length);
        const first = items[0], last = items[items.length - 1];
        if (!first) { event.preventDefault(); return; }
        if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
        else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    });
    // Native dialog handles Escape; loyalty.js handles data-dialog-cancel.
    dialog.addEventListener('close', () => {
        const handingOff = dialog.dataset.handingOff === '1';
        delete dialog.dataset.handingOff;
        delete dialog.dataset.previousOverflow;
        if (!handingOff) {
            document.documentElement.style.overflow = previousOverflow;
            opener.focus({preventScroll:true});
            window.scrollTo(scrollX, scrollY);
        }
        root.dispatchEvent(new CustomEvent('loyalty:qr-close'));
    });
})();
