// Native POST keeps CSRF and the server's single-attempt authorization intact.
const bindingForms = new WeakSet();
const initializeBindingForms = () => document.querySelectorAll('[data-binding-form], [data-binding-confirm]').forEach(form => {
    if (bindingForms.has(form)) return;
    bindingForms.add(form);
    let pending = false;
    form.addEventListener('submit', event => {
        if (form.dataset?.cookieReady === 'false') { event.preventDefault(); return; }
        if (pending) { event.preventDefault(); return; }
        if (!navigator.onLine) {
            event.preventDefault();
            const message = document.querySelector('[data-network-message]');
            if (message) message.hidden = false;
            return;
        }
        const selected = event.submitter;
        if (!selected) { event.preventDefault(); return; }
        // Disabled submitters are omitted by native form serialization.
        if (selected.name) {
            const proxy = document.createElement('input');
            proxy.type = 'hidden'; proxy.name = selected.name; proxy.value = selected.value;
            form.append(proxy);
        }
        pending = true;
        form.setAttribute('aria-busy', 'true');
        selected.setAttribute('aria-busy', 'true');
        selected.setAttribute('aria-label', selected.textContent.trim());
        selected.classList.add('is-loading');
        form.querySelectorAll('button').forEach(button => { button.disabled = true; });
        // Never unlock after a timeout: the server may have consumed the attempt.
        // Returning from a network-error page reloads the GET to recover server state.
    });
});
initializeBindingForms();
document.addEventListener('loyalty:inbox-updated', initializeBindingForms);
const network=document.querySelector('[data-network-message]');if(network){const update=()=>network.hidden=navigator.onLine;window.addEventListener('online',update);window.addEventListener('offline',update);update();}
const countdown=document.querySelector('[data-countdown]');if(countdown){const tick=()=>{const seconds=Math.max(0,Math.ceil((Date.parse(countdown.dataset.countdown)-Date.now())/1000));countdown.textContent=seconds?`${Math.ceil(seconds/60)} min restantes`:'Tiempo finalizado. Actualiza para comprobar el estado.';};tick();setInterval(tick,1000);}
window.addEventListener('pageshow',event=>{if(event.persisted)location.replace(location.href);});
