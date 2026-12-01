import { describe, expect, it, vi } from 'vitest';
import { html } from '../../helpers.js';

describe('utils/frame-listener', () => {
    it('coalesces events into one callback per animation frame and can be removed', async () => {
        const { default: frameListener } = await import('@admin/utils/frame-listener.js');
        const frames = [];
        vi.spyOn(window, 'requestAnimationFrame').mockImplementation((callback) => frames.push(callback));
        const cancel = vi.spyOn(window, 'cancelAnimationFrame').mockImplementation(() => {});
        html('<div id="scroller"></div>');
        const scroller = document.querySelector('#scroller');
        const callback = vi.fn(function(event) { return [this, event]; });

        const remove = frameListener([scroller], 'scroll', callback);
        const first = new Event('scroll');
        const last = new Event('scroll');
        scroller.dispatchEvent(first);
        scroller.dispatchEvent(last);
        expect(frames).toHaveLength(1);
        frames.shift()();
        expect(callback).toHaveBeenCalledTimes(1);
        expect(callback.mock.calls[0][0]).toBe(last);
        expect(callback.mock.contexts[0]).toBe(scroller);

        scroller.dispatchEvent(new Event('scroll'));
        remove();
        expect(cancel).toHaveBeenCalledTimes(1);
        scroller.dispatchEvent(new Event('scroll'));
        expect(frames).toHaveLength(1);
    });
});
