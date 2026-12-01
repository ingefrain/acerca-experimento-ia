(() => {
    const root = document.querySelector('[data-consumer-poll]');
    if (!root || root.dataset.pollReady) return;
    root.dataset.pollReady = '1';
    const notice = root.querySelector('[data-consumer-notice]');
    const normal = 15000;
    let timer, deadline, navigation, flight = null, failures = 0, stopped = false, terminal = false, queued = false;
    const messages = root.dataset.pollKind === 'visit'
        ? {approved: '¡Visita registrada!', rejected: 'Tu visita no fue autorizada. Consulta al personal.', expired: 'Tu solicitud de visita venció. Puedes consultar al personal o solicitar otra.'}
        : {authorized: '¡Acceso autorizado!', rejected: 'Tu solicitud no fue autorizada. Consulta al personal.', expired: 'Tu solicitud de acceso venció. Puedes iniciar otra solicitud.', consumed: 'Tu acceso está listo.'};
    const say = text => { notice.textContent = text; notice.hidden = false; };
    const schedule = () => {
        clearTimeout(timer);
        if (!stopped && !terminal && !document.hidden) timer = setTimeout(refresh, Math.min(normal * 2 ** failures, 120000));
    };
    async function refresh() {
        clearTimeout(timer);
        if (stopped || terminal || document.hidden) return;
        if (flight) { queued = true; return; }
        const controller = new AbortController(); flight = controller;
        deadline = setTimeout(() => controller.abort(), 10000);
        try {
            const url = new URL(root.dataset.pollUrl, location.href); url.searchParams.set('_poll', '1');
            const response = await fetch(url, {headers: {Accept: 'application/json'}, credentials: 'same-origin', cache: 'no-store', signal: controller.signal});
            if (stopped || document.hidden) return;
            if (response.redirected || [401,403,404,419].includes(response.status)) {
                terminal = true; say('No podemos consultar este acceso. Consulta al personal del establecimiento.'); return;
            }
            if (!response.ok) throw new Error('Unavailable');
            const data = await response.json();
            if (String(data.id) !== root.dataset.pollId || !['pending', ...Object.keys(messages)].includes(data.status)) throw new Error('Invalid status');
            if (stopped || document.hidden) return;
            failures = 0;
            if (data.status === 'pending') { notice.hidden = true; return; }
            terminal = true; say(messages[data.status]);
            window.LoyaltySound?.notify();
            root.querySelectorAll('[data-consumer-wait]').forEach(item => { item.hidden = true; });
            if (['rejected', 'expired'].includes(data.status)) {
                const retry = root.querySelector('[data-consumer-retry]');
                if (retry) retry.hidden = false;
                return; // No card reload or new celebration for a rejection/expiration.
            }
            // A fresh GET renders the complete server card, or the existing secure redemption form.
            // No automatic POST: an uncertain redemption response must never be blindly repeated.
            navigation = setTimeout(() => { if (!stopped && !document.hidden) location.replace(root.dataset.pollUrl); }, 1200);
        } catch {
            if (!stopped && !document.hidden) { failures++; say('No pudimos actualizar. Reintentaremos automáticamente cuando sea posible.'); }
        } finally {
            clearTimeout(deadline); flight = null;
            if (queued && !terminal && !stopped && !document.hidden) { queued = false; refresh(); } else { queued = false; schedule(); }
        }
    }
    document.addEventListener('visibilitychange', () => {
        clearTimeout(timer);
        if (document.hidden) { queued = false; flight?.abort(); }
        else if (terminal) { if (navigation) location.replace(root.dataset.pollUrl); }
        else refresh();
    });
    window.addEventListener('online', () => { if (!terminal) refresh(); });
    window.addEventListener('pagehide', () => { stopped = true; queued = false; clearTimeout(timer); clearTimeout(deadline); clearTimeout(navigation); flight?.abort(); });
    schedule();
})();
