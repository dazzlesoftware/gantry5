// lm/index.js: structure menus (row / div), the particle picker and the row
// layout picker edge cases.
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { click, finishModalAnimations, flush, mockFetch } from '../../helpers.js';
import { childIds, layout, load, node, openDialog } from './fixture.js';

let lm;
const lastSnapshot = () => lm.history.get().data;
const preset = (label) => Array.from(openDialog().querySelectorAll('[data-lm-row-preset]')).find((b) => b.textContent.endsWith(label));

describe('lm/index: structure actions', () => {
    beforeEach(async () => {
        window.Genesis = { tips: { reload: vi.fn(), get: vi.fn(), remove: vi.fn() } };
        lm = await load();
    });

    it('ignores structure, add-row and row-layout buttons outside their block', () => {
        document.querySelector('[data-genesis-container]').insertAdjacentHTML('beforeend',
            '<button data-lm-structure-menu></button><span class="section-addrow"></span><button data-lm-row-layout></button><button data-lm-div-addrow></button>');
        ['[data-lm-structure-menu]', '.section-addrow', '[data-lm-row-layout]', '[data-lm-div-addrow]'].forEach((selector) => {
            const event = click(document.querySelector('[data-genesis-container] > ' + selector));
            expect(event.defaultPrevented).toBe(true);
            expect(openDialog()).toBeNull();
        });
    });

    it('the div menu offers settings but no row layout, and settings opens the div settings', async () => {
        lm.builder.insert('d1', { type: 'div', subtype: 'div', attributes: { tag: 'div' } }, 'b2');
        const fetchMock = mockFetch(() => ({ success: true, html: '<p>Div settings</p>' }));
        click(node('d1').querySelector('[data-lm-structure-menu]'));
        const dialog = openDialog();
        expect(dialog.querySelector('h3').textContent).toBe('GENESIS_PLATFORM_JS_LM_DIV');
        expect(dialog.querySelector('[data-lm-structure-action="layout"]')).toBeNull();
        click(dialog.querySelector('[data-lm-structure-action="settings"]'));
        await flush();
        expect(fetchMock.calls).toHaveLength(1);
        expect(fetchMock.calls[0].url).toContain('/layout/div/d1');
        expect(openDialog().textContent).toContain('Div settings');
    });

    it('the row menu has no settings entry', () => {
        click(node('g1').querySelector('[data-lm-structure-menu]'));
        expect(openDialog().querySelector('h3').textContent).toBe('GENESIS_PLATFORM_JS_LM_ROW');
        expect(openDialog().querySelector('[data-lm-structure-action="settings"]')).toBeNull();
    });

    it('the row layout button opens the picker for that row', async () => {
        node('g1').insertAdjacentHTML('beforeend', '<button data-lm-row-layout></button>');
        click(node('g1').querySelector('[data-lm-row-layout]'));
        expect(openDialog().querySelector('.lm-row-picker-custom-input').value).toBe('4+8');
    });

    it('"+" on a section with a container adds the row inside the container', async () => {
        lm = await load([{ id: 's1', type: 'section', subtype: 'main', title: 'Main', children: [
            { id: 'c1', type: 'container', attributes: {}, children: [] }
        ] }]);
        click(node('s1').querySelector('.section-addrow'));
        click(preset('6+6'));
        const rows = Array.from(node('c1').querySelectorAll(':scope > [data-lm-blocktype="grid"]'));
        expect(rows).toHaveLength(1);
        expect(lastSnapshot()[0].children[0].children[0].children.map((b) => b.attributes.columns.xs)).toEqual([6, 6]);
    });

    it('duplicates a top-level row right after itself', async () => {
        lm = await load([{ id: 'g1', type: 'grid', attributes: { layoutPreset: 'bootstrap' }, children: [
            { id: 'b1', type: 'block', attributes: { columns: { xs: 12 } }, children: [] }
        ] }, { id: 's1', type: 'section', subtype: 'main', title: 'Main', children: [] }]);
        click(node('g1').querySelector('[data-lm-structure-menu]'));
        click(openDialog().querySelector('[data-lm-structure-action="duplicate"]'));
        const top = Array.from(document.querySelector('[data-lm-root]').children).map((child) => child.getAttribute('data-lm-blocktype'));
        expect(top).toEqual(['grid', 'grid', 'section']);
        expect(lastSnapshot().map((item) => item.type)).toEqual(['grid', 'grid', 'section']);
        expect(lastSnapshot()[1].id).not.toBe('g1');
    });
});

describe('lm/index: particle picker fallbacks', () => {
    beforeEach(async () => {
        window.Genesis = { tips: { reload: vi.fn(), get: vi.fn(), remove: vi.fn() } };
        lm = await load();
        document.querySelector('.particles-container').insertAdjacentHTML('beforeend',
            '<div data-lm-blocktype="spacer">Spacer</div><div data-lm-blocktype="">Bare</div>');
    });

    it('lists templates without title, icon or category in a "general" group and inserts them', async () => {
        click(node('b2').querySelector('[data-lm-column-add]'));
        click(openDialog().querySelector('[data-lm-column-choice="particle"]'));
        finishModalAnimations();
        await flush();
        const dialog = openDialog();
        const groups = Array.from(dialog.querySelectorAll('[data-lm-particle-group] h4'), (h) => h.textContent);
        expect(groups).toEqual(['Branding', 'Navigation', 'Positions', 'general']);
        const spacer = Array.from(dialog.querySelectorAll('[data-lm-particle-index]')).find((b) => b.textContent === 'Spacer');
        expect(spacer.className).toContain('genesis-lm-particle-spacer');
        expect(spacer.className).toContain('particle-category-general');
        expect(spacer.querySelector('i').className).toContain('fa-cube');
        expect(spacer.getAttribute('data-search')).toBe('spacer  general');
        const bare = Array.from(dialog.querySelectorAll('[data-lm-particle-index]')).find((b) => b.textContent === 'Bare');
        expect(bare.getAttribute('data-lm-blocktype')).toBe('particle');

        search(dialog, '');
        expect(dialog.querySelectorAll('[data-lm-particle-index]:not([hidden])')).toHaveLength(5);

        click(spacer);
        const added = node('b2').querySelector(':scope > [data-lm-blocktype="spacer"]');
        expect(added).not.toBeNull();
        expect(lm.builder.get(added.dataset.lmId).getTitle()).toBe('Spacer');
        expect(lastSnapshot()[0].children[0].children[1].children[0]).toMatchObject({ type: 'spacer', subtype: false, title: 'Spacer' });
    });
});

function search(dialog, value) {
    const input = dialog.querySelector('[data-lm-particle-search]');
    input.value = value;
    input.dispatchEvent(new Event('input', { bubbles: true }));
}

describe('lm/index: row layout edge cases', () => {
    beforeEach(async () => {
        window.Genesis = { tips: { reload: vi.fn(), get: vi.fn(), remove: vi.fn() } };
    });

    const openLayout = async (id = 'g1') => {
        finishModalAnimations();
        click(node(id).querySelector('[data-lm-structure-menu]'));
        click(openDialog().querySelector('[data-lm-structure-action="layout"]'));
        finishModalAnimations();
        await flush();
        return openDialog();
    };

    it('changing the column count of an empty row does not ask', async () => {
        lm = await load([{ id: 's1', type: 'section', subtype: 'main', title: 'Main', children: [
            { id: 'g1', type: 'grid', attributes: { layoutPreset: 'bootstrap' }, children: [
                { id: 'b1', type: 'block', attributes: { columns: { xs: 6 } }, children: [] },
                { id: 'b2', type: 'block', attributes: { columns: { xs: 6 } }, children: [] }
            ] }
        ] }]);
        const confirm = vi.spyOn(window, 'confirm');
        await openLayout();
        click(preset('4+4+4'));
        expect(confirm).not.toHaveBeenCalled();
        expect(childIds('g1')).toHaveLength(3);
    });

    it('dropping a column removes everything nested in it', async () => {
        const data = layout();
        data[0].children[0].children[1].children = [{ id: 'menu-1', type: 'particle', subtype: 'menu', title: 'Menu', attributes: {} }];
        lm = await load(data);
        vi.spyOn(window, 'confirm').mockReturnValue(true);
        await openLayout();
        click(preset('12'));
        expect(childIds('g1')).toEqual(['b1']);
        expect(lm.builder.map['menu-1']).toBeUndefined();
        expect(lm.builder.map.b2).toBeUndefined();
        expect(node('menu-1')).toBeNull();
    });

    it('inheriting a breakpoint leaves columns without stored spans alone', async () => {
        lm = await load([{ id: 's1', type: 'section', subtype: 'main', title: 'Main', children: [
            { id: 'g1', type: 'grid', attributes: { layoutPreset: 'bootstrap' }, children: [
                { id: 'b1', type: 'block', attributes: {}, children: [] }
            ] }
        ] }]);
        lm.builder.get('b1').setAttributes({});
        const picker = await openLayout();
        click(picker.querySelector('[data-lm-row-breakpoint="md"]'));
        click(picker.querySelector('[data-lm-row-inherit]'));
        expect(lm.builder.get('b1').getAttributes()).toEqual({});
        expect(node('b1').classList.contains('col-12')).toBe(true);
        expect(lm.history.session).toHaveLength(2);
    });
});
