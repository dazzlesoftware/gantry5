import { afterEach, describe, expect, it, vi } from 'vitest';
import DragEvents from '@admin/ui/drag.events.js';

// Remove event handler properties from the element prototypes so a fresh
// import of the module sees a browser without those events.
const withoutEvents = async (names) => {
    const saved = [];
    names.forEach((name) => {
        [HTMLElement.prototype, Element.prototype].forEach((proto) => {
            const descriptor = Object.getOwnPropertyDescriptor(proto, `on${name}`);
            if (descriptor) {
                saved.push([proto, `on${name}`, descriptor]);
                delete proto[`on${name}`];
            }
        });
    });
    try {
        vi.resetModules();
        return (await import('@admin/ui/drag.events.js')).default;
    } finally {
        saved.forEach(([proto, key, descriptor]) => Object.defineProperty(proto, key, descriptor));
    }
};

describe('ui/drag.events', () => {
    afterEach(() => vi.resetModules());

    it('picks the most modern supported event for each phase', () => {
        // jsdom supports mouse, touch and pointer events; the list is scanned
        // from the end, so pointer events win.
        expect(DragEvents.EVENT).toEqual({ START: 'pointerdown', MOVE: 'pointermove', STOP: 'pointerup' });
    });

    it('lists every supported event per phase, newest first', () => {
        expect(DragEvents.EVENTS.START).toEqual(['pointerdown', 'touchstart', 'mousedown']);
        expect(DragEvents.EVENTS.MOVE).toEqual(['pointermove', 'touchmove', 'mousemove']);
        expect(DragEvents.EVENTS.STOP).toEqual(['pointerup', 'touchend', 'mouseup']);
    });

    it('falls back to touch events in a browser without pointer events', async () => {
        const events = await withoutEvents(['pointerdown', 'pointermove', 'pointerup']);
        expect(events.EVENT).toEqual({ START: 'touchstart', MOVE: 'touchmove', STOP: 'touchend' });
        expect(events.EVENTS.START).toEqual(['touchstart', 'mousedown']);
    });

    it('reports no event when none of a phase is supported', async () => {
        const events = await withoutEvents(['pointerdown', 'touchstart', 'mousedown']);
        expect(events.EVENT.START).toBe(false);
        expect(events.EVENTS.START).toEqual([]);
        expect(events.EVENT.MOVE).toBe('pointermove');
    });
});
