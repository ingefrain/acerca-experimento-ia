const assert = require('node:assert/strict');
const fs = require('node:fs');
const test = require('node:test');
const vm = require('node:vm');

const source = fs.readFileSync('public/assets/admin/mercadopago-tokenization.js', 'utf8');

function run({ requiresIdentification, identificationTypes = [], cardData = {}, visibleEmail = '', sdkVisibleEmail = null }) {
    const listenerCounts = {};
    const consoleEntries = [];
    const elementIds = [
        'mp-token-status', 'mp-tokenize', 'mp-token-progress', 'mp-subscription-form',
        'mp-card-token', 'mp-payer-email', 'mp-create-preapproval', 'mp-preapproval-status',
        'form-checkout__cardholderEmail',
    ];
    if (requiresIdentification) elementIds.push('form-checkout__identificationType');
    const elements = Object.fromEntries(elementIds.map(id => {
        const listeners = {};
        return [id, {
            id,
            dataset: {},
            disabled: id === 'mp-tokenize' || id === 'mp-create-preapproval',
            hidden: id === 'mp-subscription-form' || id === 'mp-token-progress',
            value: '',
            addEventListener(type, listener) {
                listenerCounts[`${id}:${type}`] = (listenerCounts[`${id}:${type}`] || 0) + 1;
                listeners[type] = listener;
            },
            dispatch(type, event = {}) { listeners[type]?.(event); },
            replaceChildren(...children) { this.children = children; },
        }];
    }));
    let submitCount = 0;
    elements['mp-subscription-form'].reportValidity = () => true;
    elements['form-checkout__cardholderEmail'].value = visibleEmail;
    elements['mp-subscription-form'].requestSubmit = () => {
        const event = { defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };
        elements['mp-subscription-form'].dispatch('submit', event);
        if (!event.defaultPrevented) submitCount += 1;
    };
    const formListeners = {};
    const form = {
        dataset: {
            publicKey: 'TEST-browser-fixture',
            amount: '129.00',
            providerEnvironment: 'sandbox',
            requiresIdentification: String(requiresIdentification),
        },
        addEventListener(type, listener) { (formListeners[type] ||= []).push(listener); },
        dispatch(type) { (formListeners[type] || []).forEach(listener => listener({})); },
    };
    let cardFormConfiguration;
    const context = {
        console: {
            info(...args) { consoleEntries.push({ level: 'info', args }); },
            warn(...args) { consoleEntries.push({ level: 'warn', args }); },
        },
        document: {
            querySelector: selector => selector === '[data-mp-tokenizer]' ? form : null,
            getElementById: id => elements[id],
            createElement: () => ({}),
        },
        window: {
            MercadoPago: function () {
                return {
                    cardForm(configuration) {
                        cardFormConfiguration = configuration;
                        if (requiresIdentification) {
                            configuration.callbacks.onIdentificationTypesReceived(null, identificationTypes);
                        }
                        configuration.callbacks.onReady();
                        return { getCardFormData: () => cardData };
                    },
                };
            },
        },
    };
    vm.runInNewContext(source, context);

    return {
        elements,
        cardFormConfiguration,
        typeEmail(value) {
            elements['form-checkout__cardholderEmail'].value = value;
            elements['form-checkout__cardholderEmail'].dispatch('input');
        },
        tokenize() {
            form.dispatch('submit');
            if (sdkVisibleEmail !== null) elements['form-checkout__cardholderEmail'].value = sdkVisibleEmail;
            cardFormConfiguration.callbacks.onSubmit({ preventDefault() {} });
        },
        clickPreapproval() { elements['mp-create-preapproval'].dispatch('click'); },
        submitCount: () => submitCount,
        listenerCount: (id, type) => listenerCounts[`${id}:${type}`] || 0,
        consoleEntries,
    };
}

test('SDK identification types populate the mapped selector', () => {
    const { elements, cardFormConfiguration } = run({
        requiresIdentification: true,
        identificationTypes: [{ id: 'SDK_ID', name: 'Documento SDK' }],
    });

    assert.equal(elements['form-checkout__identificationType'].children.length, 1);
    assert.equal(elements['form-checkout__identificationType'].children[0].value, 'SDK_ID');
    assert.equal(cardFormConfiguration.form.identificationType.id, 'form-checkout__identificationType');
    assert.equal(cardFormConfiguration.form.identificationNumber.id, 'form-checkout__identificationNumber');
    assert.equal(elements['mp-tokenize'].disabled, false);
});

test('an empty SDK response keeps tokenization blocked without invented options', () => {
    const { elements } = run({ requiresIdentification: true });

    assert.equal(elements['form-checkout__identificationType'].children.length, 0);
    assert.equal(elements['mp-tokenize'].disabled, true);
});

test('MLM omits identification mappings and becomes ready without document types', () => {
    const { elements, cardFormConfiguration } = run({ requiresIdentification: false });

    assert.equal(cardFormConfiguration.form.identificationType, undefined);
    assert.equal(cardFormConfiguration.form.identificationNumber, undefined);
    assert.equal(elements['form-checkout__identificationType'], undefined);
    assert.equal(elements['mp-tokenize'].disabled, false);
});

test('preapproval starts disabled, token enables it, and click submits exactly once', () => {
    const browser = run({
        requiresIdentification: false,
        cardData: { token: 'temporary-browser-token', cardholderEmail: 'sdk-altered' },
        visibleEmail: 'test_payer_123456@testuser.com',
        sdkVisibleEmail: 'shortened1',
    });

    assert.equal(browser.elements['mp-create-preapproval'].disabled, true);
    assert.equal(browser.listenerCount('mp-create-preapproval', 'click'), 1);
    assert.equal(browser.elements['mp-preapproval-status'].dataset.stage, 'preapproval_listener_attached');
    browser.typeEmail('test_payer_123456@testuser.com');
    assert.equal(browser.elements['form-checkout__cardholderEmail'].value.length, 30);
    browser.tokenize();
    assert.equal(browser.elements['mp-card-token'].value, 'temporary-browser-token');
    assert.equal(browser.elements['form-checkout__cardholderEmail'].value.length, 10);
    assert.equal(browser.elements['mp-payer-email'].value.length, 30);
    assert.equal(browser.elements['mp-payer-email'].value, 'test_payer_123456@testuser.com');
    assert.notEqual(browser.elements['mp-payer-email'].value, 'sdk-altered');
    assert.equal(browser.elements['mp-subscription-form'].hidden, false);
    assert.equal(browser.elements['mp-create-preapproval'].disabled, false);

    browser.clickPreapproval();
    browser.clickPreapproval();
    assert.equal(browser.submitCount(), 1);
    assert.equal(browser.elements['mp-create-preapproval'].disabled, true);
    assert.equal(browser.elements['mp-preapproval-status'].dataset.stage, 'preapproval_submit_started');
});

test('preapproval cannot submit without an ephemeral token', () => {
    const browser = run({ requiresIdentification: false });

    browser.clickPreapproval();
    assert.equal(browser.submitCount(), 0);
    assert.equal(browser.elements['mp-card-token'].value, '');
    assert.equal(browser.elements['mp-payer-email'].value, '');
});

test('invalid email never enables preapproval', () => {
    const browser = run({
        requiresIdentification: false,
        cardData: { token: 'temporary-browser-token' },
    });

    browser.typeEmail('not-an-email');
    browser.tokenize();
    assert.equal(browser.elements['mp-card-token'].value, '');
    assert.equal(browser.elements['mp-payer-email'].value, '');
    assert.equal(browser.elements['mp-create-preapproval'].disabled, true);
});

test('changing email before tokenization refreshes the in-memory snapshot', () => {
    const browser = run({
        requiresIdentification: false,
        cardData: { token: 'temporary-browser-token' },
    });

    browser.typeEmail('first@example.test');
    browser.typeEmail('second@example.test');
    browser.tokenize();
    assert.equal(browser.elements['mp-payer-email'].value, 'second@example.test');
});

test('sandbox diagnostic preserves original and detects SDK numeric replacement without leaking token or PCI data', () => {
    const browser = run({
        requiresIdentification: false,
        cardData: { token: 'secret-ephemeral-token', cardholderEmail: '3719394376' },
        sdkVisibleEmail: '3719394376',
    });

    browser.typeEmail('test_payer_123456@testuser.com');
    browser.tokenize();

    const entry = browser.consoleEntries.find(({ args }) => args[0] === 'Mercado Pago sandbox payerEmailDebug');
    assert.ok(entry);
    assert.deepEqual(JSON.parse(JSON.stringify(entry.args[1])), {
        original: 'test_payer_123456@testuser.com',
        visibleAfterSdk: '3719394376',
        sdkCardholderEmail: '3719394376',
        preapprovalEmail: 'test_payer_123456@testuser.com',
        buyerTestUserId: '3719394376',
        visibleEqualsBuyerId: true,
        sdkEqualsBuyerId: true,
        preapprovalEqualsBuyerId: false,
    });
    const diagnosticOutput = JSON.stringify(browser.consoleEntries);
    assert.doesNotMatch(diagnosticOutput, /secret-ephemeral-token/);
    assert.doesNotMatch(diagnosticOutput, /cardNumber|securityCode|\bPAN\b|\bCVV\b/);
});
