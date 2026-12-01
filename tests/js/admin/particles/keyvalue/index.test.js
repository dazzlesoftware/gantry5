import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { click, fire, html } from '../../../helpers.js';

// window.Genesis.tips is the tooltip registry main.js installs; keyvalue only
// asks it to show or drop the warning tip on the row wrapper.
const tips = { shown: [], removed: [] };
window.Genesis = {
    tips: {
        get: (element) => ({ show: () => tips.shown.push(element) }),
        remove: (element) => tips.removed.push(element)
    }
};

const row = (key = '', value = '') => `
    <li data-keyvalue-item="kv"><div class="g-keyvalue-wrapper">
        <i class="fa fa-reorder"></i>
        <input type="text" data-keyvalue-key="${key}" value="${key}">
        <input type="text" data-keyvalue-value value="${value}">
        <a data-keyvalue-remove>x</a>
    </div></li>`;

const page = (data = [{ a: '1' }, { b: '2' }], exclude = '["id"]') => html(`
<div class="settings-param"><div class="g-keyvalue-field">
    <input type="hidden" data-keyvalue-data data-keyvalue-exclude='${exclude}' value='${JSON.stringify(data)}'>
    <ul>
        ${data.map((object) => row(Object.keys(object)[0], Object.values(object)[0])).join('')}
        <li data-keyvalue-template="kv" data-keyvalue-nosort style="display:none"><div class="g-keyvalue-wrapper">
            <i class="fa fa-reorder"></i>
            <input type="text" data-keyvalue-key="" value=""><input type="text" data-keyvalue-value value="">
            <a data-keyvalue-remove>x</a>
        </div></li>
    </ul>
    <a data-keyvalue-addnew>add</a>
</div></div>`);

const data = () => JSON.parse(document.querySelector('[data-keyvalue-data]').value);
const items = () => Array.from(document.querySelectorAll('ul > [data-keyvalue-item]'));
const keyOf = (item) => item.querySelector('[data-keyvalue-key]');
const valueOf = (item) => item.querySelector('[data-keyvalue-value]');
const blur = (input) => input.dispatchEvent(new FocusEvent('blur'));

beforeAll(async () => {
    page();
    await import('@admin/particles/keyvalue/index.js');
});

beforeEach(() => {
    tips.shown.length = 0;
    tips.removed.length = 0;
    page();
});

describe('particles/keyvalue', () => {
    it('adds a new row from the template after the last item', () => {
        click(document.querySelector('[data-keyvalue-addnew]'));
        const rows = items();
        expect(rows).toHaveLength(3);
        expect(rows[2].getAttribute('data-keyvalue-item')).toBe('kv');
        expect(rows[2].hasAttribute('style')).toBe(false);
        expect(rows[2].hasAttribute('data-keyvalue-nosort')).toBe(false);
        expect(document.activeElement).toBe(keyOf(rows[2]));
        // The template stays in place for the next add.
        expect(document.querySelector('[data-keyvalue-template]')).not.toBeNull();
    });

    it('removes a row and its data entry and emits change', () => {
        const change = vi.fn();
        document.querySelector('[data-keyvalue-data]').addEventListener('change', change);
        click(items()[0].querySelector('[data-keyvalue-remove]'));
        expect(items()).toHaveLength(1);
        expect(data()).toEqual([{ b: '2' }]);
        expect(change).toHaveBeenCalledOnce();
    });

    it('stores non-ASCII characters as \\u escapes in the hidden value', () => {
        page([{ a: 'é' }, { b: '2' }]);
        click(items()[1].querySelector('[data-keyvalue-remove]'));
        expect(document.querySelector('[data-keyvalue-data]').value).toBe('[{"a":"\\u00e9"}]');
        expect(data()).toEqual([{ a: 'é' }]);
    });

    it('renames a key on blur and updates the value', () => {
        const first = items()[0];
        keyOf(first).value = 'alpha';
        valueOf(first).value = ' one ';
        blur(keyOf(first));
        expect(data()).toEqual([{ alpha: 'one' }, { b: '2' }]);
        expect(keyOf(first).getAttribute('data-keyvalue-key')).toBe('alpha');
        expect(tips.removed).toContain(first.querySelector('.g-keyvalue-wrapper'));
    });

    it('updates the value of an existing key on Enter in the value field', () => {
        const second = items()[1];
        valueOf(second).value = 'two';
        fire(valueOf(second), 'keydown', { key: 'Enter' }, KeyboardEvent);
        expect(data()).toEqual([{ a: '1' }, { b: 'two' }]);
    });

    it('flags duplicate keys with a tooltip and keeps the data unchanged', () => {
        const second = items()[1];
        keyOf(second).value = 'a';
        blur(keyOf(second));
        const wrapper = second.querySelector('.g-keyvalue-wrapper');
        expect(second.classList.contains('g-keyvalue-warning')).toBe(true);
        expect(wrapper.getAttribute('data-tip')).toBe('GENESIS_PLATFORM_JS_KEYVALUE_DUPLICATE');
        expect(tips.shown).toEqual([wrapper]);
        expect(data()).toEqual([{ a: '1' }, { b: '2' }]);
        // The original key is kept so the user can fix the duplicate.
        expect(keyOf(second).getAttribute('data-keyvalue-key')).toBe('b');
    });

    it('flags excluded keys', () => {
        const first = items()[0];
        keyOf(first).value = 'id';
        blur(keyOf(first));
        expect(first.classList.contains('g-keyvalue-excluded')).toBe(true);
        expect(first.querySelector('.g-keyvalue-wrapper').getAttribute('data-tip')).toBe('GENESIS_PLATFORM_JS_KEYVALUE_EXCLUDED');
        // The old key is dropped and the excluded one is never stored; the
        // empty slot keeps the row indexes aligned with the data.
        expect(data()).toEqual([{}, { b: '2' }]);
    });

    it('fills a new row into the data on blur', () => {
        click(document.querySelector('[data-keyvalue-addnew]'));
        const added = items()[2];
        keyOf(added).value = 'c';
        valueOf(added).value = '3';
        blur(keyOf(added));
        expect(data()).toEqual([{ a: '1' }, { b: '2' }, { c: '3' }]);
    });

    it('rebuilds the rows from the data on the "update" event', () => {
        const field = document.querySelector('[data-keyvalue-data]');
        field.value = JSON.stringify([{ x: '9' }]);
        field.dispatchEvent(new Event('update', { bubbles: true }));
        expect(items().map((item) => [keyOf(item).value, valueOf(item).value])).toEqual([['x', '9']]);
    });

    it('moves the data entry when a row is reordered with the keyboard', () => {
        fire(document.querySelector('.g-keyvalue-field ul'), 'mouseover');
        const handle = items()[1].querySelector('.fa-reorder');
        fire(handle, 'keydown', { key: 'ArrowUp', altKey: true }, KeyboardEvent);
        expect(data()).toEqual([{ b: '2' }, { a: '1' }]);
        expect(items().map((item) => keyOf(item).value)).toEqual(['b', 'a']);
    });
});

describe('particles/keyvalue edge cases', () => {
    const field = () => document.querySelector('[data-keyvalue-data]');

    it('creates the sortable list once and ignores moves that keep the order', () => {
        const list = document.querySelector('.g-keyvalue-field ul');
        fire(list, 'mouseover');
        const sortable = list.SimpleSort;
        fire(list, 'mouseover');
        expect(list.SimpleSort).toBe(sortable);

        const change = vi.fn();
        field().addEventListener('change', change);
        fire(items()[0].querySelector('.fa-reorder'), 'keydown', { key: 'ArrowUp', altKey: true }, KeyboardEvent);
        expect(change).not.toHaveBeenCalled();
        expect(data()).toEqual([{ a: '1' }, { b: '2' }]);
    });

    it('reorders rows that are not tied to a data field without failing', () => {
        html(`<div class="g-keyvalue-field"><ul>${row('a', '1')}${row('b', '2')}</ul></div>`);
        fire(document.querySelector('.g-keyvalue-field ul'), 'mouseover');
        fire(items()[1].querySelector('.fa-reorder'), 'keydown', { key: 'ArrowUp', altKey: true }, KeyboardEvent);
        expect(items().map((item) => keyOf(item).value)).toEqual(['b', 'a']);
    });

    it('adds the first row of an empty list at the top', () => {
        page([]);
        document.querySelector('[data-keyvalue-template]').setAttribute('data-keyvalue-template', '');
        click(document.querySelector('[data-keyvalue-addnew]'));
        expect(items()).toHaveLength(1);
        expect(document.querySelector('ul').firstElementChild).toBe(items()[0]);
        expect(items()[0].getAttribute('data-keyvalue-item')).toBe('');
    });

    it('adds rows from templates without a key input and ignores incomplete markup', () => {
        const template = document.querySelector('[data-keyvalue-template]');
        template.querySelector('[data-keyvalue-key]').remove();
        const focused = document.activeElement;
        click(document.querySelector('[data-keyvalue-addnew]'));
        expect(items()).toHaveLength(3);
        expect(document.activeElement).toBe(focused);

        template.remove();
        click(document.querySelector('[data-keyvalue-addnew]'));
        expect(items()).toHaveLength(3);
    });

    it('ignores rows outside a settings parameter', () => {
        html(`<ul>${row('a', '1')}</ul>`);
        const loose = items()[0];
        keyOf(loose).value = 'z';
        expect(() => blur(keyOf(loose))).not.toThrow();
        click(loose.querySelector('[data-keyvalue-remove]'));
        expect(items()).toHaveLength(1);
        expect(keyOf(loose).getAttribute('data-keyvalue-key')).toBe('a');
    });

    it('ignores rows without the expected wrapper', () => {
        const first = items()[0];
        first.querySelector('.g-keyvalue-wrapper').classList.remove('g-keyvalue-wrapper');
        keyOf(first).value = 'renamed';
        blur(keyOf(first));
        expect(data()).toEqual([{ a: '1' }, { b: '2' }]);
    });

    it('does not store a row whose key is empty', () => {
        click(document.querySelector('[data-keyvalue-addnew]'));
        const added = items()[2];
        valueOf(added).value = '';
        blur(keyOf(added));
        expect(data()).toEqual([{ a: '1' }, { b: '2' }]);
        expect(keyOf(added).getAttribute('data-keyvalue-key')).toBe('');
        expect(added.querySelector('.g-keyvalue-wrapper').hasAttribute('data-tip')).toBe(false);
    });

    it('flags a duplicate even when the tooltip registry has no tooltip for the row', () => {
        const get = vi.spyOn(window.Genesis.tips, 'get').mockReturnValue(null);
        const second = items()[1];
        keyOf(second).value = 'a';
        blur(keyOf(second));
        expect(get).toHaveBeenCalledWith(second.querySelector('.g-keyvalue-wrapper'));
        expect(second.classList.contains('g-keyvalue-warning')).toBe(true);
        expect(tips.shown).toEqual([]);
    });

    it('only commits on Enter, not on other keys', () => {
        const second = items()[1];
        valueOf(second).value = 'typed';
        fire(valueOf(second), 'keydown', { key: 'a' }, KeyboardEvent);
        expect(data()).toEqual([{ a: '1' }, { b: '2' }]);
    });

    it('does not rebuild rows on "update" without a template', () => {
        document.querySelector('[data-keyvalue-template]').remove();
        field().value = JSON.stringify([{ x: '9' }]);
        field().dispatchEvent(new Event('update', { bubbles: true }));
        expect(items().map((item) => keyOf(item).value)).toEqual(['a', 'b']);
    });
});
