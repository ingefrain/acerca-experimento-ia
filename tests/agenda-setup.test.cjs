const { test } = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../public/assets/admin/agenda-setup.js'), 'utf8');

function setup(hasError = false) {
    const element = (extra = {}) => ({ listeners: {}, addEventListener(type, fn) { this.listeners[type] = fn; }, ...extra });
    const days = Array.from({ length: 7 }, (_, i) => ({ checked: true, value: String(i), parentElement: { textContent: 'Day ' + i } }));
    const replace = { checked: true, required: false };
    const message = {};
    const warning = { querySelector: s => s === 'input' ? replace : message };
    const ranges = { querySelectorAll: () => [] };
    const week = element({ dataset: { existingDays: '[1,2,3,4,5]' },
        querySelectorAll: s => s.includes(':checked') ? days.filter(d => d.checked) : days,
        querySelector: s => ({ '[data-ranges]': ranges, '[data-replace-warning]': warning,
            '[data-closed]': { checked: false }, '[name=replace_existing]': replace,
            '[aria-invalid="true"], .field-error': hasError ? {} : null })[s] });
    const dialog = { open: false, showModal() { this.open = true; }, close() { this.open = false; } };
    const options = element({ open: false });
    const optionsButton = element({ setAttribute(name, value) { this[name] = value; } });
    const opener = element(); const closer = element();
    const root = element({ dataset: { context: 'test', section: '' },
        querySelectorAll: s => s === '[data-agenda-edit]' ? [week] : [],
        querySelector: s => ({ '[data-week-form]': week, '#agenda-week-dialog': dialog, '#options': options,
            '[data-toggle-options]': optionsButton, '[data-open-week]': opener, '[data-close-week]': closer })[s] });
    vm.runInNewContext(source, { document: element({ querySelector: () => root, getElementById: () => null }),
        window: element(), sessionStorage: { getItem: () => null }, queueMicrotask });
    return { days, replace, warning, dialog, opener, closer, options, optionsButton };
}

test('opening and reopening clears all weekdays and replacement consent', () => {
    const ui = setup();
    assert.equal(ui.dialog.open, false);
    ui.opener.listeners.click();
    assert.equal(ui.dialog.open, true);
    assert.ok(ui.days.every(day => !day.checked));
    ui.days[1].checked = true;
    ui.replace.checked = true;
    ui.closer.listeners.click();
    ui.opener.listeners.click();
    assert.ok(ui.days.every(day => !day.checked));
    assert.equal(ui.replace.checked, false);
    assert.equal(ui.replace.required, false);
    assert.equal(ui.warning.hidden, true);
});

test('validation errors open the modal with no selected days', () => {
    const ui = setup(true);
    assert.equal(ui.dialog.open, true);
    assert.ok(ui.days.every(day => !day.checked));
});

test('advanced options toggle independently and expose expanded state', () => {
    const ui = setup();
    ui.optionsButton.listeners.click();
    assert.equal(ui.options.open, true);
    assert.equal(ui.optionsButton['aria-expanded'], 'true');
    assert.equal(ui.dialog.open, false);
    ui.optionsButton.listeners.click();
    assert.equal(ui.optionsButton['aria-expanded'], 'false');
});
