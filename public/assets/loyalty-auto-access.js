(() => {
    const form = document.querySelector('[data-auto-access]');
    if (!form || !form.requestSubmit) return;
    const message = form.querySelector('[data-auto-access-message]');
    const button = form.querySelector('button[type="submit"]');
    let remaining = 10, stopped = false;
    const stop = () => { stopped = true; clearInterval(timer); };
    // One native POST only; neither a timeout nor an unknown response retries it.
    form.addEventListener('submit', event => {
        if (!event.defaultPrevented) { stop(); message.textContent = 'Completando acceso…'; }
    });
    const timer = setInterval(() => {
        if (stopped || document.hidden) return;
        if (!navigator.onLine) { message.textContent = 'Sin conexión. Continuaremos cuando vuelva la conexión.'; return; }
        if (button.disabled) { stop(); return; }
        remaining -= 1;
        message.textContent = `Continuaremos automáticamente en ${remaining} segundos.`;
        if (remaining <= 0) { stop(); form.requestSubmit(button); }
    }, 1000);
    window.addEventListener('pagehide', stop, {once: true});
})();
