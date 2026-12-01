(() => {
    const dialog = document.querySelector('[data-menu-delete-dialog]');
    const opener = document.querySelector('[data-menu-delete-open]');
    if (!dialog || !opener) return;

    const cancel = dialog.querySelector('[data-menu-delete-cancel]');
    opener.addEventListener('click', () => {
        if (typeof dialog.showModal === 'function') dialog.showModal();
        else dialog.setAttribute('open', '');
        cancel?.focus();
    });
    cancel?.addEventListener('click', () => {
        if (typeof dialog.close === 'function') dialog.close();
        else dialog.removeAttribute('open');
    });
    dialog.addEventListener('click', event => {
        if (event.target === dialog && typeof dialog.close === 'function') dialog.close();
    });
    dialog.addEventListener('close', () => opener.isConnected && opener.focus({ preventScroll: true }));
})();
