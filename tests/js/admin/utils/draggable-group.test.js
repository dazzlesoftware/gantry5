import { beforeEach, describe, expect, it, vi } from 'vitest';
import DraggableGroup from '@admin/utils/draggable-group.js';
import { html } from '../../helpers.js';

// Layout: two vertical lists, 20px high items starting at y=0 (left) and a
// trash zone. elementFromPoint is not implemented by jsdom, so it is backed
// by the same geometry the items report.
const setup = () => {
    html(`
        <div id="root">
            <ul id="picker" class="picker"><li data-item="p1">P1</li></ul>
            <ul id="left"><li data-item="a"><i class="handle"></i>A</li><li data-item="b"><i class="handle"></i>B</li><li data-item="c" class="locked"><i class="handle"></i>C</li></ul>
            <ul id="right"><li data-item="d"><i class="handle"></i>D</li></ul>
            <div id="trash"><span class="zone">trash</span></div>
        </div>`);
    const geometry = new Map();
    const place = (element, left, top, width = 100, height = 20) => {
        const box = { left, top, width, height, right: left + width, bottom: top + height };
        geometry.set(element, box);
        element.getBoundingClientRect = () => box;
    };
    const layout = () => {
        geometry.clear();
        ['left', 'right', 'picker'].forEach((id, column) => {
            const list = document.getElementById(id);
            place(list, column * 200, 0, 100, 200);
            Array.from(list.children).forEach((item, row) => place(item, column * 200, row * 20));
        });
        place(document.getElementById('trash'), 600, 0, 100, 100);
    };
    layout();
    document.elementFromPoint = (x, y) => {
        const hits = Array.from(geometry.entries()).filter(([, box]) => x >= box.left && x < box.right && y >= box.top && y < box.bottom);
        // the most specific (last registered: items after lists) element wins
        return hits.length ? hits[hits.length - 1][0] : null;
    };
    return { layout };
};

const pointer = (target, type, x, y, extra = {}) => {
    const event = new MouseEvent(type, { bubbles: true, cancelable: true, clientX: x, clientY: y, button: 0, ...extra });
    Object.defineProperty(event, 'pointerId', { value: extra.pointerId || 1 });
    target.dispatchEvent(event);
    return event;
};

const ids = (id) => Array.from(document.getElementById(id).children).map((item) => item.getAttribute('data-item'));

describe('utils/draggable-group', () => {
    let group, onEnd, onStart, onTrashOver;

    beforeEach(() => {
        setup();
        onEnd = vi.fn();
        onStart = vi.fn();
        onTrashOver = vi.fn();
        group = new DraggableGroup(document.getElementById('root'), {
            lists: 'ul',
            items: '[data-item]',
            handle: '.handle, .picker li',
            filter: '.locked',
            cloneFrom: '.picker',
            trash: '#trash',
            preview: true,
            onStart,
            onEnd,
            onTrashOver
        });
    });

    it('reorders an item inside its list once the pointer moved far enough', () => {
        const handle = document.querySelector('[data-item="a"] .handle');
        pointer(handle, 'pointerdown', 10, 5);
        pointer(window, 'pointermove', 11, 6); // below the 5px threshold
        expect(onStart).not.toHaveBeenCalled();

        const move = pointer(window, 'pointermove', 10, 35);
        expect(move.defaultPrevented).toBe(true);
        expect(onStart).toHaveBeenCalledWith(expect.objectContaining({ oldIndex: 0, cloned: false }));
        expect(document.querySelector('[data-item="a"]').classList.contains('native-dragging')).toBe(true);
        expect(document.documentElement.style.userSelect).toBe('none');
        const preview = document.querySelector('body > .native-drag-preview');
        expect(preview.style.position).toBe('fixed');
        expect(preview.style.transform).toBe('translate3d(0px, 30px, 0px)');

        pointer(window, 'pointerup', 10, 35);
        expect(ids('left')).toEqual(['b', 'a', 'c']);
        expect(document.querySelector('.native-drag-preview')).toBeNull();
        expect(document.documentElement.style.userSelect).toBe('');
        expect(onEnd).toHaveBeenCalledWith(expect.objectContaining({ oldIndex: 0, newIndex: 1, changed: true, deleted: false }));
    });

    it('moves an item to another list', () => {
        pointer(document.querySelector('[data-item="b"] .handle'), 'pointerdown', 10, 25);
        pointer(window, 'pointermove', 210, 30);
        pointer(window, 'pointerup', 210, 30);
        expect(ids('left')).toEqual(['a', 'c']);
        expect(ids('right')).toEqual(['d', 'b']);
        const end = onEnd.mock.calls[0][0];
        expect(end.from.id).toBe('left');
        expect(end.to.id).toBe('right');
        expect(end.newIndex).toBe(1);
    });

    it('clones items dragged out of the picker list instead of moving them', () => {
        const onClone = vi.fn();
        group.destroy();
        group = new DraggableGroup(document.getElementById('root'), {
            items: '[data-item]', handle: '.handle, .picker li', cloneFrom: '.picker', trash: '#trash', onEnd, onClone
        });
        pointer(document.querySelector('[data-item="p1"]'), 'pointerdown', 410, 5);
        pointer(window, 'pointermove', 210, 30);
        pointer(window, 'pointerup', 210, 30);
        expect(ids('picker')).toEqual(['p1']);
        expect(ids('right')).toEqual(['d', 'p1']);
        expect(onClone).toHaveBeenCalled();
        expect(onEnd.mock.calls[0][0]).toMatchObject({ cloned: true, changed: true });
    });

    it('deletes an item dropped on the trash zone', () => {
        pointer(document.querySelector('[data-item="a"] .handle'), 'pointerdown', 10, 5);
        pointer(window, 'pointermove', 650, 50);
        expect(onTrashOver).toHaveBeenLastCalledWith(true);
        pointer(window, 'pointerup', 650, 50);
        expect(ids('left')).toEqual(['b', 'c']);
        expect(onTrashOver).toHaveBeenLastCalledWith(false);
        expect(onEnd.mock.calls[0][0]).toMatchObject({ deleted: true, newIndex: -1, changed: true });
    });

    it('respects canReceive and canDelete', () => {
        group.destroy();
        group = new DraggableGroup(document.getElementById('root'), {
            items: '[data-item]', handle: '.handle', trash: '#trash', onEnd,
            canReceive: (list) => list.id !== 'right',
            canDelete: () => false
        });
        pointer(document.querySelector('[data-item="a"] .handle'), 'pointerdown', 10, 5);
        pointer(window, 'pointermove', 210, 30);
        pointer(window, 'pointermove', 650, 50);
        pointer(window, 'pointerup', 650, 50);
        expect(ids('left')).toEqual(['a', 'b', 'c']);
        expect(ids('right')).toEqual(['d']);
        expect(onEnd.mock.calls[0][0]).toMatchObject({ deleted: false, changed: false });
    });

    it('ignores filtered items, other buttons, foreign pointers and plain clicks', () => {
        pointer(document.querySelector('[data-item="c"] .handle'), 'pointerdown', 10, 45);
        expect(group.drag).toBeNull();
        pointer(document.querySelector('[data-item="a"] .handle'), 'pointerdown', 10, 5, { button: 2 });
        expect(group.drag).toBeNull();
        pointer(document.querySelector('[data-item="a"]'), 'pointerdown', 50, 5); // not on the handle
        expect(group.drag).toBeNull();

        pointer(document.querySelector('[data-item="a"] .handle'), 'pointerdown', 10, 5);
        pointer(window, 'pointermove', 10, 35, { pointerId: 2 });
        pointer(window, 'pointerup', 10, 35, { pointerId: 2 });
        expect(group.drag).not.toBeNull();
        pointer(window, 'pointerup', 10, 5);
        expect(onEnd).not.toHaveBeenCalled(); // never started: just a click
    });

    it('swallows the click that follows a drag', async () => {
        const clicked = vi.fn();
        document.querySelector('[data-item="a"]').addEventListener('click', clicked);
        pointer(document.querySelector('[data-item="a"] .handle'), 'pointerdown', 10, 5);
        pointer(window, 'pointermove', 10, 35);
        pointer(window, 'pointerup', 10, 35);
        document.querySelector('[data-item="a"]').click();
        expect(clicked).not.toHaveBeenCalled();
        document.querySelector('[data-item="a"]').click();
        expect(clicked).toHaveBeenCalledTimes(1);
    });

    it('positions items in a grid by row then column', () => {
        group.destroy();
        group = new DraggableGroup(document.getElementById('root'), { items: '[data-item]', handle: '.handle', direction: 'grid' });
        group.drag = { item: document.querySelector('[data-item="a"]') };
        group.moveTo(document.getElementById('right'), 10 + 200 + 10, 5);
        expect(ids('right')).toEqual(['a', 'd']);
    });

    it('picks up lists added later and stops listening on destroy', async () => {
        document.getElementById('root').insertAdjacentHTML('beforeend', '<ul id="late"></ul>');
        await Promise.resolve();
        expect(group.lists.map((list) => list.id)).toContain('late');

        group.destroy();
        pointer(document.querySelector('[data-item="a"] .handle'), 'pointerdown', 10, 5);
        expect(group.drag).toBeNull();
    });
    it('drags the direct children of a list when no item selector is given', () => {
        // Regression: the default item selector ':scope > *' never matched, so
        // nothing could be dragged without an explicit `items` option.
        group.destroy();
        const end = vi.fn();
        group = new DraggableGroup(document.getElementById('root'), { lists: '#left', onEnd: end });
        pointer(document.querySelector('[data-item="a"] .handle'), 'pointerdown', 10, 5);
        pointer(window, 'pointermove', 10, 45);
        pointer(window, 'pointerup', 10, 45);
        expect(ids('left')).toEqual(['b', 'a', 'c']);
        expect(end).toHaveBeenCalledWith(expect.objectContaining({ oldIndex: 0, newIndex: 1, changed: true }));
    });

    it('builds the preview from a clone changed by onClone and hands it to onPreview', () => {
        group.destroy();
        const onPreview = vi.fn();
        document.querySelector('[data-item="p1"]').innerHTML = '<b>P</b><i>1</i>';
        group = new DraggableGroup(document.getElementById('root'), {
            items: '[data-item]', cloneFrom: '.picker', preview: true, onPreview,
            onClone: (clone) => clone.lastChild.remove()
        });
        const source = document.querySelector('[data-item="p1"]');
        pointer(source, 'pointerdown', 410, 5);
        pointer(window, 'pointermove', 10, 45);
        const preview = document.querySelector('.native-drag-preview');
        expect(preview).not.toBeNull();
        expect(preview.textContent).toBe('P');
        expect(preview.querySelector('b').style.transition).toBe('none');
        expect(onPreview).toHaveBeenCalledWith(preview, source);
        pointer(window, 'pointerup', 10, 45);
        expect(document.querySelector('.native-drag-preview')).toBeNull();
    });

    it('scrolls the scroll container and the window near their edges', () => {
        group.destroy();
        document.getElementById('root').insertAdjacentHTML('afterbegin', '');
        const container = document.getElementById('root');
        container.classList.add('scroller');
        container.getBoundingClientRect = () => ({ top: 0, bottom: 300, left: 0, right: 800, width: 800, height: 300 });
        container.scrollTop = 100;
        Object.defineProperty(container, 'scrollTop', { value: 100, writable: true, configurable: true });
        const scrollBy = vi.spyOn(window, 'scrollBy').mockImplementation(() => {});
        group = new DraggableGroup(container, { items: '[data-item]', handle: '.handle', scrollContainer: '.scroller' });
        const list = document.getElementById('left');

        group.scrollAt(10, list);
        expect(container.scrollTop).toBe(88);
        expect(scrollBy).toHaveBeenLastCalledWith(0, -12);

        group.scrollAt(290, list);
        expect(container.scrollTop).toBe(100);

        group.scrollAt(150, list);
        expect(container.scrollTop).toBe(100);

        group.scrollAt(window.innerHeight - 10, list);
        expect(scrollBy).toHaveBeenLastCalledWith(0, 12);
        expect(scrollBy).toHaveBeenCalledTimes(2);
    });

    it('restores the page and removes the preview when destroyed during a drag', () => {
        document.documentElement.style.userSelect = 'text';
        pointer(document.querySelector('[data-item="a"] .handle'), 'pointerdown', 10, 5);
        pointer(window, 'pointermove', 10, 35);
        expect(document.documentElement.style.userSelect).toBe('none');
        expect(document.querySelector('.native-drag-preview')).not.toBeNull();
        group.destroy();
        expect(document.documentElement.style.userSelect).toBe('text');
        expect(document.querySelector('.native-drag-preview')).toBeNull();
        expect(group.drag).toBeNull();
        document.documentElement.style.userSelect = '';
    });
});
