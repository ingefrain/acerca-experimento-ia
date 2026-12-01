(() => {
    const form = document.querySelector('[data-booking-slots]');
    if (!form) return;
    const date = form.elements.date;
    const time = form.elements.time;
    const control = form.querySelector('[data-slot-control]');
    const message = form.querySelector('[data-slot-message]');
    const next = form.querySelector('[data-slot-continue]');
    const retry = form.querySelector('[data-slot-retry]');
    const region = form.querySelector('[data-slot-region]');
    let pending;
    function summary() {
        document.querySelector('[data-summary-date]').textContent = date.value.split('-').reverse().join('/');
        document.querySelector('[data-summary-time]').textContent = time.disabled ? '' : time.value;
    }
    async function refresh() {
        pending?.abort();
        const request = new AbortController();
        pending = request;
        time.replaceChildren();
        time.disabled = next.disabled = true;
        control.hidden = true;
        retry.hidden = true;
        summary();
        if (!date.value || !date.checkValidity()) {
            message.textContent = 'Selecciona una fecha dentro del periodo disponible.';
            region.setAttribute('aria-busy', 'false');
            return;
        }
        region.setAttribute('aria-busy', 'true');
        message.textContent = 'Consultando horarios…';
        const query = new URLSearchParams();
        for (const name of ['branch_id', 'service_id', 'date']) query.set(name, form.elements[name].value);
        try {
            const response = await fetch(`${form.dataset.url}?${query}`, {
                signal: request.signal, headers: {Accept: 'application/json'}, cache: 'no-store'
            });
            const data = await response.json();
            if (pending !== request) return;
            if (!response.ok || !Array.isArray(data.slots)) throw new Error('unavailable');
            for (const slot of data.slots) time.add(new Option(slot, slot));
            const available = data.slots.length > 0;
            control.hidden = !available;
            time.disabled = next.disabled = !available;
            message.textContent = available ? `${data.slots.length} horarios disponibles.` : 'No hay horarios disponibles para esta fecha. Prueba seleccionando otro día.';
            summary();
        } catch (error) {
            if (error.name === 'AbortError' || pending !== request) return;
            message.textContent = 'No pudimos consultar los horarios. Reintenta o selecciona otra fecha.';
            retry.hidden = false;
        } finally {
            if (pending === request) region.setAttribute('aria-busy', 'false');
        }
    }
    date.addEventListener('change', refresh);
    retry.addEventListener('click', refresh);
    time.addEventListener('change', summary);
})();
