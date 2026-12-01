import { describe, expect, it, vi } from 'vitest';
import Progresser from '@admin/ui/progresser.js';
import { html } from '../../helpers.js';

const target = () => {
    html('<div id="wrap"><span id="p"></span></div>');
    return document.getElementById('p');
};
const calls = (progresser, name) => progresser.ctx.calls.filter((call) => call[0] === name);

describe('ui/progresser', () => {
    it('requires a target element', () => {
        expect(() => new Progresser(null, { animation: false })).toThrow(/needs a target/);
    });

    it.each([
        ['before', (span, canvas) => span.previousSibling === canvas],
        ['after', (span, canvas) => span.nextSibling === canvas],
        ['top', (span, canvas) => span.firstChild === canvas],
        ['bottom', (span, canvas) => span.lastChild === canvas]
    ])('inserts the canvas %s the target', (location, check) => {
        const span = target();
        span.appendChild(document.createElement('b'));
        const progresser = new Progresser(span, { animation: false, insertLocation: location });
        expect(check(span, progresser.canvas)).toBe(true);
    });

    it('draws the arc and the empty remainder for a static value', () => {
        const progresser = new Progresser([target()], { animation: false, value: 0.25, size: 40, thickness: 4 });
        expect(progresser.canvas.width).toBe(40);
        const arcs = calls(progresser, 'arc');
        const start = -Math.PI / 2;
        // empty arc from the end of the value back to the start, then the value arc
        expect(arcs[0]).toEqual(['arc', 20, 20, 18, start + Math.PI * 0.5, start]);
        expect(arcs[1]).toEqual(['arc', 20, 20, 18, start, start + Math.PI * 0.5]);
        expect(progresser.ctx.lineWidth).toBe(4);
    });

    it('draws reversed arcs, a full empty ring at 0 and no empty ring at 1', () => {
        const progresser = new Progresser(target(), { animation: false, value: 0.5, reverse: true, size: 28 });
        const start = -Math.PI / 2;
        const thickness = 28 / 14;
        expect(calls(progresser, 'arc')).toEqual([
            ['arc', 14, 14, 14 - thickness / 2, start, start - Math.PI],
            ['arc', 14, 14, 14 - thickness / 2, start - Math.PI, start]
        ]);

        progresser.ctx.calls.length = 0;
        progresser.update({ value: 0 });
        expect(calls(progresser, 'arc')[0]).toEqual(['arc', 14, 14, 13, 0, Math.PI * 2]);

        progresser.ctx.calls.length = 0;
        progresser.update({ value: 1 });
        expect(calls(progresser, 'arc')).toHaveLength(1);
    });

    it('builds a gradient fill with explicit and evenly spaced stops', () => {
        const progresser = new Progresser(target(), {
            animation: false,
            fill: { gradient: ['#000', ['#f00', 0.2], '#fff'] }
        });
        expect(progresser.arcFill.stops).toEqual([[0, '#000'], [0.2, '#f00'], [1, '#fff']]);

        progresser.update({ fill: { gradient: ['#123'] } });
        expect(progresser.arcFill).toBe('#123');

        progresser.update({ fill: { color: '#abc' } });
        expect(progresser.arcFill).toBe('#abc');

        expect(() => progresser.update({ fill: null })).toThrow(/fill is not specified/);
    });

    it('animates towards the value and emits start/change/end events', () => {
        let frame;
        vi.spyOn(window, 'requestAnimationFrame').mockImplementation((callback) => { frame = callback; return 1; });
        vi.spyOn(performance, 'now').mockReturnValue(1000);
        const span = target();
        const events = [];
        ['progress-animation-start', 'progress-animation-change', 'progress-animation-end'].forEach((name) => {
            span.addEventListener(name, (event) => events.push([name, event.detail.value]));
        });
        const callback = vi.fn();
        const progresser = new Progresser(span, { value: 0.8, animation: { duration: 100, callback } });

        frame(1050);
        frame(1100);
        expect(events.map((event) => event[0])).toEqual([
            'progress-animation-start', 'progress-animation-change', 'progress-animation-change', 'progress-animation-end'
        ]);
        expect(events[1][1]).toBeCloseTo(0.4);
        expect(events[3][1]).toBe(0.8);
        expect(progresser.lastFrameValue).toBe(0.8);
        expect(callback).toHaveBeenCalledOnce();
    });

    it('cancels a pending frame on update and removes the canvas on destroy', () => {
        vi.spyOn(window, 'requestAnimationFrame').mockReturnValue(7);
        const cancel = vi.spyOn(window, 'cancelAnimationFrame');
        const progresser = new Progresser(target(), { value: 0.5 });
        progresser.update({ animation: false });
        expect(cancel).toHaveBeenCalledWith(7);

        progresser.destroy();
        expect(progresser.canvas.parentNode).toBeNull();
        expect(progresser.animationFrame).toBeNull();
    });

    it('uses the defaults without options: animated, inserted before the target', () => {
        let frame;
        vi.spyOn(window, 'requestAnimationFrame').mockImplementation((callback) => { frame = callback; return 3; });
        vi.spyOn(performance, 'now').mockReturnValue(0);
        const span = target();
        const ended = vi.fn();
        span.addEventListener('progress-animation-end', ended);
        const progresser = new Progresser(span);
        expect(span.previousSibling).toBe(progresser.canvas);
        expect(progresser.canvas.width).toBe(50);
        frame(600);
        expect(ended).not.toHaveBeenCalled();
        frame(1200);
        expect(ended).toHaveBeenCalledTimes(1);
        expect(progresser.animationFrame).toBeNull();
    });

    it('falls back to "before" and a 1200ms animation for empty settings, without a callback', () => {
        let frame;
        vi.spyOn(window, 'requestAnimationFrame').mockImplementation((callback) => { frame = callback; return 4; });
        vi.spyOn(performance, 'now').mockReturnValue(0);
        const span = target();
        const changes = [];
        span.addEventListener('progress-animation-change', (event) => changes.push(event.detail.progress));
        const progresser = new Progresser(span, { insertLocation: '', value: 1, animation: { duration: 'fast' } });
        expect(span.previousSibling).toBe(progresser.canvas);
        frame(600);
        expect(changes).toEqual([0.5]);
        frame(1200);
        expect(changes).toEqual([0.5, 1]);
        expect(progresser.lastFrameValue).toBe(1);
    });

    it('update() without options redraws with the current settings', () => {
        const progresser = new Progresser(target(), { animation: false, value: 0.5, size: 20 });
        progresser.ctx.calls.length = 0;
        progresser.update();
        expect(progresser.canvas.width).toBe(20);
        expect(calls(progresser, 'stroke')).toHaveLength(2);
    });

    it('destroy() after the canvas was removed and without a pending frame', () => {
        const cancel = vi.spyOn(window, 'cancelAnimationFrame');
        const progresser = new Progresser(target(), { animation: false });
        progresser.canvas.remove();
        expect(() => progresser.destroy()).not.toThrow();
        expect(cancel).not.toHaveBeenCalled();
    });
});
