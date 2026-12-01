(() => {
    const dialog = document.getElementById('staff-deactivation-dialog');
    if (!dialog) return;
    let pending = null;
    let editor = null;
    document.querySelectorAll('[data-staff-confirm]').forEach(input => {
        const form = input.form;
        form.addEventListener('submit', event => {
            const active = new FormData(form).getAll('is_active').at(-1);
            if (active !== '0' || Number(input.dataset.futureCount) === 0 || input.value === '1') return;
            event.preventDefault();
            pending = form;
            editor = form.closest('[data-resource-dialog]');
            if (editor?.open) editor.close();
            dialog.querySelector('[data-staff-warning]').textContent = `${input.dataset.staffName}: se cancelarán ${input.dataset.futureCount} citas futuras pendientes o confirmadas.`;
            dialog.showModal();
            dialog.querySelector('[data-staff-cancel]').focus();
        });
    });
    dialog.querySelector('[data-staff-cancel]').addEventListener('click', () => dialog.close());
    dialog.querySelector('[data-staff-accept]').addEventListener('click', () => {
        const form = pending;
        if (!form) return;
        form.querySelector('[data-staff-confirm]').value = '1';
        // The explicit modal replaces the shared switch confirmation for this form.
        form.setAttribute('onsubmit', '');
        dialog.close();
        form.requestSubmit();
    });
    dialog.addEventListener('close', () => {
        if (editor && pending?.querySelector('[data-staff-confirm]').value !== '1') editor.showModal();
        pending?.querySelector('button[type="submit"]')?.focus();
        pending = null;
        editor = null;
    });
})();
