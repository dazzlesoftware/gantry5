import { afterAll, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { adminContainer, finishModalAnimations, flush, installAnimate, mockFetch } from '../../helpers.js';

// Start-up behaviour of utils/ajaxify-links.js: nonce refresh and the
// outline selector ([data-selectize-ajaxify]) that navigates on change.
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

describe('nonce refresh', () => {
    it('puts the current WordPress nonce in the page URL without navigating', async () => {
        window.GENESIS_PLATFORM = 'wordpress';
        window.GENESIS_AJAX_NONCE = 'fresh';
        window.history.replaceState({}, '', '/wp-admin/themes.php?page=layout&_wpnonce=stale');
        const fetch = mockFetch();
        adminContainer();
        await boot();
        await flush();
        const url = new URL(window.location.href);
        expect(url.searchParams.get('_wpnonce')).toBe('fresh');
        expect(url.searchParams.get('page')).toBe('layout');
        expect(fetch).not.toHaveBeenCalled();
    });

    it('refreshes the Grav nonce parameter', async () => {
        window.GENESIS_PLATFORM = 'grav';
        window.GENESIS_AJAX_NONCE = 'n2';
        window.history.replaceState({}, '', '/admin/genesis?nonce=n1');
        adminContainer();
        await boot();
        expect(new URL(window.location.href).searchParams.get('nonce')).toBe('n2');
    });

    it('leaves other platforms alone', async () => {
        window.GENESIS_AJAX_NONCE = 'x';
        window.history.replaceState({}, '', '/administrator/index.php?option=com_genesis');
        adminContainer();
        await boot();
        expect(window.location.search).toBe('?option=com_genesis');
    });
});

describe('outline selector navigation', () => {
    const selector = () => adminContainer(`
        <ul id="navbar"><li class="active"><a href="/a" data-genesis-ajaxify>A</a></li><li><a href="/b" data-genesis-ajaxify>B</a></li></ul>
        <select id="configuration-selector" data-selectize-ajaxify data-genesis-ajaxify-target="#content"
            data-selectize='{"Options":[{"value":"home","text":"Home","url":"/outlines/home/styles"},{"value":"blog","text":"Blog","url":"/outlines/blog/styles","params":{"navbar":true}}]}'>
            <option value="home" selected>Home</option><option value="blog">Blog</option>
        </select>
        <div id="content">Home styles</div>`);

    it('restores the previous outline when the unsaved-changes warning is dismissed', async () => {
        window.history.replaceState({}, '', '/outlines/home/styles');
        selector();
        const { flags, modal } = await boot();
        const fetch = mockFetch(() => ({ success: true, html: '<p>Unsaved</p>' }));
        flags.set('pending', true);
        const instance = document.querySelector('#configuration-selector').selectizeInstance;

        // Seed the previous value (as a programmatic selection does), then pick
        // another outline the way the dropdown does (addItem).
        instance.setValue('home', true);
        instance.addItem('blog');
        await flush();
        expect(fetch.calls).toHaveLength(1);
        expect(fetch.calls[0].url).toContain('view=unsaved');

        modal.closeAll();
        finishModalAnimations();
        await flush();
        expect(instance.getValue()).toBe('home');
        expect(window.location.pathname).toBe('/outlines/home/styles');
        expect(fetch.calls).toHaveLength(1);
    });
});
