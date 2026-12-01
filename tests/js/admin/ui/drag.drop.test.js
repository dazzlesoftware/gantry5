import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import DragDrop from '@admin/ui/drag.drop.js';
import { fire, flush } from '../../helpers.js';

const pointer = (target, type, init = {}) => fire(target, type, { button: 0, clientX: 50, clientY: 50, pointerId: 1, ...init }, MouseEvent);

const mount = () => {
    document.body.innerHTML = '<div data-genesis-container><div id="lm">' +
        '<div data-lm-root>' +
            '<div data-lm-blocktype="section" data-lm-id="s1">' +
                '<div data-lm-blocktype="grid" data-lm-id="g1" class="row"><span data-lm-row-drag class="handle">::</span>' +
                    '<div data-lm-blocktype="block" data-lm-id="b1" data-lm-dropzone class="col"><div data-lm-blocktype="particle" data-lm-id="p1"><span class="title">Logo</span><i data-lm-nodrag class="cog"></i></div></div>' +
                    '<div data-lm-blocktype="block" data-lm-id="b2" data-lm-dropzone class="col"></div>' +
                '</div>' +
            '</div>' +
        '</div></div></div>';
};

const options = (extra = {}) => ({
    delegate: '[data-lm-blocktype="particle"], [data-lm-blocktype="grid"]',
    droppables: '[data-lm-dropzone]',
    exclude: '[data-lm-nodrag]',
    ...extra
});

describe('ui/drag.drop', () => {
    let dragdrop;
    const particle = () => document.querySelector('[data-lm-id="p1"]');
    const target = () => document.querySelector('[data-lm-id="b2"]');

    beforeEach(() => {
        mount();
        document.elementFromPoint = () => null;
    });
    afterEach(() => { if (dragdrop) dragdrop.detach(); });

    it('returns an inert instance without a container', () => {
        const empty = new DragDrop('#missing');
        expect(empty.container).toBeNull();
        expect(empty.attached).toBeUndefined();
    });

    it('starts a drag on a delegated element and records the origin', () => {
        dragdrop = new DragDrop('#lm', options());
        const start = vi.fn(), before = vi.fn();
        dragdrop.on('dragdrop:start', start).on('dragdrop:beforestart', before);
        const event = pointer(particle().querySelector('.title'), 'mousedown', { clientX: 40, clientY: 30 });

        expect(before).toHaveBeenCalledTimes(1);
        expect(start).toHaveBeenCalledTimes(1);
        expect(start.mock.calls[0][1][0]).toBe(particle());
        expect(dragdrop.origin).toMatchObject({ x: 40, y: 30 });
        expect(event.defaultPrevented).toBe(true);
        expect(particle().style.pointerEvents).toBe('none');
        expect(particle().style.zIndex).toBe('100');
        expect(document.documentElement.getAttribute('style')).toContain('height: 100%');
    });

    it('only starts once per physical event even with several start listeners', () => {
        dragdrop = new DragDrop('#lm', options());
        const start = vi.fn();
        dragdrop.on('dragdrop:start', start);
        const event = new MouseEvent('mousedown', { bubbles: true, button: 0, clientX: 40 });
        particle().dispatchEvent(event);
        dragdrop.start(event, dragdrop.container.constructor ? dragdrop.element : null);
        expect(start).toHaveBeenCalledTimes(1);
    });

    it('ignores excluded handles and non-primary buttons', () => {
        dragdrop = new DragDrop('#lm', options());
        const start = vi.fn();
        dragdrop.on('dragdrop:start', start);
        pointer(particle().querySelector('.cog'), 'mousedown');
        expect(start).not.toHaveBeenCalled();
        // jsdom does not derive the legacy `which` from `button`; a browser
        // reports which === 3 for the right button.
        const right = new MouseEvent('mousedown', { bubbles: true, cancelable: true, button: 2 });
        Object.defineProperty(right, 'which', { value: 3 });
        particle().dispatchEvent(right);
        expect(start).not.toHaveBeenCalled();
    });

    it('rows can only be dragged by their handle', () => {
        dragdrop = new DragDrop('#lm', options());
        const start = vi.fn();
        dragdrop.on('dragdrop:start', start);
        pointer(document.querySelector('[data-lm-id="g1"]'), 'mousedown');
        expect(start).not.toHaveBeenCalled();
        pointer(document.querySelector('[data-lm-row-drag]'), 'mousedown');
        expect(start).toHaveBeenCalledTimes(1);
        expect(dragdrop.element.data('lm-id')).toBe('g1');
    });

    it('moving over a droppable emits enter, location and move with a translated element', () => {
        dragdrop = new DragDrop('#lm', options());
        const enter = vi.fn(), location = vi.fn(), move = vi.fn();
        dragdrop.on('dragdrop:enter', enter).on('dragdrop:location', location).on('dragdrop:move', move);
        pointer(particle(), 'mousedown', { clientX: 40, clientY: 30 });
        document.elementFromPoint = () => target();
        pointer(document.body, 'mousemove', { clientX: 60, clientY: 45 });

        expect(dragdrop.matched).toBe(target());
        expect(enter).toHaveBeenCalledWith(expect.any(Event), target(), dragdrop.element);
        expect(location.mock.calls[0][1]).toEqual({ x: 'after', y: 'below' });
        expect(location.mock.calls[0][2]).toBe(target());
        expect(particle().style.transform).toBe('translate3d(20px, 15px, 0px)');
        expect(move).toHaveBeenCalled();
    });

    it('leaving a droppable emits leave and nolocation', () => {
        dragdrop = new DragDrop('#lm', options());
        const leave = vi.fn(), nolocation = vi.fn();
        dragdrop.on('dragdrop:leave', leave).on('dragdrop:nolocation', nolocation);
        pointer(particle(), 'mousedown');
        document.elementFromPoint = () => target();
        pointer(document.body, 'mousemove', { clientX: 60 });
        document.elementFromPoint = () => document.querySelector('[data-lm-root]');
        pointer(document.body, 'mousemove', { clientX: 70 });
        expect(leave).toHaveBeenCalledWith(expect.any(Event), target(), dragdrop.element);
        expect(nolocation).toHaveBeenCalled();
        expect(dragdrop.matched).toBe(false);
    });

    it('placeholders under the pointer do not change the match', () => {
        dragdrop = new DragDrop('#lm', options());
        const location = vi.fn();
        dragdrop.on('dragdrop:location', location);
        pointer(particle(), 'mousedown');
        const placeholder = document.createElement('div');
        placeholder.setAttribute('data-lm-placeholder', '');
        target().appendChild(placeholder);
        document.elementFromPoint = () => placeholder;
        pointer(document.body, 'mousemove', { clientX: 60 });
        expect(dragdrop.isPlaceHolder).toBe(true);
        expect(location).not.toHaveBeenCalled();
    });

    it('releasing on a match emits stop with the match and cleans up', async () => {
        dragdrop = new DragDrop('#lm', options());
        const stop = vi.fn(), animation = vi.fn();
        dragdrop.on('dragdrop:stop', stop).on('dragdrop:stop:animation', animation);
        pointer(particle(), 'mousedown');
        document.elementFromPoint = () => target();
        pointer(document.body, 'mousemove', { clientX: 60 });
        pointer(document.body, 'mouseup');
        pointer(document.body, 'pointerup'); // a second release of the same gesture is ignored
        await flush();

        expect(stop).toHaveBeenCalledTimes(1);
        expect(stop.mock.calls[0][1]).toBe(target());
        expect(animation).toHaveBeenCalledTimes(1);
        expect(dragdrop.element).toBeNull();
        expect(particle().hasAttribute('style')).toBe(false);
        expect(document.documentElement.hasAttribute('style')).toBe(false);

        // Move listeners were removed with the stop.
        const move = vi.fn();
        dragdrop.on('dragdrop:move', move);
        pointer(document.body, 'mousemove');
        expect(move).not.toHaveBeenCalled();
    });

    it('releasing without a match animates back before stop:animation', async () => {
        dragdrop = new DragDrop('#lm', options());
        const animation = vi.fn();
        dragdrop.on('dragdrop:stop:animation', animation);
        pointer(particle(), 'mousedown');
        pointer(document.body, 'mouseup');
        await flush(5);
        expect(animation).toHaveBeenCalledTimes(1);
        expect(particle().hasAttribute('style')).toBe(false);
    });

    it('erase mode emits stop:erase instead of stop', async () => {
        dragdrop = new DragDrop('#lm', options());
        const erase = vi.fn(), stop = vi.fn();
        dragdrop.on('dragdrop:stop:erase', erase).on('dragdrop:stop', stop);
        pointer(particle(), 'mousedown');
        dragdrop.removeElement = true;
        pointer(document.body, 'mouseup');
        await flush();
        expect(erase).toHaveBeenCalledTimes(1);
        expect(stop).not.toHaveBeenCalled();
    });

    it('catchClick turns a press without movement into a click', async () => {
        dragdrop = new DragDrop('#lm', options({ catchClick: true }));
        const clickEvent = vi.fn(), once = vi.fn();
        dragdrop.on('dragdrop:click', clickEvent).on('dragdrop:move:once', once);
        pointer(particle(), 'mousedown', { clientX: 40, clientY: 30 });
        pointer(document.body, 'mousemove', { clientX: 41, clientY: 31 }); // within 3px
        pointer(document.body, 'mouseup');
        await flush();
        expect(clickEvent).toHaveBeenCalledTimes(1);
        expect(once).not.toHaveBeenCalled();

        pointer(particle(), 'mousedown', { clientX: 40, clientY: 30 });
        pointer(document.body, 'mousemove', { clientX: 60, clientY: 30 });
        expect(once).toHaveBeenCalledTimes(1);
        expect(dragdrop.moved).toBe(true);
    });

    it('detach removes the start listeners', () => {
        dragdrop = new DragDrop('#lm', options());
        const start = vi.fn();
        dragdrop.on('dragdrop:start', start);
        dragdrop.detach();
        expect(dragdrop.detach()).toBe(dragdrop);
        pointer(particle(), 'mousedown');
        expect(start).not.toHaveBeenCalled();
        expect(dragdrop.attach().attach()).toBe(dragdrop);
        pointer(particle(), 'mousedown');
        expect(start).toHaveBeenCalledTimes(1);
    });

    it('bound() returns the cached move/stop handlers', () => {
        dragdrop = new DragDrop('#lm', options());
        expect(dragdrop.bound('move')).toBe(dragdrop.moveHandler);
        expect(dragdrop.bound('deferStop')).toBe(dragdrop.deferStopHandler);
        expect(dragdrop.bound('detach')).toBeTypeOf('function');
    });

    it('uses the default options when none are given', () => {
        dragdrop = new DragDrop('#lm');
        expect(dragdrop.options).toEqual({ delegate: null, droppables: false, catchClick: false });
        expect(dragdrop.attached).toBe(true);
    });

    it('ignores presses outside the delegated elements', () => {
        dragdrop = new DragDrop('#lm', options());
        const start = vi.fn(), before = vi.fn();
        dragdrop.on('dragdrop:start', start).on('dragdrop:beforestart', before);
        pointer(document.querySelector('[data-lm-root]'), 'mousedown');
        expect(before).not.toHaveBeenCalled();
        expect(start).not.toHaveBeenCalled();
        expect(dragdrop.element).toBeNull();
    });

    it('a press at the right edge of the only child of its parent drags instead of resizing', () => {
        // regression: start() compared two dom() wrappers, which are never identical,
        // so every edge press was treated as a resize even for the last child.
        dragdrop = new DragDrop('#lm', options());
        const start = vi.fn(), resize = vi.fn();
        dragdrop.on('dragdrop:start', start).on('dragdrop:resize', resize);
        pointer(particle().querySelector('.title'), 'mousedown', { clientX: 3, clientY: 3 });
        expect(resize).not.toHaveBeenCalled();
        expect(start).toHaveBeenCalledTimes(1);
    });

    it('a press at the right edge of an element followed by siblings starts a resize', () => {
        dragdrop = new DragDrop('#lm', options());
        const second = document.createElement('div');
        second.setAttribute('data-lm-blocktype', 'particle');
        second.setAttribute('data-lm-id', 'p2');
        particle().after(second);
        const start = vi.fn(), resize = vi.fn();
        dragdrop.on('dragdrop:start', start).on('dragdrop:resize', resize);
        pointer(particle(), 'mousedown', { clientX: 4, clientY: 3 });

        expect(start).not.toHaveBeenCalled();
        expect(resize).toHaveBeenCalledTimes(1);
        const [, element, siblings, offset] = resize.mock.calls[0];
        expect(element[0]).toBe(particle());
        expect(Array.from(siblings)).toEqual([second]);
        expect(offset).toBe(4);
    });

    it('never resizes inside the hidden atoms section', () => {
        document.querySelector('[data-lm-id="s1"]').setAttribute('data-lm-blocktype', 'atoms');
        const second = document.createElement('div');
        second.setAttribute('data-lm-blocktype', 'particle');
        particle().after(second);
        dragdrop = new DragDrop('#lm', options());
        const start = vi.fn(), resize = vi.fn();
        dragdrop.on('dragdrop:start', start).on('dragdrop:resize', resize);
        pointer(particle(), 'mousedown', { clientX: 4 });
        expect(resize).not.toHaveBeenCalled();
        expect(start).not.toHaveBeenCalled();
    });

    it('divs can only be dragged by their own handle', () => {
        document.querySelector('[data-lm-id="b2"]').innerHTML = '<div data-lm-blocktype="div" data-lm-id="d1"><span class="label">Div</span><span data-lm-div-drag>::</span></div>';
        dragdrop = new DragDrop('#lm', options({ delegate: '[data-lm-blocktype="div"]' }));
        const start = vi.fn();
        dragdrop.on('dragdrop:start', start);
        pointer(document.querySelector('[data-lm-id="d1"] .label'), 'mousedown');
        expect(start).not.toHaveBeenCalled();
        pointer(document.querySelector('[data-lm-div-drag]'), 'mousedown');
        expect(start).toHaveBeenCalledTimes(1);
        expect(dragdrop.element.data('lm-id')).toBe('d1');
    });

    describe('layout columns', () => {
        const columnsMount = (wrapper) => {
            document.body.innerHTML = '<div id="lm"><div data-lm-root="{}">' + wrapper(
                '<div data-lm-blocktype="grid" data-lm-id="g1"><span data-lm-row-drag>::</span>' +
                    '<div data-lm-blocktype="block" data-lm-id="b1" class="column"><span class="label">B1</span></div>' +
                    '<div data-lm-blocktype="block" data-lm-id="b2" class="column"><span class="label">B2</span></div>' +
                '</div>') + '</div></div>';
        };
        const block = (id) => document.querySelector(`[data-lm-id="${id}"]`);
        const columnOptions = () => options({ delegate: '[data-lm-blocktype="block"], [data-lm-blocktype="grid"]' });

        it('a block in a root grid resizes from its edge band and is never dragged', () => {
            columnsMount((grid) => grid);
            dragdrop = new DragDrop('#lm', columnOptions());
            const start = vi.fn(), resize = vi.fn();
            dragdrop.on('dragdrop:start', start).on('dragdrop:resize', resize);

            pointer(block('b2'), 'mousedown', { clientX: 8 });
            expect(resize).toHaveBeenCalledTimes(1);
            expect(resize.mock.calls[0][1][0]).toBe(block('b2'));

            pointer(block('b1'), 'mousedown', { clientX: 40 });
            expect(resize).toHaveBeenCalledTimes(1);
            expect(start).not.toHaveBeenCalled();
            expect(block('b1').style.pointerEvents).toBe('');
        });

        it('blocks of a grid inside a container under the root or a wrapper are columns', () => {
            columnsMount((grid) => `<div data-lm-blocktype="container">${grid}</div>`);
            dragdrop = new DragDrop('#lm', columnOptions());
            const start = vi.fn();
            dragdrop.on('dragdrop:start', start);
            pointer(block('b1'), 'mousedown', { clientX: 40 });
            expect(start).not.toHaveBeenCalled();

            columnsMount((grid) => `<div data-lm-blocktype="section"><div data-lm-blocktype="wrapper"><div data-lm-blocktype="container">${grid}</div></div></div>`);
            dragdrop.detach();
            dragdrop = new DragDrop('#lm', columnOptions());
            dragdrop.on('dragdrop:start', start);
            pointer(block('b1'), 'mousedown', { clientX: 40 });
            expect(start).not.toHaveBeenCalled();

            // the same blocks deeper in the tree are regular draggable items
            columnsMount((grid) => `<div data-lm-blocktype="section"><div data-lm-blocktype="section"><div data-lm-blocktype="container">${grid}</div></div></div>`);
            dragdrop.detach();
            dragdrop = new DragDrop('#lm', columnOptions());
            dragdrop.on('dragdrop:start', start);
            pointer(block('b1'), 'mousedown', { clientX: 40 });
            expect(start).toHaveBeenCalledTimes(1);
        });

        it('rows directly under a section or a container of the root are dragged, not resized', () => {
            columnsMount((grid) => `<div data-lm-blocktype="section" data-lm-id="s1">${grid}</div>`);
            document.querySelector('[data-lm-root]').innerHTML = `<div data-lm-blocktype="wrapper">${document.querySelector('[data-lm-root]').innerHTML}</div>`;
            dragdrop = new DragDrop('#lm', columnOptions());
            const start = vi.fn(), resize = vi.fn();
            dragdrop.on('dragdrop:start', start).on('dragdrop:resize', resize);
            pointer(document.querySelector('[data-lm-row-drag]'), 'mousedown', { clientX: 40 });
            expect(start).toHaveBeenCalledTimes(1);
            expect(start.mock.calls[0][1][0]).toBe(block('g1'));
            expect(resize).not.toHaveBeenCalled();
        });

        it('a row in a container of a root section is dragged, not resized', () => {
            columnsMount((grid) => `<div data-lm-blocktype="section"><div data-lm-blocktype="container">${grid}</div></div>`);
            dragdrop = new DragDrop('#lm', columnOptions());
            const start = vi.fn();
            dragdrop.on('dragdrop:start', start);
            pointer(document.querySelector('[data-lm-row-drag]'), 'mousedown', { clientX: 40 });
            expect(start).toHaveBeenCalledTimes(1);
        });
    });

    describe('menu columns', () => {
        const menuMount = () => {
            document.body.innerHTML = '<div id="mm"><section class="row submenu-selector">' +
                '<div class="col" data-mm-id="list-0"><div class="submenu-column"><ul><li data-mm-id="item-a">A</li><li data-mm-id="item-b">B</li></ul></div><div class="submenu-reorder">::</div></div>' +
                '<div class="col" data-mm-id="list-1"><div class="submenu-column"><ul><li data-mm-id="item-c">C</li></ul></div><div class="submenu-reorder">::</div></div>' +
                '</section></div>';
        };
        const menuOptions = (extra) => ({
            delegate: '.submenu-column, .submenu-column li[data-mm-id], .submenu-selector > .col',
            droppables: '[data-mm-id]',
            exclude: '.fa-cog',
            ...extra
        });
        const column = (id) => document.querySelector(`[data-mm-id="${id}"]`);

        beforeEach(menuMount);

        it('columns are only reordered from their reorder handle, which drags the whole column', () => {
            dragdrop = new DragDrop('#mm', menuOptions());
            const start = vi.fn();
            dragdrop.on('dragdrop:start', start);
            pointer(column('list-0'), 'mousedown', { clientX: 40 });
            expect(start).not.toHaveBeenCalled();

            pointer(column('list-0').querySelector('.submenu-reorder'), 'mousedown', { clientX: 40 });
            expect(start).toHaveBeenCalledTimes(1);
            expect(start.mock.calls[0][1][0]).toBe(column('list-0'));
        });

        it('a submenu column body never starts a drag, but its edge resizes the sibling columns', () => {
            dragdrop = new DragDrop('#mm', menuOptions());
            const start = vi.fn(), resize = vi.fn();
            dragdrop.on('dragdrop:start', start).on('dragdrop:resize', resize);
            pointer(column('list-0').querySelector('.submenu-column'), 'mousedown', { clientX: 40 });
            expect(start).not.toHaveBeenCalled();
            expect(resize).not.toHaveBeenCalled();

            pointer(column('list-0').querySelector('.submenu-column'), 'mousedown', { clientX: 2 });
            expect(resize).toHaveBeenCalledTimes(1);
            expect(Array.from(resize.mock.calls[0][2])).toEqual([column('list-1')]);
        });

        it('a menu item keeps its inline style after the drop (the menu manager owns it)', async () => {
            dragdrop = new DragDrop('#mm', menuOptions({ catchClick: true }));
            const clickEvent = vi.fn();
            dragdrop.on('dragdrop:click', clickEvent);
            const item = column('item-a');
            item.style.flex = '0 0 50%';
            pointer(item, 'mousedown', { clientX: 40, clientY: 30 });
            pointer(document.body, 'mouseup');
            await flush();
            expect(clickEvent).toHaveBeenCalledTimes(1);
            expect(item.getAttribute('style')).toContain('flex: 0 0 50%');
        });
    });

    describe('stopping', () => {
        it('a deferred stop after the drag already ended does nothing', async () => {
            dragdrop = new DragDrop('#lm', options());
            const stop = vi.fn();
            dragdrop.on('dragdrop:stop', stop);
            pointer(particle(), 'mousedown');
            pointer(document.body, 'mouseup');
            await flush();
            expect(stop).toHaveBeenCalledTimes(1);

            dragdrop.deferStop(new MouseEvent('mouseup'));
            await flush();
            expect(stop).toHaveBeenCalledTimes(1);
        });

        it('stop() without an active drag emits nothing and clears the page lock', () => {
            dragdrop = new DragDrop('#lm', options());
            const stop = vi.fn(), animation = vi.fn();
            dragdrop.on('dragdrop:stop', stop).on('dragdrop:stop:animation', animation);
            document.documentElement.setAttribute('style', 'height: 100% !important');
            dragdrop.stop(new MouseEvent('mouseup'));
            expect(stop).not.toHaveBeenCalled();
            expect(animation).not.toHaveBeenCalled();
            expect(document.documentElement.hasAttribute('style')).toBe(false);
        });

        it('falls back to translate(0, 0) when the element had no computed transform', async () => {
            dragdrop = new DragDrop('#lm', options({ catchClick: true }));
            const stop = vi.fn();
            dragdrop.on('dragdrop:stop', stop);
            pointer(particle(), 'mousedown', { clientX: 40, clientY: 30 });
            dragdrop.origin.transform = '';
            let transformAtStop;
            stop.mockImplementation(() => { transformAtStop = particle().style.transform; });
            pointer(document.body, 'mouseup');
            await flush();
            expect(transformAtStop).toBe('translate(0px)');

            pointer(particle(), 'mousedown', { clientX: 40, clientY: 30 });
            dragdrop.origin.transform = '';
            pointer(document.body, 'mousemove', { clientX: 80, clientY: 30 });
            document.elementFromPoint = () => target();
            pointer(document.body, 'mousemove', { clientX: 90, clientY: 30 });
            pointer(document.body, 'mouseup');
            await flush();
            expect(stop.mock.calls[1][1]).toBe(target());
            expect(particle().hasAttribute('style')).toBe(false);
        });
    });

    describe('moving', () => {
        const startDrag = (extra) => {
            dragdrop = new DragDrop('#lm', options(extra));
            pointer(particle(), 'mousedown', { clientX: 40, clientY: 30 });
        };

        it('does nothing while nothing is under the pointer', () => {
            startDrag();
            const move = vi.fn();
            dragdrop.on('dragdrop:move', move);
            pointer(document.body, 'mousemove', { clientX: 60, clientY: 45 });
            expect(move).not.toHaveBeenCalled();
            expect(particle().style.transform).toBe('');
        });

        it('records the direction of the pointer movement', () => {
            startDrag();
            document.elementFromPoint = () => target();
            pointer(document.body, 'mousemove', { clientX: 60, clientY: 60 });
            pointer(document.body, 'mousemove', { clientX: 50, clientY: 61 });
            expect(dragdrop.direction).toBe('left');
            pointer(document.body, 'mousemove', { clientX: 70, clientY: 62 });
            expect(dragdrop.direction).toBe('right');
            pointer(document.body, 'mousemove', { clientX: 71, clientY: 50 });
            expect(dragdrop.direction).toBe('up');
            pointer(document.body, 'mousemove', { clientX: 72, clientY: 70 });
            expect(dragdrop.direction).toBe('down');
        });

        it('reports the before/above location in the first half of the droppable', () => {
            startDrag();
            target().getBoundingClientRect = () => ({ left: 50, top: 40, width: 100, height: 60, right: 150, bottom: 100 });
            document.elementFromPoint = () => target();
            const location = vi.fn();
            dragdrop.on('dragdrop:location', location);
            pointer(document.body, 'mousemove', { clientX: 70, clientY: 50 });
            expect(location.mock.calls[0][1]).toEqual({ x: 'before', y: 'above' });
            pointer(document.body, 'mousemove', { clientX: 140, clientY: 95 });
            expect(location.mock.calls[1][1]).toEqual({ x: 'after', y: 'below' });
        });

        it('rows probe the drop target 30px to the right of the pointer (past the handle)', () => {
            dragdrop = new DragDrop('#lm', options());
            pointer(document.querySelector('[data-lm-row-drag]'), 'mousedown', { clientX: 10, clientY: 10 });
            const probes = [];
            document.elementFromPoint = (x, y) => {
                probes.push([x, y]);
                return probes.length === 1 ? document.querySelector('[data-lm-root]') : null;
            };
            const move = vi.fn();
            dragdrop.on('dragdrop:move', move);
            pointer(document.body, 'mousemove', { clientX: 20, clientY: 25 });
            expect(probes).toEqual([[20, 25], [50, 25]]);
            expect(move).not.toHaveBeenCalled();

            document.elementFromPoint = (x) => (x === 50 ? target() : document.querySelector('[data-lm-root]'));
            pointer(document.body, 'mousemove', { clientX: 20, clientY: 25 });
            expect(dragdrop.matched).toBe(target());
            expect(move).toHaveBeenCalledTimes(1);
        });

        it('new particles from the picker compensate the page scroll since the drag started', () => {
            document.body.insertAdjacentHTML('beforeend', '<div class="particles-container"><div data-lm-blocktype="particle" data-lm-id="new"><span>New</span></div></div>');
            const picked = document.querySelector('[data-lm-id="new"]');
            dragdrop = new DragDrop(document.body, options());
            pointer(picked, 'mousedown', { clientX: 40, clientY: 30 });
            Object.defineProperty(window, 'scrollY', { value: 20, configurable: true });
            try {
                document.elementFromPoint = () => target();
                pointer(document.body, 'mousemove', { clientX: 50, clientY: 70 });
                expect(picked.style.transform).toBe('translate3d(10px, 20px, 0px)');
            } finally {
                delete window.scrollY;
            }
        });

        it('follows touch input', () => {
            dragdrop = new DragDrop('#lm', options({ catchClick: true }));
            const start = vi.fn(), once = vi.fn();
            dragdrop.on('dragdrop:start', start).on('dragdrop:move:once', once);
            fire(particle(), 'touchstart', { changedTouches: [{ pageX: 40, pageY: 30 }] });
            expect(start).toHaveBeenCalledTimes(1);
            expect(dragdrop.origin).toMatchObject({ x: 40, y: 30 });

            const probes = [];
            document.elementFromPoint = (x, y) => { probes.push([x, y]); return target(); };
            fire(document.body, 'touchmove', { changedTouches: [{ pageX: 70, pageY: 50 }], touches: [{ clientX: 70, clientY: 50 }] });
            expect(once).toHaveBeenCalledTimes(1);
            expect(probes[0]).toEqual([70, 50]);
            expect(particle().style.transform).toBe('translate3d(30px, 20px, 0px)');
            expect(dragdrop.matched).toBe(target());
        });

        it('falls back to 0,0 when the event carries no coordinates', () => {
            startDrag();
            const probes = [];
            document.elementFromPoint = (x, y) => { probes.push([x, y]); return null; };
            fire(document.body, 'pointermove', {});
            expect(probes).toEqual([[0, 0]]);
        });

        describe('auto-scroll', () => {
            let restore;
            const metrics = (values) => {
                const saved = {};
                Object.entries(values).forEach(([key, value]) => {
                    saved[key] = Object.getOwnPropertyDescriptor(document.body, key);
                    Object.defineProperty(document.body, key, { value, configurable: true });
                });
                restore = () => Object.keys(values).forEach((key) => {
                    if (saved[key]) Object.defineProperty(document.body, key, saved[key]);
                    else delete document.body[key];
                });
            };

            beforeEach(() => {
                vi.useFakeTimers();
                window.scrollTo = vi.fn();
            });
            afterEach(() => {
                if (restore) restore();
                restore = null;
                delete window.scrollTo;
            });

            it('scrolls down while the pointer is near the bottom of a longer page', () => {
                metrics({ scrollHeight: 2000, clientHeight: 600 });
                startDrag();
                document.elementFromPoint = () => target();
                pointer(document.body, 'mousemove', { clientX: 60, clientY: 580 });
                vi.advanceTimersByTime(16);
                expect(window.scrollTo).toHaveBeenCalledTimes(2);
                expect(window.scrollTo).toHaveBeenLastCalledWith(0, 4);

                // moving away from the edge stops the scrolling
                pointer(document.body, 'mousemove', { clientX: 60, clientY: 300 });
                vi.advanceTimersByTime(40);
                expect(window.scrollTo).toHaveBeenCalledTimes(2);
            });

            it('scrolls up while the pointer is near the top, never past 0', () => {
                metrics({ scrollHeight: 2000, clientHeight: 600 });
                startDrag();
                document.elementFromPoint = () => target();
                pointer(document.body, 'mousemove', { clientX: 60, clientY: 20 });
                vi.advanceTimersByTime(8);
                expect(window.scrollTo).toHaveBeenCalledWith(0, 0);
            });

            it('the top zone starts below the trash bar', () => {
                metrics({ scrollHeight: 2000, clientHeight: 600 });
                document.body.insertAdjacentHTML('afterbegin', '<div data-genesis-container><div id="trash"></div></div>');
                Object.defineProperty(document.getElementById('trash'), 'offsetHeight', { value: 80 });
                startDrag();
                document.elementFromPoint = () => target();
                pointer(document.body, 'mousemove', { clientX: 60, clientY: 120 });
                vi.advanceTimersByTime(8);
                expect(window.scrollTo).toHaveBeenCalledTimes(1);

                // hovering the trash itself never scrolls
                window.scrollTo.mockClear();
                document.elementFromPoint = () => document.getElementById('trash');
                pointer(document.body, 'mousemove', { clientX: 60, clientY: 20 });
                vi.advanceTimersByTime(40);
                expect(window.scrollTo).not.toHaveBeenCalled();
            });
        });
    });
});
