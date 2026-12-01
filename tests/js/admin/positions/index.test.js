import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { adminContainer, click, finishModalAnimations, fire, flush, formBody, mockFetch } from '../../helpers.js';

const ajax = (view) => `/administrator/index.php?option=com_genesis&view=${view}&format=json`;

let flags, modal;

const page = () => adminContainer(`
    <a id="reload" href="${ajax('positions')}">Positions</a>
    <button class="button-save" data-save="Positions">Save</button>
    <div id="positions">
        <a class="position-add" href="/positions/add">Add</a>
        <div id="sidebar" class="card">
            <h4><span data-title-editable="Sidebar" data-title-editable-type="title" data-g-config-href="/positions/sidebar/rename">Sidebar</span><i data-title-edit></i></h4>
            <span data-title-editable="sidebar" data-title-editable-type="key" data-g-config-href="/positions/sidebar/key">sidebar</span>
            <a href="#" data-g-config="delete" data-g-config-href="/positions/sidebar/delete">Delete</a>
            <a href="#" data-g-config="duplicate" data-g-config-href="/positions/sidebar/duplicate" data-g-config-method="GET">Copy</a>
            <div data-genesis-position='{"name":"sidebar"}'>
                <ul><li data-pm-data='{"id":"m1","type":"module"}' data-pm-blocktype="module">Module 1 <a class="item-settings" href="#">cog</a></li></ul>
            </div>
            <div data-genesis-positions-assignments><span class="enabler"><input type="hidden" value="0"></span>
                <div class="settings-param-wrapper hide"><input type="hidden" name="a" value="1"><input type="hidden" name="b" value="1"></div></div>
        </div>
    </div>`);

const reloadClicks = () => {
    const clicks = [];
    document.querySelector('#reload').addEventListener('click', (event) => {
        event.preventDefault();
        clicks.push(true);
    });
    return clicks;
};

const contentText = () => Array.from(document.querySelectorAll('.genesis-dialog .genesis-content')).map((node) => node.textContent).join('|');

beforeAll(async () => {
    page();
    await import('@admin/positions/index.js');
    flags = (await import('@admin/utils/flags-state.js')).default;
    modal = (await import('@admin/ui/modal.js')).default;
});

beforeEach(() => {
    modal.closeAll();
    finishModalAnimations();
    page();
    document.body.dispatchEvent(new CustomEvent('statechangeEnd'));
});

describe('position actions', () => {
    it('confirms deletion through the confirmdeletion view before deleting', async () => {
        const clicks = reloadClicks();
        const fetch = mockFetch((url) => url.startsWith(ajax('confirmdeletion'))
            ? { success: true, html: '<button data-g-delete-confirm>Yes</button><button data-g-delete-cancel>No</button>' }
            : { success: true, position: 'sidebar', html: 'Deleted' });

        click(document.querySelector('[data-g-config="delete"]'));
        await flush();
        // The warning view is fetched with GET, so its data travels in the query string.
        expect(fetch.calls[0].url).toBe(ajax('confirmdeletion') + '&page_type=POSITION');
        expect(fetch.calls[0].method).toBe('GET');

        click(document.querySelector('[data-g-delete-confirm]'));
        await flush();
        expect(fetch.calls[1]).toMatchObject({ url: '/positions/sidebar/delete', method: 'POST' });
        expect(clicks).toHaveLength(1);
        expect(document.body.positionDeleted).toBe('sidebar');
        expect(document.querySelector('#g-notifications-container').textContent).toContain('Deleted');
    });

    it('cancels a deletion without calling the delete URL', async () => {
        flags.set('free:to:delete:' + btoa('/positions/sidebar/delete'), false);
        const fetch = mockFetch(() => ({ success: true, html: '<button data-g-delete-confirm>Yes</button><button data-g-delete-cancel>No</button>' }));
        click(document.querySelector('[data-g-config="delete"]'));
        await flush();
        click(document.querySelector('[data-g-delete-cancel]'));
        click(document.querySelector('[data-g-delete-cancel]'));
        await flush();
        expect(fetch.calls).toHaveLength(1);
        expect(flags.get('free:to:delete:' + btoa('/positions/sidebar/delete'))).toBe(false);
    });

    it('runs other actions with their method and shows errors', async () => {
        const fetch = mockFetch(() => ({ success: false, message: 'Cannot duplicate' }));
        click(document.querySelector('[data-g-config="duplicate"]'));
        await flush();
        expect(fetch.calls[0]).toMatchObject({ url: '/positions/sidebar/duplicate', method: 'GET' });
        expect(contentText()).toContain('Cannot duplicate');
    });
});

describe('position renaming', () => {
    const endEdit = (editable, detail) => editable.dispatchEvent(new CustomEvent('genesis:title-edit-end', { bubbles: true, detail }));

    it('sends the title or the key together with the position data and replaces the card', async () => {
        const fetch = mockFetch((url) => url.endsWith('/key') ? { success: true } : ({
            success: true,
            position: '<div id="sidebar"><h4><span data-title-editable="Aside" data-title-editable-type="title" data-g-config-href="/positions/sidebar/rename">Aside</span></h4><div data-genesis-position=\'{"name":"sidebar"}\'></div></div>'
        }));
        const [title, key] = document.querySelectorAll('#sidebar [data-title-editable]');
        title.dispatchEvent(new CustomEvent('genesis:title-edit-start', { bubbles: true }));
        expect(title.style.textOverflow).toBe('inherit');

        endEdit(key, { title: 'aside', original: 'sidebar' });
        await flush();
        expect(fetch.calls[0].url).toBe('/positions/sidebar/key');
        expect(formBody(fetch.calls[0].body).key).toBe('aside');

        endEdit(title, { title: ' Aside ', original: 'Sidebar' });
        await flush();
        expect(fetch.calls[1]).toMatchObject({ url: '/positions/sidebar/rename', method: 'POST' });
        expect(formBody(fetch.calls[1].body)).toEqual({ title: 'Aside', data: '{"name":"sidebar"}' });
        expect(document.querySelector('#sidebar h4').textContent).toBe('Aside');

        // The replaced editable is attached again.
        endEdit(document.querySelector('#sidebar [data-title-editable]'), { title: 'Side', original: 'Aside' });
        await flush();
        expect(fetch.calls).toHaveLength(3);
    });

    it('reverts the title when renaming fails', async () => {
        mockFetch(() => ({ success: false, html: '<p>Duplicate key</p>' }));
        const title = document.querySelector('#sidebar [data-title-editable]');
        endEdit(title, { title: 'X', original: 'Sidebar' });
        await flush();
        expect(title.textContent).toBe('Sidebar');
        expect(contentText()).toContain('Duplicate key');
    });

    it('skips cancelled and unchanged edits', async () => {
        const fetch = mockFetch();
        const title = document.querySelector('#sidebar [data-title-editable]');
        endEdit(title, { title: 'X', original: 'Sidebar', canceled: true });
        endEdit(title, { title: 'Sidebar', original: 'Sidebar' });
        await flush();
        expect(fetch).not.toHaveBeenCalled();
    });
});

describe('position modals', () => {
    it('filters the module picker of "add position" by word prefix', async () => {
        mockFetch(() => ({
            success: true,
            html: `<div class="search"><input type="text"></div>
                <div data-mm-type="mod1" data-mm-filter="latest news">News</div>
                <div data-mm-type="mod2"><span data-mm-filter="login form">Login</span></div>
                <span data-title-editable="">Title</span>`
        }));
        click(document.querySelector('.position-add'));
        await flush();

        const search = document.querySelector('.genesis-dialog .search input');
        search.value = 'form';
        fire(search, 'input');
        expect(document.querySelector('[data-mm-type="mod1"]').classList.contains('hidden')).toBe(true);
        expect(document.querySelector('[data-mm-type="mod2"]').classList.contains('hidden')).toBe(false);

        search.value = '';
        fire(search, 'input');
        expect(document.querySelector('[data-mm-type="mod1"]').classList.contains('hidden')).toBe(false);

        // An emptied modal title falls back to the original title.
        const editable = document.querySelector('.genesis-dialog [data-title-editable]');
        editable.dispatchEvent(new CustomEvent('genesis:title-edit-end', { detail: { title: '  ', original: 'Original' } }));
        expect(editable.textContent).toBe('Original');
        editable.dispatchEvent(new CustomEvent('genesis:title-edit-end', { detail: { title: '', original: '' } }));
        expect(editable.getAttribute('data-title-editable')).toBe('Title');
    });

    it('saves module settings and refreshes the item and the pending state', async () => {
        const Cards = (await import('@admin/positions/cards.js')).default;
        Cards.init();
        const fetch = mockFetch((url) => url === ajax('positions/edit/module')
            ? { success: true, html: '<form method="post" action="/positions/module/save"><input name="title" value="Module 1"><button type="submit">Apply</button></form>' }
            : { success: true, item: { id: 'm1', title: 'Renamed', options: { attributes: { enabled: 0 } } }, html: '<li>Renamed <a class="item-settings" href="#">cog</a></li>' });

        click(document.querySelector('.item-settings'));
        await flush();
        expect(fetch.calls[0].method).toBe('POST');
        expect(formBody(fetch.calls[0].body)).toEqual({ position: 'sidebar', item: '{"id":"m1","type":"module"}' });

        click(document.querySelector('.genesis-dialog button[type="submit"]'));
        await flush();
        expect(fetch.calls[1]).toMatchObject({ url: location.origin + '/positions/module/save', method: 'POST' });
        expect(fetch.calls[1].body).toBe('title=Module%201');

        const item = document.querySelector('[data-pm-data]');
        expect(JSON.parse(item.getAttribute('data-pm-data')).title).toBe('Renamed');
        expect(item.textContent).toContain('Renamed');
        expect(item.classList.contains('g-menu-item-disabled')).toBe(true);
        expect(flags.get('pending')).toBe(true);
        expect(document.querySelector('[data-save="Positions"] .changes-indicator')).not.toBeNull();
    });

    it('reports invalid module settings without saving', async () => {
        const fetch = mockFetch(() => ({ success: true, html: '<form method="post" action="/save"><input name="title" required value=""><button type="submit">Apply</button></form>' }));
        click(document.querySelector('.item-settings'));
        await flush();
        const submit = document.querySelector('.genesis-dialog button[type="submit"]');
        click(submit);
        await flush();
        expect(fetch.calls).toHaveLength(1);
        expect(submit.querySelector('i').className).toContain('fa-exclamation-triangle');
        expect(submit.disabled).toBe(false);
    });

    it('resets the assignments of a position when its toggle changes', () => {
        const toggle = document.querySelector('[data-genesis-positions-assignments] .enabler input');
        toggle.value = '1';
        fire(toggle, 'change');
        const wrapper = document.querySelector('.settings-param-wrapper');
        expect(wrapper.classList.contains('hide')).toBe(false);
        wrapper.querySelectorAll('input').forEach((input) => {
            expect(input.value).toBe('0');
            expect(input.disabled).toBe(true);
        });

        toggle.value = '0';
        fire(toggle, 'change');
        expect(wrapper.classList.contains('hide')).toBe(true);
    });
});

describe('position actions edge cases', () => {
    const deleteKey = 'free:to:delete:' + btoa('/positions/sidebar/delete');

    it('stops at a warning without confirm button', async () => {
        flags.set(deleteKey, false);
        const fetch = mockFetch(() => ({ success: true, html: '<p>Position in use</p>' }));
        click(document.querySelector('[data-g-config="delete"]'));
        await flush();
        expect(contentText()).toContain('Position in use');
        expect(fetch).toHaveBeenCalledTimes(1);
    });

    it('deletes once from a warning without cancel button, even when confirmed twice', async () => {
        flags.set(deleteKey, false);
        reloadClicks();
        const fetch = mockFetch((url) => url.startsWith(ajax('confirmdeletion'))
            ? { success: true, html: '<button data-g-delete-confirm>Yes</button>' }
            : { success: true, title: 'Removed' });
        click(document.querySelector('[data-g-config="delete"]'));
        await flush();
        const confirm = document.querySelector('[data-g-delete-confirm]');
        click(confirm);
        click(confirm);
        await flush();
        expect(fetch.calls.filter((call) => call.url === '/positions/sidebar/delete')).toHaveLength(1);
        // Without a message the default text is shown.
        expect(document.querySelector('#g-notifications-container').textContent).toContain('Action successfully completed.');
        flags.set(deleteKey, false);
    });

    it('shows raw and network failures of an action', async () => {
        mockFetch(() => new Response('Fatal error', { status: 500, headers: { 'content-type': 'text/html' } }));
        click(document.querySelector('[data-g-config="duplicate"]'));
        await flush();
        expect(contentText()).toContain('Fatal error');
        expect(document.querySelector('.genesis-dialog .genesis-content').style.width).toBe('90%');
        modal.closeAll();
        finishModalAnimations();

        mockFetch(() => { throw new TypeError('Failed to fetch'); });
        click(document.querySelector('[data-g-config="duplicate"]'));
        await flush();
        expect(contentText()).toContain('Failed to fetch');
        expect(document.querySelector('.genesis-dialog .genesis-content').style.width).toBe('');
    });

    it('creates a position from a [data-g-create] button', async () => {
        document.querySelector('[data-genesis-container]').insertAdjacentHTML('beforeend',
            '<button data-g-create="position" data-g-config-href="/positions/create">New position</button>');
        const clicks = reloadClicks();
        const fetch = mockFetch(() => ({ success: true, html: 'Created' }));
        click(document.querySelector('[data-g-create]'));
        await flush();
        expect(fetch.calls[0]).toMatchObject({ url: '/positions/create', method: 'POST' });
        expect(clicks).toHaveLength(1);
        expect(document.querySelector('#g-notifications-container').textContent).toContain('Created');
    });

    it('still reports success when there is no positions link to reload', async () => {
        document.querySelector('#reload').remove();
        mockFetch(() => ({ success: true, html: 'Copied' }));
        click(document.querySelector('[data-g-config="duplicate"]'));
        await flush();
        expect(document.querySelector('#g-notifications-container').textContent).toContain('Copied');
    });
});

describe('position renaming edge cases', () => {
    const endEdit = (editable, detail) => editable.dispatchEvent(new CustomEvent('genesis:title-edit-end', { bubbles: true, detail }));

    it('ignores an edit end without details', async () => {
        const fetch = mockFetch();
        document.querySelector('#sidebar [data-title-editable]').dispatchEvent(new CustomEvent('genesis:title-edit-end', { bubbles: true }));
        await flush();
        expect(fetch).not.toHaveBeenCalled();
    });

    it('does not send a rename for an editable outside of a position card', async () => {
        document.querySelector('#positions').insertAdjacentHTML('beforeend',
            '<div id="orphan"><span data-title-editable="Orphan" data-g-config-href="/positions/orphan/rename">Orphan</span></div>');
        document.body.dispatchEvent(new CustomEvent('statechangeEnd'));
        const fetch = mockFetch();
        endEdit(document.querySelector('#orphan [data-title-editable]'), { title: 'New', original: 'Orphan' });
        await flush();
        expect(fetch).not.toHaveBeenCalled();
    });

    it('keeps the card when the response has no position markup and honours the method', async () => {
        const title = document.querySelector('#sidebar [data-title-editable]');
        title.setAttribute('data-g-config-method', 'PUT');
        const fetch = mockFetch(() => ({ success: true, position: '<p>no id here</p>' }));
        endEdit(title, { title: 'Aside', original: 'Sidebar' });
        await flush();
        expect(fetch.calls[0].method).toBe('PUT');
        expect(document.querySelector('#sidebar [data-g-config="delete"]')).not.toBeNull();
        expect(document.querySelector('#sidebar [data-title-edit]').classList.contains('disabled')).toBe(false);
    });

    it('accepts a replacement whose root is the position element', async () => {
        mockFetch(() => ({ success: true, position: '<div id="sidebar"><span data-title-editable="Aside">Aside</span><div data-genesis-position=\'{"name":"sidebar"}\'></div></div>' }));
        endEdit(document.querySelector('#sidebar [data-title-editable]'), { title: 'Aside', original: 'Sidebar' });
        await flush();
        expect(document.querySelector('#sidebar').textContent.trim()).toBe('Aside');
    });
});

describe('position modals edge cases', () => {
    it('lets the overlay close a modal that failed to load', async () => {
        mockFetch(() => ({ success: false, html: 'No access' }));
        click(document.querySelector('.position-add'));
        await flush();
        expect(contentText()).toContain('No access');
        click(document.querySelector('.genesis-dialog .genesis-overlay'));
        finishModalAnimations();
        expect(document.querySelectorAll('.genesis-dialog')).toHaveLength(0);

        mockFetch(() => ({ success: false, html: 'No settings' }));
        click(document.querySelector('.item-settings'));
        await flush();
        expect(contentText()).toContain('No settings');
        click(document.querySelector('.genesis-dialog .genesis-overlay'));
        finishModalAnimations();
        expect(document.querySelectorAll('.genesis-dialog')).toHaveLength(0);
    });

    it('refreshes the URL template preview and skips filtering without a search field', async () => {
        const input = vi.fn();
        document.body.addEventListener('input', input);
        mockFetch(() => ({ success: true, html: '<input class="g-urltemplate" value="/{{ id }}"><div data-mm-type="m" data-mm-filter="menu">Menu</div>' }));
        click(document.querySelector('.position-add'));
        await flush();
        document.body.removeEventListener('input', input);
        expect(input).toHaveBeenCalledTimes(1);
        expect(input.mock.calls[0][0].target.classList.contains('g-urltemplate')).toBe(true);
    });

    it('ignores the settings cog outside of a position item', async () => {
        document.querySelector('#positions').insertAdjacentHTML('beforeend', '<a class="item-settings" id="stray" href="#">cog</a>');
        const fetch = mockFetch();
        const event = click(document.querySelector('#stray'));
        await flush();
        expect(event.defaultPrevented).toBe(true);
        expect(fetch).not.toHaveBeenCalled();
    });

    it('shows settings without a form as they are', async () => {
        const fetch = mockFetch(() => ({ success: true, html: '<p>This module has no settings.</p>' }));
        click(document.querySelector('.item-settings'));
        await flush();
        expect(contentText()).toContain('This module has no settings.');
        expect(fetch).toHaveBeenCalledTimes(1);
    });

    it('applies and saves, keeping the item markup when the response has none', async () => {
        const save = vi.fn((event) => event.preventDefault());
        document.querySelector('.button-save').addEventListener('click', save);
        const fetch = mockFetch((url) => url === ajax('positions/edit/module')
            ? { success: true, html: '<form method="post" action="/positions/module/save"><input name="title" value="M"><button data-apply-and-save>Apply and save</button></form>' }
            : { success: true, item: { id: 'm1', enabled: 1 } });
        click(document.querySelector('.item-settings'));
        await flush();
        click(document.querySelector('[data-apply-and-save]'));
        await flush();
        expect(fetch.calls[1].url).toBe(location.origin + '/positions/module/save');
        expect(save).toHaveBeenCalledTimes(1);
        const item = document.querySelector('[data-pm-data]');
        expect(item.textContent).toContain('Module 1');
        expect(item.classList.contains('g-menu-item-disabled')).toBe(false);
    });

    it('applies and saves on a page without a save button', async () => {
        document.querySelector('.button-save').remove();
        mockFetch((url) => url === ajax('positions/edit/module')
            ? { success: true, html: '<form method="post" action="/positions/module/save"><button data-apply-and-save>Apply and save</button></form>' }
            : { success: true, item: { id: 'm1', options: { attributes: { enabled: '0' } } } });
        click(document.querySelector('.item-settings'));
        await flush();
        click(document.querySelector('[data-apply-and-save]'));
        await flush();
        expect(document.querySelector('[data-pm-data]').classList.contains('g-menu-item-disabled')).toBe(true);
        expect(document.querySelector('#g-notifications-container')).not.toBeNull();
    });

    it('shows the error when module settings cannot be saved', async () => {
        mockFetch((url) => url === ajax('positions/edit/module')
            ? { success: true, html: '<form method="post" action="/positions/module/save"><button type="submit">Apply</button></form>' }
            : { success: false, message: 'Save failed' });
        click(document.querySelector('.item-settings'));
        await flush();
        const submit = document.querySelector('.genesis-dialog button[type="submit"]');
        click(submit);
        await flush();
        expect(contentText()).toContain('Save failed');
        expect(submit.disabled).toBe(false);
        expect(document.querySelector('[data-pm-data]').getAttribute('data-pm-data')).toBe('{"id":"m1","type":"module"}');
    });

    it('ignores assignment toggles outside of a card', () => {
        document.querySelector('[data-genesis-container]').insertAdjacentHTML('beforeend',
            '<div data-genesis-positions-assignments id="loose"><input type="hidden" value="1"></div>');
        const toggle = document.querySelector('#loose input');
        fire(toggle, 'change');
        expect(toggle.value).toBe('1');
        expect(toggle.disabled).toBe(false);
    });
});
