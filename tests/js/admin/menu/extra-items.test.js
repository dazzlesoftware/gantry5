import { beforeEach, describe, expect, it, vi } from 'vitest';
import StepOne from '@admin/menu/extra-items.js';
import MenuManager from '@admin/menu/menumanager.js';
import modal from '@admin/ui/modal.js';
import toastr from '@admin/ui/toastr.js';
import flags from '@admin/utils/flags-state.js';
import { click, finishModalAnimations, flush, formBody, html, mockFetch } from '../../helpers.js';
import { menuEditor } from './fixture.js';

const extras = (button = '<button class="button" data-mm-select disabled>Select</button>') => `
    <div class="menu-editor-extras" data-mm-particle-stepone="/admin/menu/particle">
        <div class="search"><input type="text"></div>
        <div data-mm-type="particle" data-mm-filter="logo brand"><div data-lm-blocktype="particle" data-mm-type="particle" data-lm-subtype="logo">Logo</div></div>
        <div data-mm-type="particle" data-mm-filter="custom html"><div data-lm-blocktype="particle" data-mm-type="particle" data-lm-subtype="custom">Custom</div></div>
        <div data-mm-type="module" data-mm-filter="login"><div data-mm-module="17" data-mm-type="module"><span data-mm-title="Login form">Login</span></div></div>
        ${button}
    </div>`;

const particleForm = '<form method="post" action="/admin/menu/particle/validate"><input name="particle[title]" value="Logo"><input type="checkbox" name="particle[enabled]" checked><button type="submit">Add</button></form>';

const manager = () => {
    const instance = new MenuManager('[data-mm-container]', { delegate: '#menu-editor li', droppables: '#menu-editor [data-mm-id]' });
    instance.on('dragEnd', StepOne);
    return instance;
};

describe('menu/extra-items', () => {
    beforeEach(() => {
        modal.closeAll();
        finishModalAnimations();
        flags.set('pending', false);
        html(menuEditor());
    });

    describe('StepOne (dragEnd handler)', () => {
        it('flags pending changes on the save button only when the menu differs from the saved map', () => {
            const menumanager = manager();
            const save = document.querySelector('[data-save]');

            menumanager.emit('dragEnd', menumanager.map, 'reorder');
            expect(save.querySelector('.changes-indicator')).toBeNull();
            expect(flags.get('pending')).toBe(false);

            menumanager.ordering[''][0].reverse();
            menumanager.emit('dragEnd', menumanager.map, 'reorder');
            expect(save.querySelector('i').className).toBe('far fa-fw changes-indicator fa-circle');
            expect(flags.get('pending')).toBe(true);

            menumanager.ordering[''][0].reverse();
            menumanager.emit('dragEnd', menumanager.map, 'resize');
            expect(save.querySelector('.changes-indicator')).toBeNull();
            expect(flags.get('pending')).toBe(false);
        });

        it('turns a new particle into a removable menu item and filters the picker list', async () => {
            const fetchMock = mockFetch(() => ({ success: true, html: extras() }));
            const menumanager = manager();
            menumanager.beginTopLevelAdd('particle');
            await flush();

            const block = document.querySelector('#menu-editor [data-mm-id="__particle"]');
            expect(block.hasAttribute('data-mm-blocktype')).toBe(false);
            expect(block.classList.contains('g-menu-item-particle')).toBe(true);
            expect(fetchMock.calls[0].url).toBe('/admin/menu/select/particle');

            const search = document.querySelector('.genesis-dialog .search input');
            search.value = 'cust';
            search.dispatchEvent(new Event('input'));
            const hidden = Array.from(document.querySelectorAll('.genesis-dialog [data-mm-filter]')).map((item) => item.classList.contains('hidden'));
            expect(hidden).toEqual([true, false, true]);
            search.value = '';
            search.dispatchEvent(new Event('input'));
            expect(document.querySelectorAll('.genesis-dialog .hidden')).toHaveLength(0);
        });
    });

    describe('StepTwo (choosing and configuring the particle)', () => {
        it('selects a particle, loads its settings form and stores the new menu item', async () => {
            const fetchMock = mockFetch((url) => {
                if (url === '/admin/menu/select/particle') return { success: true, html: extras() };
                if (url === '/admin/menu/particle') return { success: true, html: particleForm };
                return { success: true, item: { type: 'particle', particle: 'logo', title: 'Logo' }, html: '<span class="menu-item">Logo</span>' };
            });
            const success = vi.spyOn(toastr, 'success');
            const menumanager = manager();
            menumanager.beginTopLevelAdd('particle');
            await flush();

            const select = document.querySelector('[data-mm-select]');
            click(document.querySelector('[data-lm-subtype="logo"]'));
            expect(document.querySelector('[data-lm-subtype="logo"]').classList.contains('selected')).toBe(true);
            expect(select.disabled).toBe(false);

            click(select);
            await flush();
            expect(fetchMock.calls[1].url).toBe('/admin/menu/particle');
            expect(JSON.parse(formBody(fetchMock.calls[1].body).item)).toEqual({ type: 'particle', particle: 'logo' });
            expect(document.querySelector('.genesis-dialog form')).not.toBeNull();

            click(document.querySelector('.genesis-dialog button[type="submit"]'));
            await flush();
            expect(fetchMock.calls[2].url).toBe('/admin/menu/particle/validate');
            expect(formBody(fetchMock.calls[2].body)).toEqual({ 'particle[title]': 'Logo', 'particle[enabled]': '1' });

            const block = document.querySelector('#menu-editor .g-menu-item-particle:not([data-mm-id="extra-1"])');
            const path = block.getAttribute('data-mm-id');
            expect(path).toMatch(/^[0-9A-Za-z]{5}$/);
            expect(menumanager.items[path]).toEqual({ type: 'particle', particle: 'logo', title: 'Logo' });
            expect(menumanager.ordering[''][0]).toEqual(['home', 'about', 'extra-1', path]);
            expect(menumanager.isNewParticle).toBe(false);
            expect(block.textContent).toContain('Logo');
            expect(success).toHaveBeenCalled();
        });

        it('shows the error and keeps the dialog when the particle cannot be loaded', async () => {
            mockFetch((url) => url === '/admin/menu/particle'
                ? { success: false, message: 'Particle not found' }
                : { success: true, html: extras() });
            manager().beginTopLevelAdd('particle');
            await flush();
            click(document.querySelector('[data-lm-subtype="custom"]'));
            const select = document.querySelector('[data-mm-select]');
            click(select);
            await flush();
            expect(document.body.textContent).toContain('Particle not found');
            expect(select.querySelector('i')).toBeNull(); // spinner removed
        });

        it('fills a module instance picker field without a request', () => {
            const fetchMock = mockFetch();
            html(`<div data-genesis-container><input type="hidden" name="module_id" value=""><div class="genesis-content">
                ${extras('<button data-mm-select data-g-instancepicker=\'{"field":"module_id","type":"module"}\'>Select</button>')}</div></div>`);
            const changed = vi.fn();
            document.querySelector('[name="module_id"]').addEventListener('input', changed);
            click(document.querySelector('[data-mm-module="17"]'));
            click(document.querySelector('[data-mm-select]'));
            expect(document.querySelector('[name="module_id"]').value).toBe('17');
            expect(changed).toHaveBeenCalled();
            expect(fetchMock).not.toHaveBeenCalled();
        });

        it('stores a configured particle into an instance picker field', async () => {
            const fetchMock = mockFetch((url) => url.includes('validate')
                ? { success: true, item: { type: 'particle', particle: 'logo', title: 'My logo' } }
                : { success: true, html: particleForm });
            html(`<div data-genesis-container><div class="g-instancepicker">
                    <input type="hidden" name="widget_particle" value="">
                    <span class="g-instancepicker-title"></span>
                    <button data-g-instancepicker='{}' data-g-instancepicker-alttext="Edit particle">Pick</button>
                </div>
                <div class="genesis-content">${extras('<button data-mm-select data-g-instancepicker=\'{"field":"widget_particle","type":"particle"}\'>Select</button>')}</div></div>`);
            click(document.querySelector('[data-lm-subtype="logo"]'));
            click(document.querySelector('[data-mm-select]'));
            await flush();
            expect(fetchMock.calls[0].url).toBe('/administrator/index.php?option=com_genesis&view=particle/logo&format=json');
            click(document.querySelector('.genesis-content button[type="submit"]'));
            await flush();

            expect(JSON.parse(document.querySelector('[name="widget_particle"]').value).title).toBe('My logo');
            expect(document.querySelector('.g-instancepicker-title').textContent).toBe('My logo');
            expect(document.querySelector('.g-instancepicker [data-g-instancepicker]').textContent).toBe('Edit particle');
        });

        it('ignores the select button until an item is chosen', () => {
            const fetchMock = mockFetch();
            html(`<div class="genesis-content">${extras()}</div>`);
            click(document.querySelector('[data-mm-select]'));
            expect(fetchMock).not.toHaveBeenCalled();
        });
    });
    describe('StepOne (more cases)', () => {
        it('ignores updates other than reorders while a new particle is pending', () => {
            const menumanager = manager();
            const sizes = vi.spyOn(menumanager.resizer, 'updateItemSizes');
            menumanager.isNewParticle = true;
            menumanager.ordering[''][0].reverse();
            menumanager.emit('dragEnd', menumanager.map, 'resize');
            expect(sizes).not.toHaveBeenCalled();

            // a reorder runs, but the pending item does not flag the save button yet
            menumanager.emit('dragEnd', menumanager.map, 'reorder');
            expect(sizes).toHaveBeenCalled();
            expect(document.querySelector('[data-save] .changes-indicator')).toBeNull();
            expect(flags.get('pending')).toBe(false);
        });

        it('does nothing for a pending particle that has no block', () => {
            const fetchMock = mockFetch();
            const menumanager = manager();
            Object.assign(menumanager, { isParticle: true, isNewParticle: true, block: null, type: 'main' });
            menumanager.emit('dragEnd', menumanager.map, 'reorder');
            expect(document.querySelector('.genesis-dialog')).toBeNull();
            expect(fetchMock).not.toHaveBeenCalled();
            expect(menumanager.type).toBe('main');
        });

        it('converts a picker entry without title or settings link without loading anything', () => {
            const fetchMock = mockFetch();
            document.querySelector('[data-mm-blocktype="module"] .title').remove();
            document.querySelector('[data-mm-blocktype="module"] .config-cog').remove();
            manager().beginTopLevelAdd('module');
            const block = document.querySelector('#menu-editor [data-mm-id="__module"]');
            expect(block.getAttribute('data-mm-original-type')).toBe('module');
            expect(block.querySelector('.badge')).toBeNull();
            expect(fetchMock).not.toHaveBeenCalled();
        });

        it('the picker search skips filters outside of a block', async () => {
            mockFetch(() => ({ success: true, html: extras().replace('<div class="search">', '<span data-mm-filter="orphan"></span><div data-mm-type="x" data-mm-filter></div><div class="search">') }));
            manager().beginTopLevelAdd('particle');
            await flush();
            const search = document.querySelector('.genesis-dialog .search input');
            search.value = 'orph';
            search.dispatchEvent(new Event('input'));
            expect(document.querySelectorAll('.genesis-dialog [data-mm-type]:not(.hidden)')).toHaveLength(0);
        });

        it('closing the picker after the particle was configured keeps it', async () => {
            mockFetch(() => ({ success: true, html: extras() }));
            const menumanager = manager();
            menumanager.beginTopLevelAdd('particle');
            await flush();
            menumanager.isNewParticle = false;
            modal.close();
            finishModalAnimations();
            expect(document.querySelector('#menu-editor [data-mm-id="__particle"]')).not.toBeNull();
        });
    });

    describe('StepTwo (more cases)', () => {
        const step = (overrides = {}) => mockFetch((url) => {
            if (url === '/admin/menu/select/particle') return overrides.select || { success: true, html: extras() };
            if (url === '/admin/menu/particle') return overrides.step || { success: true, html: particleForm };
            return overrides.validate || { success: true, item: { type: 'particle', particle: 'logo', title: 'Logo' } };
        });

        const choose = async (subtype = 'logo') => {
            click(document.querySelector(`[data-lm-subtype="${subtype}"], [data-mm-module="${subtype}"]`));
            click(document.querySelector('[data-mm-select]'));
            await flush();
        };

        const addParticle = async (overrides) => {
            const fetchMock = step(overrides);
            const menumanager = manager();
            menumanager.beginTopLevelAdd('particle');
            await flush();
            return { fetchMock, menumanager };
        };

        it('reports a failed request without a body', async () => {
            await addParticle({ step: new Response('', { status: 500 }) });
            const select = document.querySelector('[data-mm-select]');
            await choose();
            expect(document.body.textContent).toContain('POST /admin/menu/particle 500');
            expect(select.querySelector('i')).toBeNull();
        });

        it('shows the raw answer when it has no message', async () => {
            await addParticle({ step: { success: false, html: '<p class="raw">Nope</p>' } });
            await choose();
            expect(document.querySelector('.genesis-dialog .raw').textContent).toBe('Nope');
        });

        it('shows settings without a form as they are, without "apply and save" buttons', async () => {
            const templated = vi.fn();
            document.body.addEventListener('input', (event) => { if (event.target.matches('.g-urltemplate')) templated(); });
            const { fetchMock } = await addParticle({ step: { success: true, html: '<span class="g-urltemplate"></span><p>Read only</p>' } });
            await choose();
            expect(templated).toHaveBeenCalled();
            expect(document.querySelector('.genesis-dialog .genesis-content').textContent).toContain('Read only');

            fetchMock.mockClear();
            step({ step: { success: true, html: '<form action="/v"><input name="a" value="1"><button type="submit">Add</button><button type="submit" data-apply-and-save>Add and save</button></form>' } });
            modal.closeAll();
            finishModalAnimations();
            html(menuEditor());
            const menumanager = manager();
            menumanager.beginTopLevelAdd('particle');
            await flush();
            await choose();
            expect(document.querySelectorAll('.genesis-dialog button[type="submit"]')).toHaveLength(1);
            expect(document.querySelector('[data-apply-and-save]')).toBeNull();
        });

        it('posts an empty form to the default method and reports validation failures', async () => {
            const { fetchMock } = await addParticle({
                step: { success: true, html: '<form action="/admin/menu/particle/validate"><button type="submit">Add</button></form>' },
                validate: { success: false, message: 'Title is required' }
            });
            await choose();
            click(document.querySelector('.genesis-dialog button[type="submit"]'));
            await flush();
            expect(fetchMock.calls[2].method).toBe('POST');
            expect(fetchMock.calls[2].url).toBe('/admin/menu/particle/validate');
            expect(fetchMock.calls[2].body).toBe('');
            expect(document.body.textContent).toContain('Title is required');
        });

        it('reports a failed validation request without a body', async () => {
            await addParticle({ validate: new Response('', { status: 502 }) });
            await choose();
            click(document.querySelector('.genesis-dialog button[type="submit"]'));
            await flush();
            expect(document.body.textContent).toContain('POST /admin/menu/particle/validate 502');
        });

        it('picks another id when the random one is already used, and keeps the markup without html', async () => {
            const { menumanager } = await addParticle();
            await choose();
            let calls = 0;
            vi.spyOn(Math, 'random').mockImplementation(() => (calls++ < 5 ? 0 : 0.99));
            menumanager.items['00000'] = { taken: true };
            click(document.querySelector('.genesis-dialog button[type="submit"]'));
            await flush();
            const block = document.querySelector('#menu-editor [data-mm-id="zzzzz"]');
            expect(block).not.toBeNull();
            expect(menumanager.items['00000']).toEqual({ taken: true });
            expect(menumanager.items.zzzzz.title).toBe('Logo');
            expect(block.querySelector('.badge').textContent).toBe('particle'); // markup kept
        });

        it('stores a particle added to a second column in that column (regression)', async () => {
            step();
            const menumanager = manager();
            menumanager.beginSubmenuAdd('particle', document.querySelectorAll('.submenu-items')[1]);
            await flush();
            await choose();
            vi.spyOn(Math, 'random').mockReturnValue(0.5);
            click(document.querySelector('.genesis-dialog button[type="submit"]'));
            await flush();
            expect(menumanager.ordering.about).toEqual([['about/team', 'about/jobs'], ['about/press', 'about/VVVVV']]);
            expect(menumanager.items['about/VVVVV'].title).toBe('Logo');
            expect(document.querySelectorAll('.submenu-items')[1].querySelector('[data-mm-id="about/VVVVV"]')).not.toBeNull();
        });

        it('creates the column ordering of the parent when it is missing', async () => {
            step();
            const menumanager = manager();
            menumanager.beginSubmenuAdd('particle', document.querySelectorAll('.submenu-items')[1]);
            await flush();
            delete menumanager.ordering.about;
            await choose();
            vi.spyOn(Math, 'random').mockReturnValue(0.5);
            click(document.querySelector('.genesis-dialog button[type="submit"]'));
            await flush();
            expect(menumanager.ordering.about[1]).toEqual(['about/VVVVV']);
            expect(menumanager.ordering.about[0]).toBeUndefined();
        });

        it('sends widget and module choices with their details', async () => {
            const picked = `<div class="menu-editor-extras">
                <div data-lm-blocktype="widget" data-mm-type="widget" data-lm-subtype="text">Text</div>
                <button data-mm-select disabled>Select</button></div>`;
            const fetchMock = mockFetch(() => ({ success: false, message: 'stop' }));
            html(`<div data-genesis-container><div class="genesis-content">${picked}</div></div>`);
            await choose('text');
            expect(JSON.parse(formBody(fetchMock.calls[0].body).item)).toEqual({ type: 'widget', widget: 'text' });

            html(`<div data-genesis-container><div class="genesis-content">${extras()}</div></div>`);
            await choose('17');
            expect(JSON.parse(formBody(fetchMock.calls[1].body).item)).toEqual({ type: 'module', particle: 'module', title: 'Login form', options: { particle: { module_id: '17' } } });
        });

        it('does not request anything outside of a dialog', async () => {
            const fetchMock = mockFetch();
            html(extras());
            await choose();
            expect(fetchMock).not.toHaveBeenCalled();
            expect(document.querySelector('[data-mm-select]').querySelector('i')).not.toBeNull(); // the spinner shows
        });

        it('ignores picks in a list without a select button', () => {
            html(extras(''));
            click(document.querySelector('[data-lm-subtype="logo"]'));
            expect(document.querySelector('[data-lm-subtype="logo"]').classList.contains('selected')).toBe(false);
        });

        it('closes a module instance picker whose field is missing', () => {
            const fetchMock = mockFetch();
            html(`<div data-genesis-container><div class="genesis-content">
                ${extras('<button data-mm-select data-g-instancepicker=\'{"field":"missing","type":"module"}\'>Select</button>')}</div></div>`);
            click(document.querySelector('[data-mm-module="17"]'));
            click(document.querySelector('[data-mm-select]'));
            expect(fetchMock).not.toHaveBeenCalled();
            expect(document.querySelector('[data-mm-select] i')).toBeNull();
        });

        it('fills a particle instance picker without title, alternative text or field', async () => {
            mockFetch((url) => url.includes('validate')
                ? { success: true, item: { type: 'particle', particle: 'logo', title: 'My logo' } }
                : { success: true, html: particleForm });
            html(`<div data-genesis-container><div class="g-instancepicker">
                    <input type="hidden" name="widget_particle" value="">
                    <button data-g-instancepicker='{}'>Pick</button>
                </div>
                <div class="genesis-content">${extras('<button data-mm-select data-g-instancepicker=\'{"field":"widget_particle","type":"particle"}\'>Select</button>')}</div></div>`);
            await choose();
            click(document.querySelector('.genesis-content button[type="submit"]'));
            await flush();
            expect(JSON.parse(document.querySelector('[name="widget_particle"]').value).title).toBe('My logo');
            expect(document.querySelector('.g-instancepicker [data-g-instancepicker]').textContent).toBe('');

            html(`<div data-genesis-container><div class="genesis-content">${extras('<button data-mm-select data-g-instancepicker=\'{"field":"gone","type":"particle"}\'>Select</button>')}</div></div>`);
            await choose();
            const submit = document.querySelector('.genesis-content button[type="submit"]');
            click(submit);
            await flush();
            expect(submit.querySelector('i')).toBeNull();
        });
    });
});
