import { afterAll, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { adminContainer, flush, installAnimate, mockFetch } from '../../helpers.js';

// utils/ajaxify-links.js: the outline selector ([data-selectize-ajaxify])
// navigates on change. Kept in its own file: every boot of the module leaves
// its window/body listeners behind, which would also handle this navigation.
let animate;

// Vitest exposes jsdom through the Node global object, so `window` is not the
// jsdom Window instance that jsdom's event constructors expect for `view`.
// ajaxify-links passes { view: window } when it replays a click; drop the view
// so the replay can be observed (a real browser accepts it).
const NativeMouseEvent = MouseEvent;
beforeAll(() => {
    globalThis.MouseEvent = class extends NativeMouseEvent {
        constructor(type, init = {}) {
            const { view, ...rest } = init;
            super(type, rest);
        }
    };
});
afterAll(() => { globalThis.MouseEvent = NativeMouseEvent; });

beforeAll(() => { animate = installAnimate(); });
afterAll(() => animate.uninstall());

beforeEach(() => {
    vi.resetModules();
    delete window.GENESIS_AJAX_NONCE;
});

const boot = async () => {
    await import('@admin/utils/ajaxify-links.js');
    return {
        flags: (await import('@admin/utils/flags-state.js')).default,
        modal: (await import('@admin/ui/modal.js')).default
    };
};

describe('outline selector navigation', () => {
    const selector = () => adminContainer(`
        <ul id="navbar"><li class="active"><a href="/a" data-genesis-ajaxify>A</a></li><li><a href="/b" data-genesis-ajaxify>B</a></li></ul>
        <select id="configuration-selector" data-selectize-ajaxify data-genesis-ajaxify-target="#content"
            data-selectize='{"Options":[{"value":"home","text":"Home","url":"/outlines/home/styles"},{"value":"blog","text":"Blog","url":"/outlines/blog/styles","params":{"navbar":true}}]}'>
            <option value="home" selected>Home</option><option value="blog">Blog</option>
        </select>
        <div id="content">Home styles</div>`);

    it('loads the selected outline into the configured target', async () => {
        window.history.replaceState({}, '', '/outlines/home/styles');
        selector();
        await boot();
        const fetch = mockFetch(() => ({ success: true, html: 'Blog styles' }));
        const select = document.querySelector('#configuration-selector');
        const instance = select.selectizeInstance;
        expect(instance).toBeDefined();

        instance.setValue('blog');
        await flush();
        expect(fetch.calls[0].url).toBe(location.origin + '/outlines/blog/styles?navbar=true');
        expect(window.location.pathname).toBe('/outlines/blog/styles');
        expect(document.querySelector('#content').textContent).toBe('Blog styles');
        // The selector is re-bound after the content changed, but only once.
        expect(document.querySelector('#configuration-selector').selectizeInstance.HasChangeEvent).toBe(true);
    });

});
