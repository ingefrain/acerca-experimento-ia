(() => {
    const form = document.getElementById('loyalty-program-form');
    if (!form) return;
    const rows = document.getElementById('loyalty-reward-fields');
    const template = document.getElementById('loyalty-reward-template');
    const preview = document.getElementById('loyalty-preview');
    const visits = document.getElementById('visits_required');
    const locked = form.dataset.locked === 'true';
    let nextIndex = rows.querySelectorAll('.loyalty-reward-row').length;

    const colorInput = document.querySelector('[name="primary_color"]');
    const picker = document.querySelector('[data-color-picker]');
    const colorSettings = document.querySelector('[data-color-settings]');
    const validColor = value => /^#[0-9a-f]{6}$/i.test(value);
    const syncColor = event => {
        if (event.target.name === 'color_preset' || event.target === picker) colorInput.value = event.target.value;
        if (!colorInput.value.trim()) picker.value = '#7A3CFF';
        else if (!validColor(colorInput.value)) return;
        else picker.value = colorInput.value;
        colorSettings.querySelectorAll('[name="color_preset"]').forEach(radio => { radio.checked = radio.value.toLowerCase() === colorInput.value.toLowerCase(); });
    };
    colorSettings.addEventListener('input', event => { syncColor(event); render(); });
    colorSettings.addEventListener('change', event => { syncColor(event); render(); });
    colorSettings.querySelector('[data-default-colors]').addEventListener('click', () => { colorInput.value = ''; syncColor({target:colorInput}); render(); });
    function render() {
        const total = Math.max(1, Math.min(100, Number(visits.value) || 1));
        const milestones = Array.from(rows.querySelectorAll('.loyalty-reward-row')).map(row => ({
            position: Number(row.querySelector('input[type="number"]').value),
            description: row.querySelector('input:not([type="number"])').value
        }));
        document.getElementById('loyalty-preview-name').textContent = document.getElementById('program_name').value || 'Tu programa';
        document.getElementById('loyalty-preview-count').textContent = '0 / ' + total;
        preview.style.setProperty('--loyalty-color', validColor(colorInput.value) ? colorInput.value : '#7A3CFF');
        preview.style.setProperty('--loyalty-surface', '#faf9fd');
        const circles = document.getElementById('loyalty-preview-circles');
        circles.replaceChildren();
        for (let position = 1; position <= total; position++) {
            const reward = milestones.find(row => row.position === position);
            const circle = document.createElement('span');
            circle.className = 'loyalty-circle' + (reward ? ' is-reward' : '');
            circle.textContent = reward ? '★' : String(position);
            circle.setAttribute('aria-label', 'Visita ' + position + (reward ? ': ' + reward.description : ''));
            circle.title = 'Visita ' + position;
            circles.append(circle);
        }
        const rewards = document.getElementById('loyalty-preview-rewards');
        rewards.replaceChildren();
        milestones.filter(row => row.position >= 1 && row.position <= total).sort((a, b) => a.position - b.position).forEach(row => {
            const item = document.createElement('li');
            item.textContent = 'Visita ' + row.position + ': ' + (row.description || 'Tu recompensa');
            rewards.append(item);
        });
        rows.querySelectorAll('input[type="number"]').forEach(input => { input.max = total; });
    }

    document.getElementById('loyalty-add-reward')?.addEventListener('click', () => {
        if (locked || rows.children.length >= 100) return;
        const fragment = template.content.cloneNode(true);
        const position = fragment.querySelector('[data-position]');
        const description = fragment.querySelector('[data-description]');
        position.name = 'milestones[' + nextIndex + '][position]';
        description.name = 'milestones[' + nextIndex + '][description]';
        position.id = 'reward_position_' + nextIndex;
        description.id = 'reward_description_' + nextIndex;
        position.previousElementSibling.htmlFor = position.id;
        description.previousElementSibling.htmlFor = description.id;
        nextIndex++;
        rows.append(fragment);
        position.focus();
        render();
    });
    rows.addEventListener('click', event => {
        const button = event.target.closest('[data-remove-reward]');
        if (button && !locked) { button.closest('.loyalty-reward-row').remove(); render(); }
    });
    form.addEventListener('input', render);
    form.addEventListener('change', render);
    render();
})();

// All corrections and confirmations still submit to the existing server workflow.
(() => {
    const dialog = document.getElementById('loyalty-void-confirmation');
    let opener;
    const open = target => {
        target.removeAttribute('open');
        if (typeof target.showModal === 'function') target.showModal();
        else target.setAttribute('open', '');
    };
    document.querySelectorAll('[data-void-open]').forEach(button => button.addEventListener('click', event => {
        if (!dialog) return;
        event.preventDefault();
        opener = button;
        open(dialog);
        document.getElementById('loyalty-void-reason')?.focus();
    }));
    dialog?.addEventListener('close', () => {
        const fallback = document.querySelector('.loyalty-void-history-action');
        (opener?.isConnected && !opener.closest('[hidden]') ? opener : fallback)?.focus({preventScroll:true});
    });
    document.querySelectorAll('.loyalty-operation-dialog [data-dialog-cancel]').forEach(button => button.addEventListener('click', event => {
        const target = button.closest('dialog');
        if (typeof target.close !== 'function') return;
        event.preventDefault();
        target.close();
    }));
    const recent = document.querySelector('[data-auto-open]');
    if (recent) {
        open(recent);
        recent.querySelector('[data-dialog-cancel]')?.focus();
        recent.addEventListener('close', () => document.querySelector('.loyalty-visit-action button')?.focus({preventScroll:true}));
    }
    const undo = document.querySelector('[data-loyalty-undo]');
    if (undo) {
        const hide = () => {
            if (undo.contains(document.activeElement)) undo.addEventListener('focusout', hide, {once:true});
            else undo.hidden = true;
        };
        const celebration = document.getElementById('loyalty-celebration');
        const start = () => window.setTimeout(hide, 20000);
        if (celebration) celebration.addEventListener('close', start, {once:true});
        else start();
    }
})();

// Presentation only: the server emits this feedback after a committed new visit.
(() => {
    const card = document.querySelector('[data-loyalty-card]');
    if (!card) return;
    const stamp = card.querySelector('[data-new-visit]');
    const dialog = document.getElementById('loyalty-celebration');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    if (stamp && !reducedMotion.matches) stamp.classList.add('loyalty-stamp-in');
    if (!dialog) return;
    const visitButton = card.querySelector('button[type="submit"]');
    dialog.addEventListener('close', () => visitButton?.focus({preventScroll:true}));
    // Native dialog provides focus trapping, Escape and an explicit Continue button.
    if (typeof dialog.showModal === 'function') dialog.showModal();
    else dialog.setAttribute('open', '');
    if (dialog.dataset.completed !== 'true' || reducedMotion.matches) return;
    const confetti = document.createElement('div');
    confetti.className = 'loyalty-confetti';
    confetti.setAttribute('aria-hidden', 'true');
    const colors = ['#7C3AED', '#C49A2B', '#DB2777', '#0284C7'];
    for (let index = 0; index < 28; index++) {
        const piece = document.createElement('i');
        piece.style.setProperty('--x', `${Math.random() * 100}%`);
        piece.style.setProperty('--delay', `${Math.random() * .25}s`);
        piece.style.setProperty('--piece-color', colors[index % colors.length]);
        confetti.append(piece);
    }
    // Confetti shares the dialog's top layer and never captures input.
    dialog.append(confetti);
    const stop = () => confetti.remove();
    dialog.addEventListener('close', stop, {once:true});
    reducedMotion.addEventListener('change', stop, {once:true});
    window.setTimeout(stop, 2000);
})();
(() => {
    const dialog = document.getElementById('loyalty-state-confirmation');
    document.querySelectorAll('[data-state-open]').forEach(button => {
        button.addEventListener('click', event => {
            if (!dialog || typeof dialog.showModal !== 'function') return;
            event.preventDefault();
            dialog.showModal();
            dialog.querySelector('[data-dialog-cancel]')?.focus();
        });
        dialog?.addEventListener('close', () => button.focus({preventScroll:true}));
    });
})();

(() => {
    const form = document.getElementById('loyalty-customer-search');
    if (!form) return;
    const input = document.getElementById('q');
    const results = document.getElementById('loyalty-suggestions');
    const status = document.getElementById('loyalty-search-status');
    const registration = document.getElementById('loyalty-registration');
    let timer, controller, generation = 0;
    const phoneField = document.getElementById('customer_phone');
    registration?.addEventListener('toggle', () => {
        if (registration.open) document.getElementById('customer_name')?.focus();
    });
    input.addEventListener('input', () => {
        window.clearTimeout(timer);
        controller?.abort();
        const requestGeneration = ++generation;
        results.replaceChildren(); results.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        if (registration) { registration.hidden = true; registration.open = false; }
        if (!input.value.trim()) { status.textContent = ''; return; }
        timer = window.setTimeout(async () => {
            controller = new AbortController();
            const url = new URL(form.dataset.suggestionsUrl, window.location.href);
            url.searchParams.set('q', input.value.trim());
            try {
                const response = await fetch(url, {signal:controller.signal, credentials:'same-origin', headers:{Accept:'application/json'}});
                if (!response.ok) throw new Error('search');
                const data = await response.json();
                if (requestGeneration !== generation) return;
                data.customers.forEach(customer => {
                    const link = document.createElement('a');
                    link.className = 'loyalty-customer-row'; link.href = customer.url;
                    const text = document.createElement('div');
                    const name = document.createElement('strong'); name.textContent = customer.name;
                    const phone = document.createElement('span'); phone.className = 'table-secondary';
                    phone.textContent = customer.phone + (customer.is_active ? '' : ' · Inactivo: abrir para reactivar');
                    text.append(name, phone); link.append(text); results.append(link);
                });
                results.hidden = !data.customers.length;
                input.setAttribute('aria-expanded', String(!!data.customers.length));
                status.textContent = data.customers.length ? data.customers.length + ' clientes encontrados.' : (data.can_create ? 'Teléfono nuevo. Puedes registrar al cliente.' : 'Sin coincidencias. Introduce un teléfono mexicano de diez dígitos.');
                if (registration) {
                    registration.hidden = !data.can_create;
                    if (data.can_create && phoneField) phoneField.value = input.value.trim();
                }
            } catch (error) {
                if (error.name !== 'AbortError' && requestGeneration === generation) status.textContent = 'No pudimos completar la búsqueda. Pulsa Buscar o Enter para consultar.';
            }
        }, 150);
    });
    input.addEventListener('keydown', event => {
        if (event.key === 'ArrowDown' && !results.hidden) { event.preventDefault(); results.querySelector('a')?.focus(); }
        if (event.key === 'Escape') { results.hidden = true; input.setAttribute('aria-expanded', 'false'); }
    });
    results.addEventListener('keydown', event => {
        const links = Array.from(results.querySelectorAll('a'));
        const index = links.indexOf(event.target);
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const next = index + (event.key === 'ArrowDown' ? 1 : -1);
            (links[next] || input).focus();
        }
        if (event.key === 'Escape') { results.hidden = true; input.setAttribute('aria-expanded', 'false'); input.focus(); }
    });
})();

// Sharing only; mutations remain authenticated server POSTs.
(() => {
    const dialog = document.getElementById('loyalty-share');
    if (!dialog) return;
    let opener;
    const open = () => {
        if (typeof dialog.showModal === 'function') dialog.showModal();
        else dialog.setAttribute('open', '');
        dialog.querySelector('[data-dialog-cancel]')?.focus({preventScroll:true});
        dialog.scrollTop = 0;
    };
    document.querySelectorAll('[data-loyalty-share-open]').forEach(button => button.addEventListener('click', event => {
        event.preventDefault(); opener = button; open();
    }));
    dialog.addEventListener('close', () => (opener || document.querySelector('[data-loyalty-share-open]'))?.focus({preventScroll:true}));
    if (dialog.hasAttribute('data-share-auto-open')) open();
    const input = document.getElementById('loyalty-public-url');
    const status = dialog.querySelector('.loyalty-share-status');
    dialog.querySelector('[data-loyalty-copy]')?.addEventListener('click', async () => {
        try {
            if (!navigator.clipboard?.writeText) throw new Error('clipboard unavailable');
            await navigator.clipboard.writeText(input.value);
            status.textContent = 'Enlace copiado.';
        } catch {
            input.focus(); input.select();
            status.textContent = 'Seleccionamos el enlace. Usa Copiar en tu dispositivo.';
        }
    });
    const share = dialog.querySelector('[data-loyalty-native-share]');
    if (share && typeof navigator.share === 'function') {
        share.hidden = false;
        share.addEventListener('click', async () => {
            try {
                await navigator.share({title:'Mi tarjeta de fidelización',url:input.value});
                status.textContent = 'Enlace compartido.';
            } catch (error) {
                if (error.name !== 'AbortError') status.textContent = 'No se pudo compartir. Puedes copiar el enlace.';
            }
        });
    }
})();

// Keep the native file input over the drop zone: keyboard, picker and drop
// all use the same field and the existing server-side upload validation.
(() => {
    const zone = document.querySelector('[data-logo-dropzone]');
    if (!zone) return;
    const input = zone.querySelector('input[type=file]');
    const status = document.querySelector('[data-logo-selection]');
    ['dragenter', 'dragover'].forEach(name => zone.addEventListener(name, () => zone.classList.add('is-dragging')));
    ['dragleave', 'drop', 'dragend'].forEach(name => zone.addEventListener(name, () => zone.classList.remove('is-dragging')));
    input.addEventListener('change', () => {
        const file = input.files[0];
        status.textContent = file ? file.name + ' · Pulsa Guardar logo para aplicar.' : 'Sin imagen seleccionada.';
        if (file) {
            const remove = input.form.querySelector('[name=remove_logo]');
            if (remove) remove.checked = false;
        }
    });
})();
