import { beforeAll, beforeEach, describe, expect, it } from 'vitest';
import { fire, html } from '../../helpers.js';

let fields, flags;

const page = () => html(`
<div data-genesis-container>
    <button data-save="Styles"><span>Save</span></button>
    <div data-g-styles-defaults='{"styles[preset]":"preset1"}'></div>
    <div class="settings-block">
        <input type="hidden" name="styles[preset]" value="preset1">
        <div class="settings-param">
            <span class="settings-param-title">Accent</span>
            <input type="checkbox" class="settings-param-toggle" id="toggle-accent" checked>
            <div class="settings-param-field">
                <input type="text" name="styles[accent]" value="#ABCDEF">
                <a class="g-reset-field">reset</a>
            </div>
        </div>
        <div class="settings-param">
            <span class="settings-param-title">Enabled</span>
            <div class="settings-param-field"><input type="checkbox" name="styles[enabled]" value="1"></div>
        </div>
        <div class="settings-param">
            <span class="settings-param-title">Link</span>
            <div class="settings-param-field"><input type="text" class="g-urltemplate" name="styles[id]" value="7"></div>
        </div>
        <div class="settings-param"><a data-g-urltemplate="/edit/#ID#/view/#ID#" href="#">edit</a></div>
        <div class="settings-param">
            <select name="styles[font]"><option value="a">A</option><option value="b">B</option></select>
        </div>
    </div>
    <ul>
        <li><div data-g-styles='{"styles[accent]":"#ABCDEF","styles[font]":"a"}'></div></li>
        <li><div data-g-styles='{"styles[accent]":"#000000","styles[font]":"b"}'></div></li>
    </ul>
</div>`);

const accent = () => document.querySelector('[name="styles[accent]"]');
const indicatorOf = (element) => element.querySelector('i');
const refreshOriginals = () => document.body.dispatchEvent(new Event('updateOriginalFields'));

beforeAll(async () => {
    page();
    fields = (await import('@admin/fields/index.js')).default;
    flags = (await import('@admin/utils/flags-state.js')).default;
});

beforeEach(() => {
    page();
    refreshOriginals();
});

describe('fields/index collect', () => {
    it('collects every settings field, uses defaults for preset keys and records override states', () => {
        const values = fields.collect();
        expect(values.get('styles[accent]')).toBe('#ABCDEF');
        expect(values.get('styles[preset]')).toBe('preset1');
        expect(values.get('styles[font]')).toBe('a');
        expect(JSON.parse(values.get('__js__overrides'))).toEqual({ 'toggle-accent': true });
    });

    it('collects only requested keys', () => {
        const values = fields.collect(['styles[font]', 'missing']);
        expect([...values.keys()]).toEqual(['__js__overrides', 'styles[font]']);
    });

    it('returns false when the page has no settings fields', () => {
        html('<div></div>');
        expect(fields.collect()).toBe(false);
    });
});

describe('fields/index change tracking', () => {
    it('marks a changed field and the save button, and clears both when reverted', () => {
        const title = document.querySelector('.settings-param-title');
        const save = document.querySelector('[data-save]');
        accent().value = '#000000';
        fire(accent(), 'input');

        expect(indicatorOf(title).className).toContain('changes-indicator');
        expect(indicatorOf(save).className).toContain('changes-indicator');
        expect(flags.get('pending')).toBe(true);

        accent().value = '#ABCDEF';
        fire(accent(), 'input');
        expect(indicatorOf(title)).toBeNull();
        expect(indicatorOf(save)).toBeNull();
        expect(flags.get('pending')).toBe(false);
    });

    it('compares hex colours case-insensitively', () => {
        accent().value = '#abcdef';
        fire(accent(), 'input');
        expect(flags.get('pending')).toBe(false);
    });

    it('stores checkbox state as "1"/"0" in the field value', () => {
        const checkbox = document.querySelector('[name="styles[enabled]"]');
        checkbox.checked = true;
        fire(checkbox, 'change');
        expect(checkbox.value).toBe('1');
        checkbox.checked = false;
        fire(checkbox, 'change');
        expect(checkbox.value).toBe('0');
    });

    it('turns the override toggle on for preset-driven (forceOverride) changes', () => {
        const toggle = document.getElementById('toggle-accent');
        toggle.checked = false;
        refreshOriginals();
        accent().value = '#111111';
        fire(accent(), 'input', { forceOverride: true });
        expect(toggle.checked).toBe(true);
    });

    it('turns the override toggle on when the user changes an inherited value (it would not be saved otherwise)', () => {
        const toggle = document.getElementById('toggle-accent');
        toggle.checked = false;
        refreshOriginals();
        accent().value = '#222222';
        fire(accent(), 'input');
        expect(toggle.checked).toBe(true);
    });

    it('leaves the override toggle alone when the value goes back to the original', () => {
        const toggle = document.getElementById('toggle-accent');
        toggle.checked = false;
        refreshOriginals();
        accent().value = '#ABCDEF';
        fire(accent(), 'input');
        expect(toggle.checked).toBe(false);
    });

    it('marks fields added after load (new widgets) as changed', () => {
        const param = document.createElement('div');
        param.className = 'settings-param';
        param.innerHTML = '<span class="settings-param-title">New</span><input type="text" name="styles[new]" value="x">';
        document.querySelector('.settings-block').appendChild(param);
        fire(param.querySelector('input'), 'input');
        expect(indicatorOf(param.querySelector('.settings-param-title'))).not.toBeNull();
    });
});

describe('fields/index reset and blanks', () => {
    it('hides the reset button for empty fields on hover', () => {
        const reset = document.querySelector('.g-reset-field');
        const field = document.querySelector('.settings-param-field');
        fire(field, 'mouseover');
        expect(reset.style.display).toBe('');
        accent().value = '';
        fire(field, 'mouseover');
        expect(reset.style.display).toBe('none');
    });

    it('clears the field and emits change, input and keyup', () => {
        const events = [];
        ['change', 'input', 'keyup'].forEach((type) => accent().addEventListener(type, () => events.push(type)));
        fire(document.querySelector('.g-reset-field'), 'click');
        expect(accent().value).toBe('');
        expect(events).toEqual(['change', 'input', 'keyup']);
    });

    it('uses the selectize API when the field is selectized and ignores disabled fields', () => {
        let set = null;
        accent().selectizeInstance = { setValue: (value) => { set = value; } };
        fire(document.querySelector('.g-reset-field'), 'click');
        expect(set).toBe('');
        expect(accent().value).toBe('#ABCDEF');

        accent().disabled = true;
        delete accent().selectizeInstance;
        fire(document.querySelector('.g-reset-field'), 'click');
        expect(accent().value).toBe('#ABCDEF');
    });
});

describe('fields/index url template and presets', () => {
    it('rewrites the sibling link from the template', () => {
        const input = document.querySelector('.g-urltemplate');
        input.value = '42';
        fire(input, 'input');
        expect(document.querySelector('[data-g-urltemplate]').getAttribute('href')).toBe('/edit/42/view/42');
    });

    it('flags the preset that matches the current field values', () => {
        fields.compare.presets();
        const presets = document.querySelectorAll('[data-g-styles]');
        expect(presets[0].parentElement.classList.contains('g-preset-match')).toBe(true);
        expect(presets[1].parentElement.classList.contains('g-preset-match')).toBe(false);

        accent().value = '#000000';
        document.querySelector('[name="styles[font]"]').value = 'b';
        fields.compare.presets();
        expect(presets[0].parentElement.classList.contains('g-preset-match')).toBe(false);
        expect(presets[1].parentElement.classList.contains('g-preset-match')).toBe(true);
    });

    it('keeps the server selection after a page swap (statechangeEnd)', () => {
        const presets = document.querySelectorAll('[data-g-styles]');
        presets[0].parentElement.classList.remove('g-preset-match');
        presets[1].parentElement.classList.add('g-preset-match');
        document.body.dispatchEvent(new Event('statechangeEnd'));
        expect(presets[1].parentElement.classList.contains('g-preset-match')).toBe(true);
        expect(presets[0].parentElement.classList.contains('g-preset-match')).toBe(false);
    });
});

describe('fields/index edge cases', () => {
    it('compares every selected value of a multiple select', () => {
        document.querySelector('.settings-block').insertAdjacentHTML('beforeend', `<div class="settings-param"><span class="settings-param-title">Tags</span>
            <select multiple name="styles[tags]"><option value="a" selected>A</option><option value="b">B</option></select></div>`);
        refreshOriginals();
        const select = document.querySelector('[name="styles[tags]"]');
        select.options[1].selected = true;
        fire(select, 'change');
        const title = select.closest('.settings-param').querySelector('.settings-param-title');
        expect(indicatorOf(title).className).toContain('changes-indicator');
        expect(flags.get('pending')).toBe(true);
    });

    it('turns the override toggle off when a preset change restores the original value', () => {
        const toggle = document.getElementById('toggle-accent');
        accent().value = '#ABCDEF';
        fire(accent(), 'input', { forceOverride: true });
        expect(toggle.checked).toBe(false);
    });

    it('marks a field inside a heading on the heading itself and restores its own icon', () => {
        document.querySelector('.settings-block').insertAdjacentHTML('beforeend',
            '<h4 id="head"><i class="fa fa-cube"></i><input type="text" name="styles[title]" value="T"></h4>');
        refreshOriginals();
        const input = document.querySelector('[name="styles[title]"]');
        const head = document.querySelector('#head');
        input.value = 'Changed';
        fire(input, 'input');
        expect(head.querySelectorAll('i')).toHaveLength(1);
        expect(head.querySelector('i').className).toContain('changes-indicator');

        input.value = 'T';
        fire(input, 'input');
        // The heading keeps its original icon instead of losing it.
        expect(head.querySelector('i').className).toBe('fa fa-cube');
    });

    it('ignores fields outside of a settings parameter and links without a template parent', () => {
        document.querySelector('.settings-block').insertAdjacentHTML('beforeend',
            '<input type="text" name="styles[loose]" value="1" id="loose"><input type="text" class="g-urltemplate" id="tpl" value="9">');
        refreshOriginals();
        const loose = document.querySelector('#loose');
        loose.value = '2';
        fire(loose, 'input');
        fire(document.querySelector('#tpl'), 'input');
        expect(document.querySelector('[data-save] i')).toBeNull();
        expect(document.querySelector('[data-g-urltemplate]').getAttribute('href')).toBe('#');
    });

    it('does not fail when the indicator was removed before the change was reverted', () => {
        accent().value = '#000000';
        fire(accent(), 'input');
        const title = accent().closest('.settings-param').querySelector('.settings-param-title');
        indicatorOf(title).remove();
        accent().value = '#ABCDEF';
        fire(accent(), 'input');
        expect(title.textContent).toBe('Accent');
        expect(indicatorOf(title)).toBeNull();
    });
});
