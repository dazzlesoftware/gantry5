import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { adminContainer, click, finishModalAnimations, fire, flush, formBody, mockFetch } from '../helpers.js';

// platforms/common/application/main.js is the administrator entry point: it
// wires the save button, editable titles, quick AJAX actions and the admin
// theme toggle, and publishes window.Genesis.
let Genesis, flags, modal;

const translations = {
    GENESIS_PLATFORM_JS_SAVE_SUCCESS: '{{type}} {{verb}} been saved.{{extras}}',
    GENESIS_PLATFORM_SAVED: 'saved',
    GENESIS_PLATFORM_LAST_SAVED: 'Last saved',
    GENESIS_PLATFORM_JS_NO_SAVE_DETECTED: 'Unsaved changes',
    GENESIS_PLATFORM_JS_REVIEW_FIELDS: 'Review the fields',
    GENESIS_PLATFORM_JS_INVALID_FIELDS: 'Invalid fields',
    GENESIS_PLATFORM_JS_CSS_COMPILED: 'CSS compiled'
};

const notifications = () => (document.querySelector('#g-notifications-container') || { textContent: '' }).textContent;
const dialogs = () => Array.from(document.querySelectorAll('.genesis-dialog .genesis-content')).map((node) => node.textContent).join('|');

beforeAll(async () => {
    window.GenesisTranslate = (key) => translations[key] || key;
    adminContainer();
    Genesis = (await import('@admin/main.js')).default;
    flags = (await import('@admin/utils/flags-state.js')).default;
    modal = (await import('@admin/ui/modal.js')).default;
});

beforeEach(() => {
    modal.closeAll();
    finishModalAnimations();
    flags.set('pending', false);
    window.history.replaceState({}, '', '/administrator/index.php?option=com_genesis&view=configurations/default/settings');
});

describe('window.Genesis', () => {
    it('publishes the administrator modules', () => {
        expect(window.Genesis).toBe(Genesis);
        expect(Object.keys(Genesis)).toEqual(['lm', 'mm', 'assingments', 'ui', 'styles', 'dom', 'domready', 'particles', 'zen', 'atoms', 'tips']);
        expect(typeof Genesis.ui.modal.open).toBe('function');
        expect(typeof Genesis.tips.reload).toBe('function');
        expect(Genesis.zen('span.a').hasClass('a')).toBe(true);
    });

    it('warns before leaving the page with pending changes', () => {
        expect(window.onbeforeunload()).toBeUndefined();
        flags.set('pending', true);
        expect(window.onbeforeunload()).toBe('Unsaved changes');
    });
});

describe('save button', () => {
    const settingsForm = (fields) => adminContainer(`
        <form method="post">
            <button type="submit" class="button-save" data-save="Settings"><span>Save</span></button>
            <div class="card settings-block"><h4>Block</h4>${fields}</div>
        </form>
        <button class="button-save other" data-save="Settings"><span>Save</span></button>`);

    it('posts the enabled fields of the form to the current page URL', async () => {
        settingsForm(`
            <div class="settings-param"><input type="checkbox" checked><span class="settings-param-title">A</span><input name="settings[a]" value="1"></div>
            <div class="settings-param"><input type="checkbox"><input name="settings[b]" value="skipped"></div>
            <input name="settings[c]" value="disabled" disabled>
            <input type="radio" name="settings[d]" value="x"><input type="radio" name="settings[d]" value="y" checked>
            <input name="settings[e]" value="target" data-override-target="#override"><input type="checkbox" id="override" checked>`);
        window.history.replaceState({}, '', '/administrator/index.php?option=com_genesis&view=configurations/default/settings#');
        const fetch = mockFetch(() => ({ success: true }));
        const updates = vi.fn();
        document.body.addEventListener('updateOriginalFields', updates, { once: true });
        flags.set('pending', true);

        click(document.querySelector('.button-save'));
        // Every save button is disabled and spinning while the request runs.
        document.querySelectorAll('.button-save').forEach((button) => {
            expect(button.disabled).toBe(true);
            expect(button.querySelector('i').className).toContain('fa-spinner');
        });
        await flush();

        expect(fetch.calls[0].method).toBe('POST');
        expect(fetch.calls[0].url).toBe(location.origin + '/administrator/index.php?option=com_genesis&view=configurations/default/settings');
        expect(formBody(fetch.calls[0].body)).toEqual({ 'settings[a]': '1', 'settings[d]': 'y', 'settings[e]': 'target' });
        expect(updates).toHaveBeenCalledTimes(1);
        expect(notifications()).toContain('Settings have been saved.');
        expect(notifications()).toContain('Settings saved');
        expect(flags.get('pending')).toBe(false);
        document.querySelectorAll('.button-save').forEach((button) => {
            expect(button.disabled).toBe(false);
            expect(button.querySelector('i')).toBeNull();
        });
    });

    it('rejects invalid fields, marks them and lists their labels', async () => {
        settingsForm(`<div class="settings-param"><span class="settings-param-title">Email</span><input name="settings[email]" type="email" value="nope"></div>`);
        const fetch = mockFetch();
        click(document.querySelector('.button-save'));
        await flush();

        expect(fetch).not.toHaveBeenCalled();
        const input = document.querySelector('[name="settings[email]"]');
        expect(input.classList.contains('field-invalid')).toBe(true);
        expect(input.getAttribute('aria-invalid')).toBe('true');
        expect(document.activeElement).toBe(input);
        expect(notifications()).toContain('Review the fields');
        expect(notifications()).toContain('Email');
        expect(document.querySelector('.button-save i').className).toContain('fa-exclamation-triangle');
        expect(document.querySelector('.button-save').disabled).toBe(false);

        fire(input, 'input');
        expect(input.classList.contains('field-invalid')).toBe(false);
    });

    it('shows the server message when saving fails', async () => {
        settingsForm('<input name="settings[a]" value="1">');
        mockFetch(() => ({ success: false, message: 'Permission denied' }));
        click(document.querySelector('.button-save'));
        await flush();
        expect(dialogs()).toContain('Permission denied');
        expect(document.querySelector('.button-save').disabled).toBe(false);
    });

    it('ignores clicks while a save is running', async () => {
        settingsForm('<input name="settings[a]" value="1">');
        const fetch = mockFetch(() => new Promise(() => {}));
        click(document.querySelector('.button-save'));
        click(document.querySelector('.button-save.other'));
        await flush();
        expect(fetch).toHaveBeenCalledTimes(1);
    });

    it('warns with the compiler output on the styles page', async () => {
        settingsForm('<input name="settings[a]" value="1"><div id="styles"></div>');
        mockFetch(() => ({ success: true, warning: true, title: 'SCSS warning', html: 'Unknown variable' }));
        click(document.querySelector('.button-save'));
        await flush();
        expect(document.querySelector('.g-notifications-theme-warning')).not.toBeNull();
        expect(notifications()).toContain('SCSS warning');
        expect(notifications()).toContain('Unknown variable');
    });

    it('serializes positions on the positions page', async () => {
        adminContainer(`<button class="button-save" data-save="Positions">Save</button>
            <div id="positions"><div data-genesis-position='{"name":"footer"}'><ul><li data-pm-data='{"id":"m"}'>m</li></ul></div></div>`);
        const fetch = mockFetch(() => ({ success: true }));
        click(document.querySelector('.button-save'));
        await flush();
        expect(JSON.parse(formBody(fetch.calls[0].body).positions)).toEqual([{ name: 'footer', modules: [{ id: 'm' }] }]);
        expect(notifications()).toContain('Positions have been saved.');
    });

    it('posts the menu editor state to the menu form action', async () => {
        adminContainer(`<form action="/menu/save"><button class="button-save" data-save="Menu">Save</button>
            <select class="menu-select-wrap"><option value="mainmenu" selected>Main</option></select><div data-mm-id="x"></div></form>`);
        const { menumanager } = Genesis.mm;
        Object.assign(menumanager, { settings: { title: 'Main' }, ordering: { '': ['home'] }, items: { home: { id: 'home' } } });
        const fetch = mockFetch(() => ({ success: true }));
        click(document.querySelector('.button-save'));
        await flush();
        expect(fetch.calls[0].url).toBe('/menu/save');
        expect(formBody(fetch.calls[0].body)).toEqual({
            menutype: 'mainmenu',
            settings: '{"title":"Main"}',
            ordering: '{"":["home"]}',
            items: '{"home":{"id":"home"}}'
        });
        expect(notifications()).toContain('Menu has been saved.');
    });

    it('posts the menu editor state to the current page when the menu form has no action', async () => {
        adminContainer(`<form><button class="button-save" data-save="Menu">Save</button>
            <select class="menu-select-wrap"><option value="mainmenu" selected>Main</option></select><div data-mm-id="x"></div></form>`);
        const { menumanager } = Genesis.mm;
        Object.assign(menumanager, { settings: {}, ordering: {}, items: {} });
        const fetch = mockFetch(() => ({ success: true }));
        window.GENESIS_AJAX_SUFFIX = '&format=json';
        try {
            click(document.querySelector('.button-save'));
            await flush();
        } finally {
            window.GENESIS_AJAX_SUFFIX = '';
        }
        expect(fetch.calls[0].url).toBe(window.location.href + '&format=json');
        expect(fetch.calls[0].url).not.toContain('null');
        expect(notifications()).toContain('Menu has been saved.');
    });

    it('shows when the page was last saved in the save tooltip', async () => {
        settingsForm('<input name="settings[a]" value="1">');
        mockFetch(() => ({ success: true }));
        const save = document.querySelector('.button-save');
        fire(save, 'mouseover');
        expect(save.hasAttribute('data-tip')).toBe(false);

        click(save);
        await flush();
        fire(save, 'mouseover');
        expect(save.getAttribute('data-tip')).toBe('Last saved: just now');
        expect(save.getAttribute('data-title')).toBe('Last saved: just now');
    });
});

describe('editable titles', () => {
    const titlePage = () => adminContainer(`<h4><span class="title" data-title-editable="Old title">  Old title </span>
        <i class="fa fa-pencil" data-title-edit tabindex="0"></i></h4>`);
    const parts = () => ({ title: document.querySelector('[data-title-editable]'), edit: document.querySelector('[data-title-edit]') });
    const record = (name) => {
        const events = [];
        document.body.addEventListener(name, (event) => events.push(event.detail));
        return events;
    };

    it('starts editing with the trimmed title', () => {
        titlePage();
        const starts = record('genesis:title-edit-start');
        click(parts().edit);
        expect(parts().title.getAttribute('contenteditable')).toBe('true');
        expect(parts().title.textContent).toBe('Old title');
        expect(document.activeElement).toBe(parts().title);
        expect(starts.at(-1)).toEqual({ title: 'Old title' });
    });

    it('starts editing from the keyboard and not when disabled', () => {
        titlePage();
        const starts = record('genesis:title-edit-start');
        const event = fire(parts().edit, 'keydown', { keyCode: 13 }, KeyboardEvent);
        expect(event.defaultPrevented).toBe(true);
        expect(starts).toHaveLength(1);

        parts().title.removeAttribute('contenteditable');
        parts().edit.classList.add('disabled');
        click(parts().edit);
        expect(parts().title.hasAttribute('contenteditable')).toBe(false);
    });

    it('commits with Enter and reports the new and the original title', () => {
        titlePage();
        const exits = record('genesis:title-edit-exit');
        const ends = record('genesis:title-edit-end');
        click(parts().edit);
        parts().title.textContent = ' New title ';
        fire(parts().title, 'keydown', { keyCode: 13 }, KeyboardEvent);

        expect(parts().title.hasAttribute('contenteditable')).toBe(false);
        // blur() runs first and stores the committed title.
        expect(exits.at(-1)).toEqual({ title: 'New title', key: 'enter' });
        expect(parts().title.getAttribute('data-title-editable')).toBe('New title');
        // Regression: the original title and the cancel state used to be stored on a
        // throwaway dom() wrapper, so "original" was always undefined here.
        expect(ends.at(-1)).toEqual({ title: 'New title', original: 'Old title', canceled: false });
    });

    it('restores the original title when editing is cancelled with Escape', () => {
        titlePage();
        const exits = record('genesis:title-edit-exit');
        const ends = record('genesis:title-edit-end');
        click(parts().edit);
        parts().title.textContent = 'Typed but cancelled';
        fire(parts().title, 'keydown', { keyCode: 27 }, KeyboardEvent);

        expect(parts().title.textContent).toBe('Old title');
        expect(exits.at(-1)).toEqual({ title: 'Old title', key: 'esc' });
        expect(ends.at(-1)).toEqual({ title: 'Old title', original: 'Old title', canceled: true });
    });

    it('lets other keys through', () => {
        titlePage();
        click(parts().edit);
        const event = fire(parts().title, 'keydown', { keyCode: 65 }, KeyboardEvent);
        expect(event.defaultPrevented).toBe(false);
        expect(parts().title.getAttribute('contenteditable')).toBe('true');
    });
});

describe('page wiring', () => {
    it('runs quick AJAX actions with their method and reports the result', async () => {
        adminContainer('<a href="/cache/clear" data-ajax-action data-ajax-action-method="get"><i class="fa fa-trash"></i> Clear</a><span id="spin"></span>');
        const fetch = mockFetch(() => ({ success: true, title: 'Cache', html: 'Cache cleared' }));
        click(document.querySelector('[data-ajax-action]'));
        expect(document.querySelector('[data-ajax-action] i').className).toContain('fa-spinner');
        await flush();
        expect(fetch.calls[0]).toMatchObject({ url: location.origin + '/cache/clear', method: 'GET' });
        expect(notifications()).toContain('Cache cleared');
        expect(document.querySelector('[data-ajax-action] i').className).toBe('fa fa-trash');
    });

    it('shows a failed quick action in a modal', async () => {
        adminContainer('<button data-ajax-action="/compile" data-ajax-action-indicator="#spin">Go</button><span id="spin">x</span>');
        const fetch = mockFetch(() => ({ success: false, html: '<p>Compile error</p>' }));
        click(document.querySelector('[data-ajax-action]'));
        await flush();
        expect(fetch.calls[0]).toMatchObject({ url: '/compile', method: 'POST' });
        expect(dialogs()).toContain('Compile error');
        expect(document.querySelector('#spin i')).toBeNull();
    });

    it('adds the encoded return URL to platform settings links', () => {
        adminContainer('<a href="/administrator/index.php?option=com_config" data-settings-key="return">Settings</a>');
        const link = document.querySelector('[data-settings-key]');
        link.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
        const url = new URL(link.href);
        expect(url.searchParams.get('option')).toBe('com_config');
        expect(atob(url.searchParams.get('return'))).toBe('index.php?option=com_genesis&view=configurations/default/settings');
    });

    it('closes notices with [data-g-close]', () => {
        adminContainer('<div class="notice"><p>Hello</p><a href="#" data-g-close=".notice">x</a></div><a href="#" id="self" data-g-close>self</a>');
        click(document.querySelector('.notice [data-g-close]'));
        expect(document.querySelector('.notice')).toBeNull();
        click(document.querySelector('#self'));
        expect(document.querySelector('#self')).toBeNull();
    });

    it('switches and remembers the admin colour mode', () => {
        adminContainer(`<div data-g-admin-theme><span class="enabler" aria-checked="false"><input type="hidden" name="admin_color_mode" value="0"></span><i class="fa fa-moon"></i></div>`);
        const input = document.querySelector('[name="admin_color_mode"]');
        input.value = '1';
        fire(input, 'change');

        expect(document.querySelector('[data-genesis-container]').classList.contains('genesis-dark-mode')).toBe(true);
        expect(document.body.classList.contains('genesis-dark-mode')).toBe(true);
        expect(document.documentElement.style.colorScheme).toBe('dark');
        expect(document.querySelector('.enabler').getAttribute('aria-checked')).toBe('true');
        expect(document.querySelector('[data-g-admin-theme] .fa').classList.contains('fa-sun')).toBe(true);
        expect(window.localStorage.getItem('genesis-admin-color-mode')).toBe('dark');

        input.value = '0';
        fire(input, 'change');
        expect(document.body.classList.contains('genesis-dark-mode')).toBe(false);
        expect(window.localStorage.getItem('genesis-admin-color-mode')).toBe('light');
    });

    it('opens a generic popover built from the hidden content', () => {
        adminContainer('<a href="#" data-g-popover data-g-popover-style="extras"><span data-popover-content hidden><li>One</li></span>Menu</a>');
        const trigger = document.querySelector('[data-g-popover]');
        click(trigger);
        const popover = document.querySelector('.genesis-popover');
        expect(popover).not.toBeNull();
        expect(popover.textContent).toContain('One');
    });
});

describe('save button edge cases', () => {
    it('reports invalid fields by aria-label or name when they have no label', async () => {
        adminContainer(`<form><button type="submit" class="button-save" data-save="Settings">Save</button>
            <input name="settings[site]" type="url" aria-label="Website" value="not a url">
            <div class="settings-param"><span class="settings-param-title">  </span><input name="settings[mail]" type="email" value="nope"></div>
            <input name="settings[n]" type="number" min="5" value="1"></form>`);
        const fetch = mockFetch();
        click(document.querySelector('.button-save'));
        await flush();
        expect(fetch).not.toHaveBeenCalled();
        // The empty label falls back to the field name; aria-label wins over the name.
        expect(notifications()).toContain('Website, settings[mail], settings[n]');
        expect(document.querySelectorAll('[aria-invalid="true"]')).toHaveLength(3);
    });

    it('posts nothing from a save button that is not a form submit button', async () => {
        adminContainer(`<form><a href="#" class="button-save" data-save="Layout">Save</a><input name="settings[a]" value="1"></form>`);
        const fetch = mockFetch(() => ({ success: true }));
        click(document.querySelector('.button-save'));
        await flush();
        expect(formBody(fetch.calls[0].body)).toEqual({});
        // A type that does not end in "s" reads "has been saved".
        expect(notifications()).toContain('Layout has been saved.');
    });

    it('opens the raw response in a wide modal when the server does not answer JSON', async () => {
        adminContainer(`<form><button type="submit" class="button-save" data-save="Settings">Save</button></form>`);
        mockFetch(() => new Response('<b>Fatal error</b> in file.php', { status: 500, headers: { 'content-type': 'text/html' } }));
        click(document.querySelector('.button-save'));
        await flush();
        expect(dialogs()).toContain('Fatal error in file.php');
        expect(document.querySelector('.genesis-dialog .genesis-content').style.width).toBe('90%');
    });

    it('keeps the default modal width for a server message', async () => {
        adminContainer(`<form><button type="submit" class="button-save" data-save="Settings">Save</button></form>`);
        mockFetch(() => ({ success: false, message: 'Denied' }));
        click(document.querySelector('.button-save'));
        await flush();
        expect(dialogs()).toContain('Denied');
        expect(document.querySelector('.genesis-dialog .genesis-content').style.width).toBe('');
    });

    it('mentions the compiled CSS on the styles page when there is no warning', async () => {
        adminContainer(`<form><button type="submit" class="button-save" data-save="Styles">Save</button><div id="styles"></div></form>`);
        mockFetch(() => ({ success: true }));
        click(document.querySelector('.button-save'));
        await flush();
        expect(document.querySelector('.g-notifications-theme-success')).not.toBeNull();
        expect(notifications()).toContain('Styles have been saved.CSS compiled');
    });

    it('formats the last saved time relative to now', () => {
        adminContainer(`<form><button type="submit" class="button-save" data-save="Settings">Save</button></form>`);
        const save = document.querySelector('.button-save');
        vi.useFakeTimers({ toFake: ['Date'] });
        vi.setSystemTime(new Date('2026-06-01T12:00:00Z'));
        const tip = (secondsAgo) => {
            save.gLastSaved = new Date(Date.now() - secondsAgo * 1000);
            fire(save, 'mouseover');
            return save.getAttribute('data-tip').replace('Last saved: ', '');
        };
        expect(tip(30)).toBe('30 seconds ago');
        expect(tip(120)).toBe('2 minutes ago');
        expect(tip(3600 * 5)).toBe('5 hours ago');
        expect(tip(86400 + 10)).toBe('yesterday');
        expect(tip(86400 * 3)).toBe('3 days ago');
        expect(tip(86400 * 14)).toBe('2 weeks ago');
        expect(tip(86400 * 61)).toBe('2 months ago');
        expect(tip(86400 * 365 * 2)).toBe('2 years ago');
        expect(tip(-30)).toBe('30 seconds from now');
        expect(tip(-120)).toBe('2 minutes from now');
        expect(tip(-3 * 3600)).toBe('3 hours from now');
        expect(tip(-86400 - 10)).toBe('tomorrow');
        expect(tip(-86400 * 3)).toBe('3 days from now');
        expect(tip(-86400 * 14)).toBe('2 weeks from now');
        expect(tip(-86400 * 61)).toBe('2 months from now');
        expect(tip(-86400 * 365 * 2)).toBe('2 years from now');
        // A single unit is not pluralised.
        expect(tip(60)).toBe('1 minute ago');
    });
});

describe('editable title lookup', () => {
    const captureErrors = () => {
        const errors = [];
        const onError = (event) => errors.push(event.error || event.message);
        window.addEventListener('error', onError);
        return { errors, stop: () => window.removeEventListener('error', onError) };
    };

    it('finds the title nested in a following sibling when the pencil comes first', () => {
        // Regression: previousSiblings() returns null when there is no previous
        // sibling, and the lookup crashed with a TypeError instead of moving on.
        adminContainer(`<h4><i data-title-edit tabindex="0"></i><a href="#"><span data-title-editable="Item">Item</span></a></h4>`);
        const capture = captureErrors();
        click(document.querySelector('[data-title-edit]'));
        capture.stop();
        expect(capture.errors).toEqual([]);
        expect(document.querySelector('[data-title-editable]').getAttribute('contenteditable')).toBe('true');
    });

    it('finds the title nested in a previous sibling', () => {
        adminContainer(`<li><a href="#"><span data-title-editable="Item">Item</span></a><i class="trash"></i><i data-title-edit></i></li>`);
        click(document.querySelector('[data-title-edit]'));
        expect(document.querySelector('[data-title-editable]').getAttribute('contenteditable')).toBe('true');
    });

    it('does nothing when there is no editable title next to the pencil', () => {
        adminContainer(`<h2><span class="title">New layout</span><i data-title-edit></i></h2><h3><i data-title-edit id="alone"></i></h3>`);
        const capture = captureErrors();
        const starts = vi.fn();
        document.body.addEventListener('genesis:title-edit-start', starts);
        click(document.querySelector('h2 [data-title-edit]'));
        click(document.querySelector('#alone'));
        capture.stop();
        document.body.removeEventListener('genesis:title-edit-start', starts);
        expect(capture.errors).toEqual([]);
        expect(starts).not.toHaveBeenCalled();
        expect(document.querySelector('[contenteditable]')).toBeNull();
    });

    it('starts editing with the Space key reported through event.which', () => {
        adminContainer(`<h4><span data-title-editable="T">T</span><i data-title-edit tabindex="0"></i></h4>`);
        const event = fire(document.querySelector('[data-title-edit]'), 'keydown', { which: 32 }, KeyboardEvent);
        expect(event.defaultPrevented).toBe(true);
        expect(document.querySelector('[data-title-editable]').getAttribute('contenteditable')).toBe('true');

        const other = fire(document.querySelector('[data-title-edit]'), 'keydown', { which: 65 }, KeyboardEvent);
        expect(other.defaultPrevented).toBe(false);
    });

    it('does not restore anything on Escape when editing never started', () => {
        adminContainer(`<h4><span data-title-editable="T" contenteditable="true">Changed</span></h4>`);
        const title = document.querySelector('[data-title-editable]');
        fire(title, 'keydown', { keyCode: 27 }, KeyboardEvent);
        expect(title.textContent).toBe('Changed');
        expect(title.hasAttribute('contenteditable')).toBe(false);
    });
});

describe('page wiring edge cases', () => {
    it('ignores quick actions without a target URL', async () => {
        adminContainer('<button data-ajax-action>Go</button>');
        const fetch = mockFetch();
        const event = click(document.querySelector('[data-ajax-action]'));
        await flush();
        expect(event.defaultPrevented).toBe(true);
        expect(fetch).not.toHaveBeenCalled();
    });

    it('warns with a default message and shows raw failures in a wide modal', async () => {
        adminContainer('<a href="/a" data-ajax-action id="a">A</a><a href="/b" data-ajax-action id="b">B</a><a href="/c" data-ajax-action id="c">C</a>');
        mockFetch((url) => {
            if (url.endsWith('/a')) return { success: true, warning: true };
            if (url.endsWith('/b')) return new Response('Server exploded', { status: 500, headers: { 'content-type': 'text/plain' } });
            return { success: false, message: 'Not allowed' };
        });
        click(document.querySelector('#a'));
        await flush();
        expect(document.querySelector('.g-notifications-theme-warning')).not.toBeNull();
        expect(notifications()).toContain('Action successfully completed.');

        click(document.querySelector('#b'));
        await flush();
        expect(dialogs()).toContain('Server exploded');
        expect(document.querySelector('.genesis-dialog .genesis-content').style.width).toBe('90%');
        modal.closeAll();
        finishModalAnimations();

        click(document.querySelector('#c'));
        await flush();
        expect(dialogs()).toContain('Not allowed');
        expect(document.querySelector('.genesis-dialog .genesis-content').style.width).toBe('');
    });

    it('closes the extras popover before running an action from it', async () => {
        adminContainer(`<ul><li data-g-extras data-g-popover data-g-popover-style="extras" aria-expanded="false"><a href="#">Extras</a>
            <ul data-popover-content class="hidden"><li><a href="/clear" data-ajax-action data-ajax-action-indicator="li[data-g-extras]">Clear</a></li></ul></li></ul>`);
        mockFetch(() => ({ success: true }));
        click(document.querySelector('[data-g-extras] > a'));
        const popover = document.querySelector('.genesis-popover');
        expect(popover).not.toBeNull();
        click(popover.querySelector('[data-ajax-action]'));
        await flush();
        expect(document.querySelector('.genesis-popover')).toBeNull();
        expect(document.querySelector('[data-g-extras]').getAttribute('aria-expanded')).toBe('false');
    });

    it('focuses the toggle inside a generic popover trigger and reflects its state', () => {
        adminContainer(`<a href="#" data-g-popover data-g-popover-width="300"><span class="enabler" tabindex="0"></span><span data-popover-content hidden><li>One</li></span></a>`);
        const trigger = document.querySelector('[data-g-popover]');
        click(trigger);
        expect(trigger.getAttribute('aria-expanded')).toBe('true');
        expect(document.activeElement).toBe(trigger.querySelector('.enabler'));
        // The popover owns the trigger once created: clicking it again closes it.
        click(trigger);
        expect(document.querySelector('.genesis-popover')).toBeNull();
        expect(trigger.getAttribute('aria-expanded')).toBe('false');
    });

    it('sets the open state on the child that opens the popover, keeping the list item a list item', () => {
        adminContainer(`<ul><li data-g-extras data-g-popover data-g-popover-style="extras"><a href="#" aria-haspopup="true" aria-expanded="false">Extras</a>
            <ul data-popover-content class="hidden"><li>One</li></ul></li></ul>`);
        const item = document.querySelector('[data-g-extras]');
        const link = item.querySelector('a');
        click(link);
        expect(document.querySelector('.genesis-popover')).not.toBeNull();
        expect(link.getAttribute('aria-expanded')).toBe('true');
        expect(item.hasAttribute('aria-expanded')).toBe(false);
        click(link);
        expect(link.getAttribute('aria-expanded')).toBe('false');
        expect(item.hasAttribute('aria-expanded')).toBe(false);
    });

    it('opens popover triggers with role="button" with Enter and Space', () => {
        adminContainer(`<div class="button" data-g-popover role="button" tabindex="0" aria-haspopup="true" aria-expanded="false"><span>Clear</span>
            <ul data-popover-content class="hidden"><li><a href="#">Full Layout</a></li></ul></div>`);
        const trigger = document.querySelector('[data-g-popover]');
        const keydown = (target, key) => {
            const event = new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true });
            target.dispatchEvent(event);
            return event;
        };

        expect(keydown(trigger, 'a').defaultPrevented).toBe(false);
        expect(keydown(trigger.querySelector('span'), 'Enter').defaultPrevented).toBe(false);
        expect(document.querySelector('.genesis-popover')).toBeNull();

        expect(keydown(trigger, 'Enter').defaultPrevented).toBe(true);
        expect(document.querySelector('.genesis-popover')).not.toBeNull();
        expect(trigger.getAttribute('aria-expanded')).toBe('true');

        expect(keydown(trigger, ' ').defaultPrevented).toBe(true);
        expect(trigger.getAttribute('aria-expanded')).toBe('false');
    });

    it('builds a generic popover from content placed next to the trigger', () => {
        adminContainer(`<div><a href="#" data-g-popover>More</a><ul data-popover-content hidden><li>Sibling item</li></ul></div>`);
        click(document.querySelector('[data-g-popover]'));
        expect(document.querySelector('.genesis-popover').textContent).toContain('Sibling item');
    });

    it('keeps absolute settings links absolute and does not rewrite links without a key', () => {
        window.history.replaceState({}, '', '/wp-admin/admin.php?page=genesis');
        adminContainer('<a href="https://example.test/wp-admin/options.php?x=1" data-settings-key="ret">A</a><a href="/plain" data-settings-key="">B</a>');
        const [absolute, plain] = document.querySelectorAll('[data-settings-key]');
        absolute.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
        plain.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
        expect(absolute.getAttribute('href').startsWith('https://example.test/wp-admin/options.php?x=1&ret=')).toBe(true);
        expect(atob(new URL(absolute.href).searchParams.get('ret'))).toBe('?page=genesis');
        expect(plain.getAttribute('href')).toBe('/plain');
    });

    it('does not re-apply the admin theme on extras clicks when the page has no theme toggle', async () => {
        adminContainer('<button data-g-extras>Extras</button>');
        document.body.classList.add('genesis-dark-mode');
        click(document.querySelector('[data-g-extras]'));
        await flush();
        expect(document.body.classList.contains('genesis-dark-mode')).toBe(true);
        document.body.classList.remove('genesis-dark-mode');
    });
});
