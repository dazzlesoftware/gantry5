import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { adminContainer, click, finishModalAnimations, flush, formBody, mockFetch } from '../../helpers.js';

let Atoms, modal;

const atom = (data, title) => `<li data-atom-picked='${JSON.stringify(data)}'><span class="atom-title">${title}</span>
    <a class="config-cog" href="/atoms/${data.id}/edit">cog</a><span data-atom-remove>x</span></li>`;

const page = () => adminContainer(`
    <input type="hidden" name="page[head][atoms][_json]" value='[{"id":"a1","type":"analytics"},{"id":"a2","type":"jquery"}]'>
    <div id="atoms">
        <ul class="atoms-picker"><li data-atom-picked='{"type":"custom"}'>Custom</li></ul>
        <ul class="atoms-list">
            ${atom({ id: 'a1', type: 'analytics', title: 'Analytics', link: 'https://x.test/a' }, 'Analytics')}
            ${atom({ id: 'a2', type: 'jquery', title: 'jQuery' }, 'jQuery')}
        </ul>
    </div>`);

const field = () => document.querySelector('[name="page[head][atoms][_json]"]');

beforeAll(async () => {
    page();
    window.Genesis = { tips: (await import('@admin/ui/tooltips.js')).default };
    Atoms = (await import('@admin/pagesettings/index.js')).default;
    modal = (await import('@admin/ui/modal.js')).default;
});

beforeEach(() => {
    modal.closeAll();
    finishModalAnimations();
    page();
});

describe('page settings atoms', () => {
    it('serializes the picked atoms and escapes slashes', () => {
        const serialized = Atoms.serialize();
        expect(JSON.parse(serialized).map((item) => item.id)).toEqual(['a1', 'a2']);
        expect(serialized).toContain('https:\\/\\/x.test\\/a');
        adminContainer('');
        expect(Atoms.serialize()).toBe('[]');
    });

    it('removes an atom and updates the hidden field', () => {
        const changes = vi.fn();
        field().addEventListener('change', changes);
        click(document.querySelector('[data-atom-picked] [data-atom-remove]'));
        expect(document.querySelectorAll('.atoms-list [data-atom-picked]')).toHaveLength(1);
        expect(JSON.parse(field().value).map((item) => item.id)).toEqual(['a2']);
        expect(changes).toHaveBeenCalledTimes(1);
    });

    it('creates one draggable group that copies from the picker into the list', () => {
        const root = document.querySelector('#atoms');
        root.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }));
        const group = root.SimpleSort;
        expect(group).toBeDefined();
        expect(Atoms.lists.picker).toBe(group);
        expect(group.options).toMatchObject({ cloneFrom: '.atoms-picker', items: '[data-atom-picked]', direction: 'grid' });
        expect(group.options.canReceive(document.querySelector('.atoms-list'))).toBe(true);
        expect(group.options.canReceive(document.querySelector('.atoms-picker'))).toBe(false);

        // Only changed drops rewrite the field.
        const before = field().value;
        group.options.onEnd({ changed: false });
        expect(field().value).toBe(before);
        document.querySelector('.atoms-list').prepend(document.querySelectorAll('.atoms-list [data-atom-picked]')[1]);
        group.options.onEnd({ changed: true });
        expect(JSON.parse(field().value).map((item) => item.id)).toEqual(['a2', 'a1']);

        root.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }));
        expect(root.SimpleSort).toBe(group);
    });

    it('fails loudly when the atoms field is missing', () => {
        const root = document.querySelector('#atoms');
        Atoms.createSortables(root);
        field().remove();
        expect(() => root.SimpleSort.options.onEnd({ changed: true })).toThrow('Field "[name="page[head][atoms][_json]"]" not found in the DOM.');
    });

    it('styles the drag preview with the atom colour', () => {
        const root = document.querySelector('#atoms');
        Atoms.createSortables(root);
        const source = document.querySelector('.atoms-list [data-atom-picked]');
        source.style.borderTopColor = 'rgb(1, 2, 3)';
        const preview = source.cloneNode(true);
        root.SimpleSort.options.onPreview(preview, source);
        expect(preview.style.backgroundColor).toBe('rgb(1, 2, 3)');
        expect(preview.querySelector('.atom-title').style.color).toBe('rgb(255, 255, 255)');
    });

    it('edits atom settings and stores the returned item', async () => {
        const reload = vi.spyOn(window.Genesis.tips, 'reload');
        const fetch = mockFetch((url) => url.endsWith('/atoms/a1/edit')
            ? { success: true, html: '<form method="post" action="/atoms/a1/save"><input name="title" value="Tracking"><button type="submit">Apply</button></form>' }
            : {
                success: true,
                item: { id: 'a1', type: 'analytics', title: 'Tracking', attributes: { enabled: '0' }, inherit: { outline: 'home', atom: 'a9', include: ['attributes'] } }
            });
        const changes = vi.fn();
        field().addEventListener('change', changes);

        click(document.querySelector('.atoms-list .config-cog'));
        await flush();
        expect(fetch.calls[0].method).toBe('POST');
        expect(JSON.parse(formBody(fetch.calls[0].body).data)).toMatchObject({ id: 'a1', title: 'Analytics' });

        click(document.querySelector('.genesis-dialog button[type="submit"]'));
        await flush();
        expect(fetch.calls[1].url).toBe(location.origin + '/atoms/a1/save');
        expect(fetch.calls[1].body).toBe('title=Tracking');

        const item = document.querySelector('.atoms-list [data-atom-picked]');
        expect(JSON.parse(item.getAttribute('data-atom-picked')).title).toBe('Tracking');
        expect(item.querySelector('.atom-title').textContent).toBe('Tracking');
        expect(item.classList.contains('atom-disabled')).toBe(true);
        expect(item.classList.contains('g-inheriting')).toBe(true);
        expect(item.getAttribute('data-tip')).toContain('ID: a9<br />Replace: attributes');
        expect(JSON.parse(field().value)[0].title).toBe('Tracking');
        expect(changes).toHaveBeenCalled();
        expect(reload).toHaveBeenCalled();
        expect(document.querySelector('#g-notifications-container')).not.toBeNull();
    });

    it('reports a failed save in a modal', async () => {
        mockFetch((url) => url.endsWith('/edit')
            ? { success: true, html: '<form method="post" action="/save"><button type="submit" data-apply-and-save>Apply</button></form>' }
            : { success: false, message: 'Bad atom' });
        click(document.querySelector('.atoms-list .config-cog'));
        await flush();
        click(document.querySelector('.genesis-dialog [type="submit"]'));
        await flush();
        expect(Array.from(document.querySelectorAll('.genesis-content')).some((node) => node.textContent.includes('Bad atom'))).toBe(true);
    });
});

describe('page settings atoms edge cases', () => {
    const editForm = (button = '<button type="submit">Apply</button>') =>
        `<form method="post" action="/atoms/a1/save"><input name="title" value="Tracking">${button}</form>`;
    const contents = () => Array.from(document.querySelectorAll('.genesis-dialog .genesis-content'));

    it('makes an #atoms block added later sortable on hover', () => {
        document.querySelector('[data-genesis-container]').insertAdjacentHTML('beforeend',
            '<div id="atoms-late"><ul class="atoms-list"></ul></div>');
        const late = document.querySelector('#atoms-late');
        late.id = 'atoms';
        document.querySelector('[data-genesis-container] > #atoms').remove();
        late.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }));
        expect(late.SimpleSort).toBeDefined();
        // A second hover keeps the same controller.
        const controller = late.SimpleSort;
        late.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }));
        expect(late.SimpleSort).toBe(controller);
    });

    it('does not remove or edit an atom when the atoms field is missing', async () => {
        field().remove();
        const fetch = mockFetch();
        click(document.querySelector('.atoms-list [data-atom-remove]'));
        click(document.querySelector('.atoms-list .config-cog'));
        await flush();
        expect(document.querySelectorAll('.atoms-list [data-atom-picked]')).toHaveLength(2);
        expect(fetch).not.toHaveBeenCalled();
    });

    it('shows settings without a form as they are', async () => {
        const fetch = mockFetch(() => ({ success: true, html: '<p>Nothing to configure</p>' }));
        click(document.querySelector('.atoms-list .config-cog'));
        await flush();
        expect(contents().some((node) => node.textContent.includes('Nothing to configure'))).toBe(true);
        expect(fetch).toHaveBeenCalledTimes(1);
    });

    it('drops "apply and save" when the settings open on top of another modal', async () => {
        modal.open({ content: 'Underlying dialog' });
        mockFetch(() => ({ success: true, html: editForm('<button type="submit">Apply</button><button data-apply-and-save>Apply and save</button>') }));
        click(document.querySelector('.atoms-list .config-cog'));
        await flush();
        expect(document.querySelector('[data-apply-and-save]')).toBeNull();
        expect(document.querySelector('.genesis-dialog button[type="submit"]')).not.toBeNull();
    });

    it('reports invalid settings without saving', async () => {
        const fetch = mockFetch(() => ({ success: true, html: '<form method="post" action="/save"><input name="title" required value=""><button type="submit">Apply</button></form>' }));
        click(document.querySelector('.atoms-list .config-cog'));
        await flush();
        const submit = document.querySelector('.genesis-dialog button[type="submit"]');
        click(submit);
        await flush();
        expect(fetch).toHaveBeenCalledTimes(1);
        expect(submit.querySelector('i').className).toContain('fa-exclamation-triangle');
        expect(document.querySelector('#g-notifications-container').textContent).not.toBe('');
    });

    it('shows a raw server response in a wide modal and a network error in a normal one', async () => {
        mockFetch((url) => url.endsWith('/edit')
            ? { success: true, html: editForm() }
            : new Response('Fatal error', { status: 500, headers: { 'content-type': 'text/html' } }));
        click(document.querySelector('.atoms-list .config-cog'));
        await flush();
        click(document.querySelector('.genesis-dialog button[type="submit"]'));
        await flush();
        const raw = contents().find((node) => node.textContent.includes('Fatal error'));
        expect(raw.style.width).toBe('90%');

        modal.closeAll();
        finishModalAnimations();
        mockFetch((url) => {
            if (url.endsWith('/edit')) return { success: true, html: editForm() };
            throw new TypeError('Failed to fetch');
        });
        click(document.querySelector('.atoms-list .config-cog'));
        await flush();
        click(document.querySelector('.genesis-dialog button[type="submit"]'));
        await flush();
        const network = contents().find((node) => node.textContent.includes('Failed to fetch'));
        expect(network.style.width).toBe('');
    });

    it('stores an enabled, non-inheriting atom and saves the page with "apply and save"', async () => {
        const save = vi.fn((event) => event.preventDefault());
        document.querySelector('[data-genesis-container]').insertAdjacentHTML('beforeend', '<button class="button-save">Save</button>');
        document.querySelector('.button-save').addEventListener('click', save);
        mockFetch((url) => url.endsWith('/edit')
            ? { success: true, html: editForm('<button data-apply-and-save>Apply and save</button>') }
            : { success: true, item: { id: 'a1', type: 'analytics', title: 'Tracking', attributes: { enabled: 1 }, inherit: {} } });
        const item = document.querySelector('.atoms-list [data-atom-picked]');
        item.setAttribute('data-tip', 'old');
        click(item.querySelector('.config-cog'));
        await flush();
        click(document.querySelector('[data-apply-and-save]'));
        await flush();
        expect(item.classList.contains('atom-disabled')).toBe(false);
        expect(item.classList.contains('g-inheriting')).toBe(false);
        expect(item.title).toBe('');
        expect(item.hasAttribute('data-tip')).toBe(false);
        expect(save).toHaveBeenCalledTimes(1);
    });

    it('describes an inheriting atom without atom id or includes', async () => {
        mockFetch((url) => url.endsWith('/edit')
            ? { success: true, html: editForm() }
            : { success: true, item: { id: 'a1', title: 'T', attributes: { enabled: 1 }, inherit: { outline: 'home' } } });
        const item = document.querySelector('.atoms-list [data-atom-picked]');
        item.querySelector('.atom-title').remove();
        click(item.querySelector('.config-cog'));
        await flush();
        click(document.querySelector('.genesis-dialog button[type="submit"]'));
        await flush();
        expect(item.getAttribute('data-tip')).toContain('ID: <br />Replace: ');
        expect(JSON.parse(item.getAttribute('data-atom-picked')).title).toBe('T');
    });

    it('does not touch the list when the edited atom was removed meanwhile', async () => {
        mockFetch((url) => url.endsWith('/edit')
            ? { success: true, html: editForm('<button data-apply-and-save>Apply and save</button>') }
            : { success: true, item: { id: 'a1', title: 'T', attributes: { enabled: 1 } } });
        const before = field().value;
        const item = document.querySelector('.atoms-list [data-atom-picked]');
        click(item.querySelector('.config-cog'));
        await flush();
        item.remove();
        // No save button on the page: "apply and save" only applies.
        click(document.querySelector('[data-apply-and-save]'));
        await flush();
        expect(field().value).toBe(before);
        expect(document.querySelectorAll('.genesis-dialog:not(.genesis-closing)')).toHaveLength(0);
    });
});
