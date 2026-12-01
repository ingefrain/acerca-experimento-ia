(() => {
    const root = document.querySelector('[data-agenda-setup]');
    if (!root) return;
    const assistant = root.querySelector('#agenda-assistant-dialog');
    root.querySelector('[data-open-agenda-assistant]')?.addEventListener('click', () => {
        if (assistant && !assistant.open) assistant.showModal();
    });
    root.querySelector('[data-close-agenda-assistant]')?.addEventListener('click', () => assistant.close());
    root.addEventListener('click', event => {
        const action = event.target.closest('[data-agenda-assistant-action]');
        if (!action) return;
        assistant?.close();
        // The existing editor handler below opens the saved form; never open a nested modal.
        if (!action.hasAttribute('data-open-editor') && action.getAttribute('href').startsWith('#')) {
            const target = root.querySelector(action.getAttribute('href'));
            if (target) {
                event.preventDefault();
                target.scrollIntoView({ block: 'start' });
                const focus = target.querySelector('button, select, input:not([type="hidden"]), a');
                focus?.focus({ preventScroll: true });
            }
        }
    });
    const key = 'agenda-sections-' + root.dataset.context;
    let open = [];
    try { open = JSON.parse(sessionStorage.getItem(key) || '[]'); } catch (_) {}
    root.querySelectorAll('details[data-editor]').forEach(detail => {
        if (open.includes(detail.id) || detail.querySelector('[aria-invalid="true"], .field-error')) detail.open = true;
        detail.addEventListener('toggle', () => {
            try { sessionStorage.setItem(key, JSON.stringify([...root.querySelectorAll('details[data-editor][open]')].map(item => item.id))); } catch (_) {}
        });
    });
    const section = document.getElementById(root.dataset.section);
    if (section && root.contains(section)) {
        if (section.tagName === 'DETAILS') section.open = true;
        section.scrollIntoView();
    }
    const dirty = new Set();
    root.addEventListener('click', event => {
        const action = event.target.closest('[data-open-editor]');
        if (!action) return;
        const editor = document.getElementById(action.dataset.openEditor);
        if (!editor || !root.contains(editor)) return;
        event.preventDefault();
        if (editor.tagName === 'DIALOG') {
            editor.showModal();
            editor._agendaOpener = action;
        } else {
            editor.open = true;
            editor.scrollIntoView({ block: 'nearest' });
        }
        const focus = action.hasAttribute('data-focus-assignments')
            ? editor.querySelector('.agenda-assignments input')
            : editor.querySelector('input:not([type="hidden"])');
        (focus || editor.querySelector('summary'))?.focus({ preventScroll: true });
    });
    root.addEventListener('click', event => {
        const close = event.target.closest('[data-close-resource]');
        close?.closest('dialog').close();
    });
    root.querySelectorAll('[data-resource-dialog]').forEach(editor => {
        editor.addEventListener('close', () => editor._agendaOpener?.focus());
        if (editor.querySelector('[aria-invalid="true"], .field-error')) editor.showModal();
    });
    root.querySelectorAll('[data-agenda-edit]').forEach(form => form.addEventListener('input', () => dirty.add(form)));
    window.addEventListener('beforeunload', event => { if (dirty.size) { event.preventDefault(); event.returnValue = ''; } });
    document.addEventListener('submit', event => {
        if (event.defaultPrevented) return;
        const otherChanges = [...dirty].some(form => form !== event.target);
        if (otherChanges && !window.confirm('Hay cambios sin guardar en otro formulario. ¿Quieres continuar y descartarlos?')) { event.preventDefault(); return; }
        queueMicrotask(() => { if (!event.defaultPrevented) dirty.clear(); });
    });
    const week = root.querySelector('[data-week-form]');
    if (!week) return;
    const dialog = root.querySelector('#agenda-week-dialog');
    const options = root.querySelector('#options');
    const optionsButton = root.querySelector('[data-toggle-options]');
    const syncOptions = () => optionsButton.setAttribute('aria-expanded', String(options.open));
    optionsButton.addEventListener('click', () => { options.open = !options.open; syncOptions(); });
    options.addEventListener('toggle', syncOptions);
    syncOptions();
    function openWeek() {
        if (dialog.open) return;
        week.querySelectorAll('[name="days[]"]').forEach(input => input.checked = false);
        week.querySelector('[name=replace_existing]').checked = false;
        update();
        dialog.showModal();
    }
    root.querySelector('[data-open-week]').addEventListener('click', openWeek);
    root.querySelector('[data-close-week]').addEventListener('click', () => dialog.close());
    const ranges = week.querySelector('[data-ranges]');
    const existing = JSON.parse(week.dataset.existingDays).map(String);
    let index = Math.max(-1, ...[...ranges.querySelectorAll('input')].map(input => Number(input.name.match(/^ranges\[(\d+)\]/)?.[1] ?? -1))) + 1;
    function update() {
        const affected = [...week.querySelectorAll('[name="days[]"]:checked')].filter(input => existing.includes(input.value));
        const warning = week.querySelector('[data-replace-warning]');
        warning.hidden = !affected.length;
        warning.querySelector('input').required = !!affected.length;
        warning.querySelector('[data-replace-message]').textContent = affected.map(input => input.parentElement.textContent.trim()).join(', ') + ' ya tiene horarios configurados. Se reemplazará su configuración actual en esta sucursal.';
        const closed = week.querySelector('[data-closed]').checked;
        ranges.querySelectorAll('input').forEach(input => input.disabled = closed);
        root.querySelectorAll('[data-add-range], [data-add-break]').forEach(button => button.disabled = closed);
    }
    week.addEventListener('change', event => {
        if (event.target.name === 'days[]') week.querySelector('[name=replace_existing]').checked = false;
        update();
    });
    root.addEventListener('click', event => {
        if (event.target.closest('[data-add-range]')) {
            const template = document.getElementById('agenda-range-template');
            ranges.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__index__', String(index++)));
            ranges.lastElementChild.querySelector('input')?.focus();
            dirty.add(week);
        }
        if (event.target.closest('[data-add-break]')) {
            const target = [...ranges.querySelectorAll('[data-break]')].find(item => item.hidden);
            if (target) { target.hidden = false; target.querySelector('input').focus(); }
        }
        if (event.target.closest('[data-remove-range]')) { event.target.closest('[data-range]').remove(); dirty.add(week); }
        if (event.target.closest('[data-remove-break]')) {
            const target = event.target.closest('[data-break]');
            target.querySelectorAll('input').forEach(input => input.value = ''); target.hidden = true; dirty.add(week);
        }
        update();
    });
    update();
    if (week.querySelector('[aria-invalid="true"], .field-error')) openWeek();
})();
