// lm/operations.js and lm/structure.js on Pulse's default layout (themes/pulse/common/layouts/default.yaml,
// converted as the Layout Manager receives it: tests/js/admin/lm/pulse-layout.json).
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { load, node } from './fixture.js';
import pulse from './pulse-layout.json';

let lm, ops, S;

const fresh = () => JSON.parse(JSON.stringify(pulse));
const ids = (element) => S.childrenOf(element).map((child) => S.idOf(child));
const topLevel = () => ids(document.querySelector('[data-lm-root]'));
const rowOf = (id) => node(id).closest('[data-lm-blocktype="grid"]');
const columnOf = (id) => node(id).closest('[data-lm-blocktype="block"]');
const rowsOf = (sectionId) => S.gridsOf(node(sectionId));
const rowContents = (sectionId) => rowsOf(sectionId).map((grid) => S.blocksOf(grid).map((block) => ids(block)).flat());
const headerOrder = () => S.blocksOf(rowsOf('header')[0]).map((block) => ids(block)[0]);
const spans = (grid) => S.blocksOf(grid).map((block) => lm.builder.get(S.idOf(block)).getColumnSpan('xs'));
const snapshot = () => lm.history.get().data;
const findIn = (items, id) => {
    for (const item of items) {
        if (item.id === id) return item;
        const found = findIn(item.children || [], id);
        if (found) return found;
    }
    return null;
};

beforeEach(async () => {
    window.Genesis = { tips: { reload: vi.fn(), get: vi.fn(), remove: vi.fn() } };
    lm = await load(fresh());
    S = await import('@admin/lm/structure.js');
    const LayoutOperations = (await import('@admin/lm/operations.js')).default;
    ops = new LayoutOperations({ builder: lm.builder, history: lm.history });
});

describe('structure: the hierarchy of a real layout', () => {
    it('reads the page regions, rows, columns and content', () => {
        expect(topLevel()).toEqual(['header', 'container-main', 'footer', 'overlay']);
        expect(S.kindOf(node('container-main'))).toBe('container');
        expect(S.kindOf(node('navsidebar'))).toBe('section');
        expect(S.isTopLevel(node('navsidebar'))).toBe(false);
        expect(S.isSectionRow(rowOf('navsidebar'))).toBe(true);
        expect(S.unitOf(node('logo-1002'))).toBe(columnOf('logo-1002'));
        expect(S.unitOf(node('navsidebar'))).toBe(columnOf('navsidebar'));
        expect(S.subjectOf(columnOf('logo-1002'))).toBe(node('logo-1002'));
    });

    it('lists destinations for a particle without its own place or invalid places', () => {
        const list = ops.destinations(node('searchbar-1003'));
        expect(list.length).toBeGreaterThan(10);
        // No destination inside the section row of the page container (it holds sections).
        list.forEach((destination) => {
            const plan = ops.plan(node('searchbar-1003'), destination);
            expect(plan).not.toBeNull();
            if (plan.parent && S.typeOf(plan.parent) === 'grid') expect(S.isSectionRow(plan.parent)).toBe(false);
        });
        // Its own place is not offered.
        expect(ops.plan(node('searchbar-1003'), { target: columnOf('logo-1002'), position: 'after' })).toBeNull();
        expect(ops.plan(node('searchbar-1003'), { target: columnOf('actionbuttons-1004'), position: 'before' })).toBeNull();
    });

    it('rejects circular, locked and incompatible destinations', () => {
        // A row into itself or its own column.
        const row = rowOf('logo-1002');
        expect(ops.plan(row, { target: columnOf('logo-1002'), position: 'inside' })).toBeNull();
        // Sections only join the section row of a page container, not a content row.
        expect(ops.plan(node('navsidebar'), { target: columnOf('logo-1002'), position: 'before' })).toBeNull();
        expect(ops.plan(node('footer'), { target: columnOf('navsidebar'), position: 'before' })).not.toBeNull();
        // Content never joins the section row.
        expect(ops.plan(node('logo-1002'), { target: columnOf('navsidebar'), position: 'after' })).toBeNull();
        // Containers stay at the top level.
        expect(ops.plan(node('container-main'), { target: rowOf('logo-1002'), position: 'after' })).toBeNull();
        // Rows are not placed at the top level.
        expect(ops.plan(row, { target: node('footer'), position: 'after' })).toBeNull();
    });

    it('locks the children of a section that inherits them', async () => {
        const data = fresh();
        data[2].inherit = { outline: 'other', include: ['attributes', 'children'] };
        lm = await load(data);
        const LayoutOperations = (await import('@admin/lm/operations.js')).default;
        ops = new LayoutOperations({ builder: lm.builder, history: lm.history });
        expect(node('footer').classList.contains('g-inheriting-children')).toBe(true);
        expect(S.isLocked(node('footerlinks-4001'))).toBe(true);
        expect(ops.destinations(node('footerlinks-4001'))).toEqual([]);
        expect(ops.move(node('footerlinks-4001'), { target: columnOf('logo-1002'), position: 'before' })).toBeNull();
        // Nothing can be placed in it, but the section itself moves.
        expect(ops.plan(node('logo-1002'), { target: rowOf('footerlinks-4001'), position: 'after' })).toBeNull();
        expect(ops.step(node('footer'), 'up')).not.toBeNull();
        expect(topLevel()).toEqual(['header', 'footer', 'container-main', 'overlay']);
    });
});

describe('operations: particles', () => {
    it('moves the Search Bar before the Logo with its column', () => {
        const column = columnOf('searchbar-1003');
        ops.move(node('searchbar-1003'), { target: columnOf('logo-1002'), position: 'before' });
        expect(headerOrder()).toEqual(['sidebartoggle-1001', 'searchbar-1003', 'logo-1002', 'actionbuttons-1004', 'notifications-1005', 'appearance-1006', 'accountmenu-1007']);
        expect(columnOf('searchbar-1003')).toBe(column);
        expect(spans(rowsOf('header')[0])).toEqual([1, 4, 2, 1, 1, 1, 2]);
        expect(snapshot()[0].children[0].children[1].children[0].id).toBe('searchbar-1003');
    });

    it('moves a particle left, right, first and last', () => {
        ops.step(node('logo-1002'), 'left');
        expect(headerOrder().slice(0, 2)).toEqual(['logo-1002', 'sidebartoggle-1001']);
        expect(ops.steps(node('logo-1002')).left).toBeNull();
        ops.step(node('logo-1002'), 'last');
        expect(headerOrder().pop()).toBe('logo-1002');
        expect(ops.steps(node('logo-1002')).right).toBeNull();
        ops.step(node('logo-1002'), 'first');
        expect(headerOrder()[0]).toBe('logo-1002');
        ops.step(node('logo-1002'), 'right');
        expect(headerOrder().slice(0, 2)).toEqual(['sidebartoggle-1001', 'logo-1002']);
    });

    it('moves Sidebar Modules from Navsidebar into Mainbar, below Content Header', () => {
        const settings = lm.builder.get('position-position-3003').getAttributes();
        ops.move(node('position-position-3003'), { target: rowOf('position-position-2001'), position: 'after' });
        expect(rowContents('navsidebar')).toEqual([['sidebarnav-3001']]);
        expect(rowContents('mainbar')).toEqual([['position-position-2001'], ['position-position-3003'], ['system-messages-2002'], ['system-content-2003'], ['position-position-2004']]);
        expect(lm.builder.get('position-position-3003').getAttributes()).toBe(settings);
        expect(findIn(snapshot(), 'position-position-3003').attributes.key).toBe('navsidebar');
    });

    it('moves a particle up and down into the neighbouring rows', () => {
        ops.step(node('system-messages-2002'), 'up');
        expect(rowContents('mainbar')).toEqual([['position-position-2001', 'system-messages-2002'], ['system-content-2003'], ['position-position-2004']]);
        expect(spans(rowOf('system-messages-2002'))).toEqual([6, 6]);
        ops.step(node('system-messages-2002'), 'down');
        expect(rowContents('mainbar')).toEqual([['position-position-2001'], ['system-messages-2002', 'system-content-2003'], ['position-position-2004']]);
    });

    it('fills an empty column without creating another one', () => {
        lm.builder.insert('g-new', { type: 'grid', attributes: { layoutPreset: 'bootstrap' } }, 'footer');
        lm.builder.insert('b-empty-1', { type: 'block', attributes: { columns: { xs: 6 } } }, 'g-new');
        lm.builder.insert('b-empty-2', { type: 'block', attributes: { columns: { xs: 6 } } }, 'g-new');
        ops.move(node('logo-1002'), { target: node('b-empty-2'), position: 'inside' });
        expect(ids(node('b-empty-2'))).toEqual(['logo-1002']);
        expect(ids(node('g-new'))).toEqual(['b-empty-1', 'b-empty-2']);
        // The emptied header column goes away (the header row is not a generated row).
        expect(headerOrder()).not.toContain('logo-1002');
        expect(S.blocksOf(rowsOf('header')[0])).toHaveLength(6);
        expect(spans(rowsOf('header')[0]).reduce((a, b) => a + b)).toBe(12);
    });

    it('duplicates a particle in a new column with its settings and a new id', () => {
        ops.duplicate(node('notifications-1005'));
        const order = headerOrder();
        expect(order).toHaveLength(8);
        const copyId = order[5];
        expect(copyId).not.toBe('notifications-1005');
        expect(lm.builder.get(copyId).getSubType()).toBe('notifications');
        expect(lm.builder.get(copyId).getTitle()).toBe('Notifications');
        expect(spans(rowsOf('header')[0]).reduce((a, b) => a + b)).toBe(12);
    });

    it('does not duplicate the page content or a full row', () => {
        expect(ops.canDuplicate(node('system-content-2003'))).toBe(false);
        for (let i = 0; i < 5; i++) ops.duplicate(node('logo-1002'));
        expect(S.blocksOf(rowsOf('header')[0])).toHaveLength(12);
        expect(ops.canDuplicate(node('logo-1002'))).toBe(false);
    });

    it('disables and enables a particle', () => {
        ops.setEnabled(node('logo-1002'), false);
        expect(node('logo-1002').classList.contains('particle-disabled')).toBe(true);
        expect(findIn(snapshot(), 'logo-1002').attributes.enabled).toBe(0);
        ops.setEnabled(node('logo-1002'), true);
        expect(findIn(snapshot(), 'logo-1002').attributes.enabled).toBe(1);
    });

    it('removes a particle with its column', () => {
        ops.remove(node('appearance-1006'));
        expect(node('appearance-1006')).toBeNull();
        expect(lm.builder.map['appearance-1006']).toBeUndefined();
        expect(S.blocksOf(rowsOf('header')[0])).toHaveLength(6);
    });
});

describe('operations: rows', () => {
    it('moves rows up, down, to the top and to the bottom of their section', () => {
        ops.step(rowOf('system-content-2003'), 'up');
        expect(rowContents('mainbar')).toEqual([['position-position-2001'], ['system-content-2003'], ['system-messages-2002'], ['position-position-2004']]);
        ops.step(rowOf('position-position-2004'), 'first');
        expect(rowContents('mainbar')[0]).toEqual(['position-position-2004']);
        ops.step(rowOf('position-position-2004'), 'last');
        expect(rowContents('mainbar')[3]).toEqual(['position-position-2004']);
        expect(ops.steps(rowOf('position-position-2004')).down).toBeNull();
    });

    it('moves a complete row into another section and keeps its columns and ids', () => {
        const row = rowsOf('header')[0], rowId = S.idOf(row), before = JSON.stringify(findIn(snapshot(), rowId));
        ops.move(row, { target: rowOf('footerlinks-4001'), position: 'before' });
        expect(rowsOf('footer')[0]).toBe(row);
        expect(JSON.stringify(findIn(snapshot(), rowId))).toBe(before);
        // The header keeps an (empty) row so content can be placed in it again.
        expect(rowsOf('header')).toHaveLength(1);
        expect(S.blocksOf(rowsOf('header')[0])).toHaveLength(0);
        // Content can fill that empty row.
        ops.move(node('logo-1002'), { target: rowsOf('header')[0], position: 'inside' });
        expect(rowContents('header')).toEqual([['logo-1002']]);
    });

    it('duplicates a row after itself', () => {
        ops.duplicate(rowOf('footerlinks-4001'));
        expect(rowsOf('footer')).toHaveLength(2);
        expect(lm.builder.get(S.blocksOf(rowsOf('footer')[1]).map((b) => ids(b)[0])[0]).getSubType()).toBe('footerlinks');
    });
});

describe('operations: sections and containers', () => {
    it('swaps Navsidebar and Mainbar and keeps both complete', () => {
        const navColumn = columnOf('navsidebar');
        ops.step(node('navsidebar'), 'right');
        const row = rowOf('navsidebar');
        expect(S.blocksOf(row).map((block) => ids(block)[0])).toEqual(['mainbar', 'navsidebar']);
        expect(columnOf('navsidebar')).toBe(navColumn);
        expect(spans(row)).toEqual([10, 2]);
        expect(rowContents('navsidebar')).toEqual([['sidebarnav-3001'], ['position-position-3003']]);
    });

    it('moves page regions up and down', () => {
        ops.step(node('footer'), 'first');
        expect(topLevel()).toEqual(['footer', 'header', 'container-main', 'overlay']);
        ops.step(node('container-main'), 'down');
        expect(topLevel()).toEqual(['footer', 'header', 'overlay', 'container-main']);
    });

    it('moves a page section into the page container and back out', () => {
        ops.move(node('footer'), { target: columnOf('mainbar'), position: 'after' });
        const row = rowOf('navsidebar');
        expect(S.blocksOf(row).map((block) => ids(block)[0])).toEqual(['navsidebar', 'mainbar', 'footer']);
        expect(spans(row).reduce((a, b) => a + b)).toBe(12);
        expect(topLevel()).toEqual(['header', 'container-main', 'overlay']);

        ops.move(node('footer'), { target: node('overlay'), position: 'before' });
        expect(topLevel()).toEqual(['header', 'container-main', 'footer', 'overlay']);
        expect(S.blocksOf(row)).toHaveLength(2);
    });

    it('duplicates a page container with new unique ids', () => {
        ops.duplicate(node('container-main'));
        const top = topLevel();
        expect(top).toHaveLength(5);
        const copy = node(top[2]);
        expect(S.typeOf(copy)).toBe('container');
        const copyIds = Array.from(copy.querySelectorAll('[data-lm-id]')).map((el) => S.idOf(el));
        const originalIds = Array.from(node('container-main').querySelectorAll('[data-lm-id]')).map((el) => S.idOf(el));
        expect(copyIds.filter((id) => originalIds.includes(id))).toEqual([]);
        expect(copy.querySelector('.container-wrapper')).not.toBeNull();
        // The page content and messages are not copied, nor the rows that only held them.
        expect(copy.querySelector('[data-lm-blocktype="system"]')).toBeNull();
        const mainCopy = copy.querySelectorAll('[data-lm-blocktype="section"]')[1];
        expect(S.gridsOf(mainCopy)).toHaveLength(2);
        expect(document.querySelectorAll('[data-lm-root] [data-lm-blocktype="system"]')).toHaveLength(2);
    });
});

describe('operations: undo and redo', () => {
    it('records one undo step per operation, also for a section with all its rows', () => {
        const start = lm.history.session.length;
        ops.move(node('navsidebar'), { target: columnOf('mainbar'), position: 'after' });
        expect(lm.history.session.length).toBe(start + 1);
        lm.history.undo();
        expect(S.blocksOf(rowOf('navsidebar')).map((block) => ids(block)[0])).toEqual(['navsidebar', 'mainbar']);
        lm.history.redo();
        expect(S.blocksOf(rowOf('navsidebar')).map((block) => ids(block)[0])).toEqual(['mainbar', 'navsidebar']);
    });

    it('moves several particles as one step and keeps their order', () => {
        const start = lm.history.session.length;
        ops.moveMany([node('notifications-1005'), node('logo-1002')], { target: rowOf('footerlinks-4001'), position: 'after' });
        expect(lm.history.session.length).toBe(start + 1);
        expect(rowContents('footer')).toEqual([['footerlinks-4001'], ['logo-1002'], ['notifications-1005']]);
    });

    it('records nothing for an invalid move', () => {
        const start = lm.history.session.length;
        expect(ops.move(node('logo-1002'), { target: columnOf('navsidebar'), position: 'after' })).toBeNull();
        expect(lm.history.session.length).toBe(start);
    });

    it('announces and emits every change', () => {
        const announce = vi.fn(), change = vi.fn();
        ops.announce = announce;
        ops.on('change', change);
        ops.step(node('logo-1002'), 'left');
        expect(announce).toHaveBeenCalledWith(expect.stringContaining('GENESIS_PLATFORM_JS_LM_MOVED'));
        expect(change).toHaveBeenCalledTimes(1);
    });
});
