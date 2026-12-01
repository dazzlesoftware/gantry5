import { beforeAll, beforeEach, describe, expect, it } from 'vitest';
import { click, fire, html } from '../../helpers.js';

let Assignments;

const item = (title, name, value = 0, extra = '') => `
    <label class="settings-param" ${extra}>
        <span class="enabler"><input type="hidden" name="assignments[${name}]" value="${value}"><span class="toggle"><span class="knob"></span></span></span>
        <span class="settings-param-title">${title}</span>
    </label>`;

const page = () => html(`
    <div id="assignments">
        <div class="g-filter-actions">
            <div data-g-global-filter><div class="search settings-block"><input type="text" id="global"></div></div>
            <label><input type="checkbox" data-assignments-enabledonly id="enabled-only"></label>
            <button id="global-check" data-g-assignments-check>All</button>
            <button id="global-uncheck" data-g-assignments-uncheck>None</button>
        </div>
        <button data-save="Assignments" disabled>Save</button>
        <div class="card" id="menu">
            <h4><span class="search"><input type="text" id="menu-search"></span>
                <span id="menu-check" data-g-assignments-check>all</span><span id="menu-uncheck" data-g-assignments-uncheck>none</span></h4>
            ${item('Home Page', 'menu][home', 1)}
            ${item('About Us', 'menu][about')}
            ${item('Contact', 'menu][contact')}
        </div>
        <div class="card" id="language">
            <h4><span class="search"><input type="text" id="language-search"></span>
                <span id="language-check" data-g-assignments-check>all</span><span data-g-assignments-uncheck>none</span></h4>
            ${item('English', 'language][en')}
            <div data-g-assignments-group="parent-1" style="display:none"></div>
            ${item('French Canada', 'language][fr', 0, 'data-g-assignments-parent="parent-1"')}
        </div>
    </div>`);

const value = (name) => document.querySelector(`[name="assignments[${name}]"]`).value;
const rowOf = (title) => Array.from(document.querySelectorAll('.settings-param-title')).find((label) => label.textContent === title).closest('label');

beforeAll(async () => {
    page();
    Assignments = (await import('@admin/assignments/index.js')).default;
});

beforeEach(() => {
    page();
});

describe('assignments', () => {
    it('checks and unchecks every visible item of one card', () => {
        rowOf('Contact').style.display = 'none';
        click(document.querySelector('#menu-check'));
        expect(value('menu][home')).toBe('1');
        expect(value('menu][about')).toBe('1');
        // Hidden (filtered out) rows are left untouched.
        expect(value('menu][contact')).toBe('0');
        // Other cards are untouched.
        expect(value('language][en')).toBe('0');

        click(document.querySelector('#menu-uncheck'));
        expect(value('menu][home')).toBe('0');
        expect(value('menu][about')).toBe('0');
    });

    it('disables unassigned hidden inputs so they are not submitted', () => {
        click(document.querySelector('#menu-uncheck'));
        expect(document.querySelector('[name="assignments[menu][home]"]').disabled).toBe(true);
        click(document.querySelector('#menu-check'));
        expect(document.querySelector('[name="assignments[menu][home]"]').disabled).toBe(false);
    });

    it('checks every card through the global toggle and re-enables the save button', () => {
        click(document.querySelector('#global-check'));
        ['menu][home', 'menu][about', 'menu][contact', 'language][en', 'language][fr'].forEach((name) => {
            expect(value(name)).toBe('1');
        });
        expect(document.querySelector('[data-save]').disabled).toBe(false);

        click(document.querySelector('#global-uncheck'));
        expect(value('language][fr')).toBe('0');
    });

    it('toggles a single item when its label is clicked, but not from the toggle knob', () => {
        const input = document.querySelector('[name="assignments[menu][home]"]');
        const changes = [];
        input.addEventListener('change', () => changes.push(input.value));

        click(rowOf('Home Page').querySelector('.settings-param-title'));
        expect(input.value).toBe('0');
        expect(changes).toEqual(['0']);

        // The toggle itself is handled by ui/togglers.js.
        click(rowOf('Home Page').querySelector('.knob'));
        expect(changes).toEqual(['0']);
    });

    it('filters the labels of a card by word prefix', () => {
        const search = document.querySelector('#menu-search');
        search.value = 'us';
        fire(search, 'input');
        expect(rowOf('Home Page').style.display).toBe('none');
        expect(rowOf('About Us').style.display).toBe('block');
        expect(rowOf('Contact').style.display).toBe('none');

        search.value = '';
        fire(search, 'input');
        expect(rowOf('Home Page').style.display).toBe('block');
        expect(document.querySelector('#menu').style.display).toBe('inline-block');
    });

    it('reveals the parent group of a matching child', () => {
        const search = document.querySelector('#language-search');
        search.value = 'canada';
        fire(search, 'input');
        expect(rowOf('French Canada').style.display).toBe('block');
        expect(document.querySelector('[data-g-assignments-group="parent-1"]').style.display).toBe('block');
        expect(rowOf('English').style.display).toBe('none');
    });

    it('applies the global filter to every card and hides cards without matches', () => {
        const global = document.querySelector('#global');
        global.value = 'english';
        fire(global, 'input');
        expect(rowOf('English').style.display).toBe('block');
        expect(document.querySelector('#language').style.display).toBe('inline-block');
        expect(document.querySelector('#menu').style.display).toBe('none');
    });

    it('shows only enabled items when "hide unassigned" is checked', () => {
        const onlyEnabled = document.querySelector('#enabled-only');
        onlyEnabled.checked = true;
        fire(onlyEnabled, 'change');
        expect(rowOf('Home Page').style.display).toBe('block');
        expect(rowOf('About Us').style.display).toBe('none');
        // No enabled language: the whole card is hidden.
        expect(document.querySelector('#language').style.display).toBe('none');

        onlyEnabled.checked = false;
        fire(onlyEnabled, 'change');
        expect(rowOf('About Us').style.display).toBe('block');
    });

    it('exposes its handlers', () => {
        expect(Object.keys(Assignments)).toEqual(expect.arrayContaining(['toggleSection', 'filterSection', 'treatLabel', 'globalToggleSection', 'globalFilterSection']));
        // A toggle outside of any card is ignored.
        const loose = document.createElement('span');
        loose.setAttribute('data-g-assignments-check', '');
        document.body.append(loose);
        expect(() => Assignments.toggleSection(new Event('click'), loose)).not.toThrow();
    });
    it('toggles from a touch without the emulated click', () => {
        const touch = fire(document.querySelector('#menu-check'), 'touchend');
        expect(touch.defaultPrevented).toBe(true);
        expect(value('menu][about')).toBe('1');
    });

    it('assigns an unassigned item from its label although its input is disabled (regression)', () => {
        // The template disables the input of unassigned items so they are not posted; the
        // label skipped disabled inputs and could only ever unassign.
        const row = rowOf('About Us');
        const input = row.querySelector('input');
        input.disabled = true;
        click(row.querySelector('.settings-param-title'));
        expect(value('menu][about')).toBe('1');
        expect(input.disabled).toBe(false);
        click(row.querySelector('.settings-param-title'));
        expect(value('menu][about')).toBe('0');
        expect(input.disabled).toBe(true);
    });

    it('leaves the label of an item that cannot be assigned alone', () => {
        // Such items show a ban icon instead of the toggle (enable field "turned_off").
        const row = rowOf('About Us');
        row.querySelector('.toggle').outerHTML = '<span><i class="fa fa-ban"></i></span>';
        row.querySelector('input').disabled = true;
        click(row.querySelector('.settings-param-title'));
        expect(value('menu][about')).toBe('0');

        const home = rowOf('Home Page');
        home.querySelector('.toggle').remove();
        click(home.querySelector('.settings-param-title'));
        expect(value('menu][home')).toBe('1');
    });

    it('leaves a label without an input alone', () => {
        const row = rowOf('About Us');
        row.querySelector('input').remove();
        expect(() => click(row.querySelector('.settings-param-title'))).not.toThrow();
        expect(row.querySelector('.enabler').children).toHaveLength(1);
    });

    it('does nothing for a global toggle when no card offers that toggle', () => {
        html(`<div id="assignments"><div data-g-global-filter><button id="g" data-g-assignments-check>All</button></div>
            <button data-save="Assignments">Save</button></div>`);
        click(document.querySelector('#g'));
        expect(document.querySelector('[data-save]').disabled).toBe(false);
    });

    it('hides a card without labels while filtering and shows it again when cleared', () => {
        document.querySelector('#assignments').insertAdjacentHTML('beforeend',
            '<div class="card" id="empty"><h4><span class="search"><input type="text" id="empty-search"></span></h4></div>');
        const search = document.querySelector('#empty-search');
        search.value = 'x';
        fire(search, 'input');
        expect(document.querySelector('#empty').style.display).toBe('none');

        search.value = '';
        fire(search, 'input');
        expect(document.querySelector('#empty').style.display).toBe('inline-block');
    });

    it('treats items without a toggle as unassigned when only enabled items are shown', () => {
        rowOf('English').querySelector('.enabler').remove();
        const onlyEnabled = document.querySelector('#enabled-only');
        onlyEnabled.checked = true;
        fire(onlyEnabled, 'change');
        expect(rowOf('English').style.display).toBe('none');
    });

    it('ignores the global filter on a page without card searches', () => {
        html(`<div id="assignments"><div data-g-global-filter><div class="search"><input type="text" id="global" value="x"></div></div>
            <div class="card"><label><span class="settings-param-title">Alone</span></label></div></div>`);
        fire(document.querySelector('#global'), 'input');
        expect(document.querySelector('.card label').style.display).toBe('');
    });

    it('filters even when the global search box is missing', () => {
        html(`<div id="assignments"><label><input type="checkbox" data-assignments-enabledonly id="only" checked></label>
            <div class="card" id="c"><h4><span class="search"><input type="text"></span></h4>
            <label><span class="enabler"><input type="hidden" name="assignments[a]" value="0"></span><span class="settings-param-title">A</span></label></div></div>`);
        fire(document.querySelector('#only'), 'change');
        expect(document.querySelector('#c label').style.display).toBe('none');
        expect(document.querySelector('#c').style.display).toBe('none');
    });

    it('ignores a search field outside of a card', () => {
        document.querySelector('#assignments').insertAdjacentHTML('beforeend', '<div class="search"><input type="text" id="stray" value="home"></div>');
        fire(document.querySelector('#stray'), 'input');
        expect(rowOf('About Us').style.display).toBe('');
    });
});
