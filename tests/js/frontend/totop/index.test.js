import { beforeEach, describe, expect, it, vi } from 'vitest';
import { html } from '../../helpers.js';

beforeEach(() => {
    vi.resetModules();
});

describe('frontend "to top" button', () => {
    it('scrolls smoothly to the top and prevents navigation', async () => {
        html('<a id="g-totop" href="#top">Top</a>');
        const scrollTo = vi.spyOn(window, 'scrollTo').mockImplementation(() => {});
        await import('@frontend/totop/index.js');

        const event = new MouseEvent('click', { bubbles: true, cancelable: true });
        document.querySelector('#g-totop').dispatchEvent(event);
        expect(event.defaultPrevented).toBe(true);
        expect(scrollTo).toHaveBeenCalledWith({ top: 0, behavior: 'smooth' });
    });

    it('jumps without animation when the user prefers reduced motion', async () => {
        html('<a id="g-totop" href="#top">Top</a>');
        window.__setMediaMatches(true);
        const scrollTo = vi.spyOn(window, 'scrollTo').mockImplementation(() => {});
        await import('@frontend/totop/index.js');

        document.querySelector('#g-totop').dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
        expect(scrollTo).toHaveBeenCalledWith({ top: 0, behavior: 'auto' });
    });

    it('waits for DOMContentLoaded and tolerates a page without the button', async () => {
        html('');
        const readyState = vi.spyOn(document, 'readyState', 'get').mockReturnValue('loading');
        await import('@frontend/totop/index.js');
        html('<a id="g-totop" href="#top">Top</a>');
        readyState.mockReturnValue('complete');
        document.dispatchEvent(new Event('DOMContentLoaded'));

        const scrollTo = vi.spyOn(window, 'scrollTo').mockImplementation(() => {});
        document.querySelector('#g-totop').click();
        expect(scrollTo).toHaveBeenCalledTimes(1);

        vi.resetModules();
        html('');
        await expect(import('@frontend/totop/index.js')).resolves.toBeDefined();
    });
});
