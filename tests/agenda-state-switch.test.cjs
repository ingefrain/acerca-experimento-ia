const { test } = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const source = fs.readFileSync('public/assets/admin/agenda-state-switch.js', 'utf8');

function harness(fetch) {
    let submit, reloads = 0;
    const attrs = { 'aria-checked': 'false' };
    const button = { disabled: false, getAttribute: k => attrs[k], setAttribute: (k,v) => attrs[k]=v, removeAttribute: k => delete attrs[k] };
    const message = { hidden: true, textContent: '' };
    const form = { action: '/staff/1/toggle', matches: () => true, querySelector: s => s === '[role="switch"]' ? button : s === '[data-toggle-message]' ? message : null };
    vm.runInNewContext(source, { document: { addEventListener: (_,fn) => submit=fn }, window: { confirm: () => true, location: { reload: () => reloads++ } }, fetch,
        FormData: class {}, AbortController, setTimeout, clearTimeout });
    return { button, message, attrs, reloads: () => reloads, submit: () => submit({ target: form, defaultPrevented: false, preventDefault() {} }) };
}

test('one request while pending; saved state changes only after confirmation', async () => {
    let resolve, calls = 0;
    const h = harness(() => { calls++; return new Promise(r => resolve=r); });
    const pending = h.submit();
    await h.submit();
    assert.equal(calls,1);
    assert.equal(h.attrs['aria-checked'],'false');
    assert.equal(h.button.disabled,true);
    resolve({ ok:true, json:async()=>({is_active:true,message:'Estado actualizado.'}) });
    await pending;
    assert.equal(h.attrs['aria-checked'],'true');
    assert.equal(h.reloads(),1);
});

for (const status of [403,419,422,500]) test(`HTTP ${status} preserves saved state and explains failure`, async () => {
    const h = harness(async()=>({ok:false,status,json:async()=>({errors:{is_active:['Capacidad alcanzada.']}})}));
    await h.submit();
    assert.equal(h.attrs['aria-checked'],'false');
    assert.equal(h.reloads(),0);
    assert.equal(h.message.hidden,false);
    assert.ok(h.message.textContent.length>15);
    assert.equal(h.button.disabled,status===419 || status===500);
});

test('lost connection blocks blind retries without claiming state changed', async () => {
    const h=harness(async()=>{throw new Error('Connection lost');});
    await h.submit();
    assert.equal(h.attrs['aria-checked'],'false');
    assert.equal(h.button.disabled,true);
    assert.match(h.message.textContent,/Recarga/);
    assert.equal(h.reloads(),0);
});
