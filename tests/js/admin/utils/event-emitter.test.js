import { describe, expect, it, vi } from 'vitest';
import EventEmitter from '@admin/utils/event-emitter.js';

describe('utils/event-emitter', () => {
    it('calls listeners with the emitted arguments in the emitter context', () => {
        const emitter = new EventEmitter();
        const listener = vi.fn(function() { return this; });
        emitter.on('changed', listener).emit('changed', 1, 'two');
        expect(listener).toHaveBeenCalledWith(1, 'two');
        expect(listener.mock.contexts[0]).toBe(emitter);
    });

    it('fires once listeners a single time', () => {
        const emitter = new EventEmitter();
        const listener = vi.fn();
        emitter.once('done', listener);
        emitter.emit('done', 'a').emit('done', 'b');
        expect(listener).toHaveBeenCalledTimes(1);
        expect(listener).toHaveBeenCalledWith('a');
    });

    it('removes one listener, all listeners of an event, or everything', () => {
        const emitter = new EventEmitter();
        const a = vi.fn();
        const b = vi.fn();
        const c = vi.fn();
        emitter.on('x', a).on('x', b).on('y', c);

        emitter.off('x', a).emit('x');
        expect(a).not.toHaveBeenCalled();
        expect(b).toHaveBeenCalledTimes(1);

        emitter.off('x').emit('x');
        expect(b).toHaveBeenCalledTimes(1);

        emitter.off().emit('y');
        expect(c).not.toHaveBeenCalled();
        expect(emitter.off('unknown', a)).toBe(emitter);
    });

    it('lets a listener remove itself without skipping siblings', () => {
        const emitter = new EventEmitter();
        const second = vi.fn();
        const first = vi.fn(() => emitter.off('x', first));
        emitter.on('x', first).on('x', second).emit('x');
        expect(second).toHaveBeenCalledTimes(1);
    });
});
