import { beforeEach, describe, expect, it, vi } from 'vitest';
import Resizer from '@admin/menu/drag.resizer.js';
import EventEmitter from '@admin/utils/event-emitter.js';
import { html } from '../../helpers.js';

const rect = (left, width) => ({ left, right: left + width, width, top: 0, bottom: 10, height: 10 });

const columns = (widths) => html(`
    <ul class="menu-selector"><li class="active" data-mm-id="about">About</li></ul>
    <section class="row submenu-selector">
        ${widths.map((width, index) => `
            <div class="col" data-mm-id="list-${index}" style="flex: 0 1 ${width}%">
                <div class="submenu-column">col ${index}</div>
                <div class="submenu-ratio"><span class="percentage"><input type="text" class="column-pc" value="${width}" min="5" max="95"></span></div>
            </div>`).join('')}
    </section>`);

const blocks = () => Array.from(document.querySelectorAll('.submenu-selector > [data-mm-id]'));
const sizes = () => blocks().map((block) => Number(block.querySelector('input').value));

const manager = () => {
    const emitter = new EventEmitter();
    emitter.items = { about: { columns: [] } };
    emitter.map = { marker: true };
    return emitter;
};

describe('menu/drag.resizer', () => {
    let menumanager, resizer;

    beforeEach(() => {
        columns([50, 50]);
        menumanager = manager();
        resizer = new Resizer(document.querySelector('.submenu-selector'), {}, menumanager);
        blocks().forEach((block, index) => { block.getBoundingClientRect = () => rect(index * 300, 300); });
    });

    it('reads and writes column sizes through the percentage inputs', () => {
        const [first] = blocks();
        expect(resizer.getSize(first)).toBe(50);
        expect(resizer.getSize(first.querySelector('.submenu-column'))).toBe(50);
        resizer.setSize(first, 33.333);
        expect(first.style.flex).toBe('0 1 33.333%');
        expect(first.querySelector('input').value).toBe('33.3');
        resizer.setSize(null, 10);
        expect(resizer.getSize(null)).toBe(0);
    });

    it('animates size changes when asked and the browser supports it', () => {
        const [first] = blocks();
        let finish;
        first.animate = vi.fn(() => ({ addEventListener: (type, callback) => { finish = callback; } }));
        resizer.setSize(first, 40, true);
        expect(first.animate).toHaveBeenCalledWith([{ flex: expect.any(String) }, { flex: '0 1 40%' }], { duration: 250, easing: 'ease' });
        finish();
        expect(first.style.flex).toBe('0 1 40%');
    });

    it('splits columns evenly and stores the sizes on the active menu item', () => {
        columns([70, 20, 10]);
        const onEnd = vi.fn();
        menumanager.on('dragEnd', onEnd);
        resizer.evenResize(blocks());
        expect(sizes()).toEqual([33.3, 33.3, 33.3]);
        expect(menumanager.items.about.columns).toEqual([33.3, 33.3, 33.3]);
        expect(onEnd).toHaveBeenCalledWith(menumanager.map, 'evenResize');
    });

    it('limits each input to what the column and its neighbour can share', () => {
        columns([60, 40]);
        resizer.updateMaxValues(blocks());
        const inputs = blocks().map((block) => block.querySelector('input'));
        expect(inputs[0].max).toBe('95');
        expect(inputs[1].max).toBe('95');
        columns([30, 20]);
        resizer.updateMaxValues(blocks());
        expect(blocks()[0].querySelector('input').max).toBe('45');
        expect(resizer.updateMaxValues()).toBe(false);
    });

    it('resizes the dragged column and its right neighbour while moving', () => {
        const [first, second] = blocks();
        const onEnd = vi.fn();
        menumanager.on('dragEnd', onEnd);
        const event = { type: 'mousedown', which: 1, pageX: 294, pageY: 5, preventDefault: vi.fn() };
        // the drag handler passes the *other* columns as siblings
        resizer.start(event, first.querySelector('.submenu-column'), [second], 0);
        expect(event.preventDefault).toHaveBeenCalled();
        expect(document.querySelector('.submenu-selector').classList.contains('moving')).toBe(true);

        // drag the border to 1/4 of the 600px row
        document.dispatchEvent(new MouseEvent('mousemove', { clientX: 149, clientY: 5 }));
        expect(sizes()).toEqual([25, 75]);
        expect(first.style.flex).toBe('0 1 25%');

        // never below the minimum size
        document.dispatchEvent(new MouseEvent('mousemove', { clientX: 0, clientY: 5 }));
        expect(sizes()).toEqual([5, 95]);

        document.dispatchEvent(new MouseEvent('mouseup'));
        expect(document.querySelector('.submenu-selector').classList.contains('moving')).toBe(false);
        expect(onEnd).toHaveBeenCalledWith(menumanager.map, 'resize');

        // listeners are gone after stop
        document.dispatchEvent(new MouseEvent('mousemove', { clientX: 300, clientY: 5 }));
        expect(sizes()).toEqual([5, 95]);
    });

    it('does not start without a following column or for secondary buttons', () => {
        const [, second] = blocks();
        expect(resizer.start({ type: 'mousedown', which: 3, preventDefault() {} }, second, [], 0)).toBe(true);
        expect(resizer.start({ type: 'mousedown', which: 1, pageX: 0, pageY: 0, preventDefault() {} }, second, [], 0)).toBe(false);
        expect(resizer.start({ type: 'mousedown', which: 1, preventDefault() {} }, document.querySelector('.menu-selector li'), [], 0)).toBe(false);
    });

    it('evens out non-integer sizes for three columns so they add up to 100', () => {
        columns([33.3, 33.3, 33.4]);
        blocks().forEach((block, index) => { block.getBoundingClientRect = () => rect(index * 200, 200); });
        const [first, second, third] = blocks();
        resizer.start({ type: 'mousedown', which: 1, pageX: 194, pageY: 0, preventDefault() {} }, first, [second, third], 0);
        document.dispatchEvent(new MouseEvent('mousemove', { clientX: 300, clientY: 0 }));
        document.dispatchEvent(new MouseEvent('mouseup'));
        const total = sizes().reduce((sum, value) => sum + value, 0);
        expect(Math.round(total)).toBe(100);
        expect(sizes().every((value) => Number.isInteger(value))).toBe(true);
    });

    it('looks up layout blocks through the builder map', () => {
        const block = { getAttribute: (name) => `attr:${name}` };
        const withBuilder = new Resizer(null, { builder: { map: { 'block-1': block } } }, menumanager);
        const element = document.createElement('div');
        element.dataset.lmId = 'block-1';
        expect(withBuilder.getBlock(element)).toBe(block);
        expect(withBuilder.getBlock('block-1')).toBe(block);
        expect(withBuilder.getAttribute(element, 'size')).toBe('attr:size');
    });
    it('accepts missing options and has no layout map outside the builder', () => {
        const plain = new Resizer(null, undefined, menumanager);
        expect(plain.options.minSize).toBe(5);
        expect(plain.getBlock('block-1')).toBeUndefined();
        expect(plain.getBlock(document.createElement('div'))).toBeUndefined();
    });

    it('ignores elements outside a column and columns without an input', () => {
        const loose = document.createElement('div');
        document.body.appendChild(loose);
        resizer.setSize(loose, 40);
        expect(loose.style.flex).toBe('');

        const [first] = blocks();
        first.querySelector('.submenu-ratio').remove();
        resizer.setSize(first, 40);
        expect(first.style.flex).toBe('0 1 40%');
        expect(resizer.getSize(first)).toBe(0);
    });

    it('does not start on a missing element', () => {
        const event = { type: 'mousedown', which: 1, preventDefault: vi.fn() };
        expect(resizer.start(event, null, [], 0)).toBe(false);
        expect(event.preventDefault).toHaveBeenCalled();
    });

    it('resizes a middle column from the size of the columns before it', () => {
        columns([20, 40, 40]);
        blocks().forEach((block, index) => { block.getBoundingClientRect = () => rect(index * 200, 200); });
        const [first, second, third] = blocks();
        resizer.start({ type: 'mousedown', which: 1, pageX: 594, pageY: 0, preventDefault() {} }, second, [first, third], 0);
        expect(resizer.siblings.sizeBefore).toBe(20);

        // the border between the 2nd and 3rd columns moves to 70% of the row
        document.dispatchEvent(new MouseEvent('mousemove', { clientX: 419, clientY: 0 }));
        document.dispatchEvent(new MouseEvent('mouseup'));
        expect(sizes()).toEqual([20, 50, 30]);
    });

    it('makes three columns add up to 100 by adjusting the last one', () => {
        columns([30, 30, 40.5]);
        blocks().forEach((block, index) => { block.getBoundingClientRect = () => rect(index * 200, 200); });
        const [first, second, third] = blocks();
        resizer.start({ type: 'mousedown', which: 1, pageX: 194, pageY: 0, preventDefault() {} }, first, [second, third], 0);
        // 300px of 600px: the dragged column becomes 50%, its neighbour gets the rest of the free space
        document.dispatchEvent(new MouseEvent('mousemove', { clientX: 300, clientY: 0 }));
        document.dispatchEvent(new MouseEvent('mouseup'));
        // 40.5 is not an integer: evened to 33, the dragged column (last in the list) takes the remainder
        expect(sizes()).toEqual([57, 10, 33]);
    });

    it('tracks the drag direction', () => {
        const [first] = blocks();
        resizer.start({ type: 'mousedown', which: 1, pageX: 294, pageY: 5, preventDefault() {} }, first, undefined, 0);
        expect(resizer.siblings.elements).toEqual([]);
        const move = (clientX, clientY) => document.dispatchEvent(new MouseEvent('mousemove', { clientX, clientY }));
        move(200, 50);
        move(150, 50);
        expect(resizer.direction).toBe('left');
        move(250, 50);
        expect(resizer.direction).toBe('right');
        move(250, 10);
        expect(resizer.direction).toBe('up');
        move(250, 90);
        expect(resizer.direction).toBe('down');
        document.dispatchEvent(new MouseEvent('mouseup'));
    });

    it('supports touch dragging', () => {
        const [first, second] = blocks();
        const touch = (type, x, list = 'changedTouches') => {
            const event = new Event(type, { bubbles: true, cancelable: true });
            Object.defineProperty(event, list, { value: [{ pageX: x, pageY: 5, clientX: x, clientY: 5 }] });
            return event;
        };
        const start = touch('touchstart', 294);
        start.which = 1;
        resizer.start(start, first, [second], 0);
        expect(start.defaultPrevented).toBe(true);
        expect(resizer.origin.x).toBe(294);

        const move = touch('touchmove', 449, 'touches');
        document.dispatchEvent(move);
        expect(move.defaultPrevented).toBe(true);
        expect(sizes()).toEqual([75, 25]);

        const end = new Event('touchend', { bubbles: true, cancelable: true });
        document.dispatchEvent(end);
        expect(end.defaultPrevented).toBe(true);
        expect(document.querySelector('.submenu-selector').classList.contains('moving')).toBe(false);
    });

    it('stop() still reports the resize when the column left the page', () => {
        const [first, second] = blocks();
        const onEnd = vi.fn();
        menumanager.on('dragEnd', onEnd);
        resizer.start({ type: 'mousedown', which: 1, pageX: 294, pageY: 5, preventDefault() {} }, first, [second], 0);
        first.remove();
        resizer.stop({ type: 'mouseup' });
        expect(onEnd).toHaveBeenCalledWith(menumanager.map, 'resize');
    });

    it('updates sizes and limits of the columns of the last drag when called without elements', () => {
        const [first, second] = blocks();
        resizer.start({ type: 'mousedown', which: 1, pageX: 294, pageY: 5, preventDefault() {} }, first, [second], 0);
        document.dispatchEvent(new MouseEvent('mousemove', { clientX: 179, clientY: 5 }));
        document.dispatchEvent(new MouseEvent('mouseup'));
        expect(resizer.updateItemSizes()).toEqual([30, 70]);
        expect(menumanager.items.about.columns).toEqual([30, 70]);
        expect(first.querySelector('input').max).toBe('95');

        // nothing to update before any drag
        expect(new Resizer(null, {}, menumanager).updateItemSizes()).toBe(false);
    });

    it('does not store sizes without an active menu item and skips columns without inputs', () => {
        document.querySelector('.menu-selector .active').classList.remove('active');
        expect(resizer.updateItemSizes(blocks())).toEqual([50, 50]);
        expect(menumanager.items.about.columns).toEqual([]);

        const [first, second] = blocks();
        second.querySelector('input').remove();
        first.querySelector('input').max = '95';
        resizer.updateMaxValues([first, second]);
        expect(first.querySelector('input').max).toBe('95');
        resizer.updateMaxValues(first);
        expect(first.querySelector('input').max).toBe('95');
    });

    it('can animate an even resize', () => {
        const animate = vi.fn(() => ({ addEventListener() {} }));
        blocks().forEach((block) => { block.animate = animate; });
        resizer.evenResize(blocks(), true);
        expect(animate).toHaveBeenCalledTimes(2);
    });
});
