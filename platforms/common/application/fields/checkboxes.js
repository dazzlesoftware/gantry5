import __module0 from '../utils/dom.js';

'use strict';

const { ready, delegate } = __module0;

const parseValue = (value) => {
    try {
        return JSON.parse(value || '[]');
    } catch (e) {
        return [];
    }
};

/*
 * Field type checkboxes.checkboxes: one checkbox per option, without a name (the save script
 * posts one value per name). The value is kept as JSON in the hidden input "<name>[_json]":
 * the list of the checked keys (values that have no checkbox are kept) or, with use: keys
 * (data-checkboxes-use="keys"), {key: true|false} for every option.
 */
ready(() => {
    delegate(document.body, 'change', 'input[type="checkbox"][data-checkboxes-field]', (event, checkbox) => {
        const name = checkbox.dataset.checkboxesField;
        const hidden = document.querySelector(`input[type="hidden"][name="${CSS.escape(`${name}[_json]`)}"]`);
        if (!hidden) return;

        const boxes = Array.from(document.querySelectorAll(`input[type="checkbox"][data-checkboxes-field="${CSS.escape(name)}"]`));
        let value;
        if (checkbox.dataset.checkboxesUse === 'keys') {
            value = {};
            boxes.forEach((box) => { value[box.value] = box.checked; });
        } else {
            const current = parseValue(hidden.value);
            const options = new Set(boxes.map((box) => box.value));
            value = (Array.isArray(current) ? current : Object.values(current || {}))
                .map(String)
                .filter((item) => !options.has(item));
            boxes.forEach((box) => { if (box.checked) value.push(box.value); });
        }

        hidden.value = JSON.stringify(value);
        hidden.dispatchEvent(new Event('change', { bubbles: true }));
    });
});

export default {};
