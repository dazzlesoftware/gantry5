import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { click, fire, finishModalAnimations, flush, formBody, html, mockFetch } from '../../helpers.js';
import { menuEditor } from './fixture.js';

let menu, modal, toastr;

const node = (id) => document.querySelector(`#menu-editor [data-mm-id="${id}"]`);
const sizes = () => Array.from(document.querySelectorAll('.submenu-selector > [data-mm-id] input.column-pc')).map((input) => Number(input.value));

const reload = () => {
    modal.closeAll();
    finishModalAnimations();
    html(menuEditor());
    document.body.dispatchEvent(new Event('statechangeAfter'));
};

describe('menu/index (menu editor page)', () => {
    beforeAll(async () => {
        html(menuEditor());
        await import('@admin/ui/popover.js');
        menu = (await import('@admin/menu/index.js')).default;
        ({ modal, toastr } = (await import('@admin/ui/index.js')).default);
    });

    beforeEach(() => {
        reload();
        menu.menumanager.isNewParticle = false;
    });

    it('creates the menu manager from the editor markup', () => {
        expect(menu.menumanager.ordering[''][0]).toEqual(['home', 'about', 'extra-1']);
        expect(menu.menumanager.items.about.title).toBe('About');
    });

    it('removes a particle with its × button', () => {
        click(node('about/press').querySelector('[data-mm-item-remove] i'));
        expect(node('about/press')).toBeNull();
        expect(menu.menumanager.ordering.about[1]).toEqual([]);
        // the change is flagged on the save button (extra-items StepOne)
        expect(document.querySelector('[data-save] .changes-indicator')).not.toBeNull();
    });

    it('adds a top level particle through the + slot and loads its settings', async () => {
        const fetchMock = mockFetch(() => ({ success: true, html: '<div class="search"><input></div><div data-mm-type="x" data-mm-filter="logo"></div>' }));
        click(document.querySelector('[data-mm-root-dropzone]'));
        const choices = Array.from(document.querySelectorAll('.menu-add-choice')).map((choice) => choice.getAttribute('data-mm-add-type'));
        expect(choices).toEqual(['module', 'particle']);

        click(document.querySelector('.menu-add-choice[data-mm-add-type="particle"]'));
        finishModalAnimations();
        await flush();

        const added = node('__particle');
        expect(added).not.toBeNull();
        expect(added.getAttribute('data-mm-original-type')).toBe('particle');
        expect(added.classList.contains('g-menu-removable')).toBe(true);
        expect(added.querySelector('.menu-item-type.badge').textContent).toBe('particle');
        expect(menu.menumanager.ordering[''][0]).toContain('__particle');
        expect(fetchMock.calls[0].url).toBe('/admin/menu/select/particle');
        expect(fetchMock.calls[0].method).toBe('POST');

        // closing the picker without choosing cancels the pending item
        modal.close();
        finishModalAnimations();
        expect(node('__particle')).toBeNull();
        expect(menu.menumanager.ordering[''][0]).toEqual(['home', 'about', 'extra-1']);
    });

    it('adds a submenu item to the list whose + was clicked', async () => {
        mockFetch(() => ({ success: true, html: '' }));
        click(document.querySelectorAll('[data-mm-submenu-add]')[0]);
        click(document.querySelector('.menu-add-choice[data-mm-add-type="module"]'));
        await flush();
        expect(document.querySelectorAll('.submenu-items')[0].querySelector('[data-mm-id="about/__module"]')).not.toBeNull();
        expect(menu.menumanager.ordering.about[0]).toEqual(['about/team', 'about/jobs', 'about/__module']);
    });

    describe('column percentage inputs', () => {
        const input = (index) => document.querySelectorAll('.submenu-selector input.column-pc')[index];

        it('resizes the column and its neighbour when a value is typed', () => {
            const onEnd = vi.fn();
            menu.menumanager.on('dragEnd', onEnd);
            fire(input(0), 'focusin', {}, FocusEvent);
            input(0).value = '30';
            fire(input(0), 'keyup', { keyCode: 48 }, KeyboardEvent);
            expect(sizes()).toEqual([30, 70]);
            expect(onEnd).toHaveBeenCalledWith(menu.menumanager.map, 'inputChange');
            menu.menumanager.off('dragEnd', onEnd);
        });

        it('steps the value with the arrow keys within min/max', () => {
            fire(input(0), 'focusin', {}, FocusEvent);
            const up = fire(input(0), 'keydown', { keyCode: 38 }, KeyboardEvent);
            expect(up.defaultPrevented).toBe(true);
            expect(sizes()).toEqual([51, 49]);
            fire(input(0), 'keydown', { keyCode: 40 }, KeyboardEvent);
            fire(input(0), 'keydown', { keyCode: 40 }, KeyboardEvent);
            expect(sizes()).toEqual([49, 51]);
        });

        it('only accepts digits and editing keys', () => {
            expect(fire(input(0), 'keydown', { keyCode: 65 }, KeyboardEvent).defaultPrevented).toBe(true); // "a"
            expect(fire(input(0), 'keydown', { keyCode: 49 }, KeyboardEvent).defaultPrevented).toBe(false); // "1"
            expect(fire(input(0), 'keydown', { keyCode: 8 }, KeyboardEvent).defaultPrevented).toBe(false); // backspace
            expect(fire(input(0), 'keydown', { keyCode: 49, shiftKey: true }, KeyboardEvent).defaultPrevented).toBe(true); // "!"
        });

        it('restores the previous value when leaving an out of range value', () => {
            fire(input(0), 'focusin', {}, FocusEvent);
            input(0).value = '99';
            fire(input(0), 'keyup', { keyCode: 57 }, KeyboardEvent);
            expect(sizes()).toEqual([99, 50]); // ignored by the resizer
            fire(input(0), 'focusout', {}, FocusEvent);
            expect(input(0).value).toBe('50');
        });
    });

    it('adds a column and splits the row evenly', () => {
        click(document.querySelector('.add-column'));
        const ids = Array.from(document.querySelectorAll('.submenu-selector > [data-mm-id]')).map((column) => column.getAttribute('data-mm-id'));
        expect(ids).toEqual(['list-0', 'list-1', 'list-2']);
        expect(document.querySelector('[data-mm-id="list-2"] .submenu-items').children).toHaveLength(0);
        expect(menu.menumanager.ordering.about).toHaveLength(3);
        expect(sizes()).toEqual([33.3, 33.3, 33.3]);
    });

    it('deletes an empty column through its × corner', () => {
        click(document.querySelector('.add-column'));
        const list = document.querySelector('[data-mm-id="list-2"] .submenu-items');
        list.getBoundingClientRect = () => ({ left: 0, width: 100, top: 0, height: 50, right: 100, bottom: 50 });
        click(list, { clientX: 90, clientY: 10 }); // jsdom derives pageX/pageY from the client coordinates
        expect(document.querySelector('[data-mm-id="list-2"]')).toBeNull();
        expect(menu.menumanager.ordering.about).toHaveLength(2);
        expect(sizes()).toEqual([50, 50]);
    });

    describe('item settings', () => {
        const settingsForm = '<form method="post" action="/admin/menu/store/about/team"><input name="title" value="Our team"><button type="submit">Apply</button></form>';

        it('posts the item and applies the saved settings', async () => {
            const fetchMock = mockFetch((url) => url.includes('/store/')
                ? { success: true, path: 'about/team', item: { id: 'about/team', title: 'Our team', enabled: '0' }, html: '<span class="menu-item">Our team</span>' }
                : { success: true, html: settingsForm });
            const success = vi.spyOn(toastr, 'success');

            click(node('about/team').querySelector('.config-cog i'));
            await flush();
            expect(fetchMock.calls[0].url).toBe('/admin/menu/edit/about/team');
            expect(JSON.parse(formBody(fetchMock.calls[0].body).item)).toEqual({ id: 'about/team', title: 'Team', type: 'component' });

            click(document.querySelector('.genesis-dialog button[type="submit"]'));
            await flush();
            expect(fetchMock.calls[1].url).toBe('/admin/menu/store/about/team');
            expect(fetchMock.calls[1].body).toBe('title=Our%20team');
            expect(menu.menumanager.items['about/team'].title).toBe('Our team');
            expect(node('about/team').textContent).toContain('Our team');
            expect(node('about/team').classList.contains('g-menu-item-disabled')).toBe(true);
            expect(success).toHaveBeenCalled();
        });

        it('posts the global settings from the cog of the menu bar', async () => {
            const fetchMock = mockFetch(() => ({ success: true, html: '<p>settings</p>' }));
            click(document.querySelector('.global-menu-settings i'));
            await flush();
            expect(fetchMock.calls[0].url).toBe('/admin/menu/edit');
            expect(JSON.parse(formBody(fetchMock.calls[0].body).settings)).toEqual({ settings: { title: 'Main Menu' } });
        });

        it('reports an item missing from the menu data', () => {
            const error = vi.spyOn(toastr, 'error');
            node('home').setAttribute('data-mm-id', 'ghost');
            click(document.querySelector('[data-mm-id="ghost"] .config-cog'));
            expect(error).toHaveBeenCalledWith(expect.stringContaining('Unable to find'), 'Menu item unavailable');
            expect(document.querySelector('.genesis-dialog')).toBeNull();
        });

        it('shows the server error when applying fails', async () => {
            mockFetch((url) => url.includes('/store/')
                ? { success: false, message: 'Invalid menu item' }
                : { success: true, html: settingsForm });
            click(node('about/team').querySelector('.config-cog'));
            await flush();
            click(document.querySelector('.genesis-dialog button[type="submit"]'));
            await flush();
            expect(document.body.textContent).toContain('Invalid menu item');
            expect(menu.menumanager.items['about/team'].title).toBe('Team');
        });
    });
    describe('page wiring (more cases)', () => {
        it('keeps drag and drop away from the remove, + and add buttons', () => {
            const reached = vi.fn();
            document.addEventListener('pointerdown', reached);
            const press = (element) => element.dispatchEvent(new Event('pointerdown', { bubbles: true }));

            press(node('about/press').querySelector('[data-mm-item-remove] i'));
            press(document.querySelector('[data-mm-root-dropzone]'));
            press(document.querySelector('[data-mm-submenu-add]'));
            expect(reached).not.toHaveBeenCalled();

            press(node('home').querySelector('.menu-item'));
            press(node('home').querySelector('.menu-item-title').firstChild); // text node target
            expect(reached).toHaveBeenCalledTimes(2);
            document.removeEventListener('pointerdown', reached);
        });

        it('labels add choices without a title with their type', () => {
            document.querySelector('[data-mm-blocktype="module"] .title').remove();
            click(document.querySelector('[data-mm-root-dropzone]'));
            const labels = Array.from(document.querySelectorAll('.menu-add-choice span')).map((label) => label.textContent);
            expect(labels).toEqual(['module', 'Particle']);
        });

        it('adds to the top level when the list of the clicked + left the page', async () => {
            mockFetch(() => ({ success: true, html: '' }));
            click(document.querySelectorAll('[data-mm-submenu-add]')[0]);
            document.querySelector('[data-genesis-menu-columns]').replaceChildren();
            click(document.querySelector('.menu-add-choice[data-mm-add-type="module"]'));
            await flush();
            expect(node('__module')).not.toBeNull();
            expect(menu.menumanager.ordering[''][0]).toContain('__module');
        });

        it('ignores navigation to pages without the menu editor', () => {
            const current = menu.menumanager.ordering;
            html('<div data-genesis-container><p>Other page</p></div>');
            document.body.dispatchEvent(new Event('statechangeAfter'));
            expect(menu.menumanager.ordering).toBe(current);
        });
    });

    describe('column percentage inputs (more cases)', () => {
        const input = (index) => document.querySelectorAll('.submenu-selector input.column-pc')[index];
        const keydown = (init) => fire(input(0), 'keydown', init, KeyboardEvent).defaultPrevented;

        it('lets editing shortcuts, navigation keys and the numeric keypad through', () => {
            expect(keydown({ keyCode: 97 })).toBe(false); // numpad 1
            expect(keydown({ keyCode: 37 })).toBe(false); // left
            expect(keydown({ keyCode: 65, ctrlKey: true })).toBe(false); // Ctrl+A
            expect(keydown({ keyCode: 82, ctrlKey: true })).toBe(false); // Ctrl+R
            expect(keydown({ keyCode: 82, metaKey: true })).toBe(false); // Cmd+R
            expect(keydown({ keyCode: 82 })).toBe(true); // "r"
        });

        it('lets Cmd+A select the value on macOS (regression)', () => {
            expect(keydown({ keyCode: 65, metaKey: true })).toBe(false);
        });

        it('ignores empty values and a column without neighbour', () => {
            fire(input(0), 'focusin', {}, FocusEvent);
            input(0).value = '';
            fire(input(0), 'keyup', { keyCode: 8 }, KeyboardEvent);
            expect(node('list-1').querySelector('input').value).toBe('50');

            node('list-1').remove();
            input(0).value = '30';
            fire(input(0), 'keyup', { keyCode: 51 }, KeyboardEvent);
            expect(node('list-0').style.flex).toBe('0 0 50%');
        });
    });

    describe('columns (more cases)', () => {
        const columnIds = () => Array.from(document.querySelectorAll('.submenu-selector > [data-mm-id]')).map((column) => column.getAttribute('data-mm-id'));

        it('does not add a second column while the only one is empty', () => {
            menu.menumanager.activateExtraItem(node('extra-1'));
            click(document.querySelector('.add-column'));
            expect(columnIds()).toEqual(['list-0']);
            expect(menu.menumanager.ordering['extra-1']).toEqual([[]]);
        });

        it('creates the ordering of the active item when adding a column', () => {
            delete menu.menumanager.ordering.about;
            click(document.querySelector('.add-column'));
            expect(columnIds()).toEqual(['list-0', 'list-1', 'list-2']);
            expect(menu.menumanager.ordering.about).toEqual([[], []]);
        });

        it('ignores an add button outside the columns', () => {
            document.querySelector('#menu-editor').insertAdjacentHTML('beforeend', '<span class="add-column stray"></span>');
            click(document.querySelector('.add-column.stray'));
            expect(columnIds()).toEqual(['list-0', 'list-1']);
        });

        it('deletes an empty column from a touch on its × corner', () => {
            click(document.querySelector('.add-column'));
            const list = document.querySelector('[data-mm-id="list-2"] .submenu-items');
            list.getBoundingClientRect = () => ({ left: 0, width: 100, top: 0, height: 50, right: 100, bottom: 50 });
            const touch = new Event('touchend', { bubbles: true, cancelable: true });
            touch.changedTouches = [{ pageX: 90, pageY: 10 }];
            list.dispatchEvent(touch);
            expect(columnIds()).toEqual(['list-0', 'list-1']);
            expect(menu.menumanager.ordering.about).toHaveLength(2);
        });

        it('keeps the column when the click misses the ×, there is no active item or it is the last column', () => {
            click(document.querySelector('.add-column'));
            const list = () => document.querySelector('[data-mm-id="list-2"] .submenu-items');
            list().getBoundingClientRect = () => ({ left: 0, width: 100, top: 0, height: 50, right: 100, bottom: 50 });
            click(list(), { clientX: 10, clientY: 10 });
            expect(columnIds()).toEqual(['list-0', 'list-1', 'list-2']);

            node('about').classList.remove('active');
            click(list(), { clientX: 90, clientY: 10 });
            expect(columnIds()).toEqual(['list-0', 'list-1', 'list-2']);
            expect(menu.menumanager.ordering.about).toHaveLength(3);

            reload();
            menu.menumanager.activateExtraItem(node('extra-1'));
            const only = document.querySelector('[data-genesis-menu-columns] .submenu-items');
            only.replaceChildren();
            only.getBoundingClientRect = () => ({ left: 0, width: 100, top: 0, height: 50, right: 100, bottom: 50 });
            click(only, { clientX: 90, clientY: 10 });
            expect(columnIds()).toEqual(['list-0']);
        });
    });

    describe('item settings (more cases)', () => {
        const settingsDialog = (form = '') => `
            <h4><span data-title-editable="Team">Team</span></h4>
            <span class="g-urltemplate"></span>
            <div class="search"><input type="text"></div>
            <div data-mm-type="a" data-mm-filter="logo brand">Logo</div>
            <div data-mm-type="b"><span data-mm-filter="menu login">Login</span></div>
            ${form}`;

        const openSettings = async (handler, cog = node('about/team').querySelector('.config-cog')) => {
            const fetchMock = mockFetch(handler);
            click(cog);
            await flush();
            return fetchMock;
        };

        it('lets the dialog be closed from the overlay when loading fails', async () => {
            await openSettings(() => ({ success: false, message: 'Not allowed' }));
            const dialog = document.querySelector('.genesis-dialog');
            expect(dialog.textContent).toContain('Not allowed');
            click(dialog);
            expect(dialog.classList.contains('genesis-closing')).toBe(true);
        });

        it('wires the title, url template and search of the loaded settings', async () => {
            const templated = vi.fn();
            document.body.addEventListener('input', (event) => { if (event.target.matches('.g-urltemplate')) templated(); });
            await openSettings(() => ({ success: true, html: settingsDialog() }));
            expect(templated).toHaveBeenCalled();

            const title = document.querySelector('.genesis-dialog [data-title-editable]');
            const endEdit = (detail) => title.dispatchEvent(new CustomEvent('genesis:title-edit-end', { detail }));
            endEdit({ title: 'Our team', original: 'Team' });
            expect(title.textContent).toBe('Team'); // a non empty title is left to the title editor
            endEdit({ title: '   ', original: 'Team' });
            expect(title.textContent).toBe('Team');
            expect(title.getAttribute('data-title-editable')).toBe('Team');
            endEdit(null);
            expect(title.textContent).toBe('Title');

            const search = document.querySelector('.genesis-dialog .search input');
            const visible = () => Array.from(document.querySelectorAll('.genesis-dialog [data-mm-type]')).filter((block) => !block.classList.contains('hidden')).map((block) => block.getAttribute('data-mm-type'));
            search.value = 'bra';
            search.dispatchEvent(new Event('input'));
            expect(visible()).toEqual(['a']);
            search.value = 'log';
            search.dispatchEvent(new Event('input'));
            expect(visible()).toEqual(['a', 'b']);
            search.value = '';
            search.dispatchEvent(new Event('input'));
            expect(visible()).toEqual(['a', 'b']);

            await new Promise((resolve) => setTimeout(resolve, 10));
            expect(document.activeElement).toBe(search);
        });

        it('does not send invalid fields', async () => {
            const fetchMock = await openSettings(() => ({ success: true, html: '<form method="post" action="/admin/menu/store/about/team"><input name="title" required value=""><button type="submit">Apply</button></form>' }));
            const error = vi.spyOn(toastr, 'error');
            const apply = document.querySelector('.genesis-dialog button[type="submit"]');
            click(apply);
            await flush();
            expect(error).toHaveBeenCalled();
            expect(fetchMock.calls).toHaveLength(1);
            expect(apply.disabled).toBe(false);
            expect(apply.querySelector('.fa-exclamation-triangle')).not.toBeNull();
        });

        it('ignores a form without submit buttons', async () => {
            const fetchMock = await openSettings(() => ({ success: true, html: '<form action="/x"><input name="title" value="A"></form>' }));
            fire(document.querySelector('.genesis-dialog input'), 'keydown', { keyCode: 13 }, KeyboardEvent);
            expect(fetchMock.calls).toHaveLength(1);
        });

        it('stores the global settings and posts to the form defaults', async () => {
            const fetchMock = await openSettings((url) => (url.includes('/edit')
                ? { success: true, html: '<form><input name="settings[title]" value="Top"><button type="submit">Apply</button></form>' }
                : { success: true, settings: { settings: { title: 'Top' } } }), document.querySelector('.global-menu-settings'));
            click(document.querySelector('.genesis-dialog button[type="submit"]'));
            await flush();
            expect(fetchMock.calls[1].method).toBe('POST');
            expect(formBody(fetchMock.calls[1].body)).toEqual({ 'settings[title]': 'Top' });
            expect(menu.menumanager.settings).toEqual({ settings: { title: 'Top' } });
        });

        it('stores a particle under the id of its menu entry and reads its enabled state from the options', async () => {
            await openSettings((url) => (url.includes('/store')
                ? { success: true, item: { type: 'particle', title: 'News', options: { particle: { enabled: '1' } } }, html: '<span class="menu-item">News</span>' }
                : { success: true, html: '<form method="post" action="/admin/menu/store/press"><input name="title" value="News"><button type="submit">Apply</button></form>' }),
            node('about/press').querySelector('.config-cog'));
            node('about/press').classList.add('g-menu-item-disabled');
            click(document.querySelector('.genesis-dialog button[type="submit"]'));
            await flush();
            expect(menu.menumanager.items['about/press'].title).toBe('News');
            expect(node('about/press').textContent).toContain('News');
            expect(node('about/press').classList.contains('g-menu-item-disabled')).toBe(false);
        });

        it('shows the raw server answer full width when it has no message', async () => {
            await openSettings((url) => (url.includes('/store')
                ? { success: false }
                : { success: true, html: '<form method="post" action="/admin/menu/store/x"><input name="title" value="A"><button type="submit">Apply</button></form>' }));
            click(document.querySelector('.genesis-dialog button[type="submit"]'));
            await flush();
            const dialogs = document.querySelectorAll('.genesis-dialog');
            expect(dialogs).toHaveLength(2);
            expect(dialogs[1].querySelector('.genesis-content').style.width).toBe('90%');
        });

        it('saves the menu after "apply and save", when there is a save button', async () => {
            const handler = (url) => (url.includes('/store')
                ? { success: true, path: 'about/team', item: { id: 'about/team', title: 'Team' } }
                : { success: true, html: '<form method="post" action="/admin/menu/store/about/team"><input name="title" value="Team"><button type="button" data-apply-and-save>Apply and save</button></form>' });
            const saved = vi.fn((event) => event.preventDefault());
            document.querySelector('.button-save').addEventListener('click', saved);
            await openSettings(handler);
            click(document.querySelector('.genesis-dialog [data-apply-and-save]'));
            await flush();
            expect(saved).toHaveBeenCalledTimes(1);

            reload();
            const success = vi.spyOn(toastr, 'success');
            document.querySelector('.button-save').remove();
            await openSettings(handler);
            click(document.querySelector('.genesis-dialog [data-apply-and-save]'));
            await flush();
            expect(success).toHaveBeenCalled();
        });
    });
});
