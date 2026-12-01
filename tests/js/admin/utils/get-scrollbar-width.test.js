import { describe, expect, it, vi } from 'vitest';
import { html } from '../../helpers.js';

describe('utils/get-scrollbar-width', () => {
    it('measures once inside the Genesis container and caches the value', async () => {
        const { default: getScrollbarWidth } = await import('@admin/utils/get-scrollbar-width.js');
        html('<div data-genesis-container></div>');
        const offset = vi.spyOn(HTMLElement.prototype, 'offsetWidth', 'get').mockReturnValue(100);
        const client = vi.spyOn(HTMLElement.prototype, 'clientWidth', 'get').mockReturnValue(85);
        const append = vi.spyOn(document.querySelector('[data-genesis-container]'), 'appendChild');

        expect(getScrollbarWidth()).toBe(15);
        expect(append).toHaveBeenCalledTimes(1);
        expect(document.querySelector('[data-genesis-container]').children).toHaveLength(0);

        offset.mockReturnValue(200);
        client.mockReturnValue(200);
        expect(getScrollbarWidth()).toBe(15);
    });
});
