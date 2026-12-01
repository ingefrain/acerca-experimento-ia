const visitForm = document.querySelector('[data-public-visit-form]');
const visitNetwork = document.querySelector('[data-visit-network]');
const visitSending = document.querySelector('[data-visit-sending]');
if (visitNetwork) {
    const update = () => { visitNetwork.hidden = navigator.onLine; };
    window.addEventListener('online', update);
    window.addEventListener('offline', update);
    update();
}
if (visitForm) {
    let pending = false;
    visitForm.addEventListener('submit', event => {
        if (pending || !navigator.onLine) { event.preventDefault(); return; }
        pending = true;
        visitForm.setAttribute('aria-busy', 'true');
        visitForm.querySelector('button').disabled = true;
        if (visitSending) visitSending.hidden = false;
        // Never unlock on a timeout: a lost response may have created the request.
    });
}
window.addEventListener('pageshow', event => { if (event.persisted) location.replace(location.href); });
