import { beforeEach, describe, expect, it, vi } from 'vitest';
import { click, finishModalAnimations, fire, flush, formBody, jsonResponse, mockFetch } from '../../helpers.js';
import { childIds, layout, load as loadPage, node, openDialog } from './fixture.js';

let lm;
const load = async (data, preset) => {
    lm = await loadPage(data, preset);
    return lm;
};

const lastSnapshot = () => lm.history.get().data;

describe('lm/index (layout manager page)', () => {
    beforeEach(async () => {
        window.Genesis = { tips: { reload: vi.fn(), get: vi.fn(), remove: vi.fn() } };
        await load();
    });

    it('loads the layout from data-lm-root and seeds history and saved state', () => {
        expect(lm.layoutmanager).toBeDefined();
        expect(childIds('g1')).toEqual(['b1', 'b2']);
        expect(lm.history.session).toHaveLength(1);
        expect(lm.history.get().preset).toEqual({ name: 'default' });
        expect(lm.history.get().data).toEqual(lm.builder.serialize());
        expect(lm.savestate.getData()).toEqual(lm.builder.serialize(null, true));
    });

    it('accepts a {name, layout} wrapper in data-lm-root', async () => {
        await load({ name: 'custom', layout: layout() });
        expect(lm.builder.map.b1).toBeDefined();
    });

    it('removing a particle updates the map, history and undo button', () => {
        click(node('logo-1').querySelector('[data-lm-particle-remove]'));
        expect(node('logo-1')).toBeNull();
        expect(lm.builder.map['logo-1']).toBeUndefined();
        expect(lm.history.index).toBe(1);
        expect(lastSnapshot()[0].children[0].children[0].children).toEqual([]);
        expect(document.querySelector('[data-lm-back]').classList.contains('disabled')).toBe(false);
        expect(document.querySelector('[data-lm-back]').getAttribute('aria-disabled')).toBe('false');
        // The layout now differs from the saved state.
        expect(document.querySelector('[data-save="Layout"] .changes-indicator')).not.toBeNull();
    });

    it('undo and redo rebuild the layout and toggle the history buttons', () => {
        click(node('logo-1').querySelector('[data-lm-particle-remove]'));
        const back = document.querySelector('[data-lm-back]');
        const forward = document.querySelector('[data-lm-forward]');

        click(back);
        expect(node('logo-1')).not.toBeNull();
        expect(back.classList.contains('disabled')).toBe(true);
        expect(forward.classList.contains('disabled')).toBe(false);
        expect([back, forward].map((button) => button.getAttribute('aria-disabled'))).toEqual(['true', 'false']);
        expect(document.querySelector('.layout-title small').textContent).toBe('(Default)');
        expect(document.querySelector('[data-save="Layout"] .changes-indicator')).toBeNull();

        click(back); // disabled: no-op
        expect(lm.history.index).toBe(0);

        click(forward);
        expect(node('logo-1')).toBeNull();
        expect(forward.classList.contains('disabled')).toBe(true);
        expect(back.classList.contains('disabled')).toBe(false);
        expect([back, forward].map((button) => button.getAttribute('aria-disabled'))).toEqual(['false', 'true']);
    });

    it('section "+" opens the row picker and inserts a preset row', () => {
        click(node('s1').querySelector('.section-addrow'));
        const dialog = openDialog();
        expect(dialog.querySelector('.lm-row-picker')).not.toBeNull();
        click(Array.from(dialog.querySelectorAll('[data-lm-row-preset]')).find((b) => b.textContent.endsWith('4+4+4')));

        const grids = childIds('s1');
        expect(grids).toHaveLength(2);
        const grid = node(grids[1]);
        expect(grid.getAttribute('data-lm-preset-grid')).toBe('bootstrap');
        const blocks = Array.from(grid.querySelectorAll(':scope > [data-lm-blocktype="block"]'));
        expect(blocks.map((b) => lm.builder.get(b.dataset.lmId).getColumnSpan())).toEqual([4, 4, 4]);
        expect(blocks.every((b) => b.classList.contains('col-4'))).toBe(true);
        expect(lastSnapshot()[0].children[1].attributes).toEqual({ layoutPreset: 'bootstrap' });
        expect(lastSnapshot()[0].children[1].children.map((b) => b.attributes.columns.xs)).toEqual([4, 4, 4]);
    });

    it('section "+" does nothing while the last row has no columns', () => {
        lm.builder.insert('g-empty', { type: 'grid', attributes: {} }, 's1');
        click(node('s1').querySelector('.section-addrow'));
        expect(openDialog()).toBeNull();
    });

    it('column "+" adds a particle chosen from the searchable picker', async () => {
        click(node('b2').querySelector('[data-lm-column-add]'));
        click(openDialog().querySelector('[data-lm-column-choice="particle"]'));
        finishModalAnimations();
        await flush();

        const dialog = openDialog();
        const groups = Array.from(dialog.querySelectorAll('[data-lm-particle-group] h4'), (h) => h.textContent);
        expect(groups).toEqual(['Branding', 'Navigation', 'Positions']);
        expect(dialog.querySelectorAll('[data-lm-particle-index]')).toHaveLength(3);

        const search = dialog.querySelector('[data-lm-particle-search]');
        search.value = 'navig';
        fire(search, 'input');
        const visible = Array.from(dialog.querySelectorAll('[data-lm-particle-index]:not([hidden])'), (b) => b.textContent);
        expect(visible).toEqual(['Menu']);
        expect(dialog.querySelectorAll('[data-lm-particle-group]:not([hidden])')).toHaveLength(1);
        search.value = 'zzz';
        fire(search, 'input');
        expect(dialog.querySelector('.lm-particle-picker-empty').hidden).toBe(false);

        click(Array.from(dialog.querySelectorAll('[data-lm-particle-index]')).find((b) => b.textContent === 'Menu'));
        const added = node('b2').querySelector(':scope > [data-lm-blocktype="particle"]');
        expect(added).not.toBeNull();
        const particle = lm.builder.get(added.dataset.lmId);
        expect(particle.getSubType()).toBe('menu');
        expect(particle.getTitle()).toBe('Menu');
        expect(lastSnapshot()[0].children[0].children[1].children[0]).toMatchObject({ type: 'particle', subtype: 'menu', title: 'Menu' });
    });

    it('column "+" ignores columns that already have content', () => {
        node('b1').insertAdjacentHTML('afterbegin', '<button data-lm-column-add></button>');
        click(node('b1').querySelector('[data-lm-column-add]'));
        expect(openDialog()).toBeNull();
    });

    it('column "+" can add a Div with a full-width nested row', () => {
        click(node('b2').querySelector('[data-lm-column-add]'));
        click(openDialog().querySelector('[data-lm-column-choice="div"]'));
        const div = node('b2').querySelector(':scope > [data-lm-blocktype="div"]');
        expect(div).not.toBeNull();
        const row = div.querySelector(':scope > [data-lm-blocktype="grid"]');
        expect(Array.from(row.querySelectorAll(':scope > [data-lm-blocktype="block"]'), (b) => lm.builder.get(b.dataset.lmId).getColumnSpan())).toEqual([12]);
        // Note: Div markup has no data-lm-blocksubtype, so serialize() reports subtype false.
        expect(lastSnapshot()[0].children[0].children[1].children[0]).toMatchObject({ type: 'div', attributes: { tag: 'div' } });
    });

    it('column "+" can add a nested row from the row picker', async () => {
        click(node('b2').querySelector('[data-lm-column-add]'));
        click(openDialog().querySelector('[data-lm-column-choice="row"]'));
        finishModalAnimations();
        await flush();
        click(Array.from(openDialog().querySelectorAll('[data-lm-row-preset]')).find((b) => b.textContent.endsWith('6+6')));
        const nested = node('b2').querySelector(':scope > [data-lm-blocktype="grid"]');
        expect(nested.querySelectorAll(':scope > [data-lm-blocktype="block"]')).toHaveLength(2);
    });

    it('div "+" opens the nested row picker for the div', () => {
        click(node('b2').querySelector('[data-lm-column-add]'));
        click(openDialog().querySelector('[data-lm-column-choice="div"]'));
        finishModalAnimations();
        const div = node('b2').querySelector('[data-lm-blocktype="div"]');
        click(div.querySelector('[data-lm-div-addrow]'));
        click(Array.from(openDialog().querySelectorAll('[data-lm-row-preset]')).find((b) => b.textContent.endsWith('3+9')));
        expect(div.querySelectorAll(':scope > [data-lm-blocktype="grid"]')).toHaveLength(2);
    });

    it('row menu duplicates a row with fresh ids right after the original', () => {
        click(node('g1').querySelector('[data-lm-structure-menu]'));
        const dialog = openDialog();
        expect(dialog.querySelector('[data-lm-structure-action="layout"]')).not.toBeNull();
        click(dialog.querySelector('[data-lm-structure-action="duplicate"]'));

        const grids = childIds('s1');
        expect(grids[0]).toBe('g1');
        expect(grids).toHaveLength(2);
        const copy = lastSnapshot()[0].children[1];
        expect(copy.id).not.toBe('g1');
        expect(copy.children.map((b) => b.attributes.columns.xs)).toEqual([4, 8]);
        expect(copy.children[0].children[0]).toMatchObject({ type: 'particle', subtype: 'logo', title: 'Logo' });
        expect(copy.children[0].children[0].id).not.toBe('logo-1');
    });

    it('row menu removes a row and everything in it', () => {
        click(node('g1').querySelector('[data-lm-structure-menu]'));
        click(openDialog().querySelector('[data-lm-structure-action="remove"]'));
        expect(node('g1')).toBeNull();
        expect(lm.builder.map.b1).toBeUndefined();
        expect(lm.builder.map['logo-1']).toBeUndefined();
        expect(lastSnapshot()[0].children).toEqual([]);
    });

    it('row menu "change layout" adds columns for a longer split', async () => {
        // Changing the column count of a row with content always asks first.
        const confirm = vi.spyOn(window, 'confirm').mockReturnValue(true);
        click(node('g1').querySelector('[data-lm-structure-menu]'));
        click(openDialog().querySelector('[data-lm-structure-action="layout"]'));
        finishModalAnimations();
        await flush();
        const picker = openDialog();
        expect(picker.querySelector('.lm-row-picker-custom-input').value).toBe('4+8');
        click(Array.from(picker.querySelectorAll('[data-lm-row-preset]')).find((b) => b.textContent.endsWith('2+6+4')));
        expect(childIds('g1')).toHaveLength(3);
        expect(lastSnapshot()[0].children[0].children.map((b) => b.attributes.columns.xs)).toEqual([2, 6, 4]);
        expect(confirm).toHaveBeenCalledTimes(1);
    });

    it('row menu "change layout" asks before dropping columns with content', async () => {
        const confirm = vi.spyOn(window, 'confirm').mockReturnValue(false);
        click(node('g1').querySelector('[data-lm-structure-menu]'));
        click(openDialog().querySelector('[data-lm-structure-action="layout"]'));
        finishModalAnimations();
        await flush();
        click(Array.from(openDialog().querySelectorAll('[data-lm-row-preset]')).find((b) => b.textContent.endsWith('12')));
        expect(confirm).toHaveBeenCalledWith('GENESIS_PLATFORM_JS_LM_ROW_CHANGE_LAYOUT_CONFIRM');
        expect(childIds('g1')).toEqual(['b1', 'b2']);

        confirm.mockReturnValue(true);
        finishModalAnimations();
        click(node('g1').querySelector('[data-lm-structure-menu]'));
        click(openDialog().querySelector('[data-lm-structure-action="layout"]'));
        finishModalAnimations();
        await flush();
        click(Array.from(openDialog().querySelectorAll('[data-lm-row-preset]')).find((b) => b.textContent.endsWith('12')));
        expect(childIds('g1')).toEqual(['b1']);
        expect(lm.builder.get('b1').getColumnSpan()).toBe(12);
        expect(lm.builder.map.b2).toBeUndefined();
    });

    it('row layout per breakpoint stores responsive spans and can inherit them back', async () => {
        const open = async () => {
            finishModalAnimations();
            click(node('g1').querySelector('[data-lm-structure-menu]'));
            click(openDialog().querySelector('[data-lm-structure-action="layout"]'));
            finishModalAnimations();
            await flush();
            return openDialog();
        };
        let picker = await open();
        click(picker.querySelector('[data-lm-row-breakpoint="md"]'));
        click(Array.from(picker.querySelectorAll('[data-lm-row-preset]')).find((b) => b.textContent.endsWith('6+6')));
        expect(lm.builder.get('b1').getAttribute('columns')).toEqual({ xs: 4, md: 6 });
        expect(node('b1').classList.contains('col-md-6')).toBe(true);

        picker = await open();
        click(picker.querySelector('[data-lm-row-breakpoint="md"]'));
        expect(picker.querySelector('.lm-row-picker-custom-input').value).toBe('6+6');
        click(picker.querySelector('[data-lm-row-inherit]'));
        expect(lm.builder.get('b1').getAttribute('columns')).toEqual({ xs: 4 });
        expect(node('b1').classList.contains('col-md-6')).toBe(false);
    });

    it('clear layout keeps sections and empties their content', () => {
        document.body.insertAdjacentHTML('beforeend', '<button data-lm-clear="full">Clear</button><button data-lm-clear="keep-inheritance">Keep</button>');
        click(document.querySelector('[data-lm-clear="full"]'));
        // Blocks holding particles are removed with their content.
        expect(lm.builder.map.b1).toBeUndefined();
        expect(node('logo-1')).toBeNull();
        expect(lastSnapshot()[0].children[0].children.map((b) => b.id)).toEqual(['b2']);
        expect(node('s1')).not.toBeNull();
        click(document.querySelector('[data-lm-clear="keep-inheritance"]'));
        expect(node('s1')).not.toBeNull();
    });

    describe('particle settings', () => {
        const settingsForm = (fields) => '<form method="post" action="/administrator/save/logo-1">' + fields +
            '<button type="submit">Apply</button><button type="button" data-apply-and-save>Apply and Save</button></form>';

        it('posts the particle data, then applies the saved settings', async () => {
            const toast = vi.fn();
            const fetchMock = mockFetch((url, options) => {
                if (url.includes('/layout/particle/logo-1')) {
                    return { success: true, html: settingsForm('<div class="settings-param"><input name="particles[logo][title]" value="Brand"></div>') };
                }
                return { success: true, data: { title: 'Brand', options: { enabled: 1, image: 'logo.png' }, block: { class: 'wide', columns: { xs: 12 } } } };
            });
            click(node('logo-1').querySelector('[data-lm-settings]'));
            await flush();

            expect(fetchMock.calls[0].url).toBe('/administrator/index.php?option=com_genesis&view=configurations/default/default/layout/particle/logo-1&format=json');
            expect(fetchMock.calls[0].method).toBe('POST');
            expect(formBody(fetchMock.calls[0].body)).toEqual({
                id: 'logo-1', type: 'particle', subtype: 'logo', title: 'Logo',
                'options[enabled]': '1', 'block[columns][xs]': '4', parent: 's1'
            });

            document.addEventListener('click', toast);
            click(openDialog().querySelector('button[type="submit"]'));
            await flush();

            expect(fetchMock.calls[1].url).toBe('/administrator/save/logo-1');
            expect(fetchMock.calls[1].body).toBe('particles[logo][title]=Brand');
            const particle = lm.builder.get('logo-1');
            expect(particle.getAttributes()).toEqual({ enabled: 1, image: 'logo.png' });
            expect(particle.getTitle()).toBe('Brand');
            expect(node('logo-1').querySelector('.title').textContent).toBe('Brand');
            // Column spans stay owned by the row picker.
            expect(lm.builder.get('b1').getAttributes()).toEqual({ class: 'wide', columns: { xs: 4 } });
            expect(lastSnapshot()[0].children[0].children[0].children[0].title).toBe('Brand');
            expect(document.querySelector('.g-notifications-theme-success')).not.toBeNull();
        });

        it('reports invalid fields without saving', async () => {
            const fetchMock = mockFetch(() => ({ success: true, html: settingsForm('<div class="settings-param"><span class="settings-param-title">Image</span><input name="particles[logo][image]" required value=""></div>') }));
            click(node('logo-1').querySelector('[data-lm-settings]'));
            await flush();
            click(openDialog().querySelector('button[type="submit"]'));
            await flush();
            expect(fetchMock.calls).toHaveLength(1);
            const input = openDialog().querySelector('[name="particles[logo][image]"]');
            expect(input.classList.contains('field-invalid')).toBe(true);
            expect(input.getAttribute('aria-invalid')).toBe('true');
            expect(document.querySelector('.g-notifications-theme-error').textContent).toContain('Image');
        });

        it('shows the server error when saving fails', async () => {
            const fetchMock = mockFetch((url) => url.includes('/layout/')
                ? { success: true, html: settingsForm('<input name="x" value="1">') }
                : jsonResponse({ success: false, message: 'Nope' }, 500));
            click(node('logo-1').querySelector('[data-lm-settings]'));
            await flush();
            click(openDialog().querySelector('button[type="submit"]'));
            await flush();
            expect(fetchMock.calls).toHaveLength(2);
            const dialogs = document.querySelectorAll('.genesis-dialog:not(.genesis-closing) .genesis-content');
            expect(dialogs).toHaveLength(2);
            expect(dialogs[1].textContent).toContain('Nope');
            expect(lm.builder.get('logo-1').getTitle()).toBe('Logo');
        });

        it('apply-and-save also clicks the page save button', async () => {
            mockFetch((url) => url.includes('/layout/')
                ? { success: true, html: settingsForm('<input name="x" value="1">') }
                : { success: true, data: { title: 'Logo', options: {} } });
            const save = vi.fn();
            document.querySelector('.button-save').addEventListener('click', save);
            click(node('logo-1').querySelector('[data-lm-settings]'));
            await flush();
            click(openDialog().querySelector('[data-apply-and-save]'));
            await flush();
            expect(save).toHaveBeenCalled();
        });
    });

    it('switching layout preset posts and reloads the builder', async () => {
        document.body.insertAdjacentHTML('beforeend',
            '<span data-lm-switcher="/switcher"></span><div class="genesis-popover-content"><div class="g-pane"><a href="#" data-switch="/switch/home">Home</a></div></div>');
        const fetchMock = mockFetch(() => ({
            success: true,
            title: 'Home',
            preset: JSON.stringify({ name: 'home' }),
            data: [{ id: 's9', type: 'section', subtype: 'main', title: 'Home', children: [] }]
        }));
        fire(document.querySelector('[data-switch]'), 'mousedown', { button: 0 }, MouseEvent);
        await flush();
        expect(fetchMock.calls[0].url).toBe('/switch/home');
        expect(fetchMock.calls[0].method).toBe('GET');
        expect(node('s1')).toBeNull();
        expect(node('s9')).not.toBeNull();
        expect(lm.history.get().preset).toEqual({ name: 'home' });
        expect(document.querySelector('.layout-title small').textContent).toBe('(Home)');
    });
});
