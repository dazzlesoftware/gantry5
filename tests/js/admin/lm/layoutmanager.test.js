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

const node = (id) => document.querySelector('[data-lm-root] [data-lm-id="' + id + '"]:not(.original-placeholder)');
const ids = (container) => Array.from(container.children).map((child) => child.getAttribute('data-lm-id')).filter(Boolean);

const mount = (data = structure()) => {
    document.body.innerHTML = '<div data-genesis-container>' +
        '<div data-lm-eraseblock><div class="trash-zone"></div></div>' +
        '<button data-save="Layout"><span>Save</span></button>' +
        '<div data-lm-container><div data-lm-root=\'{"layout":[]}\' data-lm-page="default"></div></div>' +
        '</div>';
    builder = new Builder(data);
    builder.load();
    history = new LMHistory(builder.serialize(), { name: 'default' });
    savestate = new SaveState(builder.serialize(null, true));
    lm = new LayoutManager('[data-lm-container]', {
        delegate: '[data-lm-blocktype]',
        droppables: '[data-lm-dropzone]',
        builder, history, savestate
    });
};

describe('lm/layoutmanager', () => {
    beforeEach(() => mount());

    it('wires drag & drop, eraser, builder and history on init', () => {
        expect(lm.builder).toBe(builder);
        expect(lm.history).toBe(history);
        expect(lm.savestate).toBe(savestate);
        expect(lm.eraser.element).toBe(document.querySelector('[data-lm-eraseblock]'));
        expect(lm.dragdrop.attached).toBe(true);
        // Grids stop showing hover affordances until a drag starts.
        expect(document.querySelector('[data-lm-blocktype="grid"]').classList.contains('no-hover')).toBe(false);
        const previous = lm.dragdrop;
        lm.refresh();
        expect(lm.dragdrop).not.toBe(previous);
        expect(previous.attached).toBe(false);
    });

    it('does nothing without a container element', () => {
        document.body.innerHTML = '';
        const empty = new LayoutManager('[data-lm-container]', {});
        expect(empty.dragdrop).toBeUndefined();
        expect(empty.refresh()).toBeUndefined();
    });

    it('start() keeps a placeholder copy and fixes the dragged block', () => {
        const element = dom(node('b1'));
        lm.start({}, element);
        expect(document.querySelector('[data-lm-root]').classList.contains('moving')).toBe(true);
        expect(lm.block).toBe(builder.get('b1'));
        expect(lm.originalType).toBe('block');
        const clone = lm.original[0];
        expect(clone.classList.contains('original-placeholder')).toBe(true);
        expect(clone.previousElementSibling).toBe(element[0]);
        expect(element[0].style.position).toBe('fixed');
        expect(lm.placeholder[0].nextElementSibling).toBe(element[0]);
        expect(document.querySelector('[data-lm-blocktype="grid"]').classList.contains('no-hover')).toBe(true);
    });

    it('location() shows the placeholder beside a block for a sideways move', () => {
        lm.start({}, dom(node('b1')));
        lm.location({}, { x: 'before', y: 'above' }, node('bA'));
        expect(lm.placeholder[0].nextElementSibling).toBe(node('bA'));
        expect(lm.placeholder[0].style.display).toBe('block');
        expect(lm.placeholder[0].classList.contains('in-between')).toBe(true);
    });

    // Regression: the "same position" short-circuit compared freshly created
    // dom-collection wrappers (always different objects) and took the
    // farthest instead of the nearest previous sibling, so a placeholder was
    // drawn where the block already is.
    it('location() ignores dropping a block right after its own previous sibling', () => {
        lm.start({}, dom(node('b1')));
        lm.location({}, { x: 'after', y: 'above' }, node('b0'));
        expect(lm.placeholder[0].style.display).toBe('none');
        expect(lm.placeholder[0].nextElementSibling).toBe(node('b1'));
    });

    it('location() ignores dropping a block right before its own next sibling', () => {
        lm.start({}, dom(node('b0')));
        lm.location({}, { x: 'before', y: 'above' }, node('b1'));
        expect(lm.placeholder[0].style.display).toBe('none');
    });

    it('location() refuses new particles on occupied preset columns', () => {
        const picker = document.createElement('div');
        picker.className = 'particles-container';
        picker.innerHTML = '<div data-lm-blocktype="particle" data-lm-subtype="logo">Logo</div>';
        document.body.appendChild(picker);
        const element = dom(picker.firstElementChild);
        lm.dragdrop.element = element; // DragDrop sets this before emitting start
        lm.start({}, element);
        expect(lm.block.isNew()).toBe(true);
        lm.dragdrop.matched = node('b0');
        lm.location({}, { x: 'before', y: 'above' }, node('b0'));
        expect(lm.dragdrop.matched).toBe(false);
        expect(lm.placeholder[0].isConnected).toBe(false);
    });

    it('stop() moves a block to the placeholder position and records history', () => {
        const element = dom(node('b1'));
        lm.start({}, element);
        lm.location({}, { x: 'before', y: 'above' }, node('bA'));
        lm.dragdrop.matched = node('bA');
        lm.stop({}, node('bA'), element);

        expect(ids(node('g1'))).toEqual(['b1', 'bA', 'b0']);
        expect(document.querySelector('.original-placeholder')).toBeNull();
        expect(lm.placeholder[0].isConnected).toBe(false);
        expect(history.index).toBe(1);
        expect(history.get().data[0].children[0].children.map((block) => block.id)).toEqual(['b1', 'bA', 'b0']);
    });

    // Regression: stop() read `siblings`, a `let` scoped to an earlier
    // if-block, so dropping a row (grid) threw a ReferenceError.
    it('stop() moves a row (grid) above another row', () => {
        const element = dom(node('g2'));
        lm.start({}, element);
        expect(lm.originalType).toBe('grid');
        lm.location({}, { x: 'before', y: 'above' }, node('g1'));
        lm.dragdrop.matched = node('g1');
        expect(() => lm.stop({}, node('g1'), element)).not.toThrow();
        expect(ids(node('s1'))).toEqual(['g2', 'g1']);
        expect(history.get().data[0].children.map((grid) => grid.id)).toEqual(['g2', 'g1']);
    });

    it('stop() without a match only drops the placeholder', () => {
        const element = dom(node('b1'));
        lm.start({}, element);
        lm.location({}, { x: 'before', y: 'above' }, node('bA'));
        lm.dragdrop.matched = false;
        lm.stop({}, node('bA'), element);
        expect(lm.placeholder[0].isConnected).toBe(false);
        expect(history.index).toBe(0);
    });

    it('stop() over the trash zone leaves the layout untouched', () => {
        const element = dom(node('b1'));
        lm.start({}, element);
        lm.dragdrop.lastOvered = document.querySelector('.trash-zone');
        lm.dragdrop.matched = node('bA');
        lm.stop({}, node('bA'), element);
        const blocks = Array.from(node('g1').querySelectorAll(':scope > [data-lm-id]:not(.original-placeholder)'), (child) => child.dataset.lmId);
        expect(blocks).toEqual(['bA', 'b0', 'b1']);
        expect(history.index).toBe(0);
        expect(builder.map.b1).toBeDefined();
    });

    it('stop() wraps a new particle dropped into an empty grid in a new block', () => {
        builder.insert('g3', { type: 'grid', attributes: {} }, 's1');
        const picker = document.createElement('div');
        picker.className = 'particles-container';
        picker.innerHTML = '<div data-lm-blocktype="particle" data-lm-blocksubtype="custom" data-lm-subtype="custom">Custom HTML</div>';
        document.body.appendChild(picker);
        const element = dom(picker.firstElementChild);
        lm.dragdrop.element = element;
        lm.start({}, element);
        lm.location({}, { x: 'before', y: 'above' }, node('g3'));
        expect(lm.placeholder[0].parentElement).toBe(node('g3'));
        lm.dragdrop.matched = node('g3');
        lm.stop({}, node('g3'), element);

        const block = node('g3').querySelector(':scope > [data-lm-blocktype="block"]');
        expect(block).not.toBeNull();
        expect(block.classList.contains('col-12')).toBe(true);
        const particle = block.querySelector('[data-lm-blocktype="particle"]');
        expect(builder.get(particle.dataset.lmId).getTitle()).toBe('Custom HTML');
        const serialGrid = history.get().data[0].children.find((grid) => grid.id === 'g3');
        expect(serialGrid.children[0].children[0]).toMatchObject({ type: 'particle', subtype: 'custom', title: 'Custom HTML' });
    });

    it('removeElement() erases the dragged block and its children and rebalances spans', () => {
        const element = dom(node('b1'));
        lm.start({}, element);
        lm.removeElement({}, element);
        expect(node('b1')).toBeNull();
        expect(builder.map.b1).toBeUndefined();
        expect(builder.map.p1).toBeUndefined();
        expect(builder.get('bA').getColumnSpan()).toBe(6);
        expect(builder.get('b0').getColumnSpan()).toBe(6);
        expect(history.get().data[0].children[0].children.map((block) => block.id)).toEqual(['bA', 'b0']);
        expect(document.querySelector('[data-lm-root]').classList.contains('moving')).toBe(false);
    });

    it('nolocation() toggles erase mode when hovering the trash', () => {
        lm.start({}, dom(node('b1')));
        lm.nolocation({ type: 'mousemove', target: document.querySelector('.trash-zone') });
        expect(lm.dragdrop.removeElement).toBe(true);
        lm.nolocation({ type: 'mousemove', target: node('bA') });
        expect(lm.dragdrop.removeElement).toBe(false);
    });

    it('stopAnimation() restores the root and column classes', () => {
        const element = dom(node('b1'));
        lm.start({}, element);
        lm.stopAnimation(element);
        expect(document.querySelector('[data-lm-root]').classList.contains('moving')).toBe(false);
        expect(document.querySelector('.original-placeholder')).toBeNull();
        expect(node('b1').classList.contains('col-4')).toBe(true);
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

    it('singles() enables and disables grid hover', () => {
        lm.singles('enable');
        expect(node('g1').classList.contains('no-hover')).toBe(true);
        lm.singles('disable');
        expect(node('g1').classList.contains('no-hover')).toBe(false);
    });

    it('reacts to drag & drop events emitted by DragDrop', () => {
        const element = dom(node('b1'));
        lm.dragdrop.emit('dragdrop:start', {}, element);
        expect(lm.block).toBe(builder.get('b1'));
        lm.dragdrop.emit('dragdrop:location', {}, { x: 'before', y: 'above' }, node('bA'), element);
        expect(lm.placeholder[0].nextElementSibling).toBe(node('bA'));
        lm.dragdrop.emit('dragdrop:stop:animation', element);
        expect(document.querySelector('[data-lm-root]').classList.contains('moving')).toBe(false);
    });
});
