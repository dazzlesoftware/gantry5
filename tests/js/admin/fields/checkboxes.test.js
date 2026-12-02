import { beforeAll, describe, expect, it } from 'vitest';
import { html } from '../../helpers.js';

beforeAll(async () => {
    await import('@admin/fields/checkboxes.js');
});

// Markup of platforms/common/templates/forms/fields/checkboxes/checkboxes.html.twig.
const setup = (value, keys = false) => html(`
<div class="settings-param checkboxes-checkboxes"><div class="settings-param-field">
    <span class="checkboxes-group" role="group" aria-label="Days">
        <input type="checkbox" id="d-mon" value="mon" data-checkboxes-field="particles[x][days]"${keys ? ' data-checkboxes-use="keys"' : ''}><label for="d-mon">Monday</label>
        <input type="checkbox" id="d-tue" value="tue" data-checkboxes-field="particles[x][days]"${keys ? ' data-checkboxes-use="keys"' : ''}><label for="d-tue">Tuesday</label>
        <input type="checkbox" id="d-wed" value="wed" data-checkboxes-field="particles[x][days]"${keys ? ' data-checkboxes-use="keys"' : ''}><label for="d-wed">Wednesday</label>
    </span>
    ${value === undefined ? '' : `<input type="hidden" name="particles[x][days][_json]" value='${value}'>`}
</div></div>`);

const boxes = () => Array.from(document.querySelectorAll('[data-checkboxes-field]'));
const hidden = () => document.querySelector('input[type="hidden"]');
const toggle = (index, checked) => {
    boxes()[index].checked = checked;
    boxes()[index].dispatchEvent(new Event('change', { bubbles: true }));
};

describe('fields/checkboxes', () => {
    it('keeps the list of checked keys as JSON in the hidden input and emits change', () => {
        setup('["mon"]');
        boxes()[0].checked = true;
        const changes = [];
        hidden().addEventListener('change', () => changes.push(hidden().value));

        toggle(2, true);
        expect(JSON.parse(hidden().value)).toEqual(['mon', 'wed']);
        toggle(0, false);
        expect(JSON.parse(hidden().value)).toEqual(['wed']);
        expect(changes).toEqual(['["mon","wed"]', '["wed"]']);
    });

    it('keeps saved values that have no checkbox', () => {
        setup('{"0":"fri","1":"mon"}');
        toggle(1, true);
        expect(JSON.parse(hidden().value)).toEqual(['fri', 'tue']);
    });

    it('starts from an empty list for an empty or invalid value', () => {
        setup('');
        toggle(1, true);
        expect(JSON.parse(hidden().value)).toEqual(['tue']);

        setup('{not json');
        toggle(2, true);
        expect(JSON.parse(hidden().value)).toEqual(['wed']);

        setup('null');
        toggle(0, true);
        expect(JSON.parse(hidden().value)).toEqual(['mon']);
    });

    it('with use: keys, stores every option as true or false', () => {
        setup('[]', true);
        toggle(1, true);
        expect(JSON.parse(hidden().value)).toEqual({ mon: false, tue: true, wed: false });
    });

    it('does nothing without its hidden input', () => {
        setup(undefined);
        expect(() => toggle(0, true)).not.toThrow();
        expect(document.querySelector('input[type="hidden"]')).toBeNull();
    });
});
