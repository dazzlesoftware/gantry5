import { afterAll, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { adminContainer, click, finishModalAnimations, flush, installAnimate, mockFetch } from '../../helpers.js';

// utils/ajaxify-links.js: changing the outline selector ([data-selectize-ajaxify])
// while the page has unsaved changes. The module is booted once for the whole
// file (see ajaxify-links-selector.test.js), so the scenarios build on each other.
let animate, flags, modal;

// ajaxify-links replays a click with { view: window }; jsdom only accepts its own
// Window instance there, so the view is dropped (a real browser accepts it).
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

const warning = '<p>Unsaved changes</p><button data-g-unsaved-save>Save</button><button data-g-unsaved-discard>Discard</button>';
const options = [
    { value: 'home', text: 'Home', url: '/outlines/home/styles' },
    { value: 'blog', text: 'Blog', url: '/outlines/blog/styles', params: { navbar: true } }
];

beforeAll(async () => {
    animate = installAnimate();
    window.history.replaceState({}, '', '/outlines/home/styles');
    adminContainer(`
        <ul id="navbar"><li class="active"><a href="/a" data-genesis-ajaxify>A</a></li><li><a href="/b" data-genesis-ajaxify>B</a></li></ul>
        <button class="button-save" data-save="Styles">Save</button>
        <div class="wrap"><select id="configuration-selector" data-selectize-ajaxify data-genesis-ajaxify-target-parent=".wrap"
            data-selectize='${JSON.stringify({ Options: options })}'>
            <option value="home" selected>Home</option><option value="blog">Blog</option>
        </select><div id="content">Home styles</div></div>
        <div data-genesis-content>Page</div>`);
    await import('@admin/utils/ajaxify-links.js');
    flags = (await import('@admin/utils/flags-state.js')).default;
    modal = (await import('@admin/ui/modal.js')).default;
});

afterAll(() => animate.uninstall());

beforeEach(async () => {
    modal.closeAll();
    finishModalAnimations();
    await flush();
});

const selectize = () => document.querySelector('#configuration-selector').selectizeInstance;
const unsavedThen = (html) => mockFetch((url) => url.includes('view=unsaved') ? { success: true, html: warning } : { success: true, html });

describe('outline selector with unsaved changes', () => {
    it('restores the previous outline when the warning is closed', async () => {
        flags.set('pending', true);
        const fetch = unsavedThen('Blog');
        selectize().setValue('blog');
        await flush();
        expect(fetch.calls).toHaveLength(1);
        expect(fetch.calls[0].url).toContain('view=unsaved');

        modal.closeAll();
        finishModalAnimations();
        await flush();
        // The selector goes back to the current outline without navigating.
        expect(selectize().getValue()).toBe('home');
        expect(fetch.calls).toHaveLength(1);
        expect(window.location.pathname).toBe('/outlines/home/styles');
    });

    it('saves first and then loads the selected outline into the parent', async () => {
        flags.set('pending', true);
        const save = vi.fn();
        document.querySelector('.button-save').addEventListener('click', save, { once: true });
        const fetch = unsavedThen('<select id="configuration-selector" data-selectize-ajaxify data-genesis-ajaxify-target-parent=".wrap"></select><div id="content">Blog styles</div>');
        selectize().setValue('blog');
        await flush();
        click(document.querySelector('[data-g-unsaved-save]'));
        click(document.querySelector('[data-g-unsaved-save]'));
        expect(save).toHaveBeenCalledTimes(1);
        expect(document.querySelector('[data-g-unsaved-discard]').disabled).toBe(true);

        flags.set('pending', false);
        flags.emit('update:pending');
        await flush();
        expect(fetch.calls.at(-1).url).toBe(location.origin + '/outlines/blog/styles?navbar=true');
        expect(window.location.pathname).toBe('/outlines/blog/styles');
        expect(document.querySelector('.wrap #content').textContent).toBe('Blog styles');
    });

    it('discards the changes and loads the selected outline without params', async () => {
        // Restore a selector with both outlines after the previous navigation replaced it.
        document.querySelector('.wrap').innerHTML = `<select id="configuration-selector" data-selectize-ajaxify
            data-selectize='${JSON.stringify({ Options: options })}'><option value="blog" selected>Blog</option><option value="home">Home</option></select>`;
        mockFetch(() => ({ success: true, html: 'Reload' }));
        // An AJAX navigation re-binds the outline selectors on the new content.
        click(document.querySelector('#navbar a'));
        await flush();
        expect(selectize().HasChangeEvent).toBe(true);
        const input = selectize().input[0] || selectize().input;

        flags.set('pending', true);
        const fetch = unsavedThen('Home styles');
        selectize().setValue('home');
        await flush();
        click(document.querySelector('[data-g-unsaved-discard]'));
        click(document.querySelector('[data-g-unsaved-discard]'));
        await flush();
        expect(flags.get('pending')).toBe(false);
        expect(fetch.calls.at(-1).url).toBe(location.origin + '/outlines/home/styles');
        // The replayed click carries no stale params or parent from earlier navigations.
        expect(input.hasAttribute('data-genesis-ajaxify-params')).toBe(false);
        expect(input.hasAttribute('data-genesis-ajaxify-target-parent')).toBe(false);
        expect(input.getAttribute('data-genesis-ajaxify-target')).toBe('[data-genesis-content-wrapper]');
    });
});
