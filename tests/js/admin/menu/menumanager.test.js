import { beforeEach, describe, expect, it, vi } from 'vitest';
import MenuManager from '@admin/menu/menumanager.js';
import Resizer from '@admin/menu/drag.resizer.js';
import dom from '@admin/ui/popover.js'; // provides dom().position() used while dragging
import { html } from '../../helpers.js';
import { items, menuEditor, ordering } from './fixture.js';

const node = (id) => document.querySelector(`[data-mm-id="${id}"]`);
const ids = (list) => Array.from(list.children).map((child) => child.getAttribute('data-mm-id') || child.className);
const lists = () => document.querySelectorAll('[data-genesis-menu-columns] .submenu-items');
const topLevel = () => document.querySelector('#menu-editor .g-toplevel');

const create = (options = {}) => new MenuManager('[data-mm-container]', {
    delegate: '.genesis-mm-particles-picker ul li, #menu-editor > section ul li, .submenu-column, .submenu-column li[data-mm-id], .column-container .col',
    droppables: '#menu-editor [data-mm-id], #menu-editor [data-mm-root-dropzone]',
    catchClick: true,
    ...options
});

describe('menu/menumanager', () => {
    let manager;

    beforeEach(() => {
        html(menuEditor());
        manager = create();
    });

    it('reads settings, ordering and items from #menu-editor and keeps a pristine copy in map', () => {
        expect(manager.ordering).toEqual(ordering());
        expect(manager.items).toEqual(items());
        expect(manager.settings).toEqual({ settings: { title: 'Main Menu' } });

        manager.ordering[''][0].push('new');
        expect(manager.map.ordering[''][0]).toEqual(['home', 'about', 'extra-1']);
        expect(manager.dragdrop).toBeDefined();
        expect(manager.resizer).toBeDefined();
    });

    it('does nothing without a container', () => {
        const empty = new MenuManager(null, {});
        expect(empty.dragdrop).toBeUndefined();
        expect(empty.map).toEqual({});
    });

    it('refresh() re-reads the editor and rebinds drag and drop', () => {
        const detach = vi.spyOn(manager.dragdrop, 'detach');
        manager.refresh();
        expect(detach).toHaveBeenCalled();
    });

    describe('removeItem', () => {
        it('removes a particle from its column ordering and from the items', () => {
            const onEnd = vi.fn();
            manager.on('dragEnd', onEnd);
            manager.removeItem(node('about/press'));
            expect(node('about/press')).toBeNull();
            expect(manager.ordering.about).toEqual([['about/team', 'about/jobs'], []]);
            expect(manager.items['about/press']).toBeUndefined();
            expect(onEnd).toHaveBeenCalledWith(manager.map, 'reorder');
        });

        it('removes a top level particle from the root ordering', () => {
            manager.removeItem(node('extra-1'));
            expect(manager.ordering[''][0]).toEqual(['home', 'about']);
        });

        it('refuses to remove regular menu items', () => {
            manager.removeItem(node('about/team'));
            expect(node('about/team')).not.toBeNull();
            expect(manager.items['about/team']).toBeDefined();
        });
    });

    describe('click', () => {
        it('activates a regular item and follows its ajax link', () => {
            const link = node('home').querySelector('a.menu-item');
            const followed = vi.fn((event) => event.preventDefault());
            link.addEventListener('click', followed);
            manager.click({ target: link }, dom(node('home')));
            expect(node('home').classList.contains('active')).toBe(true);
            expect(node('about').classList.contains('active')).toBe(false);
            expect(followed).toHaveBeenCalledTimes(1);
        });

        it('opens an empty first column for a top level particle', () => {
            const updateMax = vi.spyOn(manager.resizer, 'updateMaxValues');
            manager.click({ target: node('extra-1') }, dom(node('extra-1')));
            const list = document.querySelector('[data-genesis-menu-columns] .submenu-items');
            expect(list.getAttribute('data-mm-base')).toBe('extra-1');
            expect(list.querySelector('[data-mm-submenu-add]')).not.toBeNull();
            expect(manager.ordering['extra-1']).toEqual([[]]);
            expect(node('extra-1').classList.contains('active')).toBe(true);
            expect(updateMax).toHaveBeenCalled();
        });

        it('ignores clicks on the add block picker', () => {
            const picker = document.querySelector('.g-menu-addblock li');
            expect(manager.click({ target: picker }, dom(picker))).toBe(false);
        });
    });

    describe('adding items', () => {
        it('adds a pending top level item before the + slot and can cancel it', () => {
            const onEnd = vi.fn();
            manager.on('dragEnd', onEnd);
            manager.beginTopLevelAdd('particle');

            const pending = node('__particle', document.querySelector('#menu-editor'));
            const added = document.querySelector('#menu-editor [data-mm-id="__particle"]');
            expect(added).not.toBeNull();
            expect(added.nextElementSibling.classList.contains('menu-root-dropzone')).toBe(true);
            expect(added.getAttribute('data-mm-level')).toBe('1');
            expect(added.classList.contains('col-auto')).toBe(true);
            expect(manager.ordering[''][0]).toEqual(['home', 'about', 'extra-1', '__particle']);
            expect(manager.isNewParticle).toBe(true);
            expect(onEnd).toHaveBeenCalledWith(manager.map, 'reorder');
            expect(pending).not.toBeNull();

            // a second add is ignored while one is pending
            manager.beginTopLevelAdd('module');
            expect(document.querySelector('#menu-editor [data-mm-id="__module"]')).toBeNull();

            manager.cancelPendingItem();
            expect(document.querySelector('#menu-editor [data-mm-id="__particle"]')).toBeNull();
            expect(manager.ordering[''][0]).toEqual(['home', 'about', 'extra-1']);
            expect(manager.isNewParticle).toBe(false);
        });

        it('adds a pending submenu item to the column of the clicked list', () => {
            const list = document.querySelectorAll('.submenu-items')[1];
            manager.beginSubmenuAdd('module', list);
            const added = list.querySelector('[data-mm-id="about/__module"]');
            expect(added).not.toBeNull();
            expect(added.getAttribute('data-mm-level')).toBe('3');
            expect(manager.ordering.about[1]).toEqual(['about/press', 'about/__module']);
            expect(manager.itemLevel).toBe(3);
        });
    });

    describe('dragging', () => {
        const drag = (id) => {
            const element = dom(node(id));
            manager.dragdrop.element = element;
            manager.start({}, element);
            return element;
        };

        it('start() lifts the item and leaves a placeholder clone behind', () => {
            drag('about/team');
            expect(manager.type).toBe('columns_items');
            expect(manager.itemID).toBe('about/team');
            expect(manager.original.hasClass('original-placeholder')).toBe(true);
            expect(node('about/team').style.position).toBe('fixed');
            expect(document.querySelector('.submenu-column').classList.contains('moving')).toBe(true);
        });

        it('only sorts items of the same level', () => {
            drag('about/team');
            manager.dragdrop.matched = true;
            manager.location({}, { x: 'after', y: 'below' }, node('home'));
            expect(manager.dragdrop.matched).toBe(false);
        });

        it('places the placeholder above or below a sibling of the same column', () => {
            drag('about/team');
            manager.dragdrop.matched = true;
            manager.location({}, { x: 'after', y: 'below' }, node('about/jobs'));
            const placeholder = document.querySelector('[data-mm-placeholder]');
            expect(placeholder.previousElementSibling).toBe(node('about/jobs'));
            expect(placeholder.style.display).toBe('block');
            expect(manager.targetLevel).toBe('2');
        });

        it('reorders an item and rewrites the column ordering on stop', () => {
            const element = drag('about/team');
            const onEnd = vi.fn();
            manager.on('dragEnd', onEnd);
            manager.dragdrop.matched = node('about/jobs');
            manager.location({}, { x: 'after', y: 'below' }, node('about/jobs'));
            manager.stop({}, node('about/jobs'), element);

            const list = Array.from(document.querySelectorAll('.submenu-items')[0].querySelectorAll('[data-mm-id]')).map((li) => li.getAttribute('data-mm-id'));
            expect(list).toEqual(['about/jobs', 'about/team']);
            expect(manager.ordering.about[0]).toEqual(['about/jobs', 'about/team']);
            expect(document.querySelector('.original-placeholder')).toBeNull();
            expect(onEnd).toHaveBeenCalledWith(manager.map, 'reorder');
        });

        it('allows sorting third level items within their own column (regression)', () => {
            html(menuEditor({ level3: true }));
            manager = create();
            const element = drag('about/team/a');
            manager.dragdrop.matched = node('about/team/c');
            manager.location({}, { x: 'after', y: 'below' }, node('about/team/c'));
            expect(document.querySelector('[data-mm-placeholder]').previousElementSibling).toBe(node('about/team/c'));

            manager.stop({}, node('about/team/c'), element);
            expect(manager.ordering['about/team'][0]).toEqual(['about/team/b', 'about/team/c', 'about/team/a']);
        });

        it('cleans up when the drop has no target', () => {
            const element = drag('about/team');
            manager.dragdrop.matched = false;
            manager.nolocation({});
            manager.stop({}, null, element);
            manager.stopAnimation();
            expect(document.querySelector('[data-mm-placeholder]')).toBeNull();
            expect(document.querySelector('.original-placeholder')).toBeNull();
            expect(node('about/team').hasAttribute('style')).toBe(false);
            expect(manager.ordering.about[0]).toEqual(['about/team', 'about/jobs']);
        });
    });
    describe('setup', () => {
        it('refresh() does nothing without a container', () => {
            const empty = new MenuManager(null);
            empty.refresh();
            expect(empty.dragdrop).toBeUndefined();
        });

        it('binds drag and drop on a page without the menu editor and reads no data', () => {
            html('<form data-mm-container></form>');
            const page = create();
            expect(page.dragdrop).toBeDefined();
            expect(page.settings).toBeUndefined();
            expect(page.map).toEqual({});
        });

        it('limits the column inputs on refresh, but only when the editor has columns', () => {
            const updateMax = vi.spyOn(Resizer.prototype, 'updateMaxValues');
            manager.refresh();
            expect(updateMax).toHaveBeenCalledTimes(1);
            expect(Array.from(updateMax.mock.calls[0][0]).map((column) => column.getAttribute('data-mm-id'))).toEqual(['list-0', 'list-1']);

            updateMax.mockClear();
            document.querySelector('[data-genesis-menu-columns]').remove();
            manager.refresh();
            expect(updateMax).not.toHaveBeenCalled();
            expect(manager.ordering).toEqual(ordering());
        });
    });

    describe('click (more cases)', () => {
        it('a click on a column ends any pending drag animation', () => {
            const element = dom(node('about/team'));
            manager.dragdrop.element = element;
            manager.start({}, element);
            const column = node('list-0');
            expect(manager.click({ target: column }, dom(column))).toBe(true);
            expect(document.querySelector('.submenu-column').classList.contains('moving')).toBe(false);
            expect(node('about/team').hasAttribute('style')).toBe(false);
            expect(document.querySelector('.original-placeholder')).toBeNull();
        });

        it('emits click on elements without an ajax link and does not change the active item', () => {
            const column = document.querySelector('.submenu-add-slot');
            const onClick = vi.fn();
            dom(column).on('click', onClick);
            manager.click({ target: column }, dom(column));
            expect(onClick).toHaveBeenCalledTimes(1);
            expect(column.classList.contains('active')).toBe(false);
            expect(node('about').classList.contains('active')).toBe(true);
        });

        it('activates a lone item without siblings', () => {
            ['about', 'extra-1'].forEach((id) => node(id).remove());
            topLevel().querySelector('.menu-root-dropzone').remove();
            manager.click({ target: node('home') }, dom(node('home')));
            expect(node('home').classList.contains('active')).toBe(true);
        });
    });

    describe('activateExtraItem', () => {
        it('keeps the existing columns of the particle and adds one when it has none', () => {
            manager.ordering['extra-1'] = [['extra-1/a']];
            manager.activateExtraItem(node('extra-1'));
            expect(manager.ordering['extra-1']).toEqual([['extra-1/a']]);

            manager.ordering['extra-1'] = [];
            manager.activateExtraItem(node('extra-1'));
            expect(manager.ordering['extra-1']).toEqual([[]]);
        });

        it('does nothing without an id or a columns container', () => {
            const before = document.querySelector('[data-genesis-menu-columns]').innerHTML;
            const anonymous = document.createElement('li');
            manager.activateExtraItem(anonymous);
            expect(document.querySelector('[data-genesis-menu-columns]').innerHTML).toBe(before);

            document.querySelector('[data-genesis-menu-columns]').remove();
            manager.activateExtraItem(node('extra-1'));
            expect(node('extra-1').classList.contains('active')).toBe(false);
            expect(manager.ordering['extra-1']).toBeUndefined();
        });
    });

    describe('removeItem (more cases)', () => {
        it('ignores a missing element', () => {
            const onEnd = vi.fn();
            manager.on('dragEnd', onEnd);
            manager.removeItem(null);
            expect(onEnd).not.toHaveBeenCalled();
        });

        it('removes a third level particle from the single column of its parent', () => {
            html(menuEditor({ level3: true }));
            manager = create();
            node('about/team/b').setAttribute('data-mm-original-type', 'particle');
            manager.removeItem(node('about/team/b'));
            expect(manager.ordering['about/team']).toEqual([['about/team/a', 'about/team/c']]);
            expect(manager.items['about/team/b']).toBeUndefined();
        });

        it('treats an item without level or list as a root item and tolerates a missing ordering', () => {
            const loose = document.createElement('div');
            loose.setAttribute('data-mm-id', 'loose');
            loose.setAttribute('data-mm-original-type', 'module');
            document.body.appendChild(loose);
            manager.items.loose = { id: 'loose' };
            delete manager.ordering[''];
            manager.removeItem(loose);
            expect(loose.isConnected).toBe(false);
            expect(manager.items.loose).toBeUndefined();
            expect(manager.ordering['']).toBeUndefined();
        });
    });

    describe('adding items (more cases)', () => {
        it('creates the root ordering when it is missing', () => {
            delete manager.ordering[''];
            manager.beginTopLevelAdd('module');
            expect(manager.ordering['']).toEqual([['__module']]);
            manager.cancelPendingItem();

            manager.ordering[''] = [];
            manager.beginTopLevelAdd('module');
            expect(manager.ordering['']).toEqual([['__module']]);
        });

        it('ignores unknown block types and missing add slots', () => {
            const onEnd = vi.fn();
            manager.on('dragEnd', onEnd);
            manager.beginTopLevelAdd('widget');
            manager.beginSubmenuAdd('widget', lists()[0]);
            manager.beginSubmenuAdd('module', null);
            lists()[0].querySelector('.submenu-add-slot').remove();
            manager.beginSubmenuAdd('module', lists()[0]);
            topLevel().querySelector('.menu-root-dropzone').remove();
            manager.beginTopLevelAdd('module');
            expect(onEnd).not.toHaveBeenCalled();
            expect(document.querySelector('#menu-editor [data-mm-id*="__"]')).toBeNull();
        });

        it('adds to a list of a new parent, defaulting to the first column and level two', () => {
            const list = lists()[0];
            list.setAttribute('data-mm-base', 'home');
            list.removeAttribute('data-mm-base-level');
            node('list-0').removeAttribute('data-mm-id');
            manager.beginSubmenuAdd('particle', list);
            expect(manager.ordering.home).toEqual([['home/__particle']]);
            expect(list.querySelector('[data-mm-id="home/__particle"]').getAttribute('data-mm-level')).toBe('2');

            manager.cancelPendingItem();
            expect(manager.ordering.home).toEqual([[]]);
            expect(list.querySelector('[data-mm-id="home/__particle"]')).toBeNull();
        });

        it('adds to an empty second column', () => {
            manager.ordering.about = [['about/team', 'about/jobs']];
            manager.beginSubmenuAdd('module', lists()[1]);
            expect(manager.ordering.about[1]).toEqual(['about/__module']);
        });

        it('cancelPendingItem() is a no-op without a pending item and skips empty orderings', () => {
            manager.cancelPendingItem();
            expect(manager.ordering).toEqual(ordering());

            manager.beginTopLevelAdd('particle');
            manager.ordering.empty = null;
            manager.ordering.flat = ['not-a-column'];
            manager.cancelPendingItem();
            expect(manager.ordering['']).toEqual([['home', 'about', 'extra-1']]);
            expect(manager.ordering.flat).toEqual(['not-a-column']);
        });
    });

    describe('dragging (more cases)', () => {
        const drag = (target) => {
            const element = dom(typeof target === 'string' ? node(target) : target);
            manager.dragdrop.element = element;
            manager.start({}, element);
            return element;
        };
        const placeholder = () => document.querySelector('[data-mm-placeholder]');

        it('moveOnce() fades the original placeholder', () => {
            drag('about/team');
            manager.moveOnce(node('about/team'));
            expect(document.querySelector('.original-placeholder').style.opacity).toBe('0.5');
        });

        it('reorders top level items side by side and keeps the active item active', () => {
            const element = drag('about');
            expect(manager.type).toBe('main');
            expect(manager.wasActive).toBe(true);
            manager.dragdrop.matched = node('home');
            manager.location({}, { x: 'before', y: 'above' }, node('home'));
            expect(placeholder().nextElementSibling).toBe(node('home'));
            expect(placeholder().classList.contains('in-between')).toBe(true);

            manager.stop({}, node('home'), element);
            expect(manager.ordering[''][0]).toEqual(['about', 'home', 'extra-1']);
            expect(node('about').classList.contains('active')).toBe(true);
            manager.stopAnimation();
            expect(node('about').classList.contains('active')).toBe(true);
        });

        it('places the placeholder above a column item', () => {
            drag('about/jobs');
            manager.location({}, { x: 'before', y: 'above' }, node('about/team'));
            expect(placeholder().nextElementSibling).toBe(node('about/team'));
            expect(placeholder().classList.contains('in-between')).toBe(false);
        });

        it('does not show a placeholder where the drop would not change the order (regression)', () => {
            // about/team is right before about/jobs: dropping below it is a no-op
            drag('about/jobs');
            manager.location({}, { x: 'after', y: 'below' }, node('about/team'));
            expect(manager.placeholder[0].style.display).toBe('none');
            expect(manager.targetLevel).toBeUndefined();

            // the same for the top level row, left/right
            manager.stopAnimation();
            manager = create();
            drag('about');
            manager.location({}, { x: 'before', y: 'above' }, node('extra-1'));
            expect(manager.placeholder[0].style.display).toBe('none');
            manager.location({}, { x: 'after', y: 'above' }, node('home'));
            expect(manager.placeholder[0].style.display).toBe('none');
            manager.location({}, { x: 'before', y: 'above' }, node('home'));
            expect(manager.placeholder[0].style.display).toBe('block');
        });

        it('compares the drop target with the nearest sibling, not the first one (regression)', () => {
            html(menuEditor({ level3: true }));
            manager = create();
            drag('about/team/c');
            manager.location({}, { x: 'after', y: 'below' }, node('about/team/b'));
            expect(manager.placeholder[0].style.display).toBe('none');
            manager.location({}, { x: 'after', y: 'below' }, node('about/team/a'));
            expect(placeholder().previousElementSibling).toBe(node('about/team/a'));
        });

        it('rewrites the column ordering once when sorting within a column (regression)', () => {
            const element = drag('about/team');
            const writes = [];
            manager.ordering.about = new Proxy(manager.ordering.about, {
                set(target, key, value) { writes.push(key); target[key] = value; return true; }
            });
            manager.dragdrop.matched = node('about/jobs');
            manager.location({}, { x: 'after', y: 'below' }, node('about/jobs'));
            manager.stop({}, node('about/jobs'), element);
            expect(writes).toEqual(['0']);
            expect(manager.ordering.about[0]).toEqual(['about/jobs', 'about/team']);
        });

        it('rejects dropping an item on its own column or a column of another level', () => {
            drag('about/team');
            manager.dragdrop.matched = true;
            manager.location({}, { x: 'after', y: 'below' }, node('list-0'));
            expect(manager.dragdrop.matched).toBe(false);
            expect(manager.addNewItem).toBe(false);

            manager.stopAnimation();
            html(menuEditor({ level3: true }));
            document.querySelector('.submenu-selector').insertAdjacentHTML('beforeend',
                '<div class="col" data-mm-id="list-1"><div class="submenu-column"><ul class="submenu-items" data-mm-base="about" data-mm-base-level="2"><li data-mm-id="about/x" data-mm-level="2"></li></ul></div></div>');
            manager = create();
            drag('about/team/a');
            manager.dragdrop.matched = true;
            manager.location({}, { x: 'after', y: 'below' }, node('list-1'));
            expect(manager.dragdrop.matched).toBe(false);
            expect(manager.addNewItem).toBe(false);

            // nor next to an item of another column on level three
            manager.dragdrop.matched = true;
            node('about/x').setAttribute('data-mm-level', '3');
            manager.location({}, { x: 'after', y: 'below' }, node('about/x'));
            expect(manager.dragdrop.matched).toBe(false);
        });

        it('moves an item to the bottom of another column, above its + slot', () => {
            const element = drag('about/team');
            manager.dragdrop.matched = true;
            manager.location({}, { x: 'after', y: 'below' }, node('list-1'));
            expect(manager.addNewItem[0]).toBe(lists()[1]);
            expect(manager.targetLevel).toBe(2);
            expect(manager.dragdrop.matched).toBe(false);

            // drag.drop passes the (now false) match as the target
            manager.stop({}, false, element);
            manager.stopAnimation();
            expect(ids(lists()[0])).toEqual(['about/jobs', 'submenu-add-slot']);
            expect(ids(lists()[1])).toEqual(['about/press', 'about/team', 'submenu-add-slot']);
            expect(manager.ordering.about).toEqual([['about/jobs'], ['about/press', 'about/team']]);
            expect(node('about/team').hasAttribute('style')).toBe(false);
        });

        it('appends to the end of a list without a + slot', () => {
            lists()[1].querySelector('.submenu-add-slot').remove();
            drag('about/team');
            manager.location({}, { x: 'after', y: 'below' }, node('list-1'));
            expect(lists()[1].lastElementChild).toBe(placeholder());
        });

        it('empties the source column when its last item leaves', () => {
            const element = drag('about/press');
            manager.dragdrop.matched = node('about/jobs');
            manager.location({}, { x: 'after', y: 'below' }, node('about/jobs'));
            manager.stop({}, node('about/jobs'), element);
            expect(manager.ordering.about).toEqual([['about/team', 'about/jobs', 'about/press'], []]);
            expect(manager.items['about/press'].title).toBe('Press');
        });

        it('rejects a column dropped onto a menu item', () => {
            drag('list-0');
            manager.dragdrop.matched = true;
            manager.location({}, { x: 'after', y: 'below' }, node('about/press'));
            expect(manager.dragdrop.matched).toBe(false);
        });

        it('reorders columns and swaps their orderings', () => {
            const element = drag('list-0');
            expect(manager.type).toBe('column');
            expect(manager.placeholder[0].tagName).toBe('DIV');
            expect(node('list-1').querySelector('.submenu-column').style.pointerEvents).toBe('none');

            manager.dragdrop.matched = node('list-1');
            manager.location({}, { x: 'after', y: 'below' }, node('list-1'));
            expect(placeholder().previousElementSibling).toBe(node('list-1'));

            manager.stop({}, node('list-1'), element);
            const columns = Array.from(document.querySelectorAll('.submenu-selector > [data-mm-id]'));
            expect(columns.map((column) => column.querySelector('.submenu-items [data-mm-id]').getAttribute('data-mm-id'))).toEqual(['about/press', 'about/team']);
            expect(columns.map((column) => column.getAttribute('data-mm-id'))).toEqual(['list-0', 'list-1']);
            expect(manager.ordering.about).toEqual([['about/press'], ['about/team', 'about/jobs']]);
            expect(manager.items.about.columns).toEqual([50, 50]);
            expect(columns[0].querySelector('.submenu-column').hasAttribute('style')).toBe(false);
        });

        it('keeps the width of a dragged column once the drop animation ends (regression)', () => {
            // the page wiring (extra-items) resets the drag type on every dragEnd
            manager.on('dragEnd', function() { this.type = undefined; });
            const element = drag('list-0');
            manager.dragdrop.matched = node('list-1');
            manager.location({}, { x: 'after', y: 'below' }, node('list-1'));
            manager.stop({}, node('list-1'), element);
            manager.stopAnimation();
            expect(element[0].style.flex).toBe('0 1 50%');
        });

        it('lifts a top level particle into a second column without touching the first one (regression)', () => {
            const element = drag('extra-1');
            expect(manager.isParticle).toBe(true);
            expect(manager.ParticleIndex).toBe(2);
            manager.dragdrop.matched = node('about/press');
            manager.location({}, { x: 'after', y: 'below' }, node('about/press'));
            manager.stop({}, node('about/press'), element);

            expect(manager.ordering['']).toEqual([['home', 'about']]);
            expect(manager.ordering.about).toEqual([['about/team', 'about/jobs'], ['about/press', 'about/extra-1']]);
            expect(manager.items['about/extra-1']).toEqual(items()['extra-1']);
            expect(manager.items['extra-1']).toBeUndefined();
            expect(node('about/extra-1').getAttribute('data-mm-level')).toBe('2');
        });

        it('moves a column particle to the top level through the + dropzone (regression)', () => {
            const element = drag('about/press');
            const dropzone = document.querySelector('[data-mm-root-dropzone]');
            manager.location({}, { x: 'after', y: 'below' }, dropzone);
            expect(manager.targetLevel).toBe(1);
            expect(placeholder().parentElement).toBe(topLevel());
            expect(placeholder().nextElementSibling.classList.contains('menu-root-dropzone')).toBe(true);

            manager.stop({}, false, element);
            expect(ids(topLevel())).toEqual(['home', 'about', 'extra-1', 'press', 'col-auto menu-root-dropzone']);
            expect(manager.ordering['']).toEqual([['home', 'about', 'extra-1', 'press']]);
            expect(manager.ordering.about).toEqual([['about/team', 'about/jobs'], []]);
            expect(manager.items.press.title).toBe('Press');
            expect(manager.items['about/press']).toBeUndefined();
        });

        it('drops a particle on the empty area of the top level row (regression)', () => {
            const element = drag('about/press');
            manager.location({}, { x: 'after', y: 'below' }, topLevel());
            expect(placeholder().nextElementSibling.classList.contains('menu-root-dropzone')).toBe(true);
            manager.stop({}, false, element);
            expect(manager.ordering[''][0]).toEqual(['home', 'about', 'extra-1', 'press']);
        });

        it('only accepts the row itself or its + as an empty top level target', () => {
            drag('about/press');
            manager.dragdrop.matched = true;
            manager.location({}, { x: 'after', y: 'below' }, topLevel().querySelector('.menu-root-dropzone'));
            expect(manager.dragdrop.matched).toBe(false);
            expect(manager.addNewItem).toBe(false);
        });

        describe('from the particles picker', () => {
            const picker = () => document.querySelector('.g-menu-addblock [data-mm-blocktype="particle"]');

            it('drops a new particle at the bottom of a column', () => {
                const source = picker();
                drag(source);
                expect(manager.isNewParticle).toBeTruthy();
                expect(manager.dragdrop.element[0]).toBe(document.querySelector('.g-menu-addblock .original-placeholder'));
                expect(source.hasAttribute('style')).toBe(false); // the clone moves, not the picker entry

                manager.location({}, { x: 'after', y: 'below' }, node('list-1'));
                expect(manager.targetLevel).toBe(2);
                manager.stop({}, false, manager.dragdrop.element);
                manager.stopAnimation();

                expect(ids(lists()[1])).toEqual(['about/press', 'about/__particle', 'submenu-add-slot']);
                expect(manager.ordering.about[1]).toEqual(['about/press', 'about/__particle']);
                expect(source.getAttribute('data-mm-level')).toBe('2');
                // the picker gets its entry back
                const entries = document.querySelectorAll('.g-menu-addblock [data-mm-blocktype="particle"]');
                expect(entries).toHaveLength(1);
                expect(entries[0].classList.contains('original-placeholder')).toBe(false);
                expect(entries[0].hasAttribute('style')).toBe(false);
            });

            it('ignores targets without a list', () => {
                drag(picker());
                manager.dragdrop.matched = true;
                const listless = document.createElement('div');
                document.body.appendChild(listless);
                manager.location({}, { x: 'after', y: 'below' }, listless);
                expect(manager.dragdrop.matched).toBe(false);
                expect(manager.addNewItem).toBe(false);
            });

            it('puts everything back when dropped nowhere', () => {
                drag(picker());
                manager.nolocation({});
                manager.stop({}, null, manager.dragdrop.element);
                manager.stopAnimation();
                const entries = document.querySelectorAll('.g-menu-addblock [data-mm-blocktype="particle"]');
                expect(entries).toHaveLength(1);
                expect(entries[0].hasAttribute('style')).toBe(false);
                expect(document.querySelector('.original-placeholder')).toBeNull();
                expect(manager.isParticle).toBeUndefined();
            });
        });

        it('stops without changes when the placeholder is not on the page', () => {
            const element = drag('about/team');
            const onEnd = vi.fn();
            manager.on('dragEnd', onEnd);
            manager.nolocation({}); // takes the placeholder off the page
            manager.dragdrop.matched = node('about/jobs');
            manager.stop({}, node('about/jobs'), element);
            expect(onEnd).not.toHaveBeenCalled();
            expect(manager.type).toBeUndefined();
            expect(manager.targetLevel).toBe(false);
            expect(manager.ordering.about[0]).toEqual(['about/team', 'about/jobs']);
        });
    });
});
