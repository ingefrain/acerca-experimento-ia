(() => {
    if (window.acercaPasswordReady) return;
    window.acercaPasswordReady = true;
    function enhance(){
    document.querySelectorAll('[data-password-toggle]').forEach(button => {
        if(button.dataset.passwordReady)return;button.dataset.passwordReady='1';
        const input = document.getElementById(button.getAttribute('aria-controls'));
        if (!input) return;
        button.hidden = false;
        button.addEventListener('click', () => {
            const visible = input.type === 'password';
            input.type = visible ? 'text' : 'password';
            button.setAttribute('aria-pressed', String(visible));
            button.setAttribute('aria-label', visible ? 'Ocultar contraseña' : 'Mostrar contraseña');
            button.querySelector('[data-eye-slash]').hidden = !visible;
        });
        input.form?.addEventListener('submit', () => { input.type = 'password'; });
        window.addEventListener('pagehide', () => { input.type = 'password'; });
    });

    new Set([...document.querySelectorAll('[data-account-activation]'), ...Array.from(document.querySelectorAll('[data-password-component]'), c => c.closest('form')).filter(Boolean)]).forEach(form => {
        if(form.dataset.passwordReady)return;form.dataset.passwordReady='1';
        const password = form.querySelector('[data-activation-password]');
        const confirmation = form.querySelector('[data-activation-confirm]');
        const submit = form.querySelector('[data-activation-submit],button[type=submit],button:not([type])');
        const match = form.querySelector('[data-password-match]');
        const limitMessage = form.querySelector('[data-password-limit]');
        if (!password || !confirmation || !submit || !match || !limitMessage) return;
        submit.disabled = true;

        const characters = value => [...value];
        const checks = {
            minimum: value => characters(value).length >= Number(password.dataset.minimum),
            uppercase: value => /\p{Lu}/u.test(value),
            lowercase: value => /\p{Ll}/u.test(value),
            number: value => /\p{N}/u.test(value),
        };

        const updateRule = (element, valid) => {
            element.classList.toggle('is-valid', valid);
            element.classList.toggle('is-pending', !valid);
            element.querySelector('[aria-hidden="true"]').textContent = valid ? '✓' : '○';
            element.querySelector('[data-rule-state]').textContent = valid ? 'Cumplido' : 'Pendiente';
        };

        const update = () => {
            const value = password.value;
            const ruleResults = Object.entries(checks).map(([key, check]) => {
                const valid = check(value);
                const element = form.querySelector(`[data-password-rule="${key}"]`);
                if (element) updateRule(element, valid);
                return valid;
            });
            const withinMaximum = characters(value).length <= Number(password.dataset.maximum);
            limitMessage.hidden = withinMaximum;
            const confirmed = confirmation.value.length > 0;
            const matches = confirmed && value.length > 0 && confirmation.value === value;

            match.classList.toggle('is-valid', matches);
            match.classList.toggle('is-invalid', confirmed && !matches);
            match.classList.toggle('is-pending', !confirmed);
            match.querySelector('[aria-hidden="true"]').textContent = matches ? '✓' : (confirmed ? '✗' : '○');
            match.lastChild.textContent = matches
                ? ' Las contraseñas coinciden.'
                : (confirmed ? ' Las contraseñas no coinciden.' : ' Escribe la confirmación para comparar las contraseñas.');

            submit.disabled = !withinMaximum || !ruleResults.every(Boolean) || !confirmed || !matches || !form.checkValidity();
            submit.setAttribute('aria-disabled', String(submit.disabled));
        };

        form.addEventListener('input', update);
        form.addEventListener('change', update);
        form.addEventListener('focusout', update);
        form.addEventListener('submit', event => {
            update();
            if (submit.disabled) {
                event.preventDefault();
                form.reportValidity();
            }
        });
        window.addEventListener('pageshow', update);
        update();

        // Some password managers fill fields without dispatching an input event.
        let autofillChecks = 0;
        const autofillPoll = window.setInterval(() => {
            update();
            autofillChecks += 1;
            if (autofillChecks >= 20) window.clearInterval(autofillPoll);
        }, 250);
    });
    }
    enhance();window.addEventListener('acerca:admin-updated',enhance);
})();
