(function () {
    'use strict';

    window.configureProductUnitSelect = function (select, options, settings = {}) {
        const previous = select.value;
        const available = options || {};
        const keys = ['dus', 'pack', 'pcs'].filter((key) => available[key]?.label);
        const allowEmpty = Boolean(settings.allowEmpty);
        select.replaceChildren();

        if (allowEmpty || keys.length === 0) {
            select.append(new Option('-- Pilih Satuan --', ''));
        }
        keys.forEach((key) => select.append(new Option(available[key].label, key)));

        const legacy = settings.legacy;
        if (legacy && legacy.key === previous && !keys.includes(legacy.key)) {
            select.append(new Option(legacy.label, legacy.key));
            keys.push(legacy.key);
        }

        select.value = keys.includes(previous) ? previous : (allowEmpty ? '' : (keys[0] || ''));
    };
})();
