const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const test = require('node:test');
const vm = require('node:vm');

const source = readFileSync('public/assets/admin/menu-status.js', 'utf8');

function harness(fetch) {
    const handlers = {};
    const attributes = {};
    const control = {
        setAttribute(name, value) { attributes[name] = value; },
        removeAttribute(name) { delete attributes[name]; },
    };
    const toggle = {
        checked: true,
        disabled: false,
        attributes: {},
        addEventListener(name, callback) { handlers[name] = callback; },
        closest() { return control; },
        setAttribute(name, value) { this.attributes[name] = value; },
    };
    const feedback = { textContent: '', dataset: {} };
    const form = {
        action: '/admin/menus/1/status',
        querySelector(selector) { return selector === '[name="_token"]' ? { value: 'csrf-token' } : null; },
    };
    const timers = [];
    const context = {
        document: { querySelector(selector) {
            return ({ '[data-menu-status-form]': form, '[data-menu-status-toggle]': toggle, '[data-menu-status-feedback]': feedback })[selector] ?? null;
        } },
        fetch,
        window: {
            clearTimeout() {},
            setTimeout(callback) { timers.push(callback); return timers.length; },
        },
        JSON,
        Error,
    };
    vm.runInNewContext(source, context);
    return { handlers, toggle, feedback, attributes };
}

test('status save sends only the new state and locks the switch until the server confirms', async () => {
    let finish;
    const calls = [];
    const ui = harness((url, options) => {
        calls.push({ url, options });
        return new Promise(resolve => { finish = resolve; });
    });

    ui.toggle.checked = false;
    const pending = ui.handlers.change();
    assert.equal(ui.toggle.disabled, true);
    assert.equal(ui.feedback.textContent, 'Guardando…');
    assert.equal(calls.length, 1);
    assert.equal(calls[0].url, '/admin/menus/1/status');
    assert.equal(calls[0].options.method, 'PATCH');
    assert.equal(calls[0].options.headers['X-CSRF-TOKEN'], 'csrf-token');
    assert.deepEqual(JSON.parse(calls[0].options.body), { is_active: false });

    finish({ ok: true, json: async () => ({ ok: true, is_active: false }) });
    await pending;
    assert.equal(ui.toggle.disabled, false);
    assert.equal(ui.toggle.checked, false);
    assert.equal(ui.feedback.textContent, 'Estado actualizado');
});

test('419, 403, 422, 500 and network failures restore the previous value', async () => {
    for (const status of [419, 403, 422, 500]) {
        const ui = harness(async () => ({ ok: false, status }));
        ui.toggle.checked = false;
        await ui.handlers.change();
        assert.equal(ui.toggle.checked, true, `HTTP ${status}`);
        assert.equal(ui.toggle.disabled, false, `HTTP ${status}`);
        assert.equal(ui.feedback.textContent, 'No se pudo actualizar el estado. Intenta de nuevo', `HTTP ${status}`);
    }

    const offline = harness(async () => { throw new Error('network unavailable'); });
    offline.toggle.checked = false;
    await offline.handlers.change();
    assert.equal(offline.toggle.checked, true);
    assert.equal(offline.toggle.disabled, false);
    assert.equal(offline.feedback.dataset.state, 'error');
});

test('a second event while saving does not create a concurrent request', async () => {
    let finish;
    let calls = 0;
    const ui = harness(() => {
        calls++;
        return new Promise(resolve => { finish = resolve; });
    });
    ui.toggle.checked = false;
    const pending = ui.handlers.change();
    await ui.handlers.change();
    assert.equal(calls, 1);
    finish({ ok: true, json: async () => ({ ok: true, is_active: false }) });
    await pending;
});
