import { afterAll, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { adminContainer, click, finishModalAnimations, flush, formBody, installAnimate, mockFetch } from '../../helpers.js';

// utils/ajaxify-links.js turns [data-genesis-ajaxify] links into History API
// navigations whose content is fetched with AJAX and swapped into the page.
// The content fade uses element.animate(), which jsdom lacks.
let animate, flags, modal, History;

const page = (content = '<p id="old">Old</p>') => adminContainer(`
    <div id="main-header"><ul class="float-end"><li><a id="header-link" href="/admin/about" data-genesis-ajaxify>About</a></li></ul></div>
    <ul id="navbar">
        <li class="config-selector">Outline</li>
        <li class="active"><a id="nav-1" href="/admin/styles" data-genesis-ajaxify>Styles</a></li>
        <li><a id="nav-2" href="/admin/layout" data-genesis-ajaxify title="Layout page">Layout</a></li>
        <li><a id="nav-3" href="/admin/settings" data-genesis-ajaxify='{"extra":1}' data-genesis-ajaxify-params='{"tab":["a","b"]}'>Settings</a></li>
    </ul>
    <a id="targeted" href="/admin/panel" data-genesis-ajaxify data-genesis-ajaxify-target="#panel">Panel</a>
    <div id="panel">panel</div>
    <button class="button-save" data-save="Styles">Save</button>
    <div data-genesis-content-wrapper><div data-genesis-content>${content}</div></div>`);

const respond = (handler) => mockFetch(handler);

beforeAll(async () => {
    animate = installAnimate();
    page();
    await import('@admin/utils/ajaxify-links.js');
    flags = (await import('@admin/utils/flags-state.js')).default;
    modal = (await import('@admin/ui/modal.js')).default;
    History = (await import('@admin/utils/history.js')).default;
});

afterAll(() => animate.uninstall());

beforeEach(async () => {
    modal.closeAll();
    finishModalAnimations();
    flags.set('pending', false);
    await flush();
    window.history.replaceState({}, '', '/admin/start');
    page();
});

describe('ajaxified navigation', () => {
    it('loads the linked page with AJAX and swaps the content', async () => {
        const fetch = respond(() => ({ success: true, html: '<p id="new">New content</p>' }));
        const events = [];
        ['statechangeBefore', 'statechangeAfter', 'statechangeEnd'].forEach((name) => {
            document.body.addEventListener(name, (event) => events.push([name, event.detail && event.detail.target && event.detail.target.id]));
        });
        const replacing = vi.fn();
        document.addEventListener('genesis:content-replacing', replacing, { once: true });

        const event = click(document.querySelector('#nav-2'));
        expect(event.defaultPrevented).toBe(true);
        expect(window.location.pathname).toBe('/admin/layout');
        expect(document.title).toBe('Layout page');
        expect(document.querySelector('#nav-2 i').className).toContain('fa-spinner');
        await flush();

        expect(fetch.calls[0]).toMatchObject({ url: location.origin + '/admin/layout', method: 'GET' });
        expect(replacing).toHaveBeenCalledTimes(1);
        expect(document.querySelector('[data-genesis-content] #new').textContent).toBe('New content');
        expect(document.querySelector('#old')).toBeNull();
        expect(document.querySelector('#nav-2').closest('li').classList.contains('active')).toBe(true);
        expect(document.querySelector('#nav-1').closest('li').classList.contains('active')).toBe(false);
        expect(document.querySelector('#nav-2 i')).toBeNull();
        expect(events).toEqual([
            ['statechangeBefore', 'nav-2'],
            ['statechangeAfter', 'nav-2'],
            ['statechangeEnd', null]
        ]);
        // The content fades in.
        expect(animate.animations.some((animation) => animation.element.matches('[data-genesis-content]'))).toBe(true);
    });

    it('posts the ajaxify data and appends the link params', async () => {
        const fetch = respond(() => ({ success: true, html: 'Settings' }));
        click(document.querySelector('#nav-3'));
        await flush();
        expect(fetch.calls[0].url).toBe(location.origin + '/admin/settings?tab=a&tab=b');
        expect(fetch.calls[0].method).toBe('GET');
    });

    it('replaces only the requested target', async () => {
        respond(() => ({ success: true, html: '<b>Panel content</b>' }));
        click(document.querySelector('#targeted'));
        await flush();
        expect(document.querySelector('#panel').innerHTML).toBe('<b>Panel content</b>');
        expect(document.querySelector('#old')).not.toBeNull();
    });

    it('hides the side navigation for top header links', async () => {
        respond(() => ({ success: true, html: 'About' }));
        click(document.querySelector('#header-link'));
        await flush();
        animate.finishAll();
        await flush();
        const navbar = document.querySelector('#navbar');
        expect(navbar.getAttribute('aria-hidden')).toBe('true');
        expect(navbar.hidden).toBe(true);
        expect(document.querySelector('#header-link').closest('li').classList.contains('active')).toBe(true);
    });

    it('keeps the browser default for modified clicks', () => {
        const fetch = respond();
        const event = click(document.querySelector('#nav-2'), { ctrlKey: true });
        expect(event.defaultPrevented).toBe(false);
        expect(fetch).not.toHaveBeenCalled();
    });

    it('shows the error and goes back when the page cannot be loaded', async () => {
        const back = vi.spyOn(window.history, 'back').mockImplementation(() => {});
        respond(() => ({ success: false, message: 'Session expired' }));
        click(document.querySelector('#nav-2'));
        await flush();
        expect(document.querySelector('.genesis-dialog .genesis-content').textContent).toContain('Session expired');
        expect(back).toHaveBeenCalledTimes(1);
        expect(document.querySelector('#old')).not.toBeNull();
        expect(document.querySelector('#nav-2 i')).toBeNull();

        // The navigation caused by History.back() does not stack a second error.
        modal.closeAll();
        finishModalAnimations();
        History.pushState({}, 'x', '/admin/again');
        await flush();
        expect(document.querySelectorAll('.genesis-dialog:not(.genesis-closing)')).toHaveLength(0);
    });

    it('ignores states that ask to do nothing', async () => {
        const fetch = respond();
        History.replaceState({ doNothing: true }, document.title, '/admin/quiet');
        await flush();
        expect(fetch).not.toHaveBeenCalled();
    });

    it('resolves the link from the URL on browser history navigation', async () => {
        const fetch = respond(() => ({ success: true, html: 'Styles' }));
        History.pushState({}, 'Styles', '/admin/styles');
        await flush();
        expect(fetch.calls[0].url).toBe(location.origin + '/admin/styles');
        expect(document.querySelector('#nav-1').closest('li').classList.contains('active')).toBe(true);
    });
});

describe('unsaved changes', () => {
    const warning = '<p>Unsaved changes</p><button data-g-unsaved-save>Save</button><button data-g-unsaved-discard>Discard</button>';

    it('asks before leaving and continues after discarding', async () => {
        flags.set('pending', true);
        const fetch = respond((url) => url.includes('view=unsaved') ? { success: true, html: warning } : { success: true, html: 'Layout' });

        click(document.querySelector('#nav-2'));
        await flush();
        expect(fetch.calls[0].url).toBe('/administrator/index.php?option=com_genesis&view=unsaved&format=json');
        expect(window.location.pathname).not.toBe('/admin/layout');

        click(document.querySelector('[data-g-unsaved-discard]'));
        expect(document.querySelector('[data-g-unsaved-save]').disabled).toBe(true);
        expect(flags.get('pending')).toBe(false);
        await flush();
        expect(window.location.pathname).toBe('/admin/layout');
        expect(fetch.calls.at(-1).url).toBe(location.origin + '/admin/layout');
    });

    it('saves first and navigates once the save completed', async () => {
        flags.set('pending', true);
        respond((url) => url.includes('view=unsaved') ? { success: true, html: warning } : { success: true, html: 'Layout' });
        const save = vi.fn();
        document.querySelector('.button-save').addEventListener('click', save);

        click(document.querySelector('#nav-2'));
        await flush();
        click(document.querySelector('[data-g-unsaved-save]'));
        expect(save).toHaveBeenCalledTimes(1);
        expect(window.location.pathname).not.toBe('/admin/layout');

        flags.set('pending', false);
        flags.emit('update:pending');
        await flush();
        expect(window.location.pathname).toBe('/admin/layout');
    });
});

describe('back to configurations', () => {
    it('returns to the last configuration tab and shows the side navigation', async () => {
        const fetch = respond(() => ({ success: true, html: 'Back' }));
        document.querySelector('[data-genesis-container]').insertAdjacentHTML('beforeend',
            '<select id="configuration-selector"><option value="home" selected>Home</option></select><a href="#" class="button-back-to-conf">Back</a>');
        // Visiting a navbar entry remembers it as the configuration tab to go back to.
        click(document.querySelector('#nav-2'));
        await flush();

        const navbar = document.querySelector('#navbar');
        navbar.setAttribute('tabindex', '-1');
        click(document.querySelector('.button-back-to-conf'));
        await flush();
        expect(navbar.hasAttribute('tabindex')).toBe(false);
        expect(fetch.calls.at(-1).url).toBe(location.origin + '/admin/layout');
    });
});

describe('ajax request body', () => {
    it('sends the menu editor state when navigating from a menu item', async () => {
        const mm = (await import('@admin/menu/index.js')).default;
        Object.assign(mm.menumanager, { settings: { s: 1 }, ordering: { o: 1 }, items: { i: 1 } });
        document.querySelector('[data-genesis-container]').insertAdjacentHTML('beforeend',
            '<select class="menu-select-wrap"><option value="main" selected>Main</option></select><div data-mm-id="home"><a id="menu-link" href="/admin/menu/edit/home" data-genesis-ajaxify>Edit</a></div>');
        const fetch = respond(() => ({ success: true, html: 'Menu' }));
        click(document.querySelector('#menu-link'));
        await flush();
        expect(fetch.calls[0].method).toBe('POST');
        expect(formBody(fetch.calls[0].body)).toEqual({ menutype: 'main', settings: '{"s":1}', ordering: '{"o":1}', items: '{"i":1}' });
    });
});

describe('navigation edge cases', () => {
    it('ignores a second navigation while a page is still loading', async () => {
        let release;
        const fetch = respond(() => new Promise((resolve) => { release = resolve; }));
        click(document.querySelector('#nav-2'));
        click(document.querySelector('#targeted'));
        await flush();
        expect(fetch).toHaveBeenCalledTimes(1);
        expect(fetch.calls[0].url).toBe(location.origin + '/admin/layout');
        release({ success: true, html: 'Layout' });
        await flush();
        expect(document.querySelector('[data-genesis-content]').textContent).toBe('Layout');
    });

    it('appends the link params to a URL that already has a query string', async () => {
        document.querySelector('[data-genesis-container]').insertAdjacentHTML('beforeend',
            `<a id="query" href="/admin/page?view=x" data-genesis-ajaxify data-genesis-ajaxify-params='{"tab":"one"}'>Q</a>` +
            '<a id="empty-params" href="/admin/plain" data-genesis-ajaxify data-genesis-ajaxify-params="{}">P</a>');
        const fetch = respond(() => ({ success: true, html: 'Page' }));
        click(document.querySelector('#query'));
        await flush();
        expect(fetch.calls[0].url).toBe(location.origin + '/admin/page?view=x&tab=one');

        click(document.querySelector('#empty-params'));
        await flush();
        expect(fetch.calls[1].url).toBe(location.origin + '/admin/plain');
    });

    it('replaces the closest parent named by the link', async () => {
        document.querySelector('[data-genesis-container]').insertAdjacentHTML('beforeend',
            '<div class="card" id="card"><a id="in-card" href="/admin/card" data-genesis-ajaxify data-genesis-ajaxify-target-parent=".card">Reload</a></div>');
        respond(() => ({ success: true, html: '<span id="fresh">Fresh card</span>' }));
        click(document.querySelector('#in-card'));
        await flush();
        expect(document.querySelector('#card #fresh').textContent).toBe('Fresh card');
        expect(document.querySelector('#old')).not.toBeNull();
    });

    it('shows the network error when the request fails', async () => {
        const back = vi.spyOn(window.history, 'back').mockImplementation(() => {});
        respond(() => { throw new TypeError('Failed to fetch'); });
        click(document.querySelector('#nav-2'));
        await flush();
        expect(document.querySelector('.genesis-dialog .genesis-content').textContent).not.toBe('');
        expect(back).toHaveBeenCalledTimes(1);
        expect(document.querySelector('#old')).not.toBeNull();
        // The History.back() navigation fails as well and resets the error state.
        respond(() => ({ success: false }));
        History.pushState({}, 'x', '/admin/again');
        await flush();
    });

    it('shows the raw response when the server does not answer JSON', async () => {
        const back = vi.spyOn(window.history, 'back').mockImplementation(() => {});
        respond(() => new Response('PHP Fatal error', { status: 500, headers: { 'content-type': 'text/html' } }));
        click(document.querySelector('#nav-2'));
        await flush();
        expect(document.querySelector('.genesis-dialog .genesis-content').textContent).toContain('PHP Fatal error');
        expect(back).toHaveBeenCalledTimes(1);
        respond(() => ({ success: false }));
        History.pushState({}, 'x', '/admin/again');
        await flush();
    });

    it('uses a fallback identifier when crypto.randomUUID is unavailable', async () => {
        const randomUUID = window.crypto.randomUUID;
        Object.defineProperty(window.crypto, 'randomUUID', { value: undefined, configurable: true, writable: true });
        try {
            const fetch = respond(() => ({ success: true, html: 'Layout' }));
            click(document.querySelector('#nav-2'));
            await flush();
            expect(History.getState().data.uuid).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/);
            expect(fetch.calls[0].url).toBe(location.origin + '/admin/layout');
        } finally {
            Object.defineProperty(window.crypto, 'randomUUID', { value: randomUUID, configurable: true, writable: true });
        }
    });

    it('shows the side navigation without animation when reduced motion is preferred', async () => {
        window.__setMediaMatches(true);
        respond(() => ({ success: true, html: 'Layout' }));
        click(document.querySelector('#nav-2'));
        await flush();
        const navbarAnimation = animate.animations.filter((animation) => animation.element.id === 'navbar').at(-1);
        expect(navbarAnimation.options.duration).toBe(0);
        expect(navbarAnimation.keyframes[1]).toEqual({ opacity: 1 });
    });

    it('reports a failed navbar animation but still shows the navbar', async () => {
        const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
        const navbar = document.querySelector('#navbar');
        const failure = new Error('boom');
        navbar.animate = () => ({ finished: Promise.reject(failure), cancel: vi.fn() });
        respond(() => ({ success: true, html: 'Layout' }));
        click(document.querySelector('#nav-2'));
        await flush();
        expect(warn).toHaveBeenCalledWith('Navbar animation failed.', failure);
        expect(navbar.hidden).toBe(false);
    });

    it('does not report an aborted navbar animation', async () => {
        const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
        const navbar = document.querySelector('#navbar');
        navbar.animate = () => ({ finished: Promise.reject(new DOMException('cancelled', 'AbortError')), cancel: vi.fn() });
        respond(() => ({ success: true, html: 'Layout' }));
        click(document.querySelector('#nav-2'));
        await flush();
        expect(warn).not.toHaveBeenCalled();
        expect(navbar.hidden).toBe(false);
    });

    it('empties the target for a successful response without markup instead of writing "[object Object]" (regression)', async () => {
        respond(() => ({ success: true }));
        click(document.querySelector('#targeted'));
        await flush();
        expect(document.querySelector('#panel').innerHTML).toBe('');
    });

    it('swaps the content on pages without a side navigation', async () => {
        document.querySelector('#navbar').remove();
        respond(() => ({ success: true, html: '<p id="new">New</p>' }));
        click(document.querySelector('#header-link'));
        await flush();
        expect(document.querySelector('[data-genesis-content] #new')).not.toBeNull();
    });

    it('hides the spinner shown on another element than the link', async () => {
        respond(() => ({ success: true, html: 'Layout' }));
        const indicator = (await import('@admin/utils/indicator.js')).default;
        const spinner = document.querySelector('#panel');
        spinner.innerHTML = '<i class="fa fa-cog"></i>';
        indicator.show(spinner);
        expect(spinner.querySelector('i').className).toContain('fa-spinner');
        const event = new MouseEvent('click', { bubbles: true, cancelable: true });
        event.activeSpinner = spinner;
        document.querySelector('#nav-2').dispatchEvent(event);
        await flush();
        expect(spinner.querySelector('i').className).toBe('fa fa-cog');
    });

    it('sends an empty menu type when the menu selector is missing', async () => {
        const mm = (await import('@admin/menu/index.js')).default;
        Object.assign(mm.menumanager, { settings: {}, ordering: {}, items: {} });
        document.querySelector('[data-genesis-container]').insertAdjacentHTML('beforeend',
            '<a id="menu-item" href="/admin/menu/edit/x" data-mm-id="x" data-genesis-ajaxify>Edit</a>');
        const fetch = respond(() => ({ success: true, html: 'Menu' }));
        click(document.querySelector('#menu-item'));
        await flush();
        expect(formBody(fetch.calls[0].body).menutype).toBe('');
    });
});

describe('unsaved changes edge cases', () => {
    const warning = '<p>Unsaved changes</p><button data-g-unsaved-save>Save</button><button data-g-unsaved-discard>Discard</button>';

    it('does not navigate from a warning without save and discard buttons', async () => {
        flags.set('pending', true);
        const fetch = respond((url) => url.includes('view=unsaved') ? { success: true, html: '<p>You have unsaved changes.</p>' } : { success: true, html: 'Layout' });
        click(document.querySelector('#nav-2'));
        await flush();
        expect(document.querySelector('.genesis-dialog .genesis-content').textContent).toContain('You have unsaved changes.');
        expect(fetch).toHaveBeenCalledTimes(1);
        expect(window.location.pathname).toBe('/admin/start');
    });

    it('ignores repeated clicks on the warning buttons', async () => {
        flags.set('pending', true);
        const fetch = respond((url) => url.includes('view=unsaved') ? { success: true, html: warning } : { success: true, html: 'Layout' });
        const save = vi.fn();
        document.querySelector('.button-save').addEventListener('click', save);
        click(document.querySelector('#nav-2'));
        await flush();
        click(document.querySelector('[data-g-unsaved-save]'));
        click(document.querySelector('[data-g-unsaved-save]'));
        click(document.querySelector('[data-g-unsaved-discard]'));
        expect(save).toHaveBeenCalledTimes(1);
        // Discarding is refused while the save runs.
        expect(flags.get('pending')).toBe(true);
        await flush();
        expect(fetch).toHaveBeenCalledTimes(1);
    });

    it('waits for the save even when the page has no save button', async () => {
        document.querySelector('.button-save').remove();
        flags.set('pending', true);
        const fetch = respond((url) => url.includes('view=unsaved') ? { success: true, html: warning } : { success: true, html: 'Layout' });
        click(document.querySelector('#nav-2'));
        await flush();
        click(document.querySelector('[data-g-unsaved-save]'));
        await flush();
        expect(fetch).toHaveBeenCalledTimes(1);
        expect(document.querySelector('[data-g-unsaved-save]').disabled).toBe(true);
        flags.set('pending', false);
        flags.emit('update:pending');
        await flush();
        expect(window.location.pathname).toBe('/admin/layout');
    });

    it('lets menu item links through without a warning', async () => {
        flags.set('pending', true);
        document.querySelector('[data-genesis-container]').insertAdjacentHTML('beforeend',
            '<a id="menu-entry" class="menu-item" href="/admin/menu/x" data-genesis-ajaxify>Menu</a>');
        const fetch = respond(() => ({ success: true, html: 'Menu' }));
        click(document.querySelector('#menu-entry'));
        await flush();
        expect(fetch.calls[0].url).toBe(location.origin + '/admin/menu/x');
        expect(window.location.pathname).toBe('/admin/menu/x');
    });
});

describe('back to configurations edge cases', () => {
    const addBack = () => document.querySelector('[data-genesis-container]').insertAdjacentHTML('beforeend',
        '<select id="configuration-selector"><option value="home" selected>Home</option></select><a href="#" class="button-back-to-conf">Back</a>');
    const warning = '<p>Unsaved changes</p><button data-g-unsaved-save>Save</button><button data-g-unsaved-discard>Discard</button>';
    const visitLayout = async () => {
        respond(() => ({ success: true, html: 'Layout' }));
        click(document.querySelector('#nav-2'));
        await flush();
    };

    it('does nothing without the configuration selector or the side navigation', async () => {
        const fetch = respond(() => ({ success: true, html: 'x' }));
        document.querySelector('[data-genesis-container]').insertAdjacentHTML('beforeend', '<a href="#" id="lonely" class="button-back-to-conf">Back</a>');
        const event = click(document.querySelector('#lonely'));
        await flush();
        expect(event.defaultPrevented).toBe(true);
        expect(fetch).not.toHaveBeenCalled();

        addBack();
        document.querySelector('#navbar').remove();
        click(document.querySelectorAll('.button-back-to-conf')[1]);
        await flush();
        expect(fetch).not.toHaveBeenCalled();
    });

    it('does nothing when the remembered tab no longer exists', async () => {
        addBack();
        respond(() => ({ success: true, html: 'Settings' }));
        click(document.querySelector('#nav-3'));
        await flush();
        const fetch = respond(() => ({ success: true, html: 'x' }));
        document.querySelectorAll('#navbar li')[3].remove();
        click(document.querySelector('.button-back-to-conf'));
        await flush();
        expect(fetch).not.toHaveBeenCalled();
    });

    it('asks about unsaved changes and goes back after discarding them', async () => {
        addBack();
        await visitLayout();
        flags.set('pending', true);
        const fetch = respond((url) => url.includes('view=unsaved') ? { success: true, html: warning } : { success: true, html: 'Back' });
        const navbar = document.querySelector('#navbar');
        navbar.setAttribute('aria-hidden', 'true');
        click(document.querySelector('.button-back-to-conf'));
        await flush();
        expect(fetch.calls).toHaveLength(1);
        expect(fetch.calls[0].url).toContain('view=unsaved');

        click(document.querySelector('[data-g-unsaved-discard]'));
        click(document.querySelector('[data-g-unsaved-discard]'));
        await flush();
        expect(flags.get('pending')).toBe(false);
        expect(navbar.getAttribute('aria-hidden')).toBe('false');
        expect(fetch.calls.at(-1).url).toBe(location.origin + '/admin/layout');
    });

    it('saves first and then goes back', async () => {
        addBack();
        await visitLayout();
        flags.set('pending', true);
        const save = vi.fn();
        document.querySelector('.button-save').addEventListener('click', save);
        const fetch = respond((url) => url.includes('view=unsaved') ? { success: true, html: warning } : { success: true, html: 'Back' });
        click(document.querySelector('.button-back-to-conf'));
        await flush();
        click(document.querySelector('[data-g-unsaved-save]'));
        click(document.querySelector('[data-g-unsaved-save]'));
        expect(save).toHaveBeenCalledTimes(1);
        expect(fetch.calls).toHaveLength(1);
        flags.set('pending', false);
        flags.emit('update:pending');
        await flush();
        expect(fetch.calls.at(-1).url).toBe(location.origin + '/admin/layout');
    });

    it('stops at a warning without buttons, and waits for the save without a save button', async () => {
        addBack();
        flags.set('pending', true);
        let fetch = respond(() => ({ success: true, html: '<p>Unsaved</p>' }));
        click(document.querySelector('.button-back-to-conf'));
        await flush();
        expect(fetch).toHaveBeenCalledTimes(1);
        modal.closeAll();
        finishModalAnimations();

        document.querySelector('.button-save').remove();
        fetch = respond((url) => url.includes('view=unsaved') ? { success: true, html: warning } : { success: true, html: 'Back' });
        click(document.querySelector('.button-back-to-conf'));
        await flush();
        click(document.querySelector('[data-g-unsaved-save]'));
        await flush();
        expect(fetch).toHaveBeenCalledTimes(1);
        expect(document.querySelector('[data-g-unsaved-save]').disabled).toBe(true);
    });

    it('points the tab at the first remaining outline after the current one was deleted', async () => {
        document.querySelector('#nav-2').setAttribute('href', '/admin/configurations/blog/layout?style=blog');
        document.querySelector('[data-genesis-container]').insertAdjacentHTML('beforeend',
            '<select id="configuration-selector" data-selectize><option value="blog" selected>Blog</option><option value="home">Home</option></select><a href="#" class="button-back-to-conf">Back</a>');
        respond(() => ({ success: true, html: 'Layout' }));
        click(document.querySelector('#nav-2'));
        await flush();

        const selector = document.querySelector('#configuration-selector');
        const Selectize = (await import('@admin/ui/selectize.js')).default;
        Selectize.initialize([selector]);
        const instance = Selectize.getInstance(selector);
        // The deleted outline is no longer offered.
        delete instance.Options.blog;
        document.body.outlineDeleted = 'blog';
        const fetch = respond(() => ({ success: true, html: 'Back' }));
        click(document.querySelector('.button-back-to-conf'));
        await flush();
        expect(document.body.outlineDeleted).toBeNull();
        expect(fetch.calls.at(-1).url).toBe(location.origin + '/admin/configurations/home/layout?style=home');
    });
});
