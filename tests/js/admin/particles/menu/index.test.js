import { beforeAll, describe, expect, it } from 'vitest';
import { click, html } from '../../../helpers.js';

beforeAll(async () => {
    await import('@admin/particles/menu/index.js');
});

describe('particles/menu', () => {
    it('moves the active state to the clicked top-level navigation item', () => {
        html(`<div data-genesis-content><nav class="g-main-nav"><ul class="g-toplevel">
            <li class="active"><a data-genesis-ajaxify href="/a">A</a></li>
            <li><a data-genesis-ajaxify href="/b"><span>B</span></a></li>
        </ul></nav></div>`);
        const event = click(document.querySelector('a[href="/b"] span'));
        expect(event.defaultPrevented).toBe(true);
        expect(Array.from(document.querySelectorAll('li'), (li) => li.classList.contains('active'))).toEqual([false, true]);
    });

    it('ignores links outside the main navigation', () => {
        html('<div data-genesis-content><a data-genesis-ajaxify href="/c">C</a></div>');
        expect(click(document.querySelector('a')).defaultPrevented).toBe(false);
    });
});

describe('particles/index', () => {
    it('exposes every particle field controller', async () => {
        const particles = (await import('@admin/particles/index.js')).default;
        expect(Object.keys(particles).sort()).toEqual(
            ['collections', 'colorpicker', 'filepicker', 'fonts', 'icons', 'instancepicker', 'keyvalue', 'menu'].sort()
        );
        expect(typeof particles.colorpicker).toBe('function');
        expect(typeof particles.fonts).toBe('function');
        expect(typeof particles.filepicker).toBe('function');
    });
});

describe('particles/menu without list items', () => {
    it('clears the active item even when the clicked link is not inside a list item', () => {
        html(`<div data-genesis-content><nav class="g-main-nav"><div class="g-toplevel">
            <ul><li class="active"><a data-genesis-ajaxify href="/a">A</a></li></ul>
            <a data-genesis-ajaxify href="/d" id="bare">D</a>
        </div></nav></div>`);
        const event = click(document.getElementById('bare'));
        expect(event.defaultPrevented).toBe(true);
        expect(document.querySelectorAll('.active')).toHaveLength(0);
    });
});
