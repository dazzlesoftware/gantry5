import { describe, expect, it } from 'vitest';
import { html } from '../../helpers.js';

describe('utils/elements.viewport', () => {
    it('returns the children whose offsetTop falls inside the scrolled window', async () => {
        const { default: inViewport } = await import('@admin/utils/elements.viewport.js');
        html('<ul id="list"><li></li><li></li><li></li><li></li></ul>');
        const list = document.querySelector('#list');
        const items = Array.from(list.children);
        items.forEach((item, index) => Object.defineProperty(item, 'offsetTop', { value: index * 100 }));
        list.scrollTop = 100;
        list.getBoundingClientRect = () => ({ height: 150 });

        expect(inViewport(list, '> li')).toEqual([items[1], items[2]]);
        expect(inViewport([list], '> li', 100)).toEqual(items);
        expect(inViewport(null, 'li')).toEqual([]);
    });
});
