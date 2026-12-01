(() => {
  'use strict';
  const script = document.querySelector('script[data-presence]');
  if (!script) return;
  const endpoint = script.dataset.endpoint;
  let ticket = script.dataset.ticket, busy = false, stopped = false, lastInteraction = Date.now();
  // Timestamp only: no browser identifier or browsing history in localStorage.
  const key = 'acerca-presence:' + endpoint;
  async function send() {
    if (document.hidden || busy || stopped || Date.now() - lastInteraction > 300000) return;
    busy = true;
    try {
      const run = async () => {
        if (document.hidden) return;
        try {
          const last = Number(localStorage.getItem(key));
          if (last > Date.now() - 25000 && last <= Date.now()) return;
        } catch (_) { /* Cookie session still deduplicates on server. */ }
        const response = await fetch(endpoint, {method: 'POST', credentials: 'same-origin', cache: 'no-store',
          headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': script.dataset.csrf},
          body: JSON.stringify({ticket}), signal: AbortSignal.timeout(8000)});
        if ([401,403,419].includes(response.status) || response.redirected) { stopped = true; return; }
        if (!response.ok) return;
        const data = await response.json();
        if (typeof data.ticket !== 'string') return;
        ticket = data.ticket;
        try { localStorage.setItem(key, String(Date.now())); } catch (_) {}
      };
      if (navigator.locks?.request) await navigator.locks.request(key, {ifAvailable: true}, lock => lock ? run() : undefined);
      else await run();
    } catch (_) { /* No retries in a tight loop. */ }
    finally { busy = false; }
  }
  for (const event of ['pointerdown','keydown','touchstart','scroll']) document.addEventListener(event, () => { lastInteraction = Date.now(); }, {passive:true});
  document.addEventListener('visibilitychange', () => { if (!document.hidden) { lastInteraction = Date.now(); send(); } });
  window.addEventListener('pagehide', () => { try { localStorage.removeItem(key); } catch (_) {} });
  setInterval(send, 30000);
  send();
})();
