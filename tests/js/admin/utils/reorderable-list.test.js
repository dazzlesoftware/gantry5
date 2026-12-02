import { afterEach, describe, expect, it, vi } from 'vitest';
import ReorderableList from '@admin/utils/reorderable-list.js';
import { flush, html } from '../../helpers.js';

const list = () => {
    html(`<ul id="list">
        <li data-item="a"><i class="fa-reorder"></i>A</li>
        <li data-item="b"><i class="fa-reorder"></i>B</li>
        <li data-item="c"><i class="fa-reorder"></i>C</li>
        <li data-item="t" data-nosort><i class="fa-reorder"></i>Template</li>
    </ul>`);
    const element = document.querySelector('#list');
    // jsdom has no layout: give each item a 20px row.
    Array.from(element.children).forEach((item, index) => {
        item.getBoundingClientRect = () => ({ top: Array.from(element.children).indexOf(item) * 20, height: 20 });
    });
    return element;
};

const order = (element) => Array.from(element.children).map((item) => item.getAttribute('data-item')).join('');

const pointer = (target, type, init) => {
    const event = new MouseEvent(type, { bubbles: true, cancelable: true, button: 0, ...init });
    Object.defineProperty(event, 'pointerId', { value: init.pointerId ?? 1 });
    target.dispatchEvent(event);
    return event;
};

let sortable;
afterEach(() => { if (sortable) sortable.destroy(); sortable = null; });

describe('utils/reorderable-list', () => {
    it('names the handles and does not hide them from assistive technology (aria-hidden-focus)', () => {
        const element = list();
        element.querySelectorAll('.fa-reorder').forEach((handle) => handle.setAttribute('aria-hidden', 'true'));
        element.querySelector('[data-item="b"] .fa-reorder').setAttribute('aria-label', 'Own name');
        sortable = new ReorderableList(element, { item: '[data-item]', handle: '.fa-reorder', label: 'Reorder' });
        const handles = Array.from(element.querySelectorAll('.fa-reorder'));
        expect(handles.map((handle) => handle.getAttribute('aria-hidden'))).toEqual([null, null, null, null]);
        expect(handles.map((handle) => handle.getAttribute('aria-label'))).toEqual(['Reorder', 'Own name', 'Reorder', 'Reorder']);
    });

    it('makes handles keyboard focusable buttons', async () => {
        const element = list();
        sortable = new ReorderableList(element, { item: '[data-item]', handle: '.fa-reorder' });
        const handle = element.querySelector('.fa-reorder');
        expect(handle.tabIndex).toBe(0);
        expect(handle.getAttribute('role')).toBe('button');
        expect(handle.style.touchAction).toBe('none');

        const added = document.createElement('li');
        added.setAttribute('data-item', 'd');
        added.innerHTML = '<i class="fa-reorder"></i>';
        element.appendChild(added);
        await flush(1);
        expect(added.querySelector('.fa-reorder').getAttribute('role')).toBe('button');
    });

    it('reorders with the pointer after a 4px threshold and reports indexes', () => {
        const element = list();
        const onStart = vi.fn();
        const onEnd = vi.fn();
        sortable = new ReorderableList(element, {
            item: '[data-item]', handle: '.fa-reorder', filter: '[data-nosort]',
            sortingClass: 'collection-sorting', onStart, onEnd
        });
        const handle = element.querySelector('[data-item="a"] .fa-reorder');

        const down = pointer(handle, 'pointerdown', { clientY: 5 });
        expect(down.defaultPrevented).toBe(true);
        pointer(window, 'pointermove', { clientY: 7 });
        expect(onStart).not.toHaveBeenCalled();

        pointer(window, 'pointermove', { clientY: 50 });
        expect(onStart).toHaveBeenCalledWith(expect.objectContaining({ oldIndex: 0, from: element }));
        expect(element.classList.contains('collection-sorting')).toBe(true);
        expect(element.querySelector('[data-item="a"]').classList.contains('native-reorder-dragging')).toBe(true);

        pointer(window, 'pointerup', { clientY: 50 });
        expect(order(element)).toBe('bcat');
        expect(onEnd).toHaveBeenCalledWith(expect.objectContaining({ oldIndex: 0, newIndex: 2, from: element, to: element }));
        expect(element.classList.contains('collection-sorting')).toBe(false);
    });

    it('ignores other pointers, other buttons, filtered items and non-handles', () => {
        const element = list();
        const onEnd = vi.fn();
        sortable = new ReorderableList(element, { item: '[data-item]', handle: '.fa-reorder', filter: '[data-nosort]', onEnd });

        pointer(element.querySelector('[data-item="t"] .fa-reorder'), 'pointerdown', { clientY: 65 });
        pointer(element.querySelector('[data-item="a"]'), 'pointerdown', { clientY: 5 });
        pointer(element.querySelector('[data-item="a"] .fa-reorder'), 'pointerdown', { clientY: 5, button: 2 });
        pointer(window, 'pointermove', { clientY: 60 });
        expect(order(element)).toBe('abct');

        pointer(element.querySelector('[data-item="b"] .fa-reorder'), 'pointerdown', { clientY: 25, pointerId: 7 });
        pointer(window, 'pointermove', { clientY: 0, pointerId: 8 });
        pointer(window, 'pointerup', { clientY: 0, pointerId: 8 });
        expect(order(element)).toBe('abct');
        pointer(window, 'pointerup', { clientY: 25, pointerId: 7 });
        expect(onEnd).not.toHaveBeenCalled();
    });

    it('moves items with Alt+Arrow keys within bounds', () => {
        const element = list();
        const onEnd = vi.fn();
        sortable = new ReorderableList(element, { item: '[data-item]:not([data-nosort])', handle: '.fa-reorder', onEnd });
        const handle = element.querySelector('[data-item="b"] .fa-reorder');
        const focus = vi.spyOn(handle, 'focus');

        handle.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowUp', altKey: true, bubbles: true }));
        expect(order(element)).toBe('bact');
        expect(onEnd).toHaveBeenLastCalledWith(expect.objectContaining({ oldIndex: 1, newIndex: 0 }));
        expect(focus).toHaveBeenCalled();

        handle.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowUp', altKey: true, bubbles: true }));
        expect(order(element)).toBe('bact');

        handle.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', altKey: true, bubbles: true }));
        handle.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', altKey: true, bubbles: true }));
        expect(order(element)).toBe('acbt');

        handle.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));
        expect(order(element)).toBe('acbt');
        expect(onEnd).toHaveBeenCalledTimes(3);
    });

    it('stops listening after destroy', () => {
        const element = list();
        const onEnd = vi.fn();
        sortable = new ReorderableList(element, { item: '[data-item]', handle: '.fa-reorder', onEnd });
        sortable.destroy();
        const handle = element.querySelector('[data-item="a"] .fa-reorder');
        handle.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', altKey: true, bubbles: true }));
        expect(order(element)).toBe('abct');
        sortable = null;
    });

    it('treats the whole item as the handle when none is configured', () => {
        const element = list();
        sortable = new ReorderableList(element, { item: '[data-item]' });
        const item = element.querySelector('[data-item="c"]');
        item.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowUp', altKey: true, bubbles: true }));
        expect(order(element)).toBe('acbt');
    });

    it('reorders direct children with the default item selector (regression: the old ":scope > *" default never matched)', () => {
        const element = list();
        sortable = new ReorderableList(element);
        const item = element.querySelector('[data-item="c"]');
        item.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowUp', altKey: true, bubbles: true }));
        expect(order(element)).toBe('acbt');
    });
});
