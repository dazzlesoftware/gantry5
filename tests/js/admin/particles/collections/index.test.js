import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { click, fire, flush, formBody, html, jsonResponse, mockFetch, textResponse } from '../../../helpers.js';

const item = (title, index) => `
    <li data-collection-item="title">
        <i class="fa fa-reorder"></i>
        <a href="/collection/${index}"><span data-title-editable="${title}">${title}</span></a>
        <span class="config-cog" href="/collection/edit/${index}"></span>
        <a data-collection-duplicate>dup</a><a data-collection-remove>rm</a>
    </li>`;

const page = (titles = ['One', 'Two']) => html(`
<div data-genesis-container>
<div class="settings-param"><div class="settings-param-field" data-field-name="items">
<span data-collection-editall href="/collection/editall" style="display:none"></span>
<div class="collection-list">
    <input type="hidden" data-collection-data value='${JSON.stringify(titles.map((title) => ({ title })))}'>
    <ul>
        ${titles.map(item).join('')}
        <li data-collection-template="title" data-collection-nosort style="display:none">
            <a href="/collection/%id%"><span data-title-editable="New item">New item</span></a>
            <span class="config-cog" href="/collection/edit/%id%"></span>
            <a data-collection-remove>rm</a>
        </li>
    </ul>
    <a data-collection-addnew>add</a>
</div></div></div></div>`);

const data = () => JSON.parse(document.querySelector('[data-collection-data]').value);
const items = () => Array.from(document.querySelectorAll('ul > [data-collection-item]'));
const editAll = () => document.querySelector('[data-collection-editall]');

beforeAll(async () => {
    page();
    await import('@admin/particles/collections/index.js');
});

beforeEach(() => page());

describe('particles/collections list editing', () => {
    it('adds an item from the template with its index and starts title editing', () => {
        const edit = vi.fn();
        document.querySelector('[data-collection-template] a').insertAdjacentHTML('afterend', '<i data-title-edit></i>');
        document.body.addEventListener('click', (event) => { if (event.target.matches('[data-title-edit]')) edit(); });

        click(document.querySelector('[data-collection-addnew]'));
        const added = items()[2];
        expect(added.getAttribute('data-collection-item')).toBe('title');
        expect(added.querySelector('a').href).toMatch(/\/collection\/2$/);
        expect(added.hasAttribute('data-collection-nosort')).toBe(false);
        expect(editAll().style.display).toBe('inline-block');
        expect(edit).toHaveBeenCalledOnce();
    });

    it('adds another item on Enter and removes the new item on Escape when title editing ends', () => {
        click(document.querySelector('[data-collection-addnew]'));
        let editable = items()[2].querySelector('[data-title-editable]');
        editable.dispatchEvent(new CustomEvent('genesis:title-edit-exit', { detail: { key: 'enter' } }));
        expect(items()).toHaveLength(4);

        editable = items()[3].querySelector('[data-title-editable]');
        editable.dispatchEvent(new CustomEvent('genesis:title-edit-exit', { detail: { key: 'esc' } }));
        expect(items()).toHaveLength(3);
    });

    it('writes an edited title into the data on blur', () => {
        const editable = items()[1].querySelector('[data-title-editable]');
        editable.textContent = '  Second  ';
        editable.dispatchEvent(new FocusEvent('blur'));
        expect(data()).toEqual([{ title: 'One' }, { title: 'Second' }]);
    });

    it('creates the data entry for a freshly added item on blur', () => {
        click(document.querySelector('[data-collection-addnew]'));
        const editable = items()[2].querySelector('[data-title-editable]');
        editable.textContent = 'Three';
        editable.dispatchEvent(new FocusEvent('blur'));
        expect(data()).toEqual([{ title: 'One' }, { title: 'Two' }, { title: 'Three' }]);
    });

    it('removes an item and hides "edit all" when one item is left', () => {
        editAll().style.display = 'inline-block';
        const change = vi.fn();
        document.querySelector('[data-collection-data]').addEventListener('change', change);
        click(items()[0].querySelector('[data-collection-remove]'));
        expect(data()).toEqual([{ title: 'Two' }]);
        expect(items()).toHaveLength(1);
        expect(editAll().style.display).toBe('none');
        expect(change).toHaveBeenCalledOnce();
    });

    it('duplicates an item next to the original with a deep copy of its data', () => {
        click(items()[0].querySelector('[data-collection-duplicate]'));
        expect(items().map((li) => li.textContent.replace(/\s+/g, ' ').trim().split(' ')[0])).toEqual(['One', 'One', 'Two']);
        expect(items()[1].querySelector('a').href).toMatch(/\/collection\/3$/);
        expect(data()).toEqual([{ title: 'One' }, { title: 'One' }, { title: 'Two' }]);
        expect(editAll().style.display).toBe('inline-block');
    });

    it('duplicates an item that has no data yet as an empty item (regression: JSON.parse(undefined) threw)', () => {
        document.querySelector('[data-collection-data]').value = '';
        const change = vi.fn();
        document.querySelector('[data-collection-data]').addEventListener('change', change);
        expect(() => click(items()[1].querySelector('[data-collection-duplicate]'))).not.toThrow();
        expect(items()).toHaveLength(3);
        expect(data()).toEqual([{}, {}, {}]);
        expect(change).toHaveBeenCalledOnce();
    });

    it('reorders the data when an item is moved with the keyboard', () => {
        fire(document.querySelector('.collection-list ul'), 'mouseover');
        fire(items()[0].querySelector('.fa-reorder'), 'keydown', { key: 'ArrowDown', altKey: true }, KeyboardEvent);
        expect(data()).toEqual([{ title: 'Two' }, { title: 'One' }]);
    });

    it('does not follow the item link while its title is being edited', () => {
        const link = items()[0].querySelector('a');
        link.querySelector('span').setAttribute('contenteditable', 'true');
        expect(click(link).defaultPrevented).toBe(true);
    });
});

describe('particles/collections settings modal', () => {
    const settingsForm = '<form method="post" action="/collection/save"><input name="title" value="Edited"><button type="submit" data-apply-and-save>Apply</button></form>';

    it('posts the item data, then applies the saved data and labels', async () => {
        const fetchMock = mockFetch((url) => (url.includes('/save')
            ? { success: true, data: { title: 'Edited' } }
            : { success: true, html: settingsForm }));

        click(items()[1].querySelector('.config-cog'));
        await flush();

        expect(fetchMock.calls[0].url).toBe('/collection/edit/1');
        expect(fetchMock.calls[0].method).toBe('POST');
        expect(JSON.parse(formBody(fetchMock.calls[0].body).data)).toEqual({ title: 'Two' });

        const save = vi.fn();
        document.querySelector('[data-genesis-container]').insertAdjacentHTML('beforeend', '<button class="button-save"></button>');
        document.querySelector('.button-save').addEventListener('click', save);

        click(document.querySelector('.genesis-dialog [data-apply-and-save]'));
        await flush();

        expect(fetchMock.calls[1].url).toMatch(/\/collection\/save$/);
        expect(fetchMock.calls[1].body).toBe('title=Edited');
        expect(data()).toEqual([{ title: 'One' }, { title: 'Edited' }]);
        expect(items()[1].querySelector('[data-title-editable]').textContent).toBe('Edited');
        expect(save).toHaveBeenCalledOnce();
        expect(document.querySelector('#g-notifications-container').textContent).toContain('GENESIS_PLATFORM_JS_SETTINGS_APPLIED');
    });

    it('sends the whole collection for "edit all" and replaces it with the response', async () => {
        const fetchMock = mockFetch((url) => (url.includes('/save')
            ? { success: true, data: [{ title: 'A' }, { title: 'B' }] }
            : { success: true, html: settingsForm }));
        click(editAll());
        await flush();
        expect(formBody(fetchMock.calls[0].body).data).toBe('[{"title":"One"},{"title":"Two"}]');

        click(document.querySelector('.genesis-dialog button[type="submit"]'));
        await flush();
        expect(data()).toEqual([{ title: 'A' }, { title: 'B' }]);
        expect(items().map((li) => li.querySelector('[data-title-editable]').textContent)).toEqual(['A', 'B']);
    });

    it('reports invalid fields without posting', async () => {
        const fetchMock = mockFetch(() => ({ success: true, html: '<form method="post" action="/s"><input name="t" required value=""><button type="submit">Apply</button></form>' }));
        click(items()[0].querySelector('.config-cog'));
        await flush();
        click(document.querySelector('.genesis-dialog button[type="submit"]'));
        await flush();
        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(document.querySelector('.genesis-dialog button[type="submit"] i').className).toContain('fa-exclamation-triangle');
        expect(document.querySelector('#g-notifications-container').textContent).toContain('GENESIS_PLATFORM_JS_INVALID_FIELDS');
    });

    it('shows the server error message in a new modal when saving fails', async () => {
        mockFetch((url) => (url.includes('/save')
            ? jsonResponse({ success: false, message: 'Nope' }, 500)
            : { success: true, html: settingsForm }));
        click(items()[0].querySelector('.config-cog'));
        await flush();
        click(document.querySelector('.genesis-dialog button[type="submit"]'));
        await flush();
        const dialogs = document.querySelectorAll('.genesis-dialog .genesis-content');
        expect(dialogs[dialogs.length - 1].textContent).toContain('Nope');
        expect(data()).toEqual([{ title: 'One' }, { title: 'Two' }]);
    });
});

describe('particles/collections edge cases', () => {
    const field = () => document.querySelector('[data-collection-data]');
    const exit = (editable, key) => editable.dispatchEvent(new CustomEvent('genesis:title-edit-exit', { detail: { key } }));

    it('reacts only to the first end of title editing of a new item', () => {
        click(document.querySelector('[data-collection-addnew]'));
        const editable = items()[2].querySelector('[data-title-editable]');
        exit(editable, 'tab');
        expect(items()).toHaveLength(3);
        exit(editable, 'enter');
        exit(editable, 'esc');
        expect(items()).toHaveLength(3);
    });

    it('keeps the new item on Escape when its template has no remove button', () => {
        document.querySelector('[data-collection-template] [data-collection-remove]').remove();
        click(document.querySelector('[data-collection-addnew]'));
        exit(items()[2].querySelector('[data-title-editable]'), 'esc');
        expect(items()).toHaveLength(3);
    });

    it('adds the first item of an empty collection at the top without showing "edit all"', () => {
        page([]);
        click(document.querySelector('[data-collection-addnew]'));
        expect(items()).toHaveLength(1);
        expect(document.querySelector('ul').firstElementChild).toBe(items()[0]);
        expect(items()[0].querySelector('a').href).toMatch(/\/collection\/0$/);
        expect(editAll().style.display).toBe('none');
    });

    it('adds items from templates without an editable title and ignores incomplete markup', () => {
        const template = document.querySelector('[data-collection-template] a');
        template.textContent = 'Plain';
        const change = vi.fn();
        field().addEventListener('change', change);
        click(document.querySelector('[data-collection-addnew]'));
        expect(items()[2].querySelector('a').textContent).toBe('Plain');
        expect(change).toHaveBeenCalledOnce();

        document.querySelector('[data-collection-template]').remove();
        click(document.querySelector('[data-collection-addnew]'));
        expect(items()).toHaveLength(3);
        expect(change).toHaveBeenCalledOnce();
    });

    it('starts from an empty collection when the data field is empty', () => {
        field().value = '';
        const editable = items()[0].querySelector('[data-title-editable]');
        editable.textContent = 'First';
        editable.dispatchEvent(new FocusEvent('blur'));
        expect(data()).toEqual([{ title: 'First' }]);

        field().value = '';
        click(items()[0].querySelector('[data-collection-remove]'));
        expect(data()).toEqual([]);
    });

    it('ignores items that are not inside a settings parameter', () => {
        html(`<div class="collection-list"><ul>${item('Loose', 0)}</ul></div>`);
        const loose = items()[0];
        const fetchMock = mockFetch();
        loose.querySelector('[data-title-editable]').dispatchEvent(new FocusEvent('blur'));
        click(loose.querySelector('[data-collection-duplicate]'));
        click(loose.querySelector('[data-collection-remove]'));
        click(loose.querySelector('.config-cog'));
        expect(items()).toHaveLength(1);
        expect(fetchMock).not.toHaveBeenCalled();
    });

    it('duplicates items when there is no template link or "edit all" button', () => {
        document.querySelector('[data-collection-template]').remove();
        editAll().remove();
        click(items()[1].querySelector('[data-collection-duplicate]'));
        expect(items()).toHaveLength(3);
        expect(items()[2].querySelector('a').getAttribute('href')).toBe('/collection/1');
        expect(data()).toEqual([{ title: 'One' }, { title: 'Two' }, { title: 'Two' }]);
    });

    it('creates the sortable list once and ignores moves that keep the order', () => {
        const list = document.querySelector('.collection-list ul');
        fire(list, 'mouseover');
        const sortable = list.SimpleSort;
        fire(list, 'mouseover');
        expect(list.SimpleSort).toBe(sortable);

        const change = vi.fn();
        field().addEventListener('change', change);
        fire(items()[0].querySelector('.fa-reorder'), 'keydown', { key: 'ArrowUp', altKey: true }, KeyboardEvent);
        expect(change).not.toHaveBeenCalled();
        expect(data()).toEqual([{ title: 'One' }, { title: 'Two' }]);
    });

    it('does not open the settings while a title is being edited', () => {
        const fetchMock = mockFetch();
        editAll().innerHTML = '<span data-title-editable="x" contenteditable="true">x</span>';
        const event = click(editAll());
        expect(event.defaultPrevented).toBe(true);
        expect(fetchMock).not.toHaveBeenCalled();
    });
});

describe('particles/collections settings modal edge cases', () => {
    const openSettings = async (handler, trigger = () => items()[0].querySelector('.config-cog')) => {
        const fetchMock = mockFetch(handler);
        click(trigger());
        await flush();
        return fetchMock;
    };
    const lastDialog = () => Array.from(document.querySelectorAll('.genesis-dialog:not(.genesis-closing)')).pop();
    const plainForm = '<form method="post" action="/collection/save"><input name="title" value="X"><button type="submit">Apply</button></form>';

    it('lets the overlay close the dialog when the settings cannot be loaded', async () => {
        await openSettings(() => ({ success: false, html: '<p>Denied</p>' }));
        const dialog = lastDialog();
        expect(dialog.textContent).toContain('Denied');
        click(dialog.querySelector('.genesis-overlay'));
        expect(dialog.classList.contains('genesis-closing')).toBe(true);
    });

    it('shows settings without a form as they are', async () => {
        const fetchMock = await openSettings(() => ({ success: true, html: '<p>Nothing to configure</p><button type="submit">x</button>' }));
        click(lastDialog().querySelector('button'));
        await flush();
        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(lastDialog().textContent).toContain('Nothing to configure');
    });

    it('drops "apply and save" in nested dialogs', async () => {
        const modal = (await import('@admin/ui/modal.js')).default;
        modal.open({ content: 'outer' });
        await openSettings(() => ({ success: true, html: '<form method="post" action="/s"><button data-apply-and-save>Apply and save</button><button type="submit">Apply</button></form>' }));
        expect(lastDialog().querySelector('[data-apply-and-save]')).toBeNull();
        expect(lastDialog().querySelector('button[type="submit"]')).not.toBeNull();
    });

    it('applies without saving the page and with an empty form', async () => {
        const save = vi.fn();
        document.querySelector('[data-genesis-container]').insertAdjacentHTML('beforeend', '<button class="button-save"></button>');
        document.querySelector('.button-save').addEventListener('click', save);
        const fetchMock = await openSettings((url) => (url.includes('/save')
            ? { success: true, data: { title: 'Saved' } }
            : { success: true, html: '<form method="post" action="/collection/save"><button type="submit">Apply</button></form>' }));
        click(lastDialog().querySelector('button[type="submit"]'));
        await flush();
        expect(fetchMock.calls[1].body).toBe('');
        expect(data()).toEqual([{ title: 'Saved' }, { title: 'Two' }]);
        expect(save).not.toHaveBeenCalled();
    });

    it('updates the data of items without a visible label', async () => {
        page(['One']);
        items()[0].querySelector('[data-title-editable]').remove();
        await openSettings((url) => (url.includes('/save') ? { success: true, data: { title: 'New' } } : { success: true, html: plainForm }));
        click(lastDialog().querySelector('button[type="submit"]'));
        await flush();
        expect(data()).toEqual([{ title: 'New' }]);
    });

    it('sends an empty collection for "edit all" when the data field is empty', async () => {
        document.querySelector('[data-collection-data]').value = '';
        const fetchMock = await openSettings(() => ({ success: true, html: plainForm }), editAll);
        expect(formBody(fetchMock.calls[0].body).data).toBe('[]');
    });

    it('reports save failures from HTML, plain text and empty responses', async () => {
        let reply;
        await openSettings((url) => (url.includes('/save') ? reply() : { success: true, html: plainForm }));
        const settings = lastDialog();
        const apply = async () => {
            click(settings.querySelector('button[type="submit"]'));
            await flush();
            return lastDialog().textContent;
        };

        reply = () => ({ success: false, html: '<b>Invalid item</b>' });
        expect(await apply()).toContain('Invalid item');
        reply = () => textResponse('Fatal error');
        expect(await apply()).toContain('Fatal error');
        reply = () => textResponse('', 200);
        expect(await apply()).toContain('Request failed.');
        reply = () => textResponse('', 502);
        expect(await apply()).toMatch(/POST \S*\/collection\/save 502/);
        expect(data()).toEqual([{ title: 'One' }, { title: 'Two' }]);
    });
});
