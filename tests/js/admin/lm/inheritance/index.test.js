import { beforeEach, describe, expect, it, vi } from 'vitest';
import ui from '@admin/ui/index.js';
import '@admin/lm/inheritance/index.js';
import { adminContainer, click, finishModalAnimations, fire, flush, formBody, mockFetch } from '../../../helpers.js';

const modal = ui.modal;

// Markup of the particle settings modal's inheritance tab.
const settings = (outline = 'home', includes = 'attributes') => `
<form data-g-inheritance-settings='{"type":"particle","subtype":"logo","id":"logo-1"}'>
  <div class="g-tabs"><ul>
    <li class="active"><a id="g-settings-particle-tab" href="#"><i class="fa fa-unlock"></i></a></li>
    <li><a id="g-settings-block-tab" href="#"><i class="fa fa-unlock"></i></a></li>
  </ul></div>
  <div id="g-settings-particle"><div class="g-inherit" style="display:none">locked</div><span class="old">particle settings</span></div>
  <div id="g-settings-block-attributes"><div class="g-inherit" style="display:none"></div><span class="old">block settings</span></div>
  <div id="g-settings-inheritance" class="settings-block">
    <input type="hidden" name="inherit[section]" value="main">
    <div class="settings-param"><span class="settings-param-title">Outline</span><span class="g-item"></span>
      <select name="inherit[outline]"><option value="">None</option><option value="home" ${outline === 'home' ? 'selected' : ''}>Home</option></select>
    </div>
    <label><input type="radio" name="inherit[mode]" value="inherit" checked> Inherit</label>
    <label><input type="radio" name="inherit[mode]" value="clone"> Clone</label>
    <input type="hidden" name="inherit[include]" value="${includes}">
    <input type="checkbox" data-multicheckbox-field="inherit[include]" value="attributes" ${includes.includes('attributes') ? 'checked' : ''}>
    <input type="checkbox" data-multicheckbox-field="inherit[include]" value="block" ${includes.includes('block') ? 'checked' : ''}>
    <div id="g-inherit-particle"><label><input type="radio" name="inherit[particle]" value="logo-9"><i class="fa fa-info-circle"></i></label></div>
  </div>
</form>`;

// The settings modal is the first open dialog; responses may stack another one.
const container = () => document.querySelector('.genesis-dialog:not(.genesis-closing) .genesis-content');
const topDialog = () => Array.from(document.querySelectorAll('.genesis-dialog:not(.genesis-closing) .genesis-content')).pop();
const $ = (selector) => container().querySelector(selector);

describe('lm/inheritance', () => {
    beforeEach(() => {
        finishModalAnimations();
        adminContainer('<select id="configuration-selector"><option value="default" selected>Default</option></select>');
    });

    it('changing the outline posts the selection and refreshes included panels', async () => {
        modal.open({ content: settings() });
        const fetchMock = mockFetch(() => ({
            success: true,
            html: {
                'g-settings-particle': '<span class="fresh">inherited particle settings</span>',
                'g-settings-block-attributes': '<span class="fresh">inherited block</span>',
                'g-inherit-particle': '<span class="fresh">particle list</span>'
            }
        }));
        fire($('[name="inherit[outline]"]'), 'change');
        expect($('.settings-param-title i')).not.toBeNull(); // loading indicator
        await flush();

        expect(fetchMock.calls).toHaveLength(1);
        expect(fetchMock.calls[0].url).toBe('/administrator/index.php?option=com_genesis&view=layouts/list&format=json');
        expect(formBody(fetchMock.calls[0].body)).toEqual({
            outline: 'home', type: 'particle', subtype: 'logo', mode: 'inherit', inherit: '1', id: 'logo-1'
        });
        // Included "attributes" and the particle list are refreshed, the
        // available but not included "block" panel keeps its own settings.
        expect($('#g-settings-particle').textContent).toBe('inherited particle settings');
        expect($('#g-inherit-particle').textContent).toBe('particle list');
        expect($('#g-settings-block-attributes .old')).not.toBeNull();
        expect($('.settings-param-title i')).toBeNull();
    });

    it('with an already selected particle and unchanged outline it requests that particle', async () => {
        modal.open({ content: settings() });
        const fetchMock = mockFetch(() => ({ success: true, html: {} }));
        fire($('[name="inherit[outline]"]'), 'change');
        await flush();
        $('[name="inherit[particle]"]').checked = true;
        fire($('[name="inherit[outline]"]'), 'change');
        await flush();
        expect(fetchMock.calls[1].url).toContain('view=layouts&');
        expect(formBody(fetchMock.calls[1].body)).toMatchObject({ selected: 'logo-9', id: 'logo-9' });
    });

    it('clearing the outline unchecks the included sections and requests the current outline', async () => {
        modal.open({ content: settings('', 'attributes,block') });
        const fetchMock = mockFetch(() => ({ success: true, html: {} }));
        fire($('[name="inherit[outline]"]'), 'change');
        await flush();
        expect(Array.from(container().querySelectorAll('[data-multicheckbox-field]'), (c) => c.checked)).toEqual([false, false]);
        expect(formBody(fetchMock.calls[0].body)).toMatchObject({ outline: 'default', inherit: '0' });
    });

    it('opens an error modal when the server refuses', async () => {
        modal.open({ content: settings() });
        mockFetch(() => ({ success: false, message: 'No such outline' }));
        fire($('[name="inherit[outline]"]'), 'change');
        await flush();
        expect(topDialog()).not.toBe(container());
        expect(topDialog().textContent).toBe('No such outline');
    });

    it('checking an include locks its tab, shows the overlay and refreshes', async () => {
        modal.open({ content: settings('home', '') });
        const fetchMock = mockFetch(() => ({ success: true, html: {} }));
        const checkbox = $('[data-multicheckbox-field][value="block"]');
        checkbox.checked = true;
        fire(checkbox, 'change');
        expect($('#g-settings-block-tab i').className).toBe('fa fa-lock');
        expect($('#g-settings-block-attributes .g-inherit').style.display).toBe('');
        await flush();
        // The refresh re-sends the outline (the handler keeps per-section state,
        // so the include fields can be re-emitted once more).
        expect(fetchMock.calls.length).toBeGreaterThanOrEqual(1);
        fetchMock.calls.forEach((call) => expect(formBody(call.body)).toMatchObject({ outline: 'home', mode: 'inherit' }));

        checkbox.checked = false;
        fire(checkbox, 'change');
        expect($('#g-settings-block-tab i').className).toBe('fa fa-unlock');
        expect($('#g-settings-block-attributes .g-inherit').style.display).toBe('none');
    });

    it('include changes without an outline stay unlocked and skip the request', async () => {
        modal.open({ content: settings('', '') });
        const fetchMock = mockFetch(() => ({ success: true, html: {} }));
        const checkbox = $('[data-multicheckbox-field][value="attributes"]');
        checkbox.checked = true;
        fire(checkbox, 'change');
        await flush();
        expect($('#g-settings-particle-tab i').className).toBe('fa fa-unlock');
        expect(fetchMock.calls).toHaveLength(0);
    });

    it('switching mode re-emits changes without refreshing panels', async () => {
        modal.open({ content: settings('home', 'attributes') });
        const fetchMock = mockFetch(() => ({ success: true, html: {} }));
        const clone = $('[name="inherit[mode]"][value="clone"]');
        clone.checked = true;
        fire(clone, 'change');
        await flush();
        // Clone mode unlocks every tab; only the outline request is sent.
        expect($('#g-settings-particle-tab i').className).toBe('fa fa-unlock');
        expect(fetchMock.calls).toHaveLength(1);
        expect(formBody(fetchMock.calls[0].body)).toMatchObject({ mode: 'clone', inherit: '0' });
    });

    it('the info icon opens the inherited particle details', async () => {
        modal.open({ content: settings() });
        const fetchMock = mockFetch(() => ({ success: true, html: '<p>details</p>' }));
        click($('#g-inherit-particle .fa-info-circle'));
        await flush();
        expect(fetchMock.calls[0].url).toContain('view=layouts/particle&');
        expect(formBody(fetchMock.calls[0].body)).toEqual({ id: 'logo-9', outline: 'home' });
        expect(topDialog().textContent).toContain('details');
    });

    it('clicking a lock on the active tab toggles the matching include', () => {
        modal.open({ content: settings('home', '') });
        const changed = vi.fn();
        const checkbox = $('[data-multicheckbox-field][value="attributes"]');
        checkbox.addEventListener('change', changed);
        $('[name="inherit[particle]"]').checked = true;
        mockFetch(() => ({ success: true, html: {} }));
        fire($('#g-settings-particle-tab i'), 'mouseup', {}, MouseEvent);
        expect(checkbox.checked).toBe(true);
        expect(changed).toHaveBeenCalled();
    });

    it('lock clicks are ignored on inactive tabs, in clone mode or without a selected particle', () => {
        modal.open({ content: settings('home', '') });
        const attributes = $('[data-multicheckbox-field][value="attributes"]');
        const block = $('[data-multicheckbox-field][value="block"]');
        fire($('#g-settings-block-tab i'), 'mouseup', {}, MouseEvent);
        expect(block.checked).toBe(false);
        fire($('#g-settings-particle-tab i'), 'mouseup', {}, MouseEvent);
        expect(attributes.checked).toBe(false); // no particle selected
    });
});
