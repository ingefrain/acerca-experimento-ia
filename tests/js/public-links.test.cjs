const { test } = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const source = fs.readFileSync('public/assets/admin/public-links.js', 'utf8');

function fixture({ nfc = false, secure = true, write, share, clipboard = true } = {}) {
    class Element {
        constructor() { this.events = {}; this.dataset = {}; this.hidden = true; this.disabled = false; this.attrs = {}; this.style = {}; }
        addEventListener(name, handler) { this.events[name] = handler; }
        fire(name, event = { preventDefault() {} }) { return this.events[name]?.(event); }
        setAttribute(name, value) { this.attrs[name] = value; }
        focus() {} select() {} remove() {} append() {}
    }
    const elements = {};
    for (const name of ['dialog', '[data-public-qr]', '[data-public-download]', '[data-public-qr-open]', '[data-public-nfc]', '[data-public-nfc-cancel]', '[data-public-close]']) elements[name] = new Element();
    const dialog = elements.dialog;
    dialog.open = false;
    dialog.showModal = () => { dialog.open = true; };
    dialog.close = () => { dialog.open = false; dialog.fire('close'); };
    dialog.querySelector = selector => elements[selector];
    elements['[data-public-qr]'].dataset.src = 'https://example.test/admin/menu/qr';
    const copy = new Element(), shareButton = new Element(), feedback = new Element();
    const variants = [new Element(), new Element()];
    variants[0].dataset.qrVariant = '0'; variants[1].dataset.qrVariant = '1';
    const root = {
        dataset: { url: 'https://example.test/t/DEMO?s=qr', nfcUrl: 'https://example.test/t/DEMO?s=nfc', name: 'Recurso ficticio' },
        querySelector: selector => elements[selector],
        querySelectorAll: selector => ({ '[data-qr-variant]': variants, '[data-public-copy]': [copy], '[data-public-share]': [shareButton], '.public-link-feedback': [feedback] })[selector],
    };
    const bodyClasses = new Set(), copied = [], written = [];
    const window = { isSecureContext: secure, addEventListener() {} }; window.top = window;
    const document = {
        querySelectorAll: () => [root], querySelector: () => dialog.open ? dialog : null,
        body: { classList: { add: name => bodyClasses.add(name), remove: name => bodyClasses.delete(name) }, append() {} },
        createElement: () => new Element(), execCommand: () => true, activeElement: null,
    };
    const navigator = { share, clipboard: clipboard ? { writeText: async value => copied.push(value) } : undefined };
    const context = { window, document, navigator, URL, location: { href: 'https://example.test/admin/menu' }, AbortController, setTimeout, clearTimeout };
    if (nfc) {
        class NDEFReader { write(message, options) { written.push({ message, options }); return write ? write(message, options) : Promise.resolve(); } }
        context.NDEFReader = window.NDEFReader = NDEFReader;
    }
    vm.runInNewContext(source, context);
    return { elements, root, copy, shareButton, variants, copied, written, feedback, bodyClasses, dialog };
}

test('copy uses the public URL; sharing gracefully falls back to copying', async () => {
    const f = fixture();
    await f.copy.fire('click'); await f.shareButton.fire('click');
    assert.deepEqual(f.copied, [f.root.dataset.url, f.root.dataset.url]);
    assert.equal(f.feedback.textContent, 'Enlace copiado.');
    assert.equal(f.elements['[data-public-nfc]'].hidden, true);
});

test('native sharing receives only the public name and URL; cancellation is harmless', async () => {
    const sent = [];
    const f = fixture({ share: async data => sent.push(data) });
    await f.shareButton.fire('click');
    assert.equal(sent[0].url, f.root.dataset.url); assert.equal(sent[0].title, f.root.dataset.name);
    const cancelled = fixture({ share: async () => { throw { name: 'AbortError' }; } });
    await cancelled.shareButton.fire('click'); assert.equal(cancelled.feedback.textContent, undefined);
});

test('copy still works when the Clipboard API is unavailable', async () => {
    const f = fixture({ clipboard: false });
    await f.copy.fire('click');
    assert.equal(f.feedback.textContent, 'Enlace copiado.');
});

test('modal variants and PNG downloads stay synchronized; closing releases page scroll', () => {
    const f = fixture();
    f.elements['[data-public-qr-open]'].fire('click');
    assert.equal(f.dialog.open, true); assert.equal(f.bodyClasses.has('public-link-modal-open'), true);
    assert.match(f.elements['[data-public-qr]'].src, /logo=1/);
    f.variants[0].fire('click');
    assert.match(f.elements['[data-public-download]'].href, /logo=0&download=1/);
    assert.equal(f.variants[0].attrs['aria-pressed'], 'true');
    f.elements['[data-public-close]'].fire('click'); assert.equal(f.bodyClasses.size, 0);
});

test('NFC writes a URL NDEF record without overwriting and restores the control', async () => {
    const f = fixture({ nfc: true });
    assert.equal(f.elements['[data-public-nfc]'].hidden, false);
    await f.elements['[data-public-nfc]'].fire('click');
    assert.equal(f.written[0].message.records[0].recordType, 'url');
    assert.equal(f.written[0].message.records[0].data, f.root.dataset.nfcUrl);
    assert.equal(f.written[0].options.overwrite, false);
    assert.equal(f.elements['[data-public-nfc]'].disabled, false);
    assert.equal(f.feedback.textContent, 'Enlace escrito en el tag NFC.');
    assert.equal(fixture({ nfc: true, secure: false }).elements['[data-public-nfc]'].hidden, true);
});

test('NFC retries are suppressed while pending and cancellation does not lock the operation', async () => {
    const f = fixture({ nfc: true, write: (_, options) => new Promise((resolve, reject) => options.signal.addEventListener('abort', () => reject({ name: 'AbortError' }))) });
    const pending = f.elements['[data-public-nfc]'].fire('click');
    await f.elements['[data-public-nfc]'].fire('click'); assert.equal(f.written.length, 1);
    f.elements['[data-public-nfc-cancel]'].fire('click'); await pending;
    assert.equal(f.elements['[data-public-nfc]'].disabled, false);
    assert.equal(f.elements['[data-public-nfc-cancel]'].hidden, true);
});

test('permission denial leaves copy and retry available', async () => {
    const f = fixture({ nfc: true, write: async () => { throw { name: 'NotAllowedError' }; } });
    await f.elements['[data-public-nfc]'].fire('click');
    assert.equal(f.elements['[data-public-nfc]'].disabled, false);
    await f.copy.fire('click'); assert.equal(f.copied.length, 1);
});
