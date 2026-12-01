(() => {
    const form = document.querySelector('[data-menu-status-form]');
    const toggle = document.querySelector('[data-menu-status-toggle]');
    const feedback = document.querySelector('[data-menu-status-feedback]');
    const control = toggle?.closest('.menu-status-control');
    if (!form || !toggle || !feedback || !control) return;

    let busy = false;
    let clearMessageTimer;

    toggle.addEventListener('change', async () => {
        if (busy) return;

        const previous = !toggle.checked;
        busy = true;
        toggle.disabled = true;
        control.setAttribute('aria-busy', 'true');
        feedback.textContent = 'Guardando…';
        feedback.dataset.state = 'pending';
        window.clearTimeout(clearMessageTimer);

        try {
            const response = await fetch(form.action, {
                method: 'PATCH',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': form.querySelector('[name="_token"]')?.value ?? '',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ is_active: toggle.checked }),
            });
            if (!response.ok) throw new Error(`Status request failed (${response.status})`);

            const result = await response.json();
            if (result.ok !== true || typeof result.is_active !== 'boolean') throw new Error('Invalid status response');
            toggle.checked = result.is_active;
            toggle.setAttribute('aria-checked', String(result.is_active));
            feedback.textContent = 'Estado actualizado';
            feedback.dataset.state = 'success';
        } catch {
            toggle.checked = previous;
            toggle.setAttribute('aria-checked', String(previous));
            feedback.textContent = 'No se pudo actualizar el estado. Intenta de nuevo';
            feedback.dataset.state = 'error';
        } finally {
            busy = false;
            toggle.disabled = false;
            control.removeAttribute('aria-busy');
            clearMessageTimer = window.setTimeout(() => {
                if (feedback.dataset.state !== 'pending') {
                    feedback.textContent = 'Guardado automático';
                    feedback.dataset.state = '';
                }
            }, 3000);
        }
    });
})();
