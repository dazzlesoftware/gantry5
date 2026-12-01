import { beforeAll, beforeEach, describe, expect, it } from 'vitest';
import { html } from '../../helpers.js';

let Positions, flags;

const page = () => html(`
    <div data-genesis-container>
        <button data-save="Positions">Save</button>
        <div id="trash" data-genesis-positions-erase><div class="trash-zone"></div></div>
        <div id="positions">
            <div class="position-container">
                <div data-genesis-position='{"name":"sidebar","title":"Sidebar"}'>
                    <ul>
                        <li data-pm-data='{"id":"a","link":"/a/b"}'>A</li>
                        <li data-pm-data='{"id":"b"}'>B</li>
                    </ul>
                </div>
                <div data-genesis-position='{"name":"footer"}'><ul></ul></div>
            </div>
        </div>
    </div>`);

beforeAll(async () => {
    page();
    Positions = (await import('@admin/positions/cards.js')).default;
    flags = (await import('@admin/utils/flags-state.js')).default;
});

beforeEach(() => {
    page();
});

describe('positions cards', () => {
    it('serializes positions with their modules and escapes slashes', () => {
        const serialized = Positions.serialize();
        expect(JSON.parse(serialized)).toEqual([
            { name: 'sidebar', title: 'Sidebar', modules: [{ id: 'a', link: '/a/b' }, { id: 'b' }] },
            { name: 'footer', modules: [] }
        ]);
        expect(serialized).toContain('"\\/a\\/b"');
        // The position attribute is refreshed with the current modules.
        expect(JSON.parse(document.querySelector('[data-genesis-position]').getAttribute('data-genesis-position')).modules).toHaveLength(2);
    });

    it('serializes a single position and returns "[]" without positions', () => {
        const footer = document.querySelectorAll('[data-genesis-position]')[1];
        expect(JSON.parse(Positions.serialize(footer))).toEqual([{ name: 'footer', modules: [] }]);
        expect(JSON.parse(Positions.serialize([footer]))).toEqual([{ name: 'footer', modules: [] }]);
        html('');
        expect(Positions.serialize()).toBe('[]');
    });

    it('tracks pending changes against the initial state', () => {
        Positions.init();
        Positions.updatePendingChanges();
        expect(flags.get('pending')).toBe(false);
        expect(document.querySelector('[data-save] .changes-indicator')).toBeNull();

        const moved = document.querySelector('[data-pm-data]');
        document.querySelectorAll('[data-genesis-position] ul')[1].append(moved);
        Positions.updatePendingChanges();
        expect(Positions.equals()).toBe(false);
        expect(flags.get('pending')).toBe(true);
        expect(document.querySelectorAll('[data-save] .changes-indicator')).toHaveLength(1);
        Positions.updatePendingChanges();
        expect(document.querySelectorAll('[data-save] .changes-indicator')).toHaveLength(1);

        document.querySelectorAll('[data-genesis-position] ul')[0].prepend(moved);
        Positions.updatePendingChanges();
        expect(flags.get('pending')).toBe(false);
        expect(document.querySelector('[data-save] .changes-indicator')).toBeNull();
    });

    it('attaches a draggable group once, on hover, and an eraser', () => {
        const root = document.querySelector('#positions');
        expect(root.SimpleSort).toBeUndefined();
        root.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }));
        const group = root.SimpleSort;
        expect(group).toBeDefined();
        expect(Positions.lists).toBe(group.lists);
        expect(Positions.eraser.element).toBe(document.querySelector('[data-genesis-positions-erase]'));

        root.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }));
        expect(root.SimpleSort).toBe(group);
    });

    it('wires the drag lifecycle to the eraser and the pending state', () => {
        Positions.init();
        const root = document.querySelector('#positions');
        Positions.createSortables(root);
        const { options } = root.SimpleSort;
        const zone = document.querySelector('.trash-zone');

        expect(options).toMatchObject({ lists: '[data-genesis-position] ul', items: '[data-pm-data]', trash: '#trash' });
        options.onStart();
        options.onTrashOver(true);
        expect(zone.style.transform).toBe('scale(1.2)');
        options.onTrashOver(false);
        expect(zone.style.transform).toBe('scale(1)');

        // A module dropped on the trash disappears from its position.
        document.querySelector('[data-pm-data]').remove();
        options.onEnd();
        expect(flags.get('pending')).toBe(true);
        expect(JSON.parse(document.querySelector('[data-genesis-position]').getAttribute('data-genesis-position')).modules).toEqual([{ id: 'b' }]);
    });

    it('rebinds the eraser to the current page element', () => {
        Positions.attachEraser();
        const first = Positions.eraser;
        page();
        Positions.attachEraser();
        expect(Positions.eraser).toBe(first);
        expect(first.element).toBe(document.querySelector('[data-genesis-positions-erase]'));
    });
});

describe('positions/cards edge cases', () => {
    it('serializes the positions of a wrapped collection and items without data', () => {
        document.querySelector('[data-pm-data]').removeAttribute('data-pm-data');
        document.querySelector('[data-genesis-position] ul').insertAdjacentHTML('beforeend', '<li data-pm-data="">C</li>');
        const sidebar = document.querySelector('[data-genesis-position]');
        const output = JSON.parse(Positions.serialize([[sidebar], null]));
        expect(output).toEqual([{ name: 'sidebar', title: 'Sidebar', modules: [{ id: 'b' }, {}] }]);
    });

    it('returns an empty list when nothing is given and the page has no positions', () => {
        html('<div></div>');
        expect(Positions.serialize()).toBe('[]');
    });

    it('updates the pending flag on a page without a positions save button', () => {
        Positions.init();
        document.querySelector('[data-save]').remove();
        document.querySelector('[data-pm-data]').remove();
        Positions.updatePendingChanges();
        expect(flags.get('pending')).toBe(true);
        expect(document.querySelector('.changes-indicator')).toBeNull();
    });

    it('does not create sortables without a positions root', () => {
        html('<div data-genesis-container><div id="trash" data-genesis-positions-erase></div></div>');
        expect(() => Positions.createSortables()).not.toThrow();
        expect(Positions.eraser).not.toBeNull();
    });
});
