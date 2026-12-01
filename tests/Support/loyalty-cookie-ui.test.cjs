const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(require('node:path').join(__dirname, '../../public/assets/loyalty-cookies.js'), 'utf8');
async function scenario(responses, inline = false) {
    const title = {}, message = {}, retry = {addEventListener() {}}, calls = [];
    let destination = null;
    const root = {dataset: {start: '/start', check: '/check', next: '/register'}, querySelector: key => ({'[data-cookie-title]': title, '[data-cookie-message]': message, '[data-cookie-retry]': retry})[key]};
    const button = {disabled: true}, form = {dataset: {cookieReady: 'false'}, querySelector: () => button};
    if (inline) {root.dataset.inline = 'true';root.closest = () => form;}
    vm.runInNewContext(source, {document: {querySelector: () => root}, location: {replace: url => destination = url}, AbortController, setTimeout, clearTimeout, fetch: async (url, options) => {
        calls.push({url, options}); const response = responses.shift();
        if (response instanceof Error) throw response;
        return {ok: response.http !== false, json: async () => {if (response.badJson) throw new Error('json');return response;}};
    }});
    await new Promise(resolve => setImmediate(resolve));
    return {title: title.textContent, message: message.textContent, destination, calls, root, form, button};
}
(async () => {
    let r = await scenario([{status:'started'}, {status:'ok'}]);
    assert.equal(r.destination, '/register'); assert.equal(r.calls.length, 2);
    for (const call of r.calls) {assert.equal(call.options.credentials, 'same-origin');assert.equal(call.options.cache, 'no-store');}
    r = await scenario([{status:'started'}, {status:'missing'}]);assert.match(r.title, /Activa las cookies/);assert.equal(r.destination,null);
    r = await scenario([{status:'started'}, {status:'invalid'}]);assert.match(r.title, /validar/);assert.equal(r.destination,null);
    r = await scenario([new TypeError('network')]);assert.match(r.message, /no significa/);assert.equal(r.destination,null);
    r = await scenario([{status:'started'}, new Error('timeout')]);assert.match(r.message, /no significa/);assert.equal(r.destination,null);
    r = await scenario([{http:false}]);assert.match(r.message, /servidor/);assert.equal(r.destination,null);
    r = await scenario([{badJson:true}]);assert.match(r.message, /servidor/);assert.equal(r.destination,null);
    r = await scenario([{status:'started'}, {status:'ok'}], true);assert.equal(r.destination,null);assert.equal(r.root.hidden,true);assert.equal(r.form.dataset.cookieReady,'true');assert.equal(r.button.disabled,false);
    r = await scenario([{status:'started'}, {status:'missing'}], true);assert.equal(r.root.hidden,false);assert.equal(r.button.disabled,true);assert.equal(r.form.dataset.cookieReady,'false');
    r = await scenario([new TypeError('network')], true);assert.equal(r.button.disabled,true);assert.match(r.message,/no significa/);
    console.log('OK: 10 cookie UI scenarios; network, timeout, server and invalid responses never diagnose blocked cookies.');
})().catch(error => {console.error(error);process.exitCode=1;});
