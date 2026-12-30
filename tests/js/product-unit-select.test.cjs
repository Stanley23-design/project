const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

class FakeOption {
    constructor(label, value) { this.text = label; this.value = value; }
}

class FakeSelect {
    constructor(value = '') { this.children = []; this._value = value; }
    get value() { return this._value; }
    set value(value) { this._value = value; }
    replaceChildren(...children) { this.children = children; this._value = children[0]?.value ?? ''; }
    append(child) { this.children.push(child); }
}

function loadConfigurator() {
    const file = path.join(__dirname, '../../public/js/product-unit-select.js');
    assert.ok(fs.existsSync(file), 'product-specific unit configurator must be present');
    const context = { window: {}, Option: FakeOption };
    vm.runInNewContext(fs.readFileSync(file, 'utf8'), context);
    return context.window.configureProductUnitSelect;
}

test('shows only the selected product unit labels and keeps stable unit keys', () => {
    const configure = loadConfigurator();
    const select = new FakeSelect('dus');
    configure(select, { dus: {label: 'Karung'}, pack: {label: 'Ikat'} });
    assert.deepEqual(select.children.map(o => [o.value, o.text]), [['dus', 'Karung'], ['pack', 'Ikat']]);
    assert.equal(select.value, 'dus');
});

test('chooses an available unit when switching to a product without the old unit', () => {
    const configure = loadConfigurator();
    const select = new FakeSelect('pcs');
    configure(select, { dus: {label: 'Karung'}, pack: {label: 'Ikat'} });
    assert.equal(select.value, 'dus');
    assert.equal(select.children.some(o => o.value === 'pcs'), false);
});

test('keeps an optional bonus unit empty until the user chooses one', () => {
    const configure = loadConfigurator();
    const select = new FakeSelect('');
    configure(select, { dus: {label: 'Karung'} }, { allowEmpty: true });
    assert.equal(select.value, '');
    assert.deepEqual(select.children.map(o => o.value), ['', 'dus']);
});

test('can retain a disabled historical unit only when explicitly supplied', () => {
    const configure = loadConfigurator();
    const select = new FakeSelect('pcs');
    configure(select, { dus: {label: 'Karung'} }, { legacy: {key: 'pcs', label: 'Pcs'} });
    assert.equal(select.value, 'pcs');
    assert.deepEqual(select.children.map(o => o.value), ['dus', 'pcs']);
});
