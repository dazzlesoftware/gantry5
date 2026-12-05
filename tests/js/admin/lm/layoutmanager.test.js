// lm/layoutmanager.js: the layout page's state (builder, history, saved state), Clear Layout and
// the unsaved changes indicator. The layout manager has no drag and drop.
import { beforeEach, describe, expect, it, vi } from 'vitest';
import dom from '@admin/utils/dom-effects.js';
import '@admin/ui/popover.js'; // provides dom().position(), loaded by lm/index.js in the app
import Builder from '@admin/lm/builder.js';
import LMHistory from '@admin/lm/history.js';
import SaveState from '@admin/utils/save-state.js';
import LayoutManager from '@admin/lm/layoutmanager.js';
import flags from '@admin/utils/flags-state.js';

const structure = () => [{
    id: 's1', type: 'section', subtype: 'main', title: 'Main', children: [
        { id: 'g1', type: 'grid', children: [
            { id: 'bA', type: 'block', attributes: { columns: { xs: 4 } }, children: [{ id: 'pA', type: 'particle', subtype: 'logo', title: 'A' }] },
            { id: 'b0', type: 'block', attributes: { columns: { xs: 4 } }, children: [{ id: 'p0', type: 'particle', subtype: 'logo', title: 'Zero' }] },
            { id: 'b1', type: 'block', attributes: { columns: { xs: 4 } }, children: [{ id: 'p1', type: 'particle', subtype: 'logo', title: 'One' }] }
        ] },
        { id: 'g2', type: 'grid', children: [
            { id: 'b2', type: 'block', attributes: { columns: { xs: 12 } }, children: [{ id: 'p2', type: 'particle', subtype: 'menu', title: 'Menu' }] }
        ] }
    ]
}];

let builder, history, savestate, lm;

const node = (id) => document.querySelector('[data-lm-root] [data-lm-id="' + id + '"]');
const ids = (container) => Array.from(container.children).map((child) => child.getAttribute('data-lm-id')).filter(Boolean);

const mount = (data = structure()) => {
    document.body.innerHTML = '<div data-genesis-container>' +
        '<button data-save="Layout"><span>Save</span></button>' +
        '<div data-lm-container><div data-lm-root=\'{"layout":[]}\' data-lm-page="default"></div></div>' +
        '</div>';
    builder = new Builder(data);
    builder.load();
    history = new LMHistory(builder.serialize(), { name: 'default' });
    savestate = new SaveState(builder.serialize(null, true));
    lm = new LayoutManager('[data-lm-container]', { builder, history, savestate });
};

describe('lm/layoutmanager', () => {
    beforeEach(() => mount());

    it('holds the builder, history, saved state and the layout operations, and no drag and drop', () => {
        expect(lm.builder).toBe(builder);
        expect(lm.history).toBe(history);
        expect(lm.savestate).toBe(savestate);
        expect(typeof lm.operations.move).toBe('function');
        expect(lm.dragdrop).toBeUndefined();
        expect(lm.eraser).toBeUndefined();
        // The rendered layout has no drop zones.
        expect(document.querySelector('[data-lm-dropzone]')).toBeNull();
    });

    it('clear() removes particle blocks, keeps sections and records history', () => {
        lm.clear(null, { save: true, dropLastGrid: false, emptyInherits: true });
        expect(document.querySelectorAll('[data-lm-root] [data-lm-blocktype="particle"]')).toHaveLength(0);
        expect(builder.map.s1).toBeDefined();
        // Empty rows are removed except the last one.
        expect(ids(node('s1'))).toEqual(['g2']);
        expect(history.get().data[0].children).toHaveLength(1);
    });

    it('clear() can drop the last empty grid and skip saving', () => {
        lm.clear(null, { save: false, dropLastGrid: true, emptyInherits: true });
        expect(ids(node('s1'))).toEqual([]);
        expect(history.index).toBe(0);
    });

    it('clear() keeps blocks inside inheriting sections unless asked', () => {
        node('s1').classList.add('g-inheriting');
        lm.clear(null, { save: false, dropLastGrid: false, emptyInherits: false });
        expect(builder.map.p1).toBeDefined();
    });

    it('clear() limited to a row only empties that row', () => {
        lm.clear(dom(node('g1')), { save: true, dropLastGrid: true, emptyInherits: true });
        expect(builder.map.b1).toBeUndefined();
        expect(node('p1')).toBeNull();
        expect(builder.map.b2).toBeDefined();
        expect(node('p2')).not.toBeNull();
        expect(history.index).toBe(1);
    });

    it('clear() with default options keeps inheriting sections', () => {
        node('s1').classList.add('g-inheriting');
        const before = history.get().data;
        lm.clear();
        expect(builder.map.b1).toBeDefined();
        expect(node('p1')).not.toBeNull();
        expect(history.get().data).toEqual(before);
    });

    it('clear() leaves sections without inheritance alone (regression: hasInheritance was not called)', () => {
        const section = builder.get('s1');
        const disable = vi.spyOn(section, 'disableInheritance');
        lm.clear(null, { save: false, dropLastGrid: false, emptyInherits: true });
        expect(disable).not.toHaveBeenCalled();
    });

    it('clear() resets inheritance on sections it empties', () => {
        builder.get('s1').setInheritance({ outline: 'home', include: ['children'] });
        builder.get('s1').enableInheritance();
        lm.clear(null, { save: false, dropLastGrid: false, emptyInherits: true });
        expect(builder.get('s1').inherit).toEqual({});
        expect(node('s1').classList.contains('g-inheriting')).toBe(false);
    });

    it('removeEmptyRows() keeps the last empty row unless asked', () => {
        builder.insert('g3', { type: 'grid', attributes: {} }, 's1');
        builder.insert('g4', { type: 'grid', attributes: {} }, 's1');
        lm.removeEmptyRows(false);
        expect(ids(node('s1'))).toEqual(['g1', 'g2', 'g4']);
        lm.removeEmptyRows(true);
        expect(ids(node('s1'))).toEqual(['g1', 'g2']);
    });

    it('updatePendingChanges() flags pending changes and marks changed particles', () => {
        builder.get('p1').setAttribute('enabled', 0);
        lm.updatePendingChanges();
        const save = document.querySelector('[data-save="Layout"]');
        expect(save.querySelector('.changes-indicator')).not.toBeNull();
        expect(flags.get('pending')).toBe(true);
        expect(node('p1').classList.contains('block-has-changes')).toBe(true);
        expect(node('p0').classList.contains('block-has-changes')).toBe(false);

        builder.get('p1').setAttributes({});
        lm.updatePendingChanges();
        expect(flags.get('pending')).toBe(false);
        expect(save.querySelector('.changes-indicator')).toBeNull();
    });

    it('updatePendingChanges() treats a missing saved state as a change', () => {
        lm.savestate = new SaveState();
        lm.updatePendingChanges();
        expect(flags.get('pending')).toBe(true);
        lm.updatePendingChanges();
        expect(document.querySelectorAll('[data-save="Layout"] .changes-indicator')).toHaveLength(1);
    });

    it('works without a save state and without any rows', () => {
        document.body.innerHTML = '<div data-lm-container><div data-lm-root></div></div>';
        const bare = new LayoutManager('[data-lm-container]', { builder: new Builder([]), history: new LMHistory([], {}) });
        expect(bare.savestate).toBeNull();
        bare.removeEmptyRows(true);
        expect(document.querySelector('[data-lm-root]').children).toHaveLength(0);
    });
});
