// lm/index.js: the particle / section / div settings modal ([data-lm-settings]).
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { click, finishModalAnimations, flush, formBody, mockFetch, textResponse } from '../../helpers.js';
import { layout, load, node, openDialog, openDialogs } from './fixture.js';

let lm;
const lastSnapshot = () => lm.history.get().data;
const settingsForm = (fields, attributes = 'method="post" action="/administrator/save"') => '<form ' + attributes + '>' + fields +
    '<button type="submit">Apply</button></form>';

// Serve the settings form for the first (modal) request and `apply` for the save.
const serve = (form, apply) => mockFetch((url) => (url.includes('/layout/') ? { success: true, html: form } : apply));
const apply = async (selector = 'button[type="submit"]') => {
    click(openDialog().querySelector(selector));
    await flush();
};

const withPosition = () => {
    const data = layout();
    data[0].children[0].children[1].children = [{ id: 'pos-1', type: 'position', subtype: 'module', title: 'Sidebar', attributes: { key: 'sidebar' } }];
    return data;
};

describe('lm/index: settings modal', () => {
    beforeEach(async () => {
        window.Genesis = { tips: { reload: vi.fn(), get: vi.fn(), remove: vi.fn() } };
        lm = await load(withPosition());
    });

    it('a failed settings load lets the overlay close the modal', async () => {
        mockFetch(() => ({ success: false, message: 'Forbidden' }));
        click(node('logo-1').querySelector('[data-lm-settings]'));
        await flush();
        expect(openDialog().textContent).toContain('Forbidden');
        click(document.querySelector('.genesis-dialog:not(.genesis-closing) .genesis-overlay'));
        expect(openDialog()).toBeNull();
    });

    it('a settings response without a form binds nothing', async () => {
        const fetchMock = serve('<p>Nothing to configure</p><button type="submit">Apply</button>', {});
        click(node('logo-1').querySelector('[data-lm-settings]'));
        await flush();
        await apply();
        expect(fetchMock.calls).toHaveLength(1);
    });

    it('refreshes the URL template preview once the form is loaded', async () => {
        const seen = vi.fn();
        document.addEventListener('input', (event) => { if (event.target.classList.contains('g-urltemplate')) seen(event.target.value); });
        serve(settingsForm('<input class="g-urltemplate" name="u" value="/{id}">'), {});
        click(node('logo-1').querySelector('[data-lm-settings]'));
        await flush();
        expect(seen).toHaveBeenCalledWith('/{id}');
    });

    it('sends particle options, inheritance and parent block attributes; skips empty values', async () => {
        lm.builder.get('logo-1').setInheritance({ outline: 'home', include: ['attributes'] });
        lm.builder.get('b1').setAttributes({});
        const fetchMock = serve(settingsForm('<input name="x" value="1">'), {});
        click(node('logo-1').querySelector('[data-lm-settings]'));
        await flush();
        const body = formBody(fetchMock.calls[0].body);
        expect(body['inherit[outline]']).toBe('home');
        expect(body['inherit[include][0]']).toBe('attributes');
        expect(Object.keys(body).some((key) => key.startsWith('block'))).toBe(false);
    });

    it('a form without method/action saves with POST to the bare AJAX suffix', async () => {
        const fetchMock = serve(settingsForm('<input name="x" value="1">', ''), { success: true, data: { title: 'Logo', options: {} } });
        click(node('logo-1').querySelector('[data-lm-settings]'));
        await flush();
        await apply();
        expect(fetchMock.calls[1].method).toBe('POST');
        expect(fetchMock.calls[1].body).toBe('x=1');
    });

    it('an apply button outside a removed form posts an empty payload', async () => {
        const fetchMock = serve(settingsForm('') + '<button type="button" data-apply-and-save>Apply and Save</button>', { success: true, data: { title: 'Logo', options: {} } });
        click(node('logo-1').querySelector('[data-lm-settings]'));
        await flush();
        const dialog = openDialog();
        // The form is looked up again on click; here it has been replaced by nothing.
        dialog.querySelector('form').remove();
        click(dialog.querySelector('[data-apply-and-save]'));
        await flush();
        expect(fetchMock.calls[1].url).toBe('/administrator/save');
        expect(fetchMock.calls[1].body).toBe('');
    });

    it('a failed save without a message shows the raw response full width', async () => {
        mockFetch((url) => (url.includes('/layout/') ? { success: true, html: settingsForm('<input name="x" value="1">') } : textResponse('<b>Fatal</b>', 500)));
        click(node('logo-1').querySelector('[data-lm-settings]'));
        await flush();
        await apply();
        const dialogs = openDialogs();
        expect(dialogs).toHaveLength(2);
        expect(dialogs[1].textContent).toContain('Fatal');
        expect(dialogs[1].style.width).toBe('90%');
    });

    it('disabling a particle and saving without a title marks it disabled and Untitled', async () => {
        serve(settingsForm('<input name="x" value="1">'), { success: true, data: { options: { enabled: 0 } } });
        click(node('logo-1').querySelector('[data-lm-settings]'));
        await flush();
        await apply();
        const particle = lm.builder.get('logo-1');
        expect(particle.getTitle()).toBe('Untitled');
        expect(node('logo-1').classList.contains('particle-disabled')).toBe(true);

        finishModalAnimations();
        serve(settingsForm('<input name="x" value="1">'), { success: true, data: { title: 'Logo', options: { enabled: 1 } } });
        click(node('logo-1').querySelector('[data-lm-settings]'));
        await flush();
        await apply();
        expect(node('logo-1').classList.contains('particle-disabled')).toBe(false);
    });

    it('saving a position refreshes its key label', async () => {
        serve(settingsForm('<input name="x" value="1">'), { success: true, data: { title: 'Footer Area', options: { title: 'Footer Area' } } });
        click(node('pos-1').querySelector('[data-lm-settings]'));
        await flush();
        await apply();
        expect(lm.builder.get('pos-1').getTitle()).toBe('Footer Area');
        expect(node('pos-1').querySelector('.font-small').textContent).toBe('footer-area');
    });

    it('applies inheritance from the response and drops it when the response has none', async () => {
        serve(settingsForm('<input name="x" value="1">'), {
            success: true,
            data: { title: 'Logo', options: {}, inherit: { outline: 'home', include: ['attributes'], section: 'drop-me' } }
        });
        click(node('logo-1').querySelector('[data-lm-settings]'));
        await flush();
        await apply();
        const particle = lm.builder.get('logo-1');
        expect(particle.getInheritance()).toEqual({ outline: 'home', include: ['attributes'] });
        expect(node('logo-1').classList.contains('g-inheriting')).toBe(true);
        expect(lastSnapshot()[0].children[0].children[0].children[0].inherit).toEqual({ outline: 'home', include: ['attributes'] });

        finishModalAnimations();
        serve(settingsForm('<input name="x" value="1">'), { success: true, data: { title: 'Logo', options: {} } });
        click(node('logo-1').querySelector('[data-lm-settings]'));
        await flush();
        await apply();
        expect(particle.getInheritance()).toEqual({});
        expect(node('logo-1').classList.contains('g-inheriting')).toBe(false);
    });

    it('section settings keep the section title and reload its children', async () => {
        const fetchMock = serve(settingsForm('<input name="x" value="1">'), {
            success: true,
            data: {
                title: 'Ignored', options: { boxed: '1' },
                children: [{ id: 'g5', type: 'grid', attributes: { layoutPreset: 'bootstrap' }, children: [
                    { id: 'b5', type: 'block', attributes: { columns: { xs: 12 } }, children: [] }
                ] }]
            }
        });
        click(node('s1').querySelector('.section-header [data-lm-settings]'));
        await flush();
        // A top-level section has no parent block and no enclosing section.
        expect(formBody(fetchMock.calls[0].body)).toEqual({ id: 's1', type: 'section', subtype: 'main', title: 'Main' });
        await apply();
        const section = lm.builder.get('s1');
        expect(section.getTitle()).toBe('Main');
        expect(section.getAttributes()).toEqual({ boxed: '1' });
        expect(lm.builder.map.g1).toBeUndefined();
        expect(node('g5')).not.toBeNull();
        expect(lastSnapshot()[0].children.map((child) => child.id)).toEqual(['g5']);
    });

    it('div settings post the div and the enclosing column attributes', async () => {
        // Regression: a Div has no <h4> or .title, so reading the title threw a TypeError.
        lm.builder.insert('d1', { type: 'div', subtype: 'div', attributes: { tag: 'div' } }, 'b1');
        const div = node('d1');
        const fetchMock = serve(settingsForm('<input name="x" value="1">'), {});
        click(div.querySelector('.g-lm-div-header [data-lm-settings]'));
        await flush();
        expect(fetchMock.calls).toHaveLength(1);
        expect(formBody(fetchMock.calls[0].body)).toMatchObject({
            id: div.dataset.lmId, type: 'div', title: 'div', 'options[tag]': 'div', 'block[columns][xs]': '4', parent: 's1'
        });
    });

    it('particles inside a wrapper do not send the wrapper attributes', async () => {
        lm.builder.insert('w1', { type: 'wrapper', attributes: { class: 'wrap' } }, 'b2');
        lm.builder.insert('logo-2', { type: 'particle', subtype: 'logo', title: 'Inner', attributes: {} }, 'w1');
        const fetchMock = serve(settingsForm('<input name="x" value="1">'), {});
        click(node('logo-2').querySelector('[data-lm-settings]'));
        await flush();
        const body = formBody(fetchMock.calls[0].body);
        expect(body.title).toBe('Inner');
        expect(Object.keys(body).some((key) => key.startsWith('block'))).toBe(false);
    });

    it('a parent block without columns takes the response attributes as they are', async () => {
        lm.builder.get('b1').setAttributes({ class: 'old' });
        serve(settingsForm('<input name="x" value="1">'), { success: true, data: { title: 'Logo', options: {}, block: { class: 'new', columns: { xs: 6 } } } });
        click(node('logo-1').querySelector('[data-lm-settings]'));
        await flush();
        await apply();
        expect(lm.builder.get('b1').getAttributes()).toEqual({ class: 'new', columns: { xs: 6 } });
        expect(node('b1').classList.contains('col-6')).toBe(true);
    });

    it('leaves out empty particle options and inheritance', async () => {
        lm.builder.get('logo-1').setAttributes({});
        const fetchMock = serve(settingsForm('<input name="x" value="1">'), {});
        click(node('logo-1').querySelector('[data-lm-settings]'));
        await flush();
        const body = formBody(fetchMock.calls[0].body);
        expect(Object.keys(body).filter((key) => /^(options|inherit)/.test(key))).toEqual([]);
        expect(body.title).toBe('Logo');
    });

    it('apply-and-save on a page without a save button only applies', async () => {
        document.querySelector('.button-save').classList.remove('button-save');
        serve(settingsForm('<input name="x" value="1">') + '<button type="button" data-apply-and-save>Apply and Save</button>', { success: true, data: { title: 'Saved', options: {} } });
        click(node('logo-1').querySelector('[data-lm-settings]'));
        await flush();
        await apply('[data-apply-and-save]');
        expect(lm.builder.get('logo-1').getTitle()).toBe('Saved');
        expect(openDialog()).toBeNull();
    });

    describe('grid settings hotspot', () => {
        const gridSettings = () => {
            node('g1').insertAdjacentHTML('beforeend', '<span data-lm-blocktype="grid" data-lm-settings="/administrator/grid/g1"></span>');
            const hotspot = node('g1').querySelector('span[data-lm-settings]');
            hotspot.getBoundingClientRect = () => ({ left: 100, width: 50, top: 0, height: 10, right: 150, bottom: 10 });
            return hotspot;
        };

        it('ignores clicks away from the right edge of the grid', async () => {
            const fetchMock = mockFetch(() => ({ success: true, html: '' }));
            click(gridSettings(), { clientX: 110 });
            await flush();
            expect(fetchMock.calls).toHaveLength(0);
            expect(openDialog()).toBeNull();
        });

        it('opens the grid settings without particle data from the edge, also on touch', async () => {
            const fetchMock = mockFetch(() => ({ success: true, html: '' }));
            const hotspot = gridSettings();
            click(hotspot, { clientX: 148 });
            await flush();
            expect(fetchMock.calls).toHaveLength(1);
            expect(fetchMock.calls[0].url).toBe('/administrator/grid/g1');
            expect(fetchMock.calls[0].body).toBeNull();

            finishModalAnimations();
            click(hotspot, { clientX: 0, touches: [{ clientX: 147 }] });
            await flush();
            expect(fetchMock.calls).toHaveLength(2);

            finishModalAnimations();
            click(hotspot, { clientX: 0 });
            await flush();
            expect(fetchMock.calls).toHaveLength(2);
        });
    });

    describe('invalid fields', () => {
        it('names fields by label, aria-label or name, once each, and focuses the first', async () => {
            const fetchMock = serve(settingsForm(
                '<div class="settings-param"><span class="settings-param-title"> </span><input name="particles[logo][a]" required></div>' +
                '<input name="particles[logo][b]" aria-label="Alt text" required>' +
                '<input name="particles[logo][c]" required>' +
                '<div class="settings-param"><label>Link</label><input name="particles[logo][d]" required><input name="particles[logo][e]" required></div>'
            ), {});
            click(node('logo-1').querySelector('[data-lm-settings]'));
            await flush();
            const first = openDialog().querySelector('[name="particles[logo][a]"]');
            const focus = vi.spyOn(first, 'focus');
            await apply();
            expect(fetchMock.calls).toHaveLength(1);
            expect(focus).toHaveBeenCalledWith({ preventScroll: true });
            const toast = document.querySelector('.g-notifications-theme-error').textContent;
            expect(toast).toContain('particles[logo][a], Alt text, particles[logo][c], Link');
            expect(toast.match(/Link/g)).toHaveLength(1);
            expect(openDialog().querySelectorAll('[aria-invalid="true"]')).toHaveLength(5);
        });

        it('marks and focuses an empty required select itself, not its first option (regression)', async () => {
            const fetchMock = serve(settingsForm(
                '<div class="settings-param"><span class="settings-param-title">Align</span>' +
                '<select name="particles[logo][align]" required><option value="">Choose</option><option value="l">Left</option></select></div>'
            ), {});
            click(node('logo-1').querySelector('[data-lm-settings]'));
            await flush();
            const select = openDialog().querySelector('select');
            const focus = vi.spyOn(select, 'focus');
            await apply();
            expect(fetchMock.calls).toHaveLength(1);
            expect(select.getAttribute('aria-invalid')).toBe('true');
            expect(select.options[0].hasAttribute('aria-invalid')).toBe(false);
            expect(focus).toHaveBeenCalled();
            expect(document.querySelector('.g-notifications-theme-error').textContent).toContain('Align');
        });
    });
});
