import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { adminContainer, click, finishModalAnimations, fire, flush, formBody, mockFetch } from '../../helpers.js';

const AJAX = '/administrator/index.php?option=com_genesis&view=%s&format=json';
const ajax = (view) => AJAX.replace('%s', view);

let flags;

const outlineCard = (id, title) => `
    <li class="g-outline">
        <div class="card">
            <h4><span data-title-editable="${title}" data-g-config-href="/outline/${id}/rename" class="g-title">${title}</span>
                <i data-title-edit class="fa fa-pencil"></i><span>${id}</span></h4>
            <div class="outline-actions"><a href="#" data-g-config="delete" data-g-config-href="/outline/${id}/delete" data-g-config-href-confirm="/outline/${id}/delete/confirm">Delete</a>
                <a href="#" data-g-config="duplicate" data-g-config-href="/outline/${id}/duplicate" data-g-config-method="GET">Duplicate</a></div>
        </div>
    </li>`;

const page = () => adminContainer(`
    <a id="reload" href="${ajax('configurations')}">Outlines</a>
    <select id="configuration-selector"><option value="default">Default</option><option value="home" selected>Home</option></select>
    <div id="configurations">
        <ul>${outlineCard('home', 'Home')}</ul>
        <a href="/outline/create" data-genesis-outline-create>New outline</a>
    </div>`);

const reloadClicks = () => {
    const clicks = [];
    document.querySelector('#reload').addEventListener('click', (event) => {
        event.preventDefault();
        clicks.push(event.target.getAttribute('href'));
    });
    return clicks;
};

const closeModals = async () => {
    const modal = (await import('@admin/ui/modal.js')).default;
    modal.closeAll();
    finishModalAnimations();
};

beforeAll(async () => {
    page();
    await import('@admin/configurations/index.js');
    flags = (await import('@admin/utils/flags-state.js')).default;
});

beforeEach(async () => {
    await closeModals();
    page();
    document.body.dispatchEvent(new CustomEvent('statechangeEnd'));
});

describe('outline creation', () => {
    const createForm = `<form><input name="title" value="">
        <input type="radio" name="from" value="preset" checked><select name="preset"><option value="default" selected>Default</option></select>
        <input name="outline" value=""><input type="checkbox" name="inherit" checked>
        <button data-g-outline-create-confirm="/outline/create/confirm">Create</button></form>`;

    it('loads the form, posts only the filled values and prepends the new outline', async () => {
        const fetch = mockFetch((url) => {
            // trigger.href is resolved against the page URL.
            if (url === location.origin + '/outline/create') return { success: true, html: createForm };
            if (url === '/outline/create/confirm') return { success: true, outline: '<div class="card">Created</div>', title: 'Done', html: 'Outline created' };
            throw new Error('unexpected ' + url);
        });

        click(document.querySelector('[data-genesis-outline-create]'));
        await flush();
        expect(fetch.calls[0]).toMatchObject({ url: location.origin + '/outline/create', method: 'POST' });

        const title = document.querySelector('.genesis-dialog [name="title"]');
        title.value = 'Blog';
        click(document.querySelector('[data-g-outline-create-confirm]'));
        await flush();

        expect(fetch.calls[1].url).toBe('/outline/create/confirm');
        expect(fetch.calls[1].method).toBe('POST');
        expect(formBody(fetch.calls[1].body)).toEqual({ title: 'Blog', from: 'preset', preset: 'default', inherit: '1' });

        const items = document.querySelectorAll('#configurations ul > li');
        expect(items).toHaveLength(2);
        expect(items[1].className).toBe('g-outline');
        expect(items[1].textContent).toContain('Created');
        expect(document.querySelector('#g-notifications-container').textContent).toContain('Outline created');
    });

    it('submits on Enter in the title field', async () => {
        const fetch = mockFetch((url) => url.endsWith('/outline/create')
            ? { success: true, html: createForm }
            : { success: false, message: 'Title already used' });

        click(document.querySelector('[data-genesis-outline-create]'));
        await flush();
        const title = document.querySelector('.genesis-dialog [name="title"]');
        fire(title, 'keyup', { key: 'Enter' }, KeyboardEvent);
        await flush();

        expect(fetch.calls).toHaveLength(2);
        expect(formBody(fetch.calls[1].body)).toEqual({ from: 'preset', preset: 'default', inherit: '1' });
        // The failure is shown in a new modal and no outline was added.
        expect(Array.from(document.querySelectorAll('.genesis-dialog .genesis-content')).some((node) => node.textContent.includes('Title already used'))).toBe(true);
        expect(document.querySelectorAll('#configurations ul > li')).toHaveLength(1);
    });

    it('switches between the "from preset" and "from outline" blocks', () => {
        page();
        document.querySelector('#configurations').insertAdjacentHTML('beforeend', `<div class="card">
            <input type="radio" id="from-preset" name="from" value="preset"><input type="radio" id="from-outline" name="from" value="outline">
            <div class="g-create-from g-create-from-preset"></div><div class="g-create-from g-create-from-outline"></div></div>`);
        const outline = document.querySelector('#from-outline');
        outline.checked = true;
        fire(outline, 'change');
        expect(document.querySelector('.g-create-from-preset').style.display).toBe('none');
        expect(document.querySelector('.g-create-from-outline').style.display).toBe('block');
    });
});

describe('outline actions', () => {
    it('asks for confirmation before deleting, then calls the confirm URL and reloads', async () => {
        const clicks = reloadClicks();
        const fetch = mockFetch((url) => {
            if (url === '/outline/home/delete') return { success: true, html: '<button data-g-delete-confirm>Yes</button><button data-g-delete-cancel>No</button>' };
            if (url === '/outline/home/delete/confirm') return { success: true, outline: 'home', html: 'Deleted' };
            throw new Error('unexpected ' + url);
        });

        const remove = document.querySelector('[data-g-config="delete"]');
        click(remove);
        await flush();
        expect(fetch.calls).toHaveLength(1);
        expect(fetch.calls[0]).toMatchObject({ url: '/outline/home/delete', method: 'GET' });

        click(document.querySelector('[data-g-delete-confirm]'));
        expect(flags.get('free:to:delete:' + btoa('/outline/home/delete'))).toBe(true);
        await flush();

        expect(fetch.calls[1]).toMatchObject({ url: '/outline/home/delete/confirm', method: 'POST' });
        expect(clicks).toEqual([ajax('configurations')]);
        expect(document.body.outlineDeleted).toBe('home');
    });

    it('remembers a cancelled deletion as not confirmed', async () => {
        flags.set('free:to:delete:' + btoa('/outline/home/delete'), false);
        const fetch = mockFetch(() => ({ success: true, html: '<button data-g-delete-confirm>Yes</button><button data-g-delete-cancel>No</button>' }));
        click(document.querySelector('[data-g-config="delete"]'));
        await flush();
        click(document.querySelector('[data-g-delete-cancel]'));
        await flush();

        expect(fetch.calls).toHaveLength(1);
        expect(flags.get('free:to:delete:' + btoa('/outline/home/delete'))).toBe(false);
        expect(document.querySelector('[data-g-delete-confirm]').disabled).toBe(true);
    });

    it('runs other actions directly with their configured method', async () => {
        const clicks = reloadClicks();
        const fetch = mockFetch(() => ({ success: true, title: 'Duplicated' }));
        click(document.querySelector('[data-g-config="duplicate"]'));
        await flush();
        expect(fetch.calls[0]).toMatchObject({ url: '/outline/home/duplicate', method: 'GET' });
        expect(clicks).toHaveLength(1);
        expect(document.querySelector('#g-notifications-container').textContent).toContain('Action successfully completed.');
    });

    it('shows the server error of a failed action', async () => {
        mockFetch(() => ({ success: false, message: 'Not allowed' }));
        click(document.querySelector('[data-g-config="duplicate"]'));
        await flush();
        expect(document.querySelector('.genesis-dialog .genesis-content').textContent).toContain('Not allowed');
        expect(document.querySelector('[data-g-config="duplicate"] i')).toBeNull();
    });
});

describe('outline renaming', () => {
    const endEdit = (editable, detail) => editable.dispatchEvent(new CustomEvent('genesis:title-edit-end', { bubbles: true, detail }));

    it('posts the trimmed new title and refreshes the card from the response', async () => {
        const fetch = mockFetch(() => ({
            success: true,
            outline: '<div><h4><span>x</span><span>home-renamed</span></h4><div class="outline-actions"><a class="new-action">New</a></div></div>'
        }));
        const editable = document.querySelector('[data-title-editable]');
        editable.dispatchEvent(new CustomEvent('genesis:title-edit-start', { bubbles: true }));
        expect(editable.style.textOverflow).toBe('inherit');

        endEdit(editable, { title: ' Homepage ', original: 'Home', canceled: false });
        expect(editable.parentElement.querySelector('[data-title-edit]').classList.contains('disabled')).toBe(true);
        await flush();

        expect(fetch.calls[0]).toMatchObject({ url: '/outline/home/rename', method: 'POST' });
        expect(formBody(fetch.calls[0].body)).toEqual({ title: 'Homepage' });
        expect(editable.getAttribute('data-title')).toBe(' Homepage ');
        expect(document.querySelector('.card h4 span:last-child').textContent).toBe('home-renamed');
        expect(document.querySelector('.card .outline-actions .new-action')).not.toBeNull();
        expect(editable.parentElement.querySelector('[data-title-edit]').classList.contains('disabled')).toBe(false);
        expect(editable.style.textOverflow).toBe('ellipsis');
    });

    it('does not call the server when the edit was cancelled or unchanged', async () => {
        const fetch = mockFetch();
        const editable = document.querySelector('[data-title-editable]');
        endEdit(editable, { title: 'Other', original: 'Home', canceled: true });
        endEdit(editable, { title: 'Home', original: 'Home', canceled: false });
        await flush();
        expect(fetch).not.toHaveBeenCalled();
    });

    it('restores the original title when renaming fails', async () => {
        mockFetch(() => { throw new TypeError('Failed to fetch'); });
        const editable = document.querySelector('[data-title-editable]');
        editable.textContent = 'Broken';
        endEdit(editable, { title: 'Broken', original: 'Home', canceled: false });
        await flush();
        expect(editable.textContent).toBe('Home');
        expect(editable.getAttribute('data-title-editable')).toBe('Home');
        expect(document.querySelector('.genesis-dialog .genesis-content').textContent).toContain('Failed to fetch');
    });

    it('attaches to editables only once', async () => {
        const fetch = mockFetch(() => ({ success: true, outline: '' }));
        document.body.dispatchEvent(new CustomEvent('statechangeEnd'));
        endEdit(document.querySelector('[data-title-editable]'), { title: 'New', original: 'Home' });
        await flush();
        expect(fetch).toHaveBeenCalledTimes(1);
        vi.restoreAllMocks();
    });
});

describe('outline creation edge cases', () => {
    it('lets the overlay close the dialog when the form cannot be loaded', async () => {
        mockFetch(() => ({ success: false, html: 'No permission' }));
        click(document.querySelector('[data-genesis-outline-create]'));
        await flush();
        const overlay = document.querySelector('.genesis-dialog .genesis-overlay');
        expect(document.querySelector('.genesis-dialog .genesis-content').textContent).toContain('No permission');
        click(overlay);
        finishModalAnimations();
        expect(document.querySelectorAll('.genesis-dialog')).toHaveLength(0);
    });

    it('ignores a dialog without title field or confirm button', async () => {
        const fetch = mockFetch(() => ({ success: true, html: '<p>Outlines are disabled</p>' }));
        click(document.querySelector('[data-genesis-outline-create]'));
        await flush();
        expect(document.querySelector('.genesis-dialog .genesis-content').textContent).toContain('Outlines are disabled');
        expect(fetch).toHaveBeenCalledTimes(1);
    });

    it('posts only the title when the form has no other fields and uses a default message', async () => {
        const fetch = mockFetch((url) => url.endsWith('/outline/create')
            ? { success: true, html: '<input name="title" value="Plain"><button data-g-outline-create-confirm="/outline/create/confirm">Create</button>' }
            : { success: true, outline: '<div class="card">Plain</div>' });
        click(document.querySelector('[data-genesis-outline-create]'));
        await flush();
        click(document.querySelector('[data-g-outline-create-confirm]'));
        await flush();
        expect(formBody(fetch.calls[1].body)).toEqual({ title: 'Plain' });
        expect(document.querySelector('#g-notifications-container').textContent).toContain('Action successfully completed.');
        expect(document.querySelectorAll('#configurations ul > li')).toHaveLength(2);
    });

    it('does not add the outline to a page without an outline list', async () => {
        document.querySelector('#configurations ul').remove();
        mockFetch((url) => url.endsWith('/outline/create')
            ? { success: true, html: '<input name="title" value="X"><button data-g-outline-create-confirm="/outline/create/confirm">Create</button>' }
            : { success: true, outline: '<div class="card">X</div>', html: 'Created' });
        click(document.querySelector('[data-genesis-outline-create]'));
        await flush();
        click(document.querySelector('[data-g-outline-create-confirm]'));
        await flush();
        expect(document.querySelector('#configurations li')).toBeNull();
        expect(document.querySelector('#g-notifications-container').textContent).toContain('Created');
    });

    it('shows the network error when the outline cannot be created', async () => {
        mockFetch((url) => {
            if (url.endsWith('/outline/create')) return { success: true, html: '<input name="title" value="X"><button data-g-outline-create-confirm="/outline/create/confirm">Create</button>' };
            throw new TypeError('Failed to fetch');
        });
        click(document.querySelector('[data-genesis-outline-create]'));
        await flush();
        click(document.querySelector('[data-g-outline-create-confirm]'));
        await flush();
        expect(Array.from(document.querySelectorAll('.genesis-dialog .genesis-content')).some((node) => node.textContent.includes('Failed to fetch'))).toBe(true);
        expect(document.querySelector('[data-g-outline-create-confirm] i')).toBeNull();
    });

    it('ignores "from" radios outside of a card', () => {
        document.querySelector('#configurations').insertAdjacentHTML('beforeend',
            '<input type="radio" id="from-outline" name="from" value="outline"><div class="g-create-from g-create-from-preset"></div>');
        fire(document.querySelector('#from-outline'), 'change');
        expect(document.querySelector('.g-create-from-preset').style.display).toBe('');
    });
});

describe('outline actions edge cases', () => {
    it('does nothing more when the delete warning has no confirm button', async () => {
        const fetch = mockFetch(() => ({ success: true, html: '<p>This outline is in use.</p>' }));
        click(document.querySelector('[data-g-config="delete"]'));
        await flush();
        expect(document.querySelector('.genesis-dialog .genesis-content').textContent).toContain('This outline is in use.');
        expect(fetch).toHaveBeenCalledTimes(1);
    });

    it('confirms a deletion only once and allows a warning without cancel button', async () => {
        reloadClicks();
        const fetch = mockFetch((url) => url.endsWith('/delete')
            ? { success: true, html: '<button data-g-delete-confirm>Yes</button>' }
            : { success: true, html: 'Deleted' });
        click(document.querySelector('[data-g-config="delete"]'));
        await flush();
        const confirm = document.querySelector('[data-g-delete-confirm]');
        click(confirm);
        click(confirm);
        await flush();
        expect(fetch.calls.filter((call) => call.url.endsWith('/delete/confirm'))).toHaveLength(1);
        flags.set('free:to:delete:' + btoa('/outline/home/delete'), false);
    });

    it('ignores a second click on cancel', async () => {
        flags.set('free:to:delete:' + btoa('/outline/home/delete'), false);
        mockFetch(() => ({ success: true, html: '<button data-g-delete-confirm>Yes</button><button data-g-delete-cancel>No</button>' }));
        click(document.querySelector('[data-g-config="delete"]'));
        await flush();
        const cancel = document.querySelector('[data-g-delete-cancel]');
        click(cancel);
        flags.set('free:to:delete:' + btoa('/outline/home/delete'), 'untouched');
        click(cancel);
        expect(flags.get('free:to:delete:' + btoa('/outline/home/delete'))).toBe('untouched');
        flags.set('free:to:delete:' + btoa('/outline/home/delete'), false);
    });

    it('reloads the outlines of the first remaining outline when the current one was deleted', async () => {
        flags.set('free:to:delete:' + btoa('/outline/home/delete'), true);
        // The outlines link of the side navigation carries the current outline.
        window.GENESIS_AJAX_URL = '/administrator/index.php?option=com_genesis&amp;view=%ajax%&amp;style=home';
        const reload = document.querySelector('#reload');
        reload.setAttribute('href', '/administrator/index.php?option=com_genesis&view=configurations&style=home');
        const clicks = [];
        reload.addEventListener('click', (event) => { event.preventDefault(); clicks.push(reload.href); });
        // Selectize lists the outlines that are left.
        document.querySelector('#configuration-selector').selectizeInstance = { Options: { default: {}, blog: {} } };
        mockFetch(() => ({ success: true, outline: 'home', html: 'Deleted' }));
        click(document.querySelector('[data-g-config="delete"]'));
        await flush();
        expect(clicks).toEqual([location.origin + '/administrator/index.php?option=com_genesis&view=configurations&style=default']);
        expect(document.body.outlineDeleted).toBe('home');
        flags.set('free:to:delete:' + btoa('/outline/home/delete'), false);
    });

    it('reports the action even when there is no outlines link to reload', async () => {
        document.querySelector('#reload').remove();
        mockFetch(() => ({ success: true, html: 'Duplicated' }));
        click(document.querySelector('[data-g-config="duplicate"]'));
        await flush();
        expect(document.querySelector('#g-notifications-container').textContent).toContain('Duplicated');
        expect(document.querySelector('[data-g-config="duplicate"] i')).toBeNull();
    });

    it('shows a raw server response of a failed action', async () => {
        mockFetch(() => new Response('Fatal error', { status: 500, headers: { 'content-type': 'text/html' } }));
        click(document.querySelector('[data-g-config="duplicate"]'));
        await flush();
        expect(document.querySelector('.genesis-dialog .genesis-content').textContent).toContain('Fatal error');
    });

    it('shows the network error of a failed action', async () => {
        mockFetch(() => { throw new TypeError('Failed to fetch'); });
        click(document.querySelector('[data-g-config="duplicate"]'));
        await flush();
        expect(document.querySelector('.genesis-dialog .genesis-content').textContent).toContain('Failed to fetch');
    });
});

describe('outline renaming edge cases', () => {
    const endEdit = (editable, detail) => editable.dispatchEvent(new CustomEvent('genesis:title-edit-end', { bubbles: true, detail }));

    it('ignores an edit end without details', async () => {
        const fetch = mockFetch();
        document.querySelector('[data-title-editable]').dispatchEvent(new CustomEvent('genesis:title-edit-end', { bubbles: true }));
        await flush();
        expect(fetch).not.toHaveBeenCalled();
    });

    it('shows a raw server response in a wide modal and the message in a normal one', async () => {
        const editable = document.querySelector('[data-title-editable]');
        editable.setAttribute('data-g-config-method', 'PUT');
        const fetch = mockFetch(() => new Response('Fatal error', { status: 500, headers: { 'content-type': 'text/html' } }));
        endEdit(editable, { title: 'X', original: 'Home' });
        await flush();
        expect(fetch.calls[0].method).toBe('PUT');
        expect(document.querySelector('.genesis-dialog .genesis-content').style.width).toBe('90%');
        expect(editable.textContent).toBe('Home');
        await closeModals();

        mockFetch(() => ({ success: false, message: 'Name taken' }));
        endEdit(editable, { title: 'Y', original: 'Home' });
        await flush();
        const content = document.querySelector('.genesis-dialog .genesis-content');
        expect(content.textContent).toContain('Name taken');
        expect(content.style.width).toBe('');
    });

    it('renames an outline outside of a card', async () => {
        document.querySelector('#configurations').insertAdjacentHTML('beforeend',
            '<span id="bare" data-title-editable="Bare" data-g-config-href="/outline/bare/rename">Bare</span>');
        document.body.dispatchEvent(new CustomEvent('statechangeEnd'));
        const fetch = mockFetch(() => ({ success: true, outline: '<div><h4><span>bare-2</span></h4></div>' }));
        const bare = document.querySelector('#bare');
        endEdit(bare, { title: 'Bare 2', original: 'Bare' });
        await flush();
        expect(fetch.calls[0].url).toBe('/outline/bare/rename');
        expect(bare.getAttribute('data-tip')).toBe('Bare 2');
    });
});
