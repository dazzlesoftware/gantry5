import { beforeEach, describe, expect, it, vi } from 'vitest';
import { html } from '../helpers.js';

beforeEach(() => {
    vi.resetModules();
    delete window.Genesis;
    delete window.bootstrap;
});

describe('frontend entry point (assets/common/application/main.js)', () => {
    it('publishes the Genesis API and the shared Bootstrap runtime', async () => {
        html('');
        const module = await import('@frontend/main.js');

        expect(window.Genesis).toBe(module.default);
        expect(typeof window.bootstrap.Dropdown).toBe('function');
        expect(typeof window.bootstrap.Offcanvas).toBe('function');
        expect(module.query).toBe(window.Genesis.query);
        // Initialisation ran immediately because the document is already loaded.
        expect(window.Genesis.offcanvas.available).toBe(false);
        expect(window.Genesis.menu.mainContainer).toBeNull();
    });

    it('queries elements within an optional context', async () => {
        html('<div id="a"><span class="x">1</span></div><div id="b"><span class="x">2</span></div>');
        const { query, queryAll } = await import('@frontend/main.js');

        expect(query('.x').textContent).toBe('1');
        expect(query('.x', document.querySelector('#b')).textContent).toBe('2');
        expect(queryAll('.x').map((element) => element.textContent)).toEqual(['1', '2']);
        expect(queryAll('.missing')).toEqual([]);
    });

    it('delegates events to matching descendants and can be removed', async () => {
        html('<ul id="list"><li><a class="item" href="#"><b>One</b></a></li></ul><a class="item outside" href="#">Out</a>');
        const { delegate } = await import('@frontend/main.js');
        const handler = vi.fn(function (event, target) { return this === target; });
        const list = document.querySelector('#list');
        const remove = delegate(list, 'click', '.item', handler);

        list.querySelector('b').dispatchEvent(new MouseEvent('click', { bubbles: true }));
        expect(handler).toHaveBeenCalledTimes(1);
        expect(handler.mock.calls[0][1]).toBe(list.querySelector('.item'));
        expect(handler.mock.results[0].value).toBe(true);

        // A matching element outside of the delegating root is ignored.
        document.querySelector('.outside').dispatchEvent(new MouseEvent('click', { bubbles: true }));
        expect(handler).toHaveBeenCalledTimes(1);

        remove();
        list.querySelector('b').dispatchEvent(new MouseEvent('click', { bubbles: true }));
        expect(handler).toHaveBeenCalledTimes(1);
    });

    it('defers initialisation until DOMContentLoaded while the document is loading', async () => {
        html('');
        const readyState = vi.spyOn(document, 'readyState', 'get').mockReturnValue('loading');
        const { ready } = await import('@frontend/main.js');
        expect(window.Genesis.menu).toBeUndefined();

        const callback = vi.fn();
        ready(callback);
        expect(callback).not.toHaveBeenCalled();

        readyState.mockReturnValue('complete');
        document.dispatchEvent(new Event('DOMContentLoaded'));
        expect(callback).toHaveBeenCalledTimes(1);
        expect(window.Genesis.menu).toBeDefined();
        expect(window.Genesis.offcanvas).toBeDefined();
    });

    it('logs instead of throwing when a component fails to initialise', async () => {
        // A mobile container without the off-canvas wrapper and a menu with a
        // broken matchMedia implementation makes Menu throw.
        html('<nav class="g-main-nav"><ul class="g-toplevel"></ul></nav><div id="g-mobilemenu-container" data-g-menu-breakpoint="48rem"></div>');
        const matchMedia = window.matchMedia;
        window.matchMedia = () => { throw new Error('boom'); };
        const error = vi.spyOn(console, 'error').mockImplementation(() => {});
        try {
            await import('@frontend/main.js');
        } finally {
            window.matchMedia = matchMedia;
        }
        expect(error).toHaveBeenCalledWith('Genesis menu initialization failed:', expect.any(Error));
        expect(window.Genesis.offcanvas).toBeDefined();
        expect(window.Genesis.menu).toBeUndefined();
    });
});
