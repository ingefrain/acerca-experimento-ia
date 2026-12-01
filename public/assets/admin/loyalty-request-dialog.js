(() => {
    const dialog = document.querySelector('[data-request-dialog]');
    if (!dialog || !dialog.showModal || dialog.dataset.ready) return;
    dialog.dataset.ready = '1';
    const content = dialog.querySelector('[data-request-content]');
    const message = dialog.querySelector('[data-request-message]');
    const next = dialog.querySelector('[data-request-next]');
    const close = dialog.querySelector('[data-request-close]');
    const queue = [], known = new Set();
    let previousFocus, previousOverflow, restoreOverflowOverride = null, controller, timeout, retry, stopped = false;
    const busy = () => Boolean(dialog.querySelector('form[aria-busy="true"]'));
    const blocked = () => document.hidden || document.querySelector('dialog[open], .request-card details[open], form[aria-busy="true"], [data-inbox-confirmation]') ||
        document.activeElement?.matches('input, select, textarea');
    const updateNext = () => { next.hidden = queue.length === 0; };
    async function load(item) {
        controller?.abort(); clearTimeout(timeout);
        const current = new AbortController(); controller = current;
        content.replaceChildren(); message.textContent = 'Cargando solicitud…'; updateNext();
        close.focus({preventScroll:true});
        timeout = setTimeout(() => current.abort(), 10000);
        try {
            const url = new URL(dialog.dataset[item.kind + 'Url'], location.href);
            if (url.origin !== location.origin) throw new Error('Invalid origin');
            url.searchParams.set('_detail', String(item.id));
            const response = await fetch(url, {headers:{Accept:'application/json'},credentials:'same-origin',cache:'no-store',signal:current.signal});
            if (controller !== current || !dialog.open || stopped) return;
            if (!response.ok || response.redirected) throw new Error('Unavailable');
            const data = await response.json();
            if (controller !== current || !dialog.open || stopped) return;
            if (typeof data.html !== 'string') throw new Error('Invalid response');
            content.innerHTML = data.html;
            message.textContent = item.kind === 'visits' ? 'Solicitud de visita pendiente' : 'Vinculación pendiente de confirmación presencial';
            document.dispatchEvent(new CustomEvent('loyalty:inbox-updated'));
        } catch {
            if (controller === current && dialog.open && !stopped) message.textContent = 'No se pudo abrir. Puede haberse resuelto, vencido o cambiado tu sesión. Consulta la bandeja antes de actuar.';
        } finally { if (controller === current) clearTimeout(timeout); }
    }
    function pump() {
        clearTimeout(retry);
        if (stopped || !queue.length || dialog.open) return;
        if (document.hidden) return;
        const qrDialog = document.querySelector('[data-portal-qr-dialog]');
        const openDialogs = [...document.querySelectorAll('dialog[open]')];
        if (qrDialog?.open && openDialogs.length === 1) {
            restoreOverflowOverride = qrDialog.dataset.previousOverflow ?? '';
            qrDialog.dataset.handingOff = '1';
            qrDialog.close();
        }
        if (blocked()) { if (!document.hidden) retry = setTimeout(pump, 1000); return; }
        previousFocus = document.activeElement;
        previousOverflow = restoreOverflowOverride ?? document.documentElement.style.overflow;
        restoreOverflowOverride = null;
        document.documentElement.style.overflow = 'hidden';
        dialog.showModal(); close.focus({preventScroll:true});
        load(queue.shift());
    }
    document.addEventListener('loyalty:requests-arrived', event => {
        if (!Array.isArray(event.detail)) return;
        event.detail.forEach(item => {
            if (!['visits','bindings'].includes(item.kind) || !Number.isSafeInteger(item.id) || item.id < 1 || !dialog.dataset[item.kind+'Url']) return;
            const key = item.kind+':'+item.id;
            if (!known.has(key)) { known.add(key); queue.push(item); }
        });
        updateNext(); pump();
    });
    next.addEventListener('click', () => { if (!busy() && queue.length) load(queue.shift()); });
    close.addEventListener('click', () => { if (!busy()) dialog.close(); });
    dialog.addEventListener('cancel', event => { if (busy()) event.preventDefault(); });
    dialog.addEventListener('close', () => {
        controller?.abort(); controller = null; clearTimeout(timeout); clearTimeout(retry);
        queue.length = 0; content.replaceChildren();
        document.documentElement.style.overflow = previousOverflow;
        if (previousFocus?.isConnected) previousFocus.focus({preventScroll:true});
    });
    dialog.addEventListener('keydown', event => {
        if (event.key !== 'Tab') return;
        const items = [...dialog.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), summary')].filter(el => !el.closest('[hidden]') && el.getClientRects().length);
        const first = items[0], last = items[items.length-1];
        if (!first) { event.preventDefault(); return; }
        if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
        else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    });
    document.addEventListener('visibilitychange', () => { if (!document.hidden) pump(); });
    window.addEventListener('pagehide', () => { stopped = true; controller?.abort(); clearTimeout(timeout); clearTimeout(retry); });
})();
