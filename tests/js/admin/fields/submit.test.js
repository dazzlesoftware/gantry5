import { describe, expect, it } from 'vitest';
import submit from '@admin/fields/submit.js';
import { html } from '../../helpers.js';

const form = (markup) => {
    html(`<form id="f">${markup}</form>`);
    return document.getElementById('f');
};

describe('fields/submit', () => {
    it('returns empty lists when there is no container', () => {
        expect(submit([], null)).toEqual({ valid: [], invalid: [] });
    });

    it('URL-encodes text values, skips disabled and nameless fields', () => {
        const root = form(`
            <input name="title" value="Hello & bye">
            <input name="off" value="x" disabled>
            <input value="no-name">
            <textarea name="body">a=b</textarea>`);
        const result = submit(root.elements, root);
        expect(result.valid).toEqual(['title=Hello%20%26%20bye', 'body=a%3Db']);
        expect(result.invalid).toEqual([]);
    });

    it('accepts a selector string and a dom-collection-like array as elements', () => {
        const root = form('<input name="a" value="1"><input name="b" value="2">');
        expect(submit('#f input', root).valid).toEqual(['a=1', 'b=2']);
        expect(submit([[root.elements[0]]], [root]).valid).toEqual(['a=1']);
    });

    it('sends only the checked radio of a group', () => {
        const root = form(`
            <input type="radio" name="mode" value="a">
            <input type="radio" name="mode" value="b" checked>
            <input type="radio" name="mode" value="c">`);
        expect(submit(root.elements, root).valid).toEqual(['mode=b']);
    });

    it('serializes checkboxes as 0/1 and prefers the checkbox over its hidden twin', () => {
        const root = form(`
            <input type="hidden" name="enabled" value="0">
            <input type="checkbox" name="enabled" checked>
            <input type="checkbox" name="other">`);
        const result = submit(root.elements, root);
        // The hidden twin is sent first and the checkbox state last, so the
        // server (last value wins) receives the checkbox state.
        expect(result.valid).toEqual(['enabled=0', 'enabled=1', 'other=0']);
    });

    it('omits unchecked checkboxes with submitUnchecked', () => {
        const root = form('<input type="checkbox" name="a"><input type="checkbox" name="b" checked>');
        expect(submit(root.elements, root, { submitUnchecked: true }).valid).toEqual(['b=1']);
    });

    it('serializes multiple selects as name[] entries', () => {
        const root = form(`<select name="tags" multiple>
            <option value="x" selected>x</option><option value="y">y</option><option value="z w" selected>z</option>
        </select>`);
        expect(submit(root.elements, root).valid).toEqual(['tags[]=x', 'tags[]=z%20w']);
    });

    it('skips fields whose override toggle is unchecked (inline or data-override-target)', () => {
        const root = form(`
            <div class="settings-param"><input type="checkbox" class="toggle"><input name="a" value="1"></div>
            <div class="settings-param"><input type="checkbox" checked><input name="b" value="2"></div>
            <input id="ov" type="checkbox">
            <input name="c" value="3" data-override-target="#ov">`);
        // The override checkboxes themselves are nameless, so only a, b, c are candidates.
        expect(submit(root.elements, root).valid).toEqual(['b=2']);
        document.getElementById('ov').checked = true;
        expect(submit(root.elements, root).valid).toEqual(['b=2', 'c=3']);
    });

    it('reports invalid fields but still serializes them; empty block-size skips validation', () => {
        const root = form(`
            <input name="req" required value="">
            <input name="block-size" required value="">
            <input name="pat" pattern="[0-9]+" value="abc">`);
        const result = submit(root.elements, root);
        expect(result.invalid.map((input) => input.name)).toEqual(['req', 'pat']);
        expect(result.valid).toEqual(['req=', 'block-size=', 'pat=abc']);
    });

    it('appends editable titles, ignoring collection templates', () => {
        const root = form(`
            <h4><span data-title-editable=" My Title "></span></h4>
            <h4><span data-title-editable="Item" data-collection-key="items[0][title]"></span></h4>
            <div data-collection-template><h4><span data-title-editable="tpl"></span></h4></div>`);
        expect(submit([], root).valid).toEqual(['title=My%20Title', 'items[0][title]=Item']);
        expect(submit([], root, { isRoot: true }).valid[0]).toBe('settings[title]=My%20Title');
    });
});
