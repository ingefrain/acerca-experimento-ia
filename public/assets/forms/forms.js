(() => {
    // Layouts may be composed together; register the global behavior only once.
    const installed = Symbol.for('acerca.forms.installed');
    if (document[installed]) return;
    document[installed] = true;

    const pending = new Map();
    const initialStates = new WeakMap();
    const restoreAttribute = (element, name, value) => {
        if (value === null) element.removeAttribute(name);
        else element.setAttribute(name, value);
    };
    const reset = form => {
        const state = pending.get(form);
        if (!state) return;
        state.buttons.forEach(({ button, html, value, disabled, ariaDisabled }) => {
            if (button instanceof HTMLInputElement) button.value = value;
            else button.innerHTML = html;
            button.disabled = disabled;
            restoreAttribute(button, 'aria-disabled', ariaDisabled);
        });
        state.proxy?.remove();
        restoreAttribute(form, 'aria-busy', state.ariaBusy);
        pending.delete(form);
    };

    document.addEventListener('submit', event => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || form.dataset.submitLocal !== undefined) return;
        const submitter = event.submitter;
        const method = submitter?.getAttribute('formmethod') ?? form.getAttribute('method') ?? 'get';
        // PUT/PATCH/DELETE use Laravel's hidden _method inside an HTML POST form.
        if (method.toLowerCase() !== 'post') return;
        if (pending.has(form)) { event.preventDefault(); return; }
        if (event.defaultPrevented) return;
        let dangerous = form.dataset.confirm;
        if (!dangerous && !form.hasAttribute('onsubmit')) {
            const changed = [...form.querySelectorAll('input[type="checkbox"], select[name="status"]')].find(field =>
                initialStates.has(field) && (field.type === 'checkbox' ? initialStates.get(field) && !field.checked
                    : ['suspended', 'cancelled'].includes(field.value) && initialStates.get(field) !== field.value));
            if (changed) dangerous = '¿Confirmas desactivar, suspender o cancelar este registro?';
        }
        if (dangerous && !window.confirm(dangerous)) { event.preventDefault(); return; }
        let proxy;
        // Disabled submit buttons are excluded from successful controls.
        if (submitter?.name) {
            proxy = document.createElement('input');
            proxy.type = 'hidden'; proxy.name = submitter.name; proxy.value = submitter.value;
            form.append(proxy);
        }
        // Include external controls with form="..."; leave data fields enabled.
        const buttons = [...form.elements].filter(control =>
            (control instanceof HTMLButtonElement || control instanceof HTMLInputElement) && control.type === 'submit'
        ).map(button => ({
            button, html: button.innerHTML, value: button.value,
            disabled: button.disabled, ariaDisabled: button.getAttribute('aria-disabled'),
        }));
        pending.set(form, { buttons, proxy, ariaBusy: form.getAttribute('aria-busy') });
        form.setAttribute('aria-busy', 'true');
        buttons.forEach(({ button, disabled }) => {
            if (disabled) return;
            button.disabled = true;
            button.setAttribute('aria-disabled', 'true');
            const label = button.dataset.loadingText || button.dataset.busyLabel || 'Espere…';
            if (button instanceof HTMLInputElement) button.value = label;
            else button.textContent = label;
        });
        // Invalid native fields never dispatch submit. Later synchronous listeners
        // can still cancel it; restore the exact state in that case.
        setTimeout(() => { if (event.defaultPrevented) reset(form); }, 0);
    });
    window.addEventListener('pageshow', () => [...pending.keys()].forEach(reset));

    const initialized = new WeakSet();
    const initialize = () => document.querySelectorAll('form').forEach(form => {
        const markRequired = field => {
            field.labels?.forEach(label => {
                let mark = label.querySelector('[data-required-mark]');
                if (!field.required) { mark?.remove(); return; }
                if (mark) return;
                // One inline caption prevents grid labels from isolating the star.
                let caption = label.querySelector('[data-field-caption], .switch-label');
                if (!caption) {
                    caption = document.createElement('span');
                    caption.dataset.fieldCaption = '';
                    const nodes = [...label.childNodes].filter(n => n !== field && !(n.nodeType === 1 && n.contains(field)));
                    label.insertBefore(caption, nodes[0] || label.firstChild);
                    nodes.forEach(n => caption.append(n));
                }
                // Normalize legacy literal/single-span stars, preserving label text and controls.
                caption.querySelectorAll('span').forEach(n => { if (n.textContent.trim() === '*') n.remove(); });
                const walker = document.createTreeWalker(caption, NodeFilter.SHOW_TEXT);
                for (let n = walker.nextNode(); n; n = walker.nextNode()) n.textContent = n.textContent.replace(/\s*\*\s*$/, '');
                mark = document.createElement('span');
                mark.dataset.requiredMark = ''; mark.textContent = '*'; mark.setAttribute('aria-hidden', 'true');
                caption.prepend(mark);
                if (field.type === 'checkbox' || field.type === 'radio') {
                    label.dataset.requiredCheck = '';
                    if (label.contains(field) && caption.parentElement === label) {
                        let slot=field; while(slot.parentElement!==label) slot=slot.parentElement;
                        label.insertBefore(slot,caption);
                    }
                }
            });
        };
        const conditional = () => {
            form.querySelectorAll('[data-required-when]').forEach(field => {
                const controller = [...form.elements].find(input => input.name === field.dataset.requiredWhen && input.type === 'checkbox');
                const required = Boolean(controller?.checked);
                if (field.required !== required) field.required = required;
                markRequired(field);
            });
        };
        conditional();
        if (!initialized.has(form)) form.addEventListener('change', conditional);
        form.querySelectorAll('input,select,textarea').forEach(markRequired);
        form.querySelectorAll('input[type="checkbox"][name$="is_active"], input[type="checkbox"][name$="[is_active]"], select[name="status"]').forEach(field => {
            if (!initialized.has(form)) initialStates.set(field, field.type === 'checkbox' ? field.checked : field.value);
        });
        initialized.add(form);
        // Make errors within collapsed rows reachable after a server validation failure.
        form.querySelectorAll('[aria-invalid="true"]').forEach(field => {
            let parent = field.parentElement;
            while (parent) { if (parent.tagName === 'DETAILS') parent.open = true; parent = parent.parentElement; }
        });
    });

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize, { once: true });
    else initialize();
    window.addEventListener('acerca:admin-updated', initialize);
    let scheduled;
    new MutationObserver(() => { clearTimeout(scheduled); scheduled = setTimeout(initialize, 0); }).observe(document.documentElement, {childList:true, subtree:true, attributes:true, attributeFilter:['required']});
})();
