// lm/inheritance: atoms, incomplete markup and error responses.
import { beforeEach, describe, expect, it, vi } from 'vitest';
import ui from '@admin/ui/index.js';
import '@admin/lm/inheritance/index.js';
import { adminContainer, click, finishModalAnimations, fire, flush, formBody, mockFetch, textResponse } from '../../../helpers.js';

const modal = ui.modal;

const settings = ({ outline = 'home', includes = 'attributes', formData = '{"type":"atom","subtype":"analytics","id":"atom-1"}', overlays = true } = {}) => `
<form data-g-inheritance-settings='${formData}'>
  <div class="g-tabs"><ul>
    <li class="active"><a id="g-settings-atom-tab" href="#"><i class="fa fa-unlock"></i></a></li>
    <li class="active"><a id="g-settings-block-tab" href="#"><i class="fa fa-unlock"></i></a></li>
    <li class="active"><span><i class="fa fa-lock" data-anchorless></i></span></li>
  </ul></div>
  <div id="g-settings-atom">${overlays ? '<div class="g-inherit" style="display:none"></div>' : ''}<span class="old">atom settings</span></div>
  <div id="g-settings-block-attributes">${overlays ? '<div class="g-inherit" style="display:none"></div>' : ''}</div>
  <div id="g-settings-inheritance" class="settings-block">
    <div class="settings-param"><span class="settings-param-title">Outline</span><span class="g-item"></span>
      <select name="inherit[outline]"><option value="">None</option><option value="home" ${outline === 'home' ? 'selected' : ''}>Home</option></select>
    </div>
    <label><input type="radio" name="inherit[mode]" value="inherit" checked> Inherit</label>
    <input type="hidden" name="inherit[include]" value="${includes}">
    <input type="checkbox" data-multicheckbox-field="inherit[include]" value="attributes" ${includes.includes('attributes') ? 'checked' : ''}>
    <input type="checkbox" data-multicheckbox-field="inherit[include]" value="block" ${includes.includes('block') ? 'checked' : ''}>
    <div id="g-inherit-atom"><label><input type="radio" name="inherit[atom]" value="atom-9" checked><i class="fa fa-info-circle"></i></label></div>
  </div>
</form>`;

const container = () => document.querySelector('.genesis-dialog:not(.genesis-closing) .genesis-content');
const topDialog = () => Array.from(document.querySelectorAll('.genesis-dialog:not(.genesis-closing) .genesis-content')).pop();
const $ = (selector) => container().querySelector(selector);

describe('lm/inheritance: atoms and edge cases', () => {
    beforeEach(() => {
        finishModalAnimations();
        adminContainer('<select id="configuration-selector"><option value="default" selected>Default</option></select>');
    });

    it('atoms use the atoms endpoints and refresh the atom panel', async () => {
        modal.open({ content: settings() });
        const fetchMock = mockFetch(() => ({ success: true, html: { 'g-settings-atom': '<span class="fresh">inherited atom</span>' } }));
        fire($('[name="inherit[outline]"]'), 'change');
        await flush();
        expect(fetchMock.calls[0].url).toBe('/administrator/index.php?option=com_genesis&view=atoms/list&format=json');
        expect(formBody(fetchMock.calls[0].body)).toMatchObject({ type: 'atom', subtype: 'analytics', id: 'atom-1' });
        expect($('#g-settings-atom').textContent).toBe('inherited atom');

        // Unchanged outline with a selected atom asks for that atom.
        fire($('[name="inherit[outline]"]'), 'change');
        await flush();
        expect(fetchMock.calls[1].url).toBe('/administrator/index.php?option=com_genesis&view=atoms&format=json');
        expect(formBody(fetchMock.calls[1].body)).toMatchObject({ selected: 'atom-9', id: 'atom-9' });
    });

    it('a form without settings data posts empty type and subtype', async () => {
        modal.open({ content: settings({ formData: '' }) });
        const fetchMock = mockFetch(() => ({ success: true, html: {} }));
        fire($('[name="inherit[outline]"]'), 'change');
        await flush();
        const body = formBody(fetchMock.calls[0].body);
        expect(body.type).toBe('');
        expect(body.subtype).toBe('');
        // Not an atom: the layouts endpoint is used.
        expect(fetchMock.calls[0].url).toMatch(/view=layouts[&/]/);
    });

    it('outline changes outside a complete settings form are ignored', async () => {
        const fetchMock = mockFetch(() => ({ success: true, html: {} }));
        modal.open({ content: '<div class="settings-param"><select name="inherit[outline]"><option value="home" selected>Home</option></select></div>' });
        fire($('[name="inherit[outline]"]'), 'change');
        await flush();
        expect(fetchMock.calls).toHaveLength(0);
    });

    it('a non-JSON error is shown full width', async () => {
        modal.open({ content: settings() });
        mockFetch(() => textResponse('<b>Server exploded</b>', 500));
        fire($('[name="inherit[outline]"]'), 'change');
        await flush();
        expect(topDialog()).not.toBe(container());
        expect(topDialog().textContent).toBe('Server exploded');
        expect(topDialog().style.width).toBe('90%');
    });

    it('a response arriving after the modal closed changes nothing', async () => {
        modal.open({ content: settings() });
        const form = container().querySelector('form');
        const fetchMock = mockFetch(() => ({ success: true, html: { 'g-settings-atom': '<span>late</span>' } }));
        fire($('[name="inherit[outline]"]'), 'change');
        modal.close();
        finishModalAnimations();
        await flush();
        expect(fetchMock.calls).toHaveLength(1);
        expect(form.querySelector('#g-settings-atom').textContent).toBe('atom settings');
    });

    it('include checkboxes need an outline field and a mode', () => {
        const fetchMock = mockFetch(() => ({ success: true, html: {} }));
        adminContainer('<div id="g-settings-inheritance"><input type="checkbox" data-multicheckbox-field value="attributes" checked></div>' +
            '<a id="g-settings-atom-tab"><i class="fa fa-unlock"></i></a><div id="g-settings-atom"></div>');
        fire(document.querySelector('[data-multicheckbox-field]'), 'change');
        expect(document.querySelector('#g-settings-atom-tab i').className).toBe('fa fa-unlock');

        document.querySelector('#g-settings-inheritance').insertAdjacentHTML('beforeend', '<input name="inherit[outline]" value="home">');
        fire(document.querySelector('[data-multicheckbox-field]'), 'change');
        expect(document.querySelector('#g-settings-atom-tab i').className).toBe('fa fa-unlock');
        expect(fetchMock.calls).toHaveLength(0);
    });

    it('locks and unlocks tabs whose panels have no inherit overlay', () => {
        modal.open({ content: settings({ includes: '', overlays: false }) });
        mockFetch(() => ({ success: true, html: {} }));
        const block = $('[data-multicheckbox-field][value="block"]');
        block.checked = true;
        fire(block, 'change', { noRefresh: true });
        expect($('#g-settings-block-tab i').className).toBe('fa fa-lock');
        block.checked = false;
        fire(block, 'change', { noRefresh: true });
        expect($('#g-settings-block-tab i').className).toBe('fa fa-unlock');
    });

    it('mode changes without an open modal do nothing', () => {
        adminContainer('<input type="radio" name="inherit[mode]" value="inherit" checked><input name="inherit[outline]" value="home">');
        const changed = vi.fn();
        document.querySelector('[name="inherit[outline]"]').addEventListener('change', changed);
        fire(document.querySelector('[name="inherit[mode]"]'), 'change');
        expect(changed).not.toHaveBeenCalled();
    });

    it('the info icon opens atom instances with the current outline as fallback', async () => {
        modal.open({ content: settings({ outline: '' }) });
        const fetchMock = mockFetch(() => ({ success: false, message: 'Gone' }));
        click($('#g-inherit-atom .fa-info-circle'));
        await flush();
        expect(fetchMock.calls[0].url).toContain('view=atoms/instance&');
        expect(formBody(fetchMock.calls[0].body)).toEqual({ id: 'atom-9', outline: 'default' });
        // A failed load can be dismissed by clicking the overlay.
        expect(topDialog().textContent).toContain('Gone');
        click(document.querySelectorAll('.genesis-dialog:not(.genesis-closing) .genesis-overlay')[1]);
        expect(topDialog()).toBe(container());
    });

    it('the info icon does nothing without an outline field or an item', () => {
        const fetchMock = mockFetch(() => ({ success: true, html: '' }));
        adminContainer('<div id="g-inherit-atom"><span><i class="fa fa-info-circle"></i></span></div>');
        const event = click(document.querySelector('.fa-info-circle'));
        expect(event.defaultPrevented).toBe(true);
        expect(fetchMock.calls).toHaveLength(0);
        expect(container()).toBeNull();
    });

    it('lock clicks map block tabs to the "block" include and ignore unknown tabs', () => {
        modal.open({ content: settings({ includes: '' }) });
        mockFetch(() => ({ success: true, html: {} }));
        const block = $('[data-multicheckbox-field][value="block"]');
        fire($('#g-settings-block-tab i'), 'mouseup', {}, MouseEvent);
        expect(block.checked).toBe(true);

        const attributes = $('[data-multicheckbox-field][value="attributes"]');
        fire($('[data-anchorless]'), 'mouseup', {}, MouseEvent);
        expect(attributes.checked).toBe(false);
        expect(block.checked).toBe(true);
    });
});
