(() => {
    const form = document.querySelector('[data-login-lockout-form]');
    const submit = form?.querySelector('[data-login-submit]');
    const secondsLabel = document.querySelector('[data-lockout-seconds]');
    const countdown = document.querySelector('[data-lockout-countdown]');
    const title = document.querySelector('[data-lockout-title]');
    const explanation = document.querySelector('[data-lockout-explanation]');
    if (!form || !submit || !secondsLabel || !countdown || !title || !explanation) return;

    let remaining = Math.max(0, Number.parseInt(submit.dataset.retryAfter || '0', 10) || 0);
    const deadline = Date.now() + remaining * 1000;

    const update = () => {
        remaining = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
        secondsLabel.textContent = String(remaining);
        submit.disabled = remaining > 0;
        countdown.hidden = remaining === 0;
        if (remaining === 0) {
            title.textContent = 'Ya puedes volver a intentarlo';
            explanation.hidden = true;
        }
    };

    update();
    if (remaining > 0) {
        const timer = window.setInterval(() => {
            remaining = Math.max(0, remaining - 1);
            update();
            if (remaining === 0) window.clearInterval(timer);
        }, 1000);
    }

    form.addEventListener('submit', event => {
        if (remaining > 0) {
            event.preventDefault();
            return;
        }

        submit.disabled = true;
    });
})();
