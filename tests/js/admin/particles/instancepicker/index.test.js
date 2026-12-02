import { beforeAll, beforeEach, describe, expect, it } from 'vitest';
import { click, fire, flush, formBody, html, mockFetch, textResponse } from '../../../helpers.js';

const page = (type = 'particle', value = '') => html(`
<div data-genesis-container>
    <div class="settings-param-field">
        <span class="g-instancepicker-title">Old</span>
        <a data-g-instancepicker='${JSON.stringify({ type, field: 'particles[x][instance]' })}' data-g-instancepicker-text="Pick">Edit</a>
        <input type="hidden" name="particles[x][instance]" value='${value}'>
        <a class="g-reset-field">x</a>
    </div>
</div>`);

const field = () => document.querySelector('[name="particles[x][instance]"]');
const picker = () => document.querySelector('[data-g-instancepicker]');

beforeAll(async () => {
    page();
    await import('@admin/particles/instancepicker/index.js');
});

beforeEach(() => {
    page();
});

describe('particles/instancepicker', () => {
    it('clears the title and label when the field value is emptied', () => {
        field().value = '';
        fire(field(), 'input');
        expect(document.querySelector('.g-instancepicker-title').textContent).toBe('');
        expect(picker().textContent).toBe('Pick');
        expect(document.querySelector('.g-reset-field').style.display).toBe('none');
    });

    it('opens the particle list with GET when the field is empty', async () => {
        const fetchMock = mockFetch(() => ({ success: true, html: '<div>list</div>' }));
        click(picker());
        await flush();
        expect(fetchMock.calls[0].method).toBe('GET');
        expect(fetchMock.calls[0].url).toBe('/administrator/index.php?option=com_genesis&view=particle&format=json');
    });

    it('opens the selected particle with POST and its current settings', async () => {
        page('particle', JSON.stringify({ type: 'particle', particle: 'logo', title: 'Logo' }));
        const fetchMock = mockFetch(() => ({ success: true, html: '<div></div>' }));
        click(picker());
        await flush();
        expect(fetchMock.calls[0].method).toBe('POST');
        expect(fetchMock.calls[0].url).toContain('view=particle/logo');
        expect(formBody(fetchMock.calls[0].body)).toMatchObject({ type: 'particle', particle: 'logo', title: 'Logo' });
    });

    it('uses the platform module view for modules (Joomla)', async () => {
        page('module');
        const fetchMock = mockFetch(() => ({ success: true, html: '<div></div>' }));
        click(picker());
        await flush();
        expect(fetchMock.calls[0].url).toContain('view=particle/module');
        expect(fetchMock.calls[0].method).toBe('GET');
    });

    it('filters the list by search text', async () => {
        mockFetch(() => ({
            success: true,
            html: `<div class="search"><input></div>
                <div data-mm-type="a" data-mm-filter="Logo Image">Logo</div>
                <div data-mm-type="b"><span data-mm-filter="Menu">Menu</span></div>`
        }));
        click(picker());
        await flush();
        const search = document.querySelector('.genesis-dialog .search input');
        const blocks = document.querySelectorAll('.genesis-dialog [data-mm-type]');
        search.value = 'ima';
        fire(search, 'input');
        expect(Array.from(blocks, (block) => block.classList.contains('hidden'))).toEqual([false, true]);
        search.value = 'men';
        fire(search, 'input');
        expect(Array.from(blocks, (block) => block.classList.contains('hidden'))).toEqual([true, false]);
        search.value = '';
        fire(search, 'input');
        expect(Array.from(blocks, (block) => block.classList.contains('hidden'))).toEqual([false, false]);
    });

    it('passes the picker data on to the select button of a list', async () => {
        page('module');
        mockFetch(() => ({ success: true, html: '<button data-mm-select>Select</button>' }));
        click(picker());
        await flush();
        const select = document.querySelector('[data-mm-select]');
        expect(JSON.parse(select.dataset.gInstancepicker)).toEqual({ type: 'module', field: 'particles[x][instance]', modal_close: true });
    });

    it('saves the particle settings form and stores the returned item in the field', async () => {
        page('particle', JSON.stringify({ type: 'particle', particle: 'logo' }));
        const fetchMock = mockFetch((url) => (url.includes('/save')
            ? { success: true, item: { title: 'Logo 2', particle: 'logo' } }
            : { success: true, html: '<form method="post" action="/save"><input name="title" value="Logo 2"><button type="submit">Apply</button><button data-apply-and-save>Save</button></form>' }));
        let changed = null;
        field().addEventListener('change', () => { changed = field().value; });

        click(picker());
        await flush();
        expect(document.querySelector('[data-apply-and-save]')).toBeNull();
        click(document.querySelector('.genesis-dialog button[type="submit"]'));
        await flush();

        expect(fetchMock.calls[1].method).toBe('POST');
        expect(fetchMock.calls[1].url).toBe('/save');
        expect(fetchMock.calls[1].body).toBe('title=Logo%202');
        expect(JSON.parse(changed)).toEqual({ title: 'Logo 2', particle: 'logo' });
        expect(document.querySelector('.g-instancepicker-title').textContent).toBe('Logo 2');
    });

    it('posts a settings form without action to the URL it was loaded from', async () => {
        page('particle', JSON.stringify({ type: 'particle', particle: 'logo' }));
        const fetchMock = mockFetch((url, options) => (options.method === 'POST' && fetchMock.calls.length > 1
            ? { success: true, item: { title: 'Logo', particle: 'logo' } }
            : { success: true, html: '<form method="post"><input name="title" value="Logo"><button type="submit">Apply</button></form>' }));

        click(picker());
        await flush();
        click(document.querySelector('.genesis-dialog button[type="submit"]'));
        await flush();

        expect(fetchMock.calls).toHaveLength(2);
        expect(fetchMock.calls[1].url).toBe(fetchMock.calls[0].url);
        expect(fetchMock.calls[1].url).not.toContain('null');
        expect(fetchMock.calls[1].body).toBe('title=Logo');
    });

    it('shows the save error and leaves the field untouched', async () => {
        page('particle', JSON.stringify({ type: 'particle', particle: 'logo' }));
        mockFetch((url) => (url.includes('/save')
            ? { success: false, message: 'Invalid particle' }
            : { success: true, html: '<form method="post" action="/save"><button type="submit">Apply</button></form>' }));
        click(picker());
        await flush();
        click(document.querySelector('.genesis-dialog button[type="submit"]'));
        await flush();
        expect(document.body.textContent).toContain('Invalid particle');
        expect(JSON.parse(field().value)).toEqual({ type: 'particle', particle: 'logo' });
    });

    it('does nothing once a module picker asked to close', () => {
        html(`<a data-g-instancepicker='{"type":"module","field":"f","modal_close":true}'>x</a><input name="f">`);
        const fetchMock = mockFetch();
        click(picker());
        expect(fetchMock).not.toHaveBeenCalled();
        expect(document.querySelector('.genesis-dialog')).toBeNull();
    });
});

describe('particles/instancepicker edge cases', () => {
    const lastDialog = () => Array.from(document.querySelectorAll('.genesis-dialog:not(.genesis-closing)')).pop();
    const settingsForm = (button = '<button type="submit">Apply</button>') => `<form method="post" action="/save">${button}</form>`;
    const deferred = () => {
        let resolve;
        const promise = new Promise((done) => { resolve = done; });
        return { promise, resolve };
    };

    it('keeps the title when the field still has a value', () => {
        page('particle', '{"type":"particle","particle":"logo"}');
        fire(field(), 'input');
        expect(document.querySelector('.g-instancepicker-title').textContent).toBe('Old');
        expect(picker().textContent).toBe('Edit');
    });

    it('clears a picker without title, reset button or label text', () => {
        html(`<div><a data-g-instancepicker='{"field":"f"}'>Edit</a><input type="hidden" name="f" value=""></div>`);
        fire(document.querySelector('[name="f"]'), 'input');
        expect(picker().textContent).toBe('');
    });

    it('does not open without picker data or a matching field', async () => {
        html('<a data-g-instancepicker="">x</a><a data-g-instancepicker=\'{"field":"missing"}\' id="missing">y</a>');
        const fetchMock = mockFetch();
        click(picker());
        click(document.getElementById('missing'));
        await flush();
        expect(fetchMock).not.toHaveBeenCalled();
    });

    it('uses the widget views on WordPress', async () => {
        window.GENESIS_PLATFORM = 'wordpress';
        // The WordPress admin places dialogs next to #wpwrap.
        const wordpressPage = (...args) => {
            page(...args);
            document.body.insertAdjacentHTML('afterbegin', '<div id="wpwrap"></div>');
        };
        wordpressPage('widget');
        let fetchMock = mockFetch(() => ({ success: true, html: '<div></div>' }));
        click(picker());
        await flush();
        expect(fetchMock.calls[0].url).toContain('view=widget&');
        expect(fetchMock.calls[0].method).toBe('GET');

        wordpressPage('widget', JSON.stringify({ type: 'widget', widget: 'text' }));
        fetchMock = mockFetch(() => ({ success: true, html: '<div></div>' }));
        click(picker());
        await flush();
        expect(fetchMock.calls[0].url).toContain('view=widget/text&');
        expect(fetchMock.calls[0].method).toBe('POST');
    });

    it('lets the overlay close the dialog when the list cannot be loaded', async () => {
        mockFetch(() => ({ success: false, html: '<p>Not allowed</p>' }));
        click(picker());
        await flush();
        const dialog = lastDialog();
        expect(dialog.textContent).toContain('Not allowed');
        click(dialog.querySelector('.genesis-overlay'));
        expect(dialog.classList.contains('genesis-closing')).toBe(true);
    });

    it('ignores empty filters and filters outside a block', async () => {
        mockFetch(() => ({
            success: true,
            html: `<div class="search"><input></div>
                <div data-mm-type="a" data-mm-filter="">Empty</div>
                <span data-mm-filter="Orphan">Orphan</span>
                <div data-mm-type="b" data-mm-filter="Logo">Logo</div>`
        }));
        click(picker());
        await flush();
        const search = lastDialog().querySelector('.search input');
        const blocks = lastDialog().querySelectorAll('[data-mm-type]');
        search.value = 'orph';
        fire(search, 'input');
        expect(Array.from(blocks, (block) => block.classList.contains('hidden'))).toEqual([true, true]);
        search.value = 'logo';
        fire(search, 'input');
        expect(Array.from(blocks, (block) => block.classList.contains('hidden'))).toEqual([true, false]);
    });

    it('does not hook a submit button when the response has no form', async () => {
        page('particle', JSON.stringify({ type: 'particle', particle: 'logo' }));
        const fetchMock = mockFetch(() => ({ success: true, html: '<button type="submit">Apply</button>' }));
        click(picker());
        await flush();
        click(lastDialog().querySelector('button[type="submit"]'));
        await flush();
        expect(fetchMock).toHaveBeenCalledTimes(1);
    });

    it('shows a spinner on the submit icon while saving and restores it afterwards', async () => {
        page('particle', JSON.stringify({ type: 'particle', particle: 'logo' }));
        const pending = deferred();
        mockFetch((url) => (url.includes('/save') ? pending.promise : { success: true, html: settingsForm('<button type="submit"><i class="fa fa-check"></i>Apply</button>') }));
        click(picker());
        await flush();
        const submit = lastDialog().querySelector('button[type="submit"]');
        click(submit);
        expect(submit.querySelector('i').className).toBe('fa fa-fw fa-spin-fast fa-spinner');
        pending.resolve({ success: true, item: { title: 'Saved' } });
        await flush();
        expect(submit.querySelector('i').className).toBe('fa fa-check');
        expect(submit.querySelectorAll('i')).toHaveLength(1);
    });

    it('restores the original icon when the submit button is clicked twice while saving', async () => {
        page('particle', JSON.stringify({ type: 'particle', particle: 'logo' }));
        const replies = [deferred(), deferred()];
        let saves = 0;
        mockFetch((url) => (url.includes('/save') ? replies[saves++].promise : { success: true, html: settingsForm('<button type="submit"><i class="fa fa-check"></i>Apply</button>') }));
        click(picker());
        await flush();
        const submit = lastDialog().querySelector('button[type="submit"]');
        click(submit);
        click(submit);
        expect(saves).toBe(2);
        replies[0].resolve({ success: true, item: { title: 'First' } });
        await flush();
        expect(submit.querySelector('i').className).toBe('fa fa-check');
        replies[1].resolve({ success: true, item: { title: 'Second' } });
        await flush();
        expect(submit.querySelector('i').className).toBe('fa fa-check');
        expect(document.querySelector('.g-instancepicker-title').textContent).toBe('Second');
    });

    it('restores a class-less submit icon and removes a temporary one', async () => {
        page('particle', JSON.stringify({ type: 'particle', particle: 'logo' }));
        mockFetch((url) => (url.includes('/save') ? { success: true, item: { title: 'Saved' } } : { success: true, html: settingsForm('<button type="submit"><i></i>Apply</button>') }));
        click(picker());
        await flush();
        const submit = lastDialog().querySelector('button[type="submit"]');
        click(submit);
        await flush();
        expect(submit.querySelector('i').className).toBe('');

        page('particle', JSON.stringify({ type: 'particle', particle: 'logo' }));
        const pending = deferred();
        mockFetch((url) => (url.includes('/save') ? pending.promise : { success: true, html: settingsForm() }));
        click(picker());
        await flush();
        const plain = lastDialog().querySelector('button[type="submit"]');
        click(plain);
        expect(plain.querySelector('i.fa-spinner')).not.toBeNull();
        pending.resolve({ success: true, item: { title: 'Saved' } });
        await flush();
        expect(plain.querySelector('i')).toBeNull();
    });

    it('stores the saved item even when the field has no title next to it', async () => {
        html(`<div data-genesis-container><div>
            <a data-g-instancepicker='{"type":"particle","field":"f"}'>Edit</a>
            <input type="hidden" name="f" value='{"type":"particle","particle":"logo"}'>
        </div></div>`);
        mockFetch((url) => (url.includes('/save') ? { success: true, item: { title: 'Saved', particle: 'logo' } } : { success: true, html: settingsForm() }));
        click(picker());
        await flush();
        click(lastDialog().querySelector('button[type="submit"]'));
        await flush();
        expect(JSON.parse(document.querySelector('[name="f"]').value)).toEqual({ title: 'Saved', particle: 'logo' });
    });

    const failSave = async (reply) => {
        page('particle', JSON.stringify({ type: 'particle', particle: 'logo' }));
        mockFetch((url) => (url.includes('/save') ? reply() : { success: true, html: settingsForm() }));
        click(picker());
        await flush();
        click(lastDialog().querySelector('button[type="submit"]'));
        await flush();
        return Array.from(document.querySelectorAll('.genesis-dialog .genesis-content')).pop();
    };

    it('shows HTML save errors at their natural width', async () => {
        const content = await failSave(() => ({ success: false, html: '<p class="err">Broken</p>' }));
        expect(content.querySelector('.err').textContent).toBe('Broken');
        expect(content.style.width).toBe('');
        expect(JSON.parse(field().value)).toEqual({ type: 'particle', particle: 'logo' });
    });

    it('widens the error dialog for raw responses', async () => {
        const content = await failSave(() => textResponse('PHP Fatal error'));
        expect(content.textContent).toBe('PHP Fatal error');
        expect(content.style.width).toBe('90%');
        expect(JSON.parse(field().value)).toEqual({ type: 'particle', particle: 'logo' });
    });
});
