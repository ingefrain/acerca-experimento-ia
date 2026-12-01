(() => {
    if (window.LoyaltySound) return;
    const scope = document.currentScript?.dataset.soundScope;
    if (!scope) return;
    const key = 'acerca:loyalty:sound:' + scope;
    const switches = [...document.querySelectorAll('[data-loyalty-sound]')];
    const statuses = [...document.querySelectorAll('[data-sound-status]')];
    const Audio = window.AudioContext || window.webkitAudioContext;
    let enabled = false, context, last = -Infinity, disposed = false;
    try { enabled = localStorage.getItem(key) === '1'; } catch {}
    const persist = () => { try { localStorage.setItem(key, enabled ? '1' : '0'); } catch {} };
    const render = () => {
        switches.forEach(button => { button.setAttribute(button.hasAttribute?.('data-sound-preview') ? 'aria-pressed' : 'aria-checked', String(enabled && context?.state === 'running')); button.disabled = !Audio; if (button.hasAttribute?.('data-sound-preview')) { const label = enabled && context?.state === 'running' ? 'Desactivar sonido' : 'Activar y probar sonido'; button.setAttribute('aria-label', label); button.setAttribute('title', label); } });
        const text = !Audio ? 'Este navegador no permite sonido.' : !enabled ? 'Desactivado. Sólo para este navegador.' : context?.state === 'running'
            ? 'Activado. Sonará con esta página visible; depende del volumen del dispositivo.'
            : 'Preferencia activada. Toca esta página para habilitar el audio.';
        statuses.forEach(status => { status.textContent = text; });
    };
    const prepare = () => {
        if (!Audio || disposed) return;
        try { context ||= new Audio(); context.onstatechange = render; } catch { enabled = false; persist(); }
    };
    const unlock = async () => {
        if (!enabled || disposed) return;
        prepare();
        try { if (context?.state === 'suspended') await context.resume(); } catch {}
        if (context?.state !== 'running') { enabled = false; persist(); }
        render();
    };
    const notify = (preview = false) => {
        if (!enabled || disposed || document.hidden || context?.state !== 'running' || (!preview && Date.now() - last < 5000)) return;
        try {
            const oscillator = context.createOscillator(), volume = context.createGain(), now = context.currentTime;
            // Two clear notes with a short silent gap; no overlapping peaks or external audio.
            oscillator.type = 'triangle';
            oscillator.frequency.setValueAtTime(784, now);
            oscillator.frequency.setValueAtTime(1046.5, now + .24);
            volume.gain.setValueAtTime(0, now);
            volume.gain.linearRampToValueAtTime(.22, now + .015);
            volume.gain.linearRampToValueAtTime(0, now + .20);
            volume.gain.setValueAtTime(0, now + .24);
            volume.gain.linearRampToValueAtTime(.22, now + .255);
            volume.gain.linearRampToValueAtTime(0, now + .55);
            oscillator.connect(volume); volume.connect(context.destination);
            oscillator.onended = () => { oscillator.disconnect(); volume.disconnect(); };
            oscillator.start(now); oscillator.stop(now + .57); last = Date.now();
        } catch { enabled = false; persist(); render(); } // Audio failure must not affect the workflow.
    };
    switches.forEach(button => button.addEventListener('click', async event => {
        if (!event.isTrusted || !Audio) return;
        enabled = button.hasAttribute?.('data-sound-preview') ? !(enabled && context?.state === 'running') : !enabled; persist();
        if (enabled) { await unlock(); notify(true); }
        else { try { await context?.suspend(); } catch {} render(); }
    }));
    const gesture = event => { if (event.isTrusted && !event.target.closest?.('[data-loyalty-sound]')) unlock(); };
    document.addEventListener('pointerdown', gesture);
    document.addEventListener('keydown', gesture);
    window.addEventListener('storage', event => { if (event.key === key) { enabled = event.newValue === '1'; render(); } });
    window.addEventListener('pagehide', () => { disposed = true; context?.close().catch(() => {}); });
    window.addEventListener('pageshow', event => {
        if (!event.persisted) return;
        disposed = false; context = undefined;
        if (enabled) prepare();
        render();
    });
    if (!Audio) { enabled = false; persist(); }
    if (enabled) prepare();
    window.LoyaltySound = {notify};
    render();
})();
