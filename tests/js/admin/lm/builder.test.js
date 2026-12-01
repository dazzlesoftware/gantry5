import { beforeEach, describe, expect, it, vi } from 'vitest';
import Builder from '@admin/lm/builder.js';
import Blocks from '@admin/lm/blocks/index.js';

const layout = () => [
    {
        id: 'section-1000', type: 'section', subtype: 'header', title: 'Header',
        attributes: { boxed: '' }, inherit: {},
        children: [
            {
                id: 'grid-1001', type: 'grid', subtype: false, attributes: {},
                children: [
                    {
                        id: 'block-1002', type: 'block', subtype: false, attributes: { columns: { xs: 4 } },
                        children: [{ id: 'logo-1003', type: 'particle', subtype: 'logo', title: 'Logo', attributes: { enabled: 1 } }]
                    },
                    {
                        id: 'block-1004', type: 'block', subtype: false, attributes: { columns: { xs: 8, md: 6 } },
                        children: [{ id: 'position-1005', type: 'position', subtype: 'module', title: 'Sidebar', attributes: { key: 'sidebar' } }]
                    }
                ]
            }
        ]
    },
    { id: 'offcanvas', type: 'offcanvas', subtype: false, attributes: { name: 'Offcanvas Section' }, children: [] }
];

const root = () => document.querySelector('[data-lm-root]');

describe('lm/builder', () => {
    beforeEach(() => {
        document.body.innerHTML = '<div data-genesis-container><div data-lm-root data-lm-page="default"></div></div>';
    });

    it('builds the DOM tree and map from JSON', () => {
        const builder = new Builder(layout());
        const loaded = vi.fn();
        builder.on('loaded', loaded);
        builder.load();

        expect(loaded).toHaveBeenCalledTimes(1);
        const ids = Object.keys(builder.map);
        ['block-1002', 'block-1004', 'grid-1001', 'logo-1003', 'offcanvas', 'position-1005', 'section-1000']
            .forEach((id) => expect(ids).toContain(id));
        // The empty offcanvas section receives an auto-generated empty grid.
        expect(ids).toHaveLength(8);
        const autoGrid = root().querySelector('[data-lm-id="offcanvas"] > [data-lm-blocktype="grid"]');
        expect(builder.map[autoGrid.dataset.lmId]).toBeInstanceOf(Blocks.grid);
        const section = root().querySelector('[data-lm-id="section-1000"]');
        expect(section.getAttribute('data-lm-blocktype')).toBe('section');
        expect(section.querySelector('h4').textContent).toBe('Header');
        const grid = section.querySelector(':scope > [data-lm-id="grid-1001"]');
        expect(grid.classList.contains('row')).toBe(true);
        expect(Array.from(grid.children).filter((c) => c.dataset.lmBlocktype === 'block').map((c) => c.dataset.lmId))
            .toEqual(['block-1002', 'block-1004']);
        expect(root().querySelector('[data-lm-id="logo-1003"]').parentElement.dataset.lmId).toBe('block-1002');
        expect(builder.get('logo-1003')).toBeInstanceOf(Blocks.particle);
        expect(builder.get('position-1005')).toBeInstanceOf(Blocks.position);
    });

    it('applies Bootstrap column classes from stored spans', () => {
        const builder = new Builder(layout());
        builder.load();
        const first = root().querySelector('[data-lm-id="block-1002"]');
        const second = root().querySelector('[data-lm-id="block-1004"]');
        expect(first.classList.contains('col-4')).toBe(true);
        expect(second.classList.contains('col-8')).toBe(true);
        expect(second.classList.contains('col-md-6')).toBe(true);
    });

    it('serialises back to the same structure (round trip)', () => {
        const builder = new Builder(layout());
        builder.load();
        const serial = builder.serialize();

        expect(serial).toHaveLength(2);
        expect(serial[0]).toMatchObject({ id: 'section-1000', type: 'section', subtype: 'header', title: 'Header', attributes: { boxed: '' } });
        const grid = serial[0].children[0];
        expect(grid).toMatchObject({ id: 'grid-1001', type: 'grid', subtype: false, children: expect.any(Array) });
        expect(grid.children.map((b) => b.attributes.columns)).toEqual([{ xs: 4 }, { xs: 8, md: 6 }]);
        expect(grid.children[0].children[0]).toEqual({
            id: 'logo-1003', type: 'particle', subtype: 'logo', title: 'Logo',
            attributes: { enabled: 1 }, inherit: {}, children: []
        });
        expect(grid.children[1].children[0]).toMatchObject({ type: 'position', title: 'Sidebar', attributes: { key: 'sidebar', title: 'Sidebar' } });

        // Rebuilding from the serialised output gives the same serialisation.
        const again = new Builder(JSON.parse(JSON.stringify(serial)));
        document.querySelector('[data-lm-root]').replaceChildren();
        again.load();
        expect(again.serialize()).toEqual(serial);
    });

    it('serialises flat with child id references', () => {
        const builder = new Builder(layout());
        builder.load();
        const flat = builder.serialize(null, true);
        const byId = Object.assign({}, ...flat);
        expect(byId['section-1000'].children).toEqual(['grid-1001']);
        expect(byId['grid-1001'].children).toEqual(['block-1002', 'block-1004']);
        expect(byId['logo-1003'].children).toBe(false);
    });

    it('accepts a JSON string structure and reports parse errors', () => {
        const builder = new Builder(JSON.stringify(layout()));
        expect(builder.structure[0].id).toBe('section-1000');
        const error = vi.spyOn(console, 'error').mockImplementation(() => {});
        builder.setStructure('{nope');
        expect(error).toHaveBeenCalledWith('Parsing error:', expect.any(SyntaxError));
    });

    it('generates ids for children that have none', () => {
        const builder = new Builder([{ type: 'section', subtype: 'main', children: [{ type: 'grid', children: [] }] }]);
        builder.load();
        const serial = builder.serialize();
        expect(serial[0].id).toMatch(/^section-main-\d{4}$/);
        expect(serial[0].children[0].id).toMatch(/^grid-\d{4}$/);
    });

    it('creates an empty grid inside empty sections when done', () => {
        const builder = new Builder([{ id: 'section-1', type: 'section', subtype: 'main', children: [] }]);
        builder.load();
        const grid = root().querySelector('[data-lm-id="section-1"] > [data-lm-blocktype="grid"]');
        expect(grid).not.toBeNull();
        expect(builder.get(grid.dataset.lmId)).toBeInstanceOf(Blocks.grid);
    });

    it('inserts a block under a parent and returns the instance', () => {
        const builder = new Builder(layout());
        builder.load();
        const rendered = vi.fn();
        const block = builder.insert('block-9', { type: 'block', attributes: { columns: { xs: 3 } } }, 'grid-1001');
        expect(block).toBeInstanceOf(Blocks.block);
        expect(root().querySelector('[data-lm-id="grid-1001"]').lastElementChild.dataset.lmId).toBe('block-9');
        expect(builder.map['block-9']).toBe(block);
        expect(block.isNew()).toBe(false);
        builder.on('x', rendered);
    });

    it('falls back to a section for unknown block types and logs it', () => {
        const error = vi.spyOn(console, 'error').mockImplementation(() => {});
        const builder = new Builder();
        const element = builder.insert('mystery-1', { type: 'mystery', attributes: {} });
        expect(error).toHaveBeenCalledWith('mystery does not exist');
        expect(element).toBeInstanceOf(Blocks.section);
    });

    it('does nothing without a layout root', () => {
        document.body.innerHTML = '';
        const builder = new Builder(layout());
        expect(builder.insert('x', { type: 'block' })).toBeUndefined();
        expect(builder.serialize()).toBeUndefined();
    });

    it('add, remove and get by id or object', () => {
        const builder = new Builder();
        const block = { id: 'a', isNew: vi.fn() };
        builder.add(block);
        expect(block.isNew).toHaveBeenCalledWith(false);
        expect(builder.get('a')).toBe(block);
        expect(builder.get({ id: 'a' })).toBe(block);
        builder.remove(block);
        expect(builder.get('a')).toBe('a');
        builder.add('plain');
        expect(builder.map.plain).toBe('plain');
    });

    it('clearChildren removes nested map entries and direct child nodes', () => {
        const builder = new Builder(layout());
        builder.load();
        const section = root().querySelector('[data-lm-id="section-1000"]');
        builder.clearChildren(section);
        expect(section.querySelector('[data-lm-id]')).toBeNull();
        expect(builder.map['logo-1003']).toBeUndefined();
        expect(builder.map['grid-1001']).toBeUndefined();
        expect(builder.map['section-1000']).toBeDefined();
        expect(builder.clearChildren(null)).toBe(builder);
    });

    it('reset replaces the structure and rebuilds', () => {
        const builder = new Builder(layout());
        builder.load();
        builder.reset([{ id: 'section-x', type: 'section', subtype: 'footer', children: [] }]);
        expect(Object.keys(builder.map)).toContain('section-x');
        expect(builder.map['section-1000']).toBeUndefined();
        expect(root().querySelectorAll(':scope > [data-lm-id]')).toHaveLength(1);
    });

    it('normalizes grid columns that do not add up to 12 on load', () => {
        const builder = new Builder([{
            id: 's', type: 'section', subtype: 'main', children: [{
                id: 'g', type: 'grid', children: [
                    { id: 'b1', type: 'block', attributes: { columns: { xs: 6 } }, children: [] },
                    { id: 'b2', type: 'block', attributes: { columns: { xs: 6 } }, children: [] },
                    { id: 'b3', type: 'block', attributes: { columns: { xs: 6 } }, children: [] }
                ]
            }]
        }]);
        builder.load();
        expect(['b1', 'b2', 'b3'].map((id) => builder.get(id).getColumnSpan())).toEqual([4, 4, 4]);
        expect(root().querySelector('[data-lm-id="b1"]').classList.contains('col-4')).toBe(true);
    });

    it('cleanupLonely unwraps single nested columns and returns ghost ids', () => {
        document.querySelector('[data-lm-root]').innerHTML =
            '<div class="g-section"><div class="row"><div class="col" data-lm-id="outer">' +
            '<div class="row" data-lm-id="inner-grid"><div class="col" data-lm-id="inner-col"><span id="content"></span></div></div>' +
            '</div></div></div>';
        const builder = new Builder();
        const ghosts = builder.cleanupLonely();
        expect(ghosts).toEqual(['inner-grid', 'inner-col']);
        expect(document.getElementById('content').parentElement.dataset.lmId).toBe('outer');
        document.querySelector('[data-lm-root]').innerHTML = '';
        expect(builder.cleanupLonely()).toBeUndefined();
    });

    it('loads children given as an object keyed by name', () => {
        const builder = new Builder([{ id: 's', type: 'section', subtype: 'main', children: {
            row: { id: 'g', type: 'grid', children: { first: { id: 'b', type: 'block', attributes: { columns: { xs: 12 } }, children: {} } } }
        } }]);
        builder.load();
        expect(root().querySelector('[data-lm-id="s"] > [data-lm-id="g"] > [data-lm-id="b"]')).not.toBeNull();
        expect(builder.serialize()[0].children[0].children.map((child) => child.id)).toEqual(['b']);
    });

    it('serialises from a wrapped root and reports unknown nodes as untitled', () => {
        const builder = new Builder(layout());
        builder.load();
        const section = root().querySelector('[data-lm-id="section-1000"]');
        section.insertAdjacentHTML('beforeend', '<div data-lm-id="stray" data-lm-blocktype="spacer"></div>');
        const serial = builder.serialize([section]);
        expect(serial.map((item) => item.id)).toEqual(['grid-1001', 'stray']);
        expect(serial[1]).toEqual({ id: 'stray', type: 'spacer', subtype: false, title: 'Untitled', attributes: {}, inherit: {}, children: [] });
    });

    it('serialises a Div with its "div" subtype, also one saved without it (regression)', () => {
        const builder = new Builder([{ id: 's', type: 'section', subtype: 'main', children: [
            { id: 'div-1', type: 'div', subtype: 'div', attributes: { tag: 'div' }, children: [] },
            { id: 'div-2', type: 'div', subtype: false, attributes: { tag: 'div' }, children: [] }
        ] }]);
        builder.load();
        const divs = builder.serialize()[0].children;
        expect(divs.map((div) => [div.id, div.type, div.subtype])).toEqual([['div-1', 'div', 'div'], ['div-2', 'div', 'div']]);
        expect(builder.serialize(null, true).find((item) => item['div-1'])['div-1'].subtype).toBe('div');
    });

    it('reset without data empties the layout, also without a root element', () => {
        const builder = new Builder(layout());
        builder.load();
        builder.reset();
        expect(builder.map).toEqual({});
        expect(root().children).toHaveLength(0);
        document.body.innerHTML = '';
        expect(() => builder.reset([])).not.toThrow();
        expect(builder.map).toEqual({});
    });

    it('cleanupLonely keeps columns that share their row and unwraps id-less ones', () => {
        document.querySelector('[data-lm-root]').innerHTML =
            '<div class="g-section"><div class="row"><div class="col" data-lm-id="outer">' +
            '<div class="row"><div class="col"><span id="lonely"></span></div></div>' +
            '<div class="row"><div class="col" data-lm-id="pair-1"></div><div class="col" data-lm-id="pair-2"></div></div>' +
            '</div></div></div>';
        const builder = new Builder();
        expect(builder.cleanupLonely()).toEqual([]);
        expect(document.getElementById('lonely').parentElement.dataset.lmId).toBe('outer');
        expect(document.querySelector('[data-lm-id="pair-1"]')).not.toBeNull();
        expect(document.querySelector('[data-lm-id="pair-2"]')).not.toBeNull();
    });
});
