// lm/layoutmanager.js: drop target rules, clean-up paths and option fallbacks.
// Pointer geometry is not involved: DragDrop's events are called directly
// with the target and location DragDrop would compute.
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

let builder, history, lm;

const node = (id) => document.querySelector('[data-lm-root] [data-lm-id="' + id + '"]:not(.original-placeholder)');
const ids = (container) => Array.from(container.children).map((child) => child.getAttribute('data-lm-id')).filter(Boolean);
const placeholder = () => lm.placeholder[0];

const mount = (data = structure()) => {
    document.body.innerHTML = '<div data-genesis-container>' +
        '<div data-lm-eraseblock><div class="trash-zone"></div></div>' +
        '<button data-save="Layout"><span>Save</span></button>' +
        '<div data-lm-container><div data-lm-root=\'{"layout":[]}\' data-lm-page="default"></div></div>' +
        '</div>';
    builder = new Builder(data);
    builder.load();
    history = new LMHistory(builder.serialize(), { name: 'default' });
    lm = new LayoutManager('[data-lm-container]', {
        delegate: '[data-lm-blocktype]',
        droppables: '[data-lm-dropzone]',
        builder, history, savestate: new SaveState(builder.serialize(null, true))
    });
};

// A particle dragged in from the picker (a new block).
const newParticle = (markup = '<div data-lm-blocktype="particle" data-lm-blocksubtype="custom" data-lm-subtype="custom">Custom HTML</div>') => {
    const picker = document.createElement('div');
    picker.className = 'particles-container';
    picker.innerHTML = markup;
    document.body.appendChild(picker);
    const element = dom(picker.firstElementChild);
    lm.dragdrop.element = element; // DragDrop sets this before emitting start
    lm.start({}, element);
    return element;
};

describe('lm/layoutmanager: start', () => {
    beforeEach(() => mount());

    it('clears placeholders left by an interrupted drag and reuses its placeholder', () => {
        node('g1').insertAdjacentHTML('beforeend', '<div class="original-placeholder"></div>');
        lm.start({}, dom(node('b1')));
        const first = lm.placeholder;
        expect(document.querySelectorAll('.original-placeholder')).toHaveLength(1);
        lm.stopAnimation(dom(node('b1')));
        lm.start({}, dom(node('b0')));
        expect(lm.placeholder).toBe(first);
    });

    it('dragging a row disables pointer events on the other rows and columns', () => {
        lm.start({}, dom(node('g2')));
        expect(node('p1').style.pointerEvents).toBe('none');
        expect(node('b1').style.pointerEvents).toBe('none');
        expect(lm.original[0].style.display).toBe('flex');
    });
});

describe('lm/layoutmanager: location', () => {
    beforeEach(() => mount());

    it('recreates a missing placeholder', () => {
        lm.start({}, dom(node('b1')));
        lm.placeholder = null;
        lm.location({}, { x: 'before', y: 'above' }, node('bA'));
        expect(placeholder().nextElementSibling).toBe(node('bA'));
    });

    it('accepts the root and sections in page mode without moving the placeholder', () => {
        lm.start({}, dom(node('b1')));
        lm.mode = 'page';
        lm.location({}, { x: 'before', y: 'above' }, document.querySelector('[data-lm-root]'));
        expect(placeholder().style.display).toBe('block');
        expect(placeholder().classList.contains('in-between')).toBe(false);
        lm.location({}, { x: 'before', y: 'above' }, node('s1'));
        expect(placeholder().style.display).toBe('block');
    });

    it('ignores sections outside page mode', () => {
        lm.start({}, dom(node('b1')));
        lm.location({}, { x: 'before', y: 'above' }, node('s1'));
        expect(placeholder().style.display).toBe('none');
    });

    it('ignores rows that sit directly in the root or in a root container', () => {
        const root = document.querySelector('[data-lm-root]');
        root.insertAdjacentHTML('beforeend', '<div data-lm-blocktype="grid" data-lm-id="gr"></div>' +
            '<div data-lm-blocktype="container" data-lm-id="c9"><div data-lm-blocktype="grid" data-lm-id="gc"></div></div>');
        lm.start({}, dom(node('g2')));
        lm.location({}, { x: 'before', y: 'above' }, root.querySelector('[data-lm-id="gr"]'));
        expect(placeholder().style.display).toBe('none');
        lm.location({}, { x: 'before', y: 'above' }, root.querySelector('[data-lm-id="gc"]'));
        expect(placeholder().style.display).toBe('none');
    });

    it('ignores moving a row next to itself', () => {
        lm.start({}, dom(node('g1')));
        lm.location({}, { x: 'before', y: 'above' }, node('g2'));
        expect(placeholder().style.display).toBe('none');

        lm.stopAnimation(dom(node('g1')));
        lm.start({}, dom(node('g2')));
        lm.location({}, { x: 'before', y: 'below' }, node('g1'));
        expect(placeholder().style.display).toBe('none');
    });

    it('orders rows above or below another row and marks the edges', () => {
        builder.insert('g3', { type: 'grid', attributes: {} }, 's1');
        builder.insert('b3', { type: 'block', attributes: { columns: { xs: 12 } } }, 'g3');
        lm.start({}, dom(node('g3')));
        lm.location({}, { x: 'before', y: 'above' }, node('g1'));
        expect(placeholder().nextElementSibling).toBe(node('g1'));
        expect(placeholder().classList.contains('in-between-grids')).toBe(true);
        expect(placeholder().classList.contains('in-between-grids-first')).toBe(true);

        lm.location({}, { x: 'before', y: 'below' }, node('g1'));
        expect(placeholder().previousElementSibling).toBe(node('g1'));
        expect(placeholder().classList.contains('in-between-grids-first')).toBe(false);
        expect(placeholder().classList.contains('in-between-grids-last')).toBe(false);
    });

    it('puts a dragged row before an empty row', () => {
        builder.insert('g3', { type: 'grid', attributes: {} }, 's1');
        lm.start({}, dom(node('g1')));
        lm.location({}, { x: 'before', y: 'below' }, node('g3'));
        expect(placeholder().nextElementSibling).toBe(node('g3'));
        expect(placeholder().classList.contains('in-between-grids')).toBe(true);
    });

    it('refuses new particles over preset rows and rows that already have columns', () => {
        builder.insert('gp', { type: 'grid', attributes: { layoutPreset: 'bootstrap' } }, 's1');
        newParticle();
        lm.dragdrop.matched = node('gp');
        lm.location({}, { x: 'before', y: 'above' }, node('gp'));
        expect(lm.dragdrop.matched).toBe(false);

        // Columns with stored spans also make g1 a preset row.
        lm.dragdrop.matched = node('g1');
        lm.location({}, { x: 'before', y: 'above' }, node('g1'));
        expect(lm.dragdrop.matched).toBe(false);

        builder.get('b2').setAttributes({});
        lm.dragdrop.matched = node('g2');
        lm.location({}, { x: 'before', y: 'above' }, node('g2'));
        expect(lm.dragdrop.matched).toBe(false);
        expect(placeholder().isConnected).toBe(false);
    });

    it('fills an empty preset column with a new particle', () => {
        builder.insert('be', { type: 'block', attributes: { columns: { xs: 6 } } }, 'g2');
        newParticle();
        lm.location({}, { x: 'before', y: 'above' }, node('be'));
        expect(placeholder().parentElement).toBe(node('be'));
        expect(placeholder().classList.contains('in-between')).toBe(true);
    });

    it('uses the vertical zones of blocks without stored spans', () => {
        builder.get('b0').setAttributes({});
        lm.start({}, dom(node('p1')));
        lm.location({}, { x: 'other', y: 'below' }, node('b0'));
        expect(node('b0').lastElementChild).toBe(placeholder());
        lm.location({}, { x: 'other', y: 'above' }, node('b0'));
        expect(node('b0').firstElementChild).toBe(placeholder());

        // A column without an id is not looked up in the builder.
        const anonymous = document.createElement('div');
        anonymous.setAttribute('data-lm-blocktype', 'block');
        node('g2').appendChild(anonymous);
        lm.location({}, { x: 'after', y: 'above' }, anonymous);
        expect(placeholder().previousElementSibling).toBe(anonymous);
    });

    it('keeps atoms inside atom sections and everything else out of them', () => {
        document.querySelector('[data-lm-root]').insertAdjacentHTML('beforeend',
            '<div data-lm-blocktype="atoms"><div data-lm-blocktype="grid"><div data-lm-blocktype="block" data-lm-id="ab"></div></div></div>');
        const atomBlock = document.querySelector('[data-lm-id="ab"]');
        lm.start({}, dom(node('p1')));
        lm.location({}, { x: 'other', y: 'below' }, atomBlock);
        expect(placeholder().style.display).toBe('none');

        lm.stopAnimation(dom(node('p1')));
        builder.insert('at1', { type: 'atom', subtype: 'analytics', title: 'Analytics' }, 'b2');
        lm.start({}, dom(node('at1')));
        lm.location({}, { x: 'other', y: 'below' }, node('b0'));
        expect(placeholder().style.display).toBe('none');
        lm.location({}, { x: 'other', y: 'below' }, atomBlock);
        expect(placeholder().parentElement).toBe(atomBlock);
    });
});

describe('lm/layoutmanager: nolocation, removeElement and stop', () => {
    beforeEach(() => mount());

    it('nolocation() resets the preview of a new particle, also for touch events', () => {
        const element = newParticle();
        lm.location({}, { x: 'before', y: 'above' }, node('b0'));
        lm.dragdrop.removeElement = 'untouched';
        lm.nolocation({ type: 'touchmove', touches: { item: () => ({ clientX: 1, clientY: 2 }) } });
        // For a new block the picker element is the one following the pointer.
        expect(element[0].style.transform).toBe('translate(0px)');
        expect(placeholder().isConnected).toBe(false);
        // New blocks never go to the eraser.
        expect(lm.dragdrop.removeElement).toBe('untouched');
    });

    it('nolocation() without a placeholder still checks the eraser', () => {
        lm.start({}, dom(node('b1')));
        lm.placeholder = null;
        lm.nolocation({ type: 'mousemove', target: document.querySelector('.trash-zone') });
        expect(lm.dragdrop.removeElement).toBe(true);
    });

    it('removeElement() on a row restores pointer events and records history', () => {
        const element = dom(node('g2'));
        lm.start({}, element);
        lm.removeElement({}, element);
        expect(builder.map.g2).toBeUndefined();
        expect(builder.map.p2).toBeUndefined();
        expect(node('b1').style.pointerEvents).toBe('inherit');
        expect(history.get().data[0].children.map((grid) => grid.id)).toEqual(['g1']);
    });

    it('removeElement() handles a childless block without placeholders', () => {
        builder.insert('be', { type: 'block', attributes: { columns: { xs: 6 } } }, 'g2');
        const element = dom(node('be'));
        lm.start({}, element);
        lm.placeholder = null;
        lm.original.remove();
        lm.original = null;
        lm.removeElement({}, element);
        expect(builder.map.be).toBeUndefined();
        expect(node('be')).toBeNull();
        expect(ids(node('g2'))).toEqual(['b2']);
    });

    it('stop() bails out when the placeholder was never placed', () => {
        const element = dom(node('b1'));
        lm.start({}, element);
        lm.dragdrop.matched = node('bA');
        lm.placeholder.remove();
        lm.stop({}, node('bA'), element);
        expect(history.index).toBe(0);
        expect(builder.map.b1).toBeDefined();
    });

    it('stop() on an unmatched new particle without placeholder drops nothing', () => {
        newParticle();
        lm.placeholder = null;
        lm.dragdrop.matched = false;
        lm.stop({}, node('b0'));
        expect(history.index).toBe(0);
    });

    it('stop() registers a new particle as the child of an empty preset column', () => {
        builder.insert('be', { type: 'block', attributes: { columns: { xs: 6 } } }, 'g2');
        newParticle();
        lm.location({}, { x: 'before', y: 'above' }, node('be'));
        lm.dragdrop.matched = node('be');
        lm.stop({}, node('be'));
        const particle = node('be').querySelector(':scope > [data-lm-blocktype="particle"]');
        expect(particle).not.toBeNull();
        expect(builder.get(particle.dataset.lmId).getTitle()).toBe('Custom HTML');
        // No extra column was created next to the preset one.
        expect(ids(node('g2'))).toEqual(['b2', 'be']);
        const serial = history.get().data[0].children[1].children[1];
        expect(serial.children[0]).toMatchObject({ type: 'particle', subtype: 'custom', title: 'Custom HTML' });
    });

    it('stop() wraps a new particle dropped on a target the builder does not know', () => {
        builder.insert('g3', { type: 'grid', attributes: {} }, 's1');
        newParticle();
        lm.location({}, { x: 'before', y: 'above' }, node('g3'));
        lm.dragdrop.matched = node('g3');
        const unknown = document.createElement('div');
        unknown.setAttribute('data-lm-id', 'unknown');
        unknown.setAttribute('data-lm-blocktype', 'section');
        lm.stop({}, unknown);
        const wrapper = node('g3').querySelector(':scope > [data-lm-blocktype="block"]');
        expect(wrapper).not.toBeNull();
        expect(wrapper.querySelector('[data-lm-blocktype="particle"]')).not.toBeNull();
    });

    it('stop() on a target without an id keeps the dragged particle as is', () => {
        builder.get('b2').setAttributes({});
        lm.start({}, dom(node('p1')));
        lm.location({}, { x: 'other', y: 'below' }, node('b2'));
        lm.dragdrop.matched = node('b2');
        lm.stop({}, document.createElement('div'));
        expect(node('b2').lastElementChild).toBe(node('p1'));
        expect(history.get().data[0].children[1].children[0].children.map((p) => p.id)).toEqual(['p2', 'p1']);
    });

    it('stop() moving the only row out of a section emits click on its add-row icon', () => {
        builder.insert('s2', { type: 'section', subtype: 'footer', title: 'Footer' }, false);
        builder.insert('g9', { type: 'grid', attributes: {} }, 's2');
        const lone = node('g9');
        builder.insert('b9', { type: 'block', attributes: { columns: { xs: 12 } } }, lone.dataset.lmId);
        // The section's own add-row icon; emit() reaches listeners bound with on().
        const plus = node('s2').querySelector('.section-addrow .fa-plus');
        const clicked = vi.fn();
        dom(plus).on('click', clicked);
        const element = dom(lone);
        lm.start({}, element);
        lm.location({}, { x: 'before', y: 'above' }, node('g1'));
        lm.dragdrop.matched = node('g1');
        lm.stop({}, node('g1'));
        expect(ids(node('s1'))[0]).toBe(lone.dataset.lmId);
        expect(clicked).toHaveBeenCalled();
    });
});

describe('lm/layoutmanager: stopAnimation, clear and options', () => {
    beforeEach(() => mount());

    it('stopAnimation() restores a new element and falls back to the mapped block', () => {
        const element = newParticle();
        element.style({ position: 'fixed' });
        lm.original.remove();
        lm.original = null;
        lm.stopAnimation(element);
        expect(element[0].getAttribute('style')).toBeNull();

        lm.block = null;
        lm.originalType = 'block';
        node('b1').classList.remove('col-4');
        lm.stopAnimation(dom(node('b1')));
        expect(lm.block).toBe(builder.get('b1'));
        expect(node('b1').classList.contains('col-4')).toBe(true);
    });

    it('stopAnimation() after a row drag restores every column', () => {
        const element = dom(node('g2'));
        lm.start({}, element);
        expect(node('b1').style.pointerEvents).toBe('none');
        lm.stopAnimation(element);
        expect(node('b1').getAttribute('style')).toBeNull();
        expect(node('b1').classList.contains('col-4')).toBe(true);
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
        // Nothing changed, so the saved snapshot is not duplicated.
        expect(history.get().data).toEqual(before);
    });

    it('clear() leaves sections without inheritance alone (regression: hasInheritance was not called)', () => {
        const section = builder.get('s1');
        const disable = vi.spyOn(section, 'disableInheritance');
        expect(section.hasInheritance()).toBeFalsy();
        lm.clear(null, { save: false, dropLastGrid: false, emptyInherits: true });
        expect(disable).not.toHaveBeenCalled();
    });

    it('clear() resets inheritance on sections it empties', () => {
        builder.get('s1').setInheritance({ outline: 'home', include: ['children'] });
        builder.get('s1').enableInheritance();
        expect(node('s1').classList.contains('g-inheriting')).toBe(true);
        lm.clear(null, { save: false, dropLastGrid: false, emptyInherits: true });
        expect(builder.get('s1').inherit).toEqual({});
        expect(node('s1').classList.contains('g-inheriting')).toBe(false);
    });

    it('updatePendingChanges() treats a missing saved state as a change', () => {
        lm.savestate = new SaveState();
        lm.updatePendingChanges();
        expect(flags.get('pending')).toBe(true);
        lm.updatePendingChanges();
        expect(document.querySelectorAll('[data-save="Layout"] .changes-indicator')).toHaveLength(1);
    });

    it('works without a save state and without any rows', () => {
        document.body.innerHTML = '<div data-lm-container><div data-lm-root></div></div><div data-lm-eraseblock></div>';
        const bare = new LayoutManager('[data-lm-container]', { builder: new Builder([]), history: new LMHistory([], {}) });
        expect(bare.savestate).toBeNull();
        bare.singles('enable');
        bare.singles('cleanup', bare.builder);
        expect(document.querySelector('[data-lm-root]').children).toHaveLength(0);
    });
});
