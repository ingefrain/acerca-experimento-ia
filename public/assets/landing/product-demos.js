(() => {
    const root = document.querySelector('[data-product-demo]');
    if (!root) return;
    const result = root.querySelector('[data-demo-result]');
    const announce = (message, target = result) => { if (!target) return; target.hidden = false; target.textContent = message; };
    root.querySelector('[data-demo-reset]').addEventListener('click', () => location.reload());
    root.querySelectorAll('[data-demo-message]').forEach(button => button.addEventListener('click', () => {
        const target = button.closest('[data-demo-result-scope]')?.querySelector('[data-demo-result]') || result;
        announce(button.dataset.demoMessage, target);
    }));
    let visits = 3;
    const visitButton = root.querySelector('[data-simulate-visit]');
    const rewardDialog = root.querySelector('[data-demo-reward]');
    const confetti = root.querySelector('[data-demo-confetti]');
    let confettiTimer;
    const clearConfetti = () => { clearTimeout(confettiTimer); confetti?.replaceChildren(); };
    root.querySelector('[data-close-demo-reward]')?.addEventListener('click', () => rewardDialog.close());
    rewardDialog?.addEventListener('close', () => {
        clearConfetti();
        (visitButton.disabled ? root.querySelector('[data-demo-reset]') : visitButton).focus();
    });
    const celebrate = () => {
        if (!rewardDialog || rewardDialog.open) return;
        root.querySelector('[data-demo-reward-description]').textContent = 'Un café de cortesía por completar tu visita '+visits+'.';
        rewardDialog.showModal();
        clearConfetti();
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        for (let i = 0; i < 36; i++) {
            const piece = document.createElement('i');
            piece.style.setProperty('--x', ((i * 37) % 100)+'vw');
            piece.style.setProperty('--delay', ((i % 6) * .1)+'s');
            piece.style.setProperty('--piece-color', ['#7C3AED', '#F59E0B', '#0284C7', '#EC4899'][i % 4]);
            confetti.append(piece);
        }
        confettiTimer = setTimeout(clearConfetti, 2500);
    };
    visitButton?.addEventListener('click', () => {
        if (visits >= 8) return;
        visits += 1;
        const stamp = root.querySelector(`[data-stamp="${visits}"]`);
        stamp.classList.add('is-visited');
        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            stamp.classList.add('loyalty-stamp-in');
        }
        stamp.setAttribute('aria-label', `Visita ${visits} registrada${visits % 4 === 0 ? ', recompensa: Café de cortesía' : ''}`);
        root.querySelector('.loyalty-circles').setAttribute('aria-label', `${visits} de 8 visitas`);
        root.querySelector('[data-progress]').textContent = `${visits} / 8`;
        announce(visits % 4 === 0
            ? `¡Visita registrada! Se aplicó un café de cortesía con tu visita ${visits}. Entrega simulada.`
            : `¡Visita registrada! El establecimiento acreditó tu visita ${visits}. Entrega simulada.`);
        root.querySelector('[data-demo-visit-instructions]').textContent = 'El establecimiento acreditó tu visita. Tu tarjeta ya está actualizada.';
        window.LoyaltySound?.notify();
        if (visits === 4) root.querySelector('[data-demo-next-reward-copy]').textContent = 'Te faltan 4 visitas.';
        if (visits % 4 === 0) {
            root.querySelector('[data-demo-no-rewards]').hidden = true;
            const reward = document.createElement('article');
            reward.className = 'loyalty-reward-item';
            reward.innerHTML = `<span class="loyalty-item-icon" aria-hidden="true">★</span><div><strong>Café de cortesía</strong><p class="muted">Ciclo 1 · Visita ${visits}</p><span class="badge badge-inactive">Aplicada con tu visita</span></div>`;
            root.querySelector('[data-demo-earned-rewards]').append(reward);
        }
        if (visits === 8) {
            root.querySelector('[data-demo-next-reward]').hidden = true;
            const completed = document.createElement('p'); completed.className = 'loyalty-cycle-completed';
            completed.innerHTML = '<strong>¡Tarjeta completada!</strong> Tu próxima visita comenzará un nuevo ciclo.';
            root.querySelector('.loyalty-live-card').append(completed);
            visitButton.disabled = true; visitButton.textContent = 'Ciclo completado';
        }
        if (visits % 4 === 0) celebrate();
    });
    root.querySelectorAll('[data-category]').forEach(button => button.addEventListener('click', () => {
        root.querySelectorAll('[data-category]').forEach(item => item.setAttribute('aria-pressed', String(item === button)));
        root.querySelectorAll('[data-item-category]').forEach(item => { item.hidden = button.dataset.category !== 'Todos' && item.dataset.itemCategory !== button.dataset.category; });
    }));
    const destination = root.querySelector('[data-demo-destination]');
    destination?.addEventListener('change', () => {
        const link = root.querySelector('[data-open-destination]');
        const url = new URL(link.href);
        url.pathname = url.pathname.replace(/\/[^/]+$/, '/'+destination.value);
        link.href = url.href;
        root.querySelector('[data-destination-status]').textContent = 'Destino actualizado: '+destination.selectedOptions[0].textContent+'. El enlace de la tarjeta sigue siendo el mismo.';
    });
    const form = root.querySelector('[data-demo-booking]');
    if (!form) return;
    const slots = form.querySelector('[data-demo-slots]');
    const professionals = form.querySelector('[data-demo-professionals]');
    let selected = null;
    const availability = () => form.elements.service.value === 'barba'
        ? [{time:'11:00', staff:['Diego']}, {time:'16:00', staff:['Diego','Ana']}]
        : form.elements.day.value === 'hoy'
            ? [{time:'10:00', staff:['Ana']}, {time:'12:30', staff:['Diego','Ana']}]
            : [{time:'09:00', staff:['Diego']}, {time:'17:00', staff:['Diego','Ana']}];
    const renderSlots = () => {
        selected = null; slots.replaceChildren(); professionals.replaceChildren(); result.hidden = true;
        availability().forEach(slot => {
            const button = document.createElement('button');
            button.type = 'button'; button.textContent = slot.time; button.setAttribute('aria-pressed','false');
            button.addEventListener('click', () => {
                selected = slot; professionals.replaceChildren(); result.hidden = true;
                slots.querySelectorAll('button').forEach(item => item.setAttribute('aria-pressed', String(item === button)));
                if (slot.staff.length === 1) {
                    const note = document.createElement('p'); note.textContent = 'Profesional asignado: '+slot.staff[0]+'. No necesitas elegir.'; professionals.append(note);
                } else {
                    const label = document.createElement('label'); label.textContent = 'Profesional disponible';
                    const select = document.createElement('select'); select.name = 'staff';
                    slot.staff.forEach(name => { const option = document.createElement('option'); option.value = name; option.textContent = name; select.append(option); });
                    label.append(select); professionals.append(label);
                }
            });
            slots.append(button);
        });
    };
    form.elements.service.addEventListener('change', renderSlots);
    form.elements.day.addEventListener('change', renderSlots);
    form.addEventListener('submit', event => {
        event.preventDefault();
        if (!selected) { announce('Selecciona un horario disponible.'); return; }
        const staff = selected.staff.length === 1 ? selected.staff[0] : form.elements.staff.value;
        announce('Cita de ejemplo confirmada: '+form.elements.service.selectedOptions[0].textContent+', '+form.elements.day.selectedOptions[0].textContent.toLowerCase()+' a las '+selected.time+' con '+staff+'. No se creó una reserva real.');
    });
    renderSlots();
})();
