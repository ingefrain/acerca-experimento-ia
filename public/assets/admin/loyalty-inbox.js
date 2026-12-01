(() => {
    const root = document.querySelector('[data-loyalty-inbox]');
    if (!root || root.dataset.pollingReady) return;
    root.dataset.pollingReady = '1';
    const list = root.querySelector('[data-inbox-list]');
    const manual = root.querySelector('[data-inbox-refresh]');
    const message = root.querySelector('[data-inbox-status]');
    const count = root.querySelector('[data-inbox-count]');
    const countsOnly = root.dataset.inboxMode === 'counts';
    const active = () => true; // Clients continue polling even when their QR dialog is closed.
    const notices = [...root.querySelectorAll('[data-inbox-notice]')];
    let noticeTimer, hideTimer;
    let seen = null;
    const validIds = data => data && ['visits', 'bindings'].every(kind => Array.isArray(data[kind]) && data[kind].every(id => Number.isSafeInteger(id) && id > 0));
    if (notices.length) {
        try { const initial = JSON.parse(notices[0].dataset.pendingIds); if (validIds(initial)) seen = Object.fromEntries(Object.entries(initial).map(([kind, ids]) => [kind, new Set(ids)])); } catch {}
    }
    const notify = ids => {
        if (!validIds(ids)) throw new Error('Invalid pending identifiers');
        document.querySelectorAll('[data-loyalty-badge]').forEach(badge => {
            const n = ids[badge.dataset.loyaltyBadge]?.length ?? 0;
            badge.textContent = String(n); badge.classList.toggle('is-zero', n === 0);
            badge.setAttribute('aria-label', `${n} pendientes`);
        });
        if (!seen) { seen = {visits: new Set(ids.visits), bindings: new Set(ids.bindings)}; return; }
        const incoming = ['visits', 'bindings'].flatMap(kind => ids[kind].filter(id => !seen[kind].has(id)).map(id => ({kind, id})));
        const added = {visits: ids.visits.some(id => !seen.visits.has(id)), bindings: ids.bindings.some(id => !seen.bindings.has(id))};
        ids.visits.forEach(id => seen.visits.add(id)); ids.bindings.forEach(id => seen.bindings.add(id));
        if (!added.visits && !added.bindings) return;
        window.LoyaltySound?.notify();
        document.dispatchEvent(new CustomEvent('loyalty:requests-arrived', {detail: incoming}));
        clearTimeout(noticeTimer); clearTimeout(hideTimer);
        const text = [added.visits ? 'Nueva solicitud de visita' : '', added.bindings ? 'Nuevo cliente esperando autorización' : ''].filter(Boolean).join(' · ');
        notices.forEach(notice => {
            notice.classList.remove('is-leaving'); notice.hidden = false;
            notice.querySelector('[data-notice-message]').textContent = text;
            const visits = notice.querySelector('[data-notice-visits]'), bindings = notice.querySelector('[data-notice-bindings]');
            if (visits) { visits.hidden = !added.visits; visits.textContent = `Ver visitas (${ids.visits.length})`; }
            if (bindings) { bindings.hidden = !added.bindings; bindings.textContent = `Ver vinculaciones (${ids.bindings.length})`; }
        });
        noticeTimer = setTimeout(() => {
            notices.forEach(notice => notice.classList.add('is-leaving'));
            hideTimer = setTimeout(() => notices.forEach(notice => { notice.hidden = true; }), 200);
        }, 8000);
    };
    const normal = 15000;
    let lastMarkup, timer, deadline, flight = null, failures = 0, queued = false, stopped = false, terminal = false;
    const listeners = [];
    const listen = (target, type, handler, options) => {
        target.addEventListener(type, handler, options);
        listeners.push(() => target.removeEventListener(type, handler, options));
    };
    const say = text => {
        if (message.textContent !== text) message.textContent = text;
        if (countsOnly) root.querySelectorAll('[data-inbox-status]').forEach(item => { if (item.textContent !== text) item.textContent = text; });
    };
    const locked = () => Boolean(document.querySelector('[data-request-dialog][open]')) || !countsOnly && Boolean(root.querySelector('details[open], [data-inbox-confirmation], form[aria-busy="true"]') ||
        (list.contains(document.activeElement) && document.activeElement.matches('input, select, textarea, button')));
    const schedule = (delay = normal) => {
        clearTimeout(timer);
        if (!stopped && !terminal && !document.hidden && active()) timer = setTimeout(() => refresh(), delay);
    };
    async function refresh(immediate = false) {
        clearTimeout(timer);
        if (stopped || terminal || document.hidden || !active()) return;
        if (flight) { queued ||= immediate; return; }
        const controller = new AbortController();
        flight = controller;
        manual?.setAttribute('aria-busy', 'true');
        if (!countsOnly) say('Actualizando solicitudes…');
        deadline = setTimeout(() => controller.abort(), 10000);
        try {
            const url = new URL(root.dataset.inboxUrl || location.href, location.href);
            url.searchParams.set('_poll', '1');
            const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store', signal: controller.signal });
            if (stopped || document.hidden || !active()) return;
            if ([401, 403, 419].includes(response.status) || response.redirected) {
                terminal = true;
                say('Tu sesión o permisos cambiaron. Vuelve a abrir la bandeja para continuar.');
                return;
            }
            if (!response.ok) throw new Error('Unavailable');
            const data = await response.json();
            if ((!countsOnly && typeof data.html !== 'string') || !Number.isInteger(data.count) || (countsOnly && (!Number.isInteger(data.visits) || !Number.isInteger(data.bindings)))) throw new Error('Invalid response');
            failures = 0;
            if (stopped || document.hidden || !active()) return;
            notify(data.pending_ids);
            if (count) count.textContent = String(data.count);
            if (locked()) { say('Hay una confirmación abierta. Los contadores están actualizados; conservamos tu formulario.'); return; }
            // Compare server markup, not DOM modified by form initialization.
            if (!countsOnly && lastMarkup !== data.html) {
                const x = window.scrollX, y = window.scrollY;
                list.innerHTML = data.html;
                lastMarkup = data.html;
                document.dispatchEvent(new CustomEvent('loyalty:inbox-updated'));
                window.scrollTo(x, y);
            }
            if (count) count.textContent = String(data.count);
            say(countsOnly ? '' : 'Actualizado. Próxima consulta en 15 segundos.');
        } catch {
            if (!stopped && !document.hidden && active()) {
                failures++;
                say(countsOnly ? 'No se pudo consultar. Reintentaremos automáticamente; puedes cerrar y volver a abrir el QR.' : 'No se pudo actualizar. Conservamos la lista; reintentaremos automáticamente. Puedes usar Actualizar.');
            }
        } finally {
            clearTimeout(deadline);
            flight = null;
            manual?.removeAttribute('aria-busy');
            if (queued && !stopped && !document.hidden && !terminal) {
                queued = false; refresh(true);
            } else schedule(Math.min(normal * 2 ** failures, 120000));
        }
    }
    if (manual) listen(manual, 'click', event => {
        if (terminal) return; // Native link restores authentication and current context.
        event.preventDefault(); refresh(true);
    });
    listen(root, 'loyalty:qr-open', () => refresh(true));
    listen(root, 'loyalty:qr-close', () => schedule());
    listen(document, 'visibilitychange', () => {
        clearTimeout(timer);
        if (document.hidden) { queued = false; flight?.abort(); }
        else refresh(true);
    });
    listen(root, 'toggle', event => { if (!event.target.open && !locked()) refresh(true); }, true);
    listen(window, 'online', () => refresh(true));
    listen(window, 'pagehide', () => {
        stopped = true; queued = false;
        clearTimeout(timer); clearTimeout(deadline); clearTimeout(noticeTimer); clearTimeout(hideTimer); flight?.abort();
        listeners.forEach(remove => remove());
    });
    // A restored page needs fresh server state, never a replayed POST.
    window.addEventListener('pageshow', event => { if (event.persisted) location.replace(location.href); });
    schedule();
})();
