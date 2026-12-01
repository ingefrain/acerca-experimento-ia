(() => {
    document.addEventListener('submit', async event => {
        const form = event.target;
        if (!form.matches('[data-agenda-toggle]') || event.defaultPrevented) return;
        event.preventDefault();
        const button = form.querySelector('[role="switch"]');
        if (button.disabled) return;
        const message = form.querySelector('[data-toggle-message]');
        const confirmation = form.querySelector('[data-staff-confirm]');
        if (button.getAttribute('aria-checked') === 'true' && !confirmation && !window.confirm('¿Desactivar este servicio?')) return;
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        message.hidden = false;
        message.textContent = 'Guardando estado…';
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 15000);
        try {
            const response = await fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin', signal: controller.signal, headers: { Accept: 'application/json' } });
            const data = await response.json().catch(() => null);
            if (!response.ok) {
                if ([403, 419, 422].includes(response.status)) {
                    message.textContent = response.status === 419 ? 'Tu sesión ha caducado. Recarga la página para continuar.' : response.status === 403 ? 'No tienes permiso para cambiar este estado.' : Object.values(data?.errors || {}).flat().join(' ') || 'No se pudo cambiar el estado. Revisa los datos y vuelve a intentarlo.';
                    button.disabled = response.status === 419;
                    return;
                }
                throw new Error('Uncertain result');
            }
            if (typeof data?.is_active !== 'boolean') throw new Error('Invalid response');
            button.setAttribute('aria-checked', String(data.is_active));
            message.textContent = data.message;
            // Reload saved configuration and progress only after server confirmation.
            window.location.reload();
        } catch (_) {
            message.textContent = 'No pudimos confirmar el cambio. Recarga la página para consultar el estado guardado antes de intentarlo de nuevo.';
        } finally {
            clearTimeout(timeout);
            button.removeAttribute('aria-busy');
            if (confirmation) confirmation.value = '0';
        }
    });
})();
