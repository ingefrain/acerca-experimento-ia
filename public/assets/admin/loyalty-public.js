(() => {
    const payload = document.getElementById('loyalty-celebration-events');
    const notice = document.querySelector('[data-loyalty-celebration]');
    if (!payload || !notice) return;
    // Server supplies pending rewards and rewards recently applied with a visit.
    // The notice guard prevents a second initialization in the same page load.
    if (notice.dataset.celebrated === 'true') return;
    let fresh;
    try {
        const data = JSON.parse(payload.textContent);
        fresh = data.events;
        if (!Array.isArray(fresh)) return;
    } catch { return; }
    if (!fresh.length) return;
    const trigger = document.querySelector('[data-open-rewards]');
    const close = notice.querySelector('[data-close-rewards]');
    if (!trigger || !close || typeof notice.showModal !== 'function') return;
    let previousFocus;
    const open = () => {
        if (notice.open) return;
        previousFocus = document.activeElement;
        notice.showModal();
        close.focus();
    };
    trigger.hidden = false;
    trigger.addEventListener('click', open);
    close.addEventListener('click', () => notice.close());
    notice.addEventListener('close', () => {
        const target = previousFocus && previousFocus !== document.body && previousFocus.isConnected ? previousFocus : trigger;
        target.focus();
    });
    notice.dataset.celebrated = 'true';
    open();
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    notice.classList.add('is-celebrating');
    const confetti = document.createElement('div');
    confetti.className = 'loyalty-confetti';
    confetti.setAttribute('aria-hidden', 'true');
    for (let index = 0; index < 36; index++) {
        const piece = document.createElement('i');
        piece.style.setProperty('--x', `${(index * 37) % 100}vw`);
        piece.style.setProperty('--delay', `${(index % 6) * 0.1}s`);
        piece.style.setProperty('--piece-color', ['#7C3AED', '#F59E0B', '#0284C7', '#EC4899'][index % 4]);
        confetti.appendChild(piece);
    }
    notice.appendChild(confetti);
    window.setTimeout(() => { confetti.remove(); notice.classList.remove('is-celebrating'); }, 2500);
})();
