(() => {
    const banner = document.getElementById('acerca-demo-banner');
    if (banner) {
        const resize = () => document.documentElement.style.setProperty('--acerca-demo-offset', banner.offsetHeight + 'px');
        resize(); if (typeof ResizeObserver === 'function') new ResizeObserver(resize).observe(banner);
    }
    const dialog = document.getElementById('acerca-demo-dialog');
    const button = document.getElementById('acerca-demo-continue');
    if (!dialog || !button || typeof dialog.showModal !== 'function') return;
    // Session cookie is shared between tabs; no identifier or persistent expiry.
    const key = 'acerca_demo_welcome';
    try {
        if (document.cookie.split(';').some(value => value.trim() === key + '=seen')) return;
        document.cookie = key + '=seen; Path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
        if (!document.cookie.split(';').some(value => value.trim() === key + '=seen')) return;
    } catch (_) { return; }
    // Keep only the banner if storage is blocked or another interaction is already underway.
    if (document.hidden || document.querySelector('dialog[open]')
        || ['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName)
        || [...document.querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=radio]),textarea')].some(field => field.value)) return;
    dialog.showModal();
    button.addEventListener('click', () => dialog.close());
})();
