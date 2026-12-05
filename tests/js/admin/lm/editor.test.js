// lm/editor.js and the modules it drives: action menus, click-to-move, the Move To dialog,
// the reorder tree, row / column layout settings, shortcuts and the toolbar toggles.
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { click, finishModalAnimations, flush } from '../../helpers.js';
import { actionsButton, childIds, load, menuItem, menuLabels, node, openDialog, runAction } from './fixture.js';
import { applyColumnValues, applyRowValues, widthOf } from '@admin/lm/layout-settings.js';

const twoRows = () => [{
    id: 's1', type: 'section', subtype: 'main', title: 'Main', children: [
        { id: 'g1', type: 'grid', attributes: { layoutPreset: 'bootstrap' }, children: [
            { id: 'b1', type: 'block', attributes: { columns: { xs: 6 } }, children: [{ id: 'logo-1', type: 'particle', subtype: 'logo', title: 'Logo', attributes: { enabled: 1 } }] },
            { id: 'b2', type: 'block', attributes: { columns: { xs: 6 } }, children: [{ id: 'menu-1', type: 'particle', subtype: 'menu', title: 'Menu', attributes: { enabled: 1 } }] }
        ] },
        { id: 'g2', type: 'grid', attributes: { layoutPreset: 'bootstrap' }, children: [
            { id: 'b3', type: 'block', attributes: { columns: { xs: 12 } }, children: [{ id: 'custom-1', type: 'particle', subtype: 'custom', title: 'Text', attributes: { enabled: 1 } }] }
        ] }
    ]
}, {
    id: 's2', type: 'section', subtype: 'footer', title: 'Footer', children: [
        { id: 'g3', type: 'grid', attributes: { layoutPreset: 'bootstrap' }, children: [
            { id: 'b4', type: 'block', attributes: { columns: { xs: 12 } }, children: [{ id: 'copyright-1', type: 'particle', subtype: 'copyright', title: 'Copyright', attributes: { enabled: 1 } }] }
        ] }
    ]
}];

// The layout page toolbar (configurations/layouts/edit.html.twig), added before lm/index.js loads.
const toolbar = () => {
    const container = document.querySelector('[data-lm-container]');
    container.insertAdjacentHTML('beforebegin',
        '<div class="lm-toolbar">' +
            '<button type="button" data-lm-reorder aria-pressed="false">Reorder</button>' +
            '<span data-lm-unsaved hidden>Unsaved</span>' +
        '</div>' +
        '<div class="lm-layout-workspace"><aside data-lm-reorder-panel hidden></aside></div>');
};

const key = (target, init) => {
    const event = new KeyboardEvent('keydown', { bubbles: true, cancelable: true, ...init });
    target.dispatchEvent(event);
    return event;
};
const submit = (form) => form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
const select = (form, name, value) => {
    const field = form.querySelector('[name="' + name + '"], [data-lm-move-field="' + name + '"]');
    field.value = value;
    field.dispatchEvent(new Event('change', { bubbles: true }));
};
// The layout markup without the selection state (opening a menu selects its element).
const markup = () => document.querySelector('[data-lm-root]').innerHTML.replace(/ lm-selected/g, '');
const optionTexts = (form, name) => Array.from(form.querySelector('[data-lm-move-field="' + name + '"]').options, (option) => option.textContent);

let lm;

beforeEach(() => {
    window.Genesis = { tips: { reload: vi.fn(), get: vi.fn(), remove: vi.fn() } };
    localStorage.clear();
});

describe('lm/layout-settings: values', () => {
    it('widthOf() reads a span, an automatic or a filling width', () => {
        const attributes = { columns: { xs: 6, md: 4 }, sizing: { lg: 'auto', xl: 'fill' } };
        expect(['xs', 'sm', 'md', 'lg', 'xl'].map((bp) => widthOf(attributes, bp))).toEqual(['6', '', '4', 'auto', 'fill']);
    });

    it('applyColumnValues() stores widths, offsets, order and alignment and drops empty ones', () => {
        const attributes = applyColumnValues({ columns: { xs: 6, lg: 3 }, sizing: { sm: 'auto' }, offset: { md: 1 }, class: 'keep' }, {
            'width-xs': '6', 'width-sm': '', 'width-md': 'auto', 'width-lg': '20', 'width-xl': 'fill',
            'offset-xs': '', 'offset-md': '0', 'offset-lg': '2',
            'order-xs': 'last', 'order-md': '3',
            align: 'center'
        });
        expect(attributes).toEqual({
            class: 'keep',
            columns: { xs: 6, lg: 12 },
            sizing: { md: 'auto', xl: 'fill' },
            offset: { md: 0, lg: 2 },
            order: { xs: 'last', md: 3 },
            align: 'center'
        });
        expect(applyColumnValues(attributes, { 'width-xs': '' })).toEqual({ class: 'keep', columns: { xs: 6 } });
        expect(applyColumnValues({}, {}).columns).toEqual({ xs: 12 });
    });

    it('applyRowValues() stores the id, classes, gutters and alignment, never the row\'s own id', () => {
        const attributes = applyRowValues({ layoutPreset: 'bootstrap' }, { id: '#my-row ', class: ' a   b ', 'gutter-x': '0', 'gutter-y': '', justify: 'between', align: '' }, 'g1');
        expect(attributes).toEqual({ layoutPreset: 'bootstrap', id: 'my-row', class: 'a b', gutter: { x: 0 }, justify: 'between' });
        expect(applyRowValues(attributes, { id: 'g1' }, 'g1')).toEqual({ layoutPreset: 'bootstrap' });
    });
});

describe('lm/editor: settings dialogs', () => {
    beforeEach(async () => { lm = await load(twoRows()); });

    it('column settings change the column in one undoable step', async () => {
        runAction('logo-1', 'RESPONSIVE_SETTINGS');
        finishModalAnimations();
        await flush();
        const form = openDialog().querySelector('form.lm-layout-settings');
        expect(form.querySelector('[name="width-xs"]').value).toBe('6');
        select(form, 'width-md', 'auto');
        select(form, 'offset-lg', '2');
        select(form, 'align', 'end');
        submit(form);
        expect(lm.builder.get('b1').getAttributes()).toMatchObject({ columns: { xs: 6 }, sizing: { md: 'auto' }, offset: { lg: 2 }, align: 'end' });
        expect(lm.history.get().data[0].children[0].children[0].attributes.sizing).toEqual({ md: 'auto' });
        expect(lm.history.index).toBe(1);

        lm.history.undo();
        expect(lm.builder.get('b1').getAttributes().sizing).toBeUndefined();
    });

    it('row settings set gutters and alignment of the row', async () => {
        runAction('g1', 'ROW_SETTINGS');
        finishModalAnimations();
        await flush();
        const form = openDialog().querySelector('form');
        select(form, 'gutter-x', '0');
        select(form, 'justify', 'center');
        submit(form);
        expect(lm.builder.get('g1').getAttributes()).toMatchObject({ gutter: { x: 0 }, justify: 'center' });
        expect(lm.history.index).toBe(1);
    });
});

describe('lm/editor: action menu', () => {
    beforeEach(async () => { lm = await load(twoRows()); });

    it('opens on the element\'s button, is keyboard operable and returns the focus', () => {
        const button = actionsButton('logo-1');
        click(button);
        const menu = document.querySelector('.lm-action-menu');
        expect(menu.getAttribute('role')).toBe('menu');
        expect(button.getAttribute('aria-expanded')).toBe('true');
        const items = Array.from(menu.querySelectorAll('[role="menuitem"]'));
        expect(document.activeElement).toBe(items[0]);
        key(menu, { key: 'ArrowDown' });
        expect(document.activeElement).toBe(items[1]);
        key(menu, { key: 'ArrowUp' });
        key(menu, { key: 'ArrowUp' });
        expect(document.activeElement).toBe(items[items.length - 1]);
        key(menu, { key: 'Home' });
        expect(document.activeElement).toBe(items[0]);
        key(menu, { key: 'Escape' });
        expect(document.querySelector('.lm-action-menu')).toBeNull();
        expect(button.getAttribute('aria-expanded')).toBe('false');
        expect(document.activeElement).toBe(button);
    });

    it('closes on a click outside', () => {
        click(actionsButton('logo-1'));
        document.body.dispatchEvent(new Event('pointerdown', { bubbles: true }));
        expect(document.querySelector('.lm-action-menu')).toBeNull();
    });

    it('offers only the moves that are possible', () => {
        click(actionsButton('logo-1'));
        expect(menuLabels()).toEqual(expect.arrayContaining(['MOVE', 'MOVE_TO', 'MOVE_RIGHT', 'MOVE_TO_ROW_BELOW', 'DUPLICATE', 'DISABLE', 'REMOVE']));
        expect(menuLabels()).not.toContain('MOVE_LEFT');
        expect(menuLabels()).not.toContain('MOVE_TO_ROW_ABOVE');
    });

    it('moves a column to the right and back with one undo', () => {
        runAction('logo-1', 'MOVE_RIGHT');
        expect(childIds('g1')).toEqual(['b2', 'b1']);
        key(document.body, { key: 'z', ctrlKey: true });
        expect(childIds('g1')).toEqual(['b1', 'b2']);
    });

    it('disables and enables a particle', () => {
        runAction('logo-1', 'DISABLE');
        expect(lm.builder.get('logo-1').getAttribute('enabled')).toBe(0);
        runAction('logo-1', 'ENABLE');
        expect(lm.builder.get('logo-1').getAttribute('enabled')).toBe(1);
    });
});

describe('lm/editor: click-to-move', () => {
    beforeEach(async () => { lm = await load(twoRows()); });

    it('shows a slot at every destination and moves to the chosen one', () => {
        runAction('copyright-1', 'MOVE');
        const root = document.querySelector('[data-lm-root]');
        expect(root.classList.contains('lm-move-active')).toBe(true);
        expect(node('b4').classList.contains('lm-move-source')).toBe(true);
        const slots = Array.from(root.querySelectorAll('[data-lm-drop-slot]'));
        expect(slots.length).toBeGreaterThan(3);
        expect(document.querySelector('.lm-move-bar')).not.toBeNull();
        expect(document.activeElement).toBe(slots[0]);

        // Between the logo and the menu column.
        const slot = slots.find((candidate) => candidate.destination.target === node('b1') && candidate.destination.position === 'after');
        click(slot);
        expect(childIds('g1')).toEqual(['b1', expect.any(String), 'b2']);
        expect(node(childIds('g1')[1]).querySelector('[data-lm-id="copyright-1"]')).not.toBeNull();
        expect(root.querySelector('[data-lm-drop-slot]')).toBeNull();
        expect(root.classList.contains('lm-move-active')).toBe(false);
        expect(lm.history.index).toBe(1);
        // Every span of the row is still a whole number summing to 12.
        const spans = childIds('g1').map((id) => lm.builder.get(id).getColumnSpan('xs'));
        expect(spans.reduce((sum, span) => sum + span, 0)).toBe(12);
    });

    it('Escape leaves without changes', () => {
        runAction('logo-1', 'MOVE');
        key(document.activeElement, { key: 'Escape' });
        expect(document.querySelector('[data-lm-drop-slot]')).toBeNull();
        expect(document.querySelector('.lm-move-bar')).toBeNull();
        expect(lm.history.index).toBe(0);
    });

    it('the Cancel button and a click on the moving element leave as well', () => {
        runAction('logo-1', 'MOVE');
        click(document.querySelector('[data-lm-move-cancel]'));
        expect(document.querySelector('[data-lm-drop-slot]')).toBeNull();

        runAction('logo-1', 'MOVE');
        click(node('logo-1'));
        expect(document.querySelector('[data-lm-drop-slot]')).toBeNull();
        expect(lm.history.index).toBe(0);
    });

    it('nothing in the layout moves or resizes during move mode, and cancel restores the exact markup', () => {
        const root = document.querySelector('[data-lm-root]');
        const before = markup();
        const shape = () => Array.from(root.querySelectorAll('[data-lm-id]'), (element) => [
            element.getAttribute('data-lm-id'),
            Array.from(element.classList).filter((klass) => /^col|^row$|^g-/.test(klass)).join(' '),
            element.parentElement.getAttribute('data-lm-id'),
            element.getAttribute('style')
        ]);
        const layout = shape();

        runAction('logo-1', 'MOVE');
        const layer = root.querySelector('[data-lm-move-layer]');
        expect(layer).not.toBeNull();
        // Every indicator lives in the overlay layer: nothing is inserted into the rows.
        const slots = Array.from(root.querySelectorAll('[data-lm-drop-slot]'));
        expect(slots.length).toBeGreaterThan(0);
        expect(slots.every((slot) => layer.contains(slot))).toBe(true);
        expect(slots.every((slot) => ['inside', 'before', 'after'].includes(slot.destination.position))).toBe(true);
        expect(slots.every((slot) => slot.tagName === 'BUTTON' && slot.getAttribute('aria-label'))).toBe(true);
        expect(shape()).toEqual(layout);
        expect(lm.builder.get('b1').getColumnSpan('xs')).toBe(6);

        click(document.querySelector('[data-lm-move-cancel]'));
        expect(markup()).toBe(before);
        expect(lm.history.index).toBe(0);
    });

    it('a row is moved from its menu', () => {
        runAction('g2', 'MOVE');
        const slot = Array.from(document.querySelectorAll('[data-lm-drop-slot]'))
            .find((candidate) => candidate.destination.target === node('g3') && candidate.destination.position === 'before');
        click(slot);
        expect(childIds('s2')).toEqual(['g2', 'g3']);
        expect(childIds('s1')).toEqual(['g1']);
    });
});

describe('lm/editor: Move To dialog', () => {
    beforeEach(async () => { lm = await load(twoRows()); });

    it('lists valid places by section, row and position and moves there', async () => {
        runAction('custom-1', 'MOVE_TO');
        finishModalAnimations();
        await flush();
        const form = openDialog().querySelector('form.lm-move-dialog');
        expect(form).not.toBeNull();
        const regions = optionTexts(form, 'region');
        expect(regions.some((text) => text.includes('Footer'))).toBe(true);
        const footer = Array.from(form.querySelector('[data-lm-move-field="region"]').options).find((option) => option.textContent.includes('Footer'));
        select(form, 'region', footer.value);
        expect(form.querySelector('.lm-move-dialog-summary').textContent).not.toBe('');
        // Into the footer row, next to the copyright.
        // Tests run without translations: the footer row is the entry that is not "between rows".
        const row = Array.from(form.querySelector('[data-lm-move-field="row"]').options).find((option) => !option.textContent.endsWith('BETWEEN_ROWS'));
        select(form, 'row', row.value);
        submit(form);
        expect(node('g3').querySelector('[data-lm-id="custom-1"]')).not.toBeNull();
        // The emptied row of the main section went away.
        expect(childIds('s1')).toEqual(['g1']);
        expect(lm.history.index).toBe(1);
    });
});

describe('lm/editor: reorder tree', () => {
    beforeEach(async () => { lm = await load(twoRows(), undefined, toolbar); });

    const tree = () => document.querySelector('[data-lm-reorder-panel] [role="tree"]');
    const item = (id) => tree().querySelector('[data-lm-tree-id="' + id + '"]');

    it('the toolbar button opens the tree and remembers it', () => {
        const toggle = document.querySelector('[data-lm-reorder]');
        click(toggle);
        expect(toggle.getAttribute('aria-pressed')).toBe('true');
        expect(document.querySelector('[data-lm-reorder-panel]').hidden).toBe(false);
        expect(document.querySelector('.lm-layout-workspace').classList.contains('lm-reorder-active')).toBe(true);
        expect(localStorage.getItem('genesis:lm:reorder')).toBe('1');
        expect(item('s1')).not.toBeNull();
        expect(item('s1').getAttribute('aria-expanded')).toBe('true');
        click(document.querySelector('[data-lm-reorder-close]'));
        expect(document.querySelector('[data-lm-reorder-panel]').hidden).toBe(true);
    });

    it('arrow keys navigate, expand and collapse', () => {
        click(document.querySelector('[data-lm-reorder]'));
        item('s1').focus();
        key(item('s1'), { key: 'ArrowDown' });
        expect(document.activeElement.getAttribute('data-lm-tree-id')).toBe('g1');
        key(document.activeElement, { key: 'ArrowRight' });
        expect(item('g1').getAttribute('aria-expanded')).toBe('true');
        key(item('g1'), { key: 'ArrowLeft' });
        expect(item('g1').getAttribute('aria-expanded')).toBe('false');
        key(item('g1'), { key: 'ArrowLeft' });
        expect(document.activeElement.getAttribute('data-lm-tree-id')).toBe('s1');
    });

    it('Alt+arrow moves the element and the tree follows the layout', () => {
        click(document.querySelector('[data-lm-reorder]'));
        item('g1').focus();
        key(item('g1'), { key: 'ArrowDown', altKey: true });
        expect(childIds('s1')).toEqual(['g2', 'g1']);
        const rows = Array.from(item('s1').querySelectorAll(':scope > [role="group"] > [role="treeitem"]'), (li) => li.getAttribute('data-lm-tree-id'));
        expect(rows).toEqual(['g2', 'g1']);
        expect(document.activeElement.getAttribute('data-lm-tree-id')).toBe('g1');
    });

    it('search filters the tree', () => {
        click(document.querySelector('[data-lm-reorder]'));
        const search = document.querySelector('[data-lm-reorder-search]');
        search.value = 'copyright';
        search.dispatchEvent(new Event('input', { bubbles: true }));
        expect(item('copyright-1')).not.toBeNull();
        expect(item('s1')).toBeNull();
        // By particle type: the custom particle is titled "Text".
        search.value = 'custom';
        search.dispatchEvent(new Event('input', { bubbles: true }));
        expect(item('custom-1')).not.toBeNull();
        search.value = 'nothing like this';
        search.dispatchEvent(new Event('input', { bubbles: true }));
        expect(document.querySelector('.lm-reorder-empty').hidden).toBe(false);
    });

    it('Space selects several rows and the selection bar removes them together', () => {
        click(document.querySelector('[data-lm-reorder]'));
        key(item('g1'), { key: ' ' });
        key(item('g2'), { key: ' ' });
        expect(item('g1').getAttribute('aria-selected')).toBe('true');
        const bar = document.querySelector('[data-lm-reorder-selection]');
        expect(bar.hidden).toBe(false);
        vi.spyOn(window, 'confirm').mockReturnValue(true);
        click(bar.querySelector('[data-lm-selection="remove"]'));
        expect(node('g1')).toBeNull();
        expect(node('g2')).toBeNull();
        expect(lm.history.index).toBe(1);
    });
});

describe('lm/editor: shortcuts and toolbar', () => {
    beforeEach(async () => { lm = await load(twoRows(), undefined, toolbar); });

    it('Ctrl+Z undoes, Ctrl+Shift+Z and Ctrl+Y redo', () => {
        runAction('g1', 'MOVE_DOWN');
        expect(childIds('s1')).toEqual(['g2', 'g1']);
        key(document.body, { key: 'z', ctrlKey: true });
        expect(childIds('s1')).toEqual(['g1', 'g2']);
        key(document.body, { key: 'Z', ctrlKey: true, shiftKey: true });
        expect(childIds('s1')).toEqual(['g2', 'g1']);
        key(document.body, { key: 'z', ctrlKey: true });
        key(document.body, { key: 'y', ctrlKey: true });
        expect(childIds('s1')).toEqual(['g2', 'g1']);
    });

    it('typing in a text field keeps its own undo', () => {
        runAction('g1', 'MOVE_DOWN');
        const input = document.createElement('input');
        document.querySelector('[data-genesis-container]').appendChild(input);
        const event = key(input, { key: 'z', ctrlKey: true });
        expect(event.defaultPrevented).toBe(false);
        expect(childIds('s1')).toEqual(['g2', 'g1']);
    });

    it('Alt+arrow moves the selected element', () => {
        node('g2').querySelector('[data-lm-actions]').focus();
        key(document.activeElement, { key: 'ArrowUp', altKey: true });
        expect(childIds('s1')).toEqual(['g2', 'g1']);
    });

    it('the row header buttons are disabled where the row cannot go', () => {
        expect(node('g1').querySelector('[data-lm-step="up"]').getAttribute('aria-disabled')).toBe('true');
        expect(node('g1').querySelector('[data-lm-step="down"]').getAttribute('aria-disabled')).not.toBe('true');
        click(node('g1').querySelector('[data-lm-step="down"]'));
        expect(childIds('s1')).toEqual(['g2', 'g1']);
    });

    it('has no drag and drop: pointer gestures on the layout change nothing', () => {
        const root = document.querySelector('[data-lm-root]');
        const before = root.innerHTML;
        expect(root.querySelector('[draggable="true"], [data-lm-dropzone], [data-lm-nodrag]')).toBeNull();
        expect(document.querySelector('[data-lm-dragdrop], [data-lm-eraseblock]')).toBeNull();
        expect(lm.layoutmanager.dragdrop).toBeUndefined();

        const particle = node('logo-1');
        const at = (element, dx = 0) => { const box = element.getBoundingClientRect(); return { clientX: box.left + dx, clientY: box.top, bubbles: true, cancelable: true, button: 0 }; };
        particle.dispatchEvent(new MouseEvent('mousedown', at(particle)));
        document.dispatchEvent(new MouseEvent('mousemove', at(node('menu-1'), 40)));
        document.dispatchEvent(new MouseEvent('mouseup', at(node('menu-1'), 40)));
        particle.dispatchEvent(new Event('dragstart', { bubbles: true, cancelable: true }));
        node('b2').dispatchEvent(new Event('drop', { bubbles: true, cancelable: true }));

        expect(childIds('g1')).toEqual(['b1', 'b2']);
        expect(root.querySelector('.original-placeholder, .placeholder, .lm-move-layer')).toBeNull();
        expect(root.innerHTML.replace(/ lm-selected| aria-current="true"/g, '')).toBe(before.replace(/ lm-selected| aria-current="true"/g, ''));
        expect(lm.history.index).toBe(0);
    });

    it('particle toolbars show only the possible moves along the particle axis', () => {
        const visible = (id) => Array.from(node(id).querySelectorAll('.particle-step:not([hidden])'), (b) => b.getAttribute('data-lm-step'));
        expect(visible('logo-1')).toEqual(['right']);
        expect(visible('menu-1')).toEqual(['left']);
        expect(visible('custom-1')).toEqual([]);
        click(node('logo-1').querySelector('[data-lm-step="right"]'));
        expect(childIds('g1')).toEqual(['b2', 'b1']);
        expect(visible('logo-1')).toEqual(['left']);
    });

    it('shows the unsaved indicator after a change', () => {
        const status = document.querySelector('[data-lm-unsaved]');
        expect(status.hidden).toBe(true);
        runAction('g1', 'MOVE_DOWN');
        expect(status.hidden).toBe(false);
    });

    it('changes are announced to screen readers', async () => {
        runAction('g1', 'MOVE_DOWN');
        await new Promise((resolve) => setTimeout(resolve, 40));
        const region = document.querySelector('[data-lm-announcer]');
        expect(region.getAttribute('role')).toBe('status');
        expect(region.textContent).not.toBe('');
    });
});

describe('lm/editor: menu entries', () => {
    it('a locked (inherited) section offers no changes', async () => {
        lm = await load(twoRows());
        node('s1').classList.add('g-inheriting-children');
        click(actionsButton('logo-1'));
        expect(menuItem('REMOVE')).toBeNull();
        expect(menuItem('MOVE')).toBeNull();
    });
});

describe('lm/editor: Add Particle without dragging', () => {
    beforeEach(async () => {
        lm = await load(twoRows());
        lm.editor.configure = vi.fn();
    });

    const pick = async (title) => {
        finishModalAnimations();
        await flush();
        click(Array.from(openDialog().querySelectorAll('[data-lm-particle-index]')).find((button) => button.textContent === title));
        await flush();
        finishModalAnimations();
    };
    const places = () => Array.from(openDialog().querySelectorAll('.lm-add-place span'), (label) => label.textContent.replace(/GENESIS_PLATFORM_JS_LM_/g, ''));

    it('rows, columns and sections offer Add particle, with the places of each', () => {
        const ops = lm.editor.operations;
        expect(ops.addPlaces(node('g1')).map((place) => [place.target.getAttribute('data-lm-id'), place.position]))
            .toEqual([['g1', 'start'], ['g1', 'end'], ['b1', 'inside'], ['b2', 'inside']]);
        expect(ops.addPlaces(node('s2')).map((place) => place.position)).toEqual(['start', 'end']);
        expect(ops.addPlaces(node('b3')).map((place) => place.position)).toEqual(['inside']);
        click(actionsButton('g1'));
        expect(menuItem('ADD_PARTICLE')).not.toBeNull();
    });

    it('adds a particle as a new column at the end of a row, in one undoable step', async () => {
        const before = markup();
        runAction('g1', 'ADD_PARTICLE');
        await pick('Menu');
        // Nothing changes until the place is confirmed.
        expect(markup()).toBe(before);
        expect(places()).toEqual(['ADD_PLACE_ROW_START', 'ADD_PLACE_ROW_END', 'ADD_PLACE_COLUMN', 'ADD_PLACE_COLUMN']);
        const form = openDialog().querySelector('[data-lm-add-place-form]');
        form.querySelector('input[value="1"]').checked = true;
        submit(form);

        const ids = childIds('g1');
        expect(ids.slice(0, 2)).toEqual(['b1', 'b2']);
        expect(ids).toHaveLength(3);
        const added = lm.builder.get(childIds(ids[2])[0]);
        expect(added.getSubType()).toBe('menu');
        // Then its settings open.
        await flush();
        expect(lm.editor.configure).toHaveBeenCalledWith(node(added.getId()));
        expect(ids.map((id) => lm.builder.get(id).getColumnSpan('xs')).reduce((sum, span) => sum + span, 0)).toBe(12);
        expect(lm.history.index).toBe(1);
        lm.history.undo();
        expect(childIds('g1')).toEqual(['b1', 'b2']);
    });

    it('adds a particle in a new row at the top of a section', async () => {
        runAction('s2', 'ADD_PARTICLE');
        await pick('Logo');
        expect(places()).toEqual(['ADD_PLACE_REGION_START', 'ADD_PLACE_REGION_END']);
        submit(openDialog().querySelector('[data-lm-add-place-form]'));
        const ids = childIds('s2');
        expect(ids).toHaveLength(2);
        expect(ids[1]).toBe('g3');
        expect(node(ids[0]).querySelector('[data-lm-blocktype="particle"]')).not.toBeNull();
    });

    it('cancelling the place dialog changes nothing', async () => {
        const before = markup();
        runAction('g1', 'ADD_PARTICLE');
        await pick('Logo');
        click(openDialog().querySelector('[data-lm-add-place-cancel]'));
        expect(markup()).toBe(before);
        expect(lm.history.index).toBe(0);
    });

    it('a column with content gets the particle below it, without a place dialog', async () => {
        lm.editor.addContent(node('b3'));
        await pick('Menu');
        expect(childIds('b3')).toHaveLength(2);
        expect(childIds('b3')[0]).toBe('custom-1');
        expect(childIds('g2')).toEqual(['b3']);
    });
});

describe('lm/editor: column widths without dragging', () => {
    beforeEach(async () => { lm = await load(twoRows()); });
    const spans = (id) => childIds(id).map((column) => lm.builder.get(column).getColumnSpan('xs'));

    it('Wider takes one twelfth from the next column; Narrower gives it back; undo restores', () => {
        runAction('logo-1', 'COLUMN_WIDER');
        expect(spans('g1')).toEqual([7, 5]);
        expect(node('b1').classList.contains('col-7')).toBe(true);
        runAction('logo-1', 'COLUMN_NARROWER');
        runAction('logo-1', 'COLUMN_NARROWER');
        expect(spans('g1')).toEqual([5, 7]);
        // The last column trades with the previous one.
        runAction('menu-1', 'COLUMN_WIDER');
        expect(spans('g1')).toEqual([4, 8]);
        lm.history.undo();
        expect(spans('g1')).toEqual([5, 7]);
    });

    it('a column never goes below one twelfth, and a single column has no width controls', () => {
        lm.builder.get('b1').setColumnSpan(11, true, 'xs');
        lm.builder.get('b2').setColumnSpan(1, true, 'xs');
        const ops = lm.editor.operations;
        expect(ops.canResize(node('b1'), 1)).toBe(false);
        expect(ops.canResize(node('b2'), -1)).toBe(false);
        expect(ops.resize(node('b2'), -1)).toBe(false);
        click(actionsButton('custom-1'));
        expect(menuItem('COLUMN_WIDER')).toBeNull();
        expect(menuItem('COLUMN_NARROWER')).toBeNull();
    });

    it('Equal column widths keeps responsive settings; Reset column widths clears them', () => {
        lm.builder.get('b1').setAttributes({ columns: { xs: 9, md: 3 }, offset: { md: 1 }, sizing: { lg: 'auto' }, class: 'keep' });
        lm.builder.get('b2').setColumnSpan(3, true, 'xs');
        runAction('g1', 'COLUMNS_EQUAL');
        expect(spans('g1')).toEqual([6, 6]);
        expect(lm.builder.get('b1').getAttributes()).toMatchObject({ columns: { xs: 6, md: 3 }, offset: { md: 1 } });
        runAction('g1', 'COLUMNS_RESET_ITEM');
        expect(lm.builder.get('b1').getAttributes()).toEqual({ columns: { xs: 6 }, class: 'keep' });
        expect(lm.history.index).toBe(2);
    });

    it('splits 12 equally with the remainder on the first columns', () => {
        expect(lm.editor.operations.equalSpans(5)).toEqual([3, 3, 2, 2, 2]);
        expect(lm.editor.operations.equalSpans(12)).toEqual(Array(12).fill(1));
    });

    it('moving content does not change the widths of rows it did not touch', () => {
        lm.builder.get('b4').setColumnSpan(5, true, 'xs');
        runAction('logo-1', 'MOVE_TO_ROW_BELOW');
        expect(spans('g3')).toEqual([5]);
        expect(spans('g1')).toEqual([12]);
    });
});
