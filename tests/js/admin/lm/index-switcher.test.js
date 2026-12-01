// lm/index.js: history buttons, page reloads (statechangeAfter) and the
// layout preset switcher popover.
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { click, finishModalAnimations, fire, flush, formBody, mockFetch, textResponse } from '../../helpers.js';
import { layout, load, node, openDialog, openDialogs } from './fixture.js';

let lm;
const back = () => document.querySelector('[data-lm-back]');
const forward = () => document.querySelector('[data-lm-forward]');
const notice = () => document.querySelector('#lm-no-layout');
const title = () => document.querySelector('.layout-title small').textContent;
const removeLogo = () => click(node('logo-1').querySelector('[data-lm-particle-remove]'));

describe('lm/index: history buttons', () => {
    beforeEach(async () => {
        window.Genesis = { tips: { reload: vi.fn(), get: vi.fn(), remove: vi.fn() } };
        lm = await load(layout(), { name: 'home_page/custom' });
    });

    it('redo is a no-op while the forward button is disabled', () => {
        removeLogo();
        const event = click(forward());
        expect(event.defaultPrevented).toBe(true);
        expect(lm.history.index).toBe(1);
        expect(node('logo-1')).toBeNull();
    });

    it('a new change after undo disables redo again', () => {
        removeLogo();
        click(back());
        expect(forward().classList.contains('disabled')).toBe(false);
        click(node('g1').querySelector('[data-lm-structure-menu]'));
        click(openDialog().querySelector('[data-lm-structure-action="remove"]'));
        expect(forward().classList.contains('disabled')).toBe(true);
        expect(back().classList.contains('disabled')).toBe(false);
        expect(lm.history.session).toHaveLength(2);
    });

    it('undo and redo show the preset name in title case', () => {
        removeLogo();
        click(back());
        expect(title()).toBe('(Home Page / Custom)');
        click(forward());
        expect(title()).toBe('(Home Page / Custom)');
    });

    it('redo keeps forward enabled until the last step', () => {
        removeLogo();
        click(node('g1').querySelector('[data-lm-structure-menu]'));
        click(openDialog().querySelector('[data-lm-structure-action="remove"]'));
        click(back());
        click(back());
        click(forward());
        expect(lm.history.index).toBe(1);
        expect(forward().classList.contains('disabled')).toBe(false);
        click(forward());
        expect(forward().classList.contains('disabled')).toBe(true);
    });
});

describe('lm/index: empty layouts and unnamed presets', () => {
    it('shows the "no layout" notice when undo/redo reach an empty layout', async () => {
        window.Genesis = { tips: { reload: vi.fn(), get: vi.fn(), remove: vi.fn() } };
        lm = await load([], {});
        lm.history.push([{ id: 's1', type: 'section', subtype: 'main', title: 'Main', children: [] }], {});
        click(back());
        expect(notice().style.display).toBe('block');
        expect(title()).toBe('(Default)');
        click(forward());
        expect(notice().style.display).toBe('none');
        expect(title()).toBe('(Default)');
        expect(node('s1')).not.toBeNull();

        // Redo back onto an empty layout shows the notice again.
        lm.history.push([], {});
        click(back());
        expect(notice().style.display).toBe('none');
        click(forward());
        expect(notice().style.display).toBe('block');
    });
});

describe('lm/index: pages without a title or notice', () => {
    beforeEach(async () => {
        window.Genesis = { tips: { reload: vi.fn(), get: vi.fn(), remove: vi.fn() } };
        lm = await load();
        document.querySelector('.layout-title').remove();
        notice().remove();
    });

    it('undo, redo and preset switches still rebuild the layout', async () => {
        removeLogo();
        click(back());
        expect(node('logo-1')).not.toBeNull();
        click(forward());
        expect(node('logo-1')).toBeNull();

        document.querySelector('[data-genesis-container]').insertAdjacentHTML('beforeend',
            '<span data-lm-switcher="/switcher"></span><div class="genesis-popover-content"><div class="g-pane"><a href="#" data-switch="/switch/home">Home</a></div></div>');
        mockFetch(() => ({ success: true, preset: '{"name":"home"}', data: [{ id: 's9', type: 'section', subtype: 'main', title: 'Home', children: [] }] }));
        fire(document.querySelector('[data-switch]'), 'mousedown', { button: 0 }, MouseEvent);
        await flush();
        expect(node('s9')).not.toBeNull();
    });

    it('a remove button outside a particle does nothing', () => {
        document.querySelector('[data-genesis-container]').insertAdjacentHTML('beforeend', '<i data-lm-particle-remove></i>');
        const event = click(document.querySelector('[data-genesis-container] > [data-lm-particle-remove]'));
        expect(event.defaultPrevented).toBe(true);
        expect(lm.history.session).toHaveLength(1);
    });

    it('inherit and keep options work when the other option is missing', () => {
        document.querySelector('[data-genesis-container]').insertAdjacentHTML('beforeend',
            '<div class="g-pane"><input type="checkbox" data-g-inherit="outline" checked></div><div class="g-pane"><input type="checkbox" data-g-preserve="outline" checked></div>');
        fire(document.querySelector('[data-g-inherit]'), 'change');
        fire(document.querySelector('[data-g-preserve]'), 'change');
        expect(document.querySelector('[data-g-inherit]').checked).toBe(true);
        expect(document.querySelector('[data-g-preserve]').checked).toBe(true);
    });
});

describe('lm/index: page reloads', () => {
    beforeEach(async () => {
        window.Genesis = { tips: { reload: vi.fn(), get: vi.fn(), remove: vi.fn() } };
        lm = await load();
    });

    it('statechangeAfter reloads the builder from the new data-lm-root', () => {
        const root = document.querySelector('[data-lm-root]');
        root.replaceChildren();
        root.setAttribute('data-lm-root', JSON.stringify([{ id: 's7', type: 'section', subtype: 'top', title: 'Top', children: [] }]));
        root.setAttribute('data-lm-preset', JSON.stringify({ name: 'blog' }));
        document.body.dispatchEvent(new Event('statechangeAfter'));

        expect(node('s7')).not.toBeNull();
        expect(lm.builder.map.s7).toBeDefined();
        expect(lm.history.session).toHaveLength(1);
        expect(lm.history.get().preset).toEqual({ name: 'blog' });
        expect(lm.savestate.getData()).toEqual(lm.builder.serialize(null, true));
    });

    it('statechangeAfter does nothing on pages without a layout', () => {
        document.querySelector('[data-lm-container]').remove();
        const session = lm.history.session;
        document.body.dispatchEvent(new Event('statechangeAfter'));
        expect(lm.history.session).toBe(session);
    });

    it('statechangeBefore from the picker closes the open modal', () => {
        document.body.insertAdjacentHTML('beforeend', '<a data-genesis-lm-picker>Pick</a>');
        click(node('b2').querySelector('[data-lm-column-add]'));
        expect(openDialog()).not.toBeNull();
        fire(document.querySelector('[data-genesis-lm-picker]'), 'statechangeBefore');
        expect(openDialog()).toBeNull();
    });
});

describe('lm/index: layout switcher', () => {
    const switcher = (pane = '') => {
        document.querySelector('[data-genesis-container]').insertAdjacentHTML('beforeend',
            '<span data-lm-switcher="/switcher"></span>' +
            '<div class="genesis-popover-content"><div class="g-pane">' + pane +
            '<a href="#" data-switch="/switch/home">Home</a></div></div>');
        return document.querySelector('[data-switch]');
    };
    const mousedown = (element) => fire(element, 'mousedown', { button: 0 }, MouseEvent);
    const success = (extra = {}) => ({
        success: true,
        preset: JSON.stringify({ name: 'home' }),
        data: [{ id: 's9', type: 'section', subtype: 'main', title: 'Home', children: [] }],
        ...extra
    });

    beforeEach(async () => {
        window.Genesis = { tips: { reload: vi.fn(), get: vi.fn(), remove: vi.fn() } };
        lm = await load();
    });

    it('hovering the switcher creates its async popover once', () => {
        const trigger = document.createElement('span');
        trigger.setAttribute('data-lm-switcher', '/switcher');
        document.querySelector('[data-genesis-container]').appendChild(trigger);
        // Count calls through the dom() method table (this test's own module graph).
        const original = lm.dom(trigger).getPopover;
        const getPopover = vi.fn(function(options) { return original.call(this, options); });
        lm.dom.implement({ getPopover });

        fire(trigger, 'mouseover');
        expect(getPopover).toHaveBeenCalledTimes(1);
        expect(getPopover.mock.calls[0][0]).toMatchObject({ type: 'async', width: '500', url: '/switcher', allowElementsClick: '.g-tabs a' });
        expect(trigger.PopoverDefined).toBe(true);

        // Regression: the "already defined" flag was read from a fresh dom()
        // wrapper, so every hover asked for the popover again.
        fire(trigger, 'mouseover');
        expect(getPopover).toHaveBeenCalledTimes(1);
        lm.dom.implement({ getPopover: original });
    });

    it('Enter and Space on a switch entry trigger it; other keys do not', async () => {
        const link = switcher();
        const fetchMock = mockFetch(() => success());
        fire(link, 'keydown', { keyCode: 65 }, KeyboardEvent);
        await flush();
        expect(fetchMock.calls).toHaveLength(0);

        const event = fire(link, 'keydown', { keyCode: 32 }, KeyboardEvent);
        expect(event.defaultPrevented).toBe(true);
        await flush();
        expect(fetchMock.calls).toHaveLength(1);
        expect(node('s9')).not.toBeNull();
    });

    it('accepts the legacy "which" key code', async () => {
        const link = switcher();
        const fetchMock = mockFetch(() => success());
        fire(link, 'keydown', { which: 13 }, KeyboardEvent);
        await flush();
        expect(fetchMock.calls).toHaveLength(1);
    });

    it('ignores clicks while a switch is already loading', async () => {
        const link = switcher();
        link.insertAdjacentHTML('beforeend', '<i class="fa fa-spinner"></i>');
        const fetchMock = mockFetch(() => success());
        mousedown(link);
        await flush();
        expect(fetchMock.calls).toHaveLength(0);
    });

    it('"inherit" and "keep particles" options exclude each other', () => {
        switcher('<input type="checkbox" data-g-inherit="outline" checked><input type="checkbox" data-g-preserve="outline" checked>');
        const inherit = document.querySelector('[data-g-inherit]');
        const preserve = document.querySelector('[data-g-preserve]');
        fire(inherit, 'change');
        expect(preserve.checked).toBe(false);
        expect(inherit.checked).toBe(true);

        preserve.checked = true;
        fire(preserve, 'change');
        expect(inherit.checked).toBe(false);
        expect(preserve.checked).toBe(true);
    });

    it('posts the current layout when particles are preserved, with inherit flag', async () => {
        const link = switcher('<input type="checkbox" data-g-inherit="outline" checked><input type="checkbox" data-g-preserve="outline" checked>');
        const fetchMock = mockFetch(() => success({ title: 'Home' }));
        mousedown(link);
        await flush();
        expect(fetchMock.calls[0].method).toBe('POST');
        const body = formBody(fetchMock.calls[0].body);
        // The current preset is read from data-lm-preset on the layout root.
        expect(JSON.parse(body.preset)).toEqual({ name: 'default' });
        expect(body.inherit).toBe('1');
        expect(JSON.parse(body.layout)[0].id).toBe('s1');
        expect(title()).toBe('(Home)');
    });

    it('preserving without a preset element sends "default" and no inherit flag', async () => {
        const link = switcher('<input type="checkbox" data-g-preserve="outline" checked>');
        document.querySelector('[data-lm-root]').removeAttribute('data-lm-preset');
        const fetchMock = mockFetch(() => success());
        mousedown(link);
        await flush();
        const body = formBody(fetchMock.calls[0].body);
        expect(body.preset).toBe('default');
        expect(body.inherit).toBeUndefined();
    });

    it('uses default preset and title when the response leaves them out', async () => {
        const link = switcher();
        mockFetch(() => ({ success: true, data: [] }));
        notice().style.display = 'block';
        mousedown(link);
        await flush();
        expect(title()).toBe('(Default)');
        expect(notice().style.display).toBe('none');
        // Regression: the fallback preset was an object passed to JSON.parse(),
        // which threw before the switch was recorded in history.
        expect(lm.history.session).toHaveLength(2);
        expect(lm.history.get().preset).toEqual({ name: 'default' });
        expect(JSON.parse(document.querySelector('[data-lm-root]').getAttribute('data-lm-preset'))).toEqual({ name: 'default' });
    });

    it('shows a server error message in a modal', async () => {
        const link = switcher();
        mockFetch(() => ({ success: false, message: 'Outline missing' }));
        mousedown(link);
        await flush();
        const dialog = openDialog();
        expect(dialog.textContent).toContain('Outline missing');
        expect(dialog.style.width).toBe('');
        expect(node('s1')).not.toBeNull();
    });

    it('shows a non-JSON server error full width', async () => {
        const link = switcher();
        mockFetch(() => textResponse('<p>Fatal error</p>', 500));
        mousedown(link);
        await flush();
        const dialog = openDialog();
        expect(dialog.textContent).toContain('Fatal error');
        expect(dialog.style.width).toBe('90%');
    });

    describe('confirmation message', () => {
        const confirmMessage = '<p>Lose changes?</p><button data-g-delete-confirm>Yes</button><button data-g-delete-cancel>No</button>';

        it('confirm remembers the choice and performs the switch', async () => {
            const link = switcher();
            const fetchMock = mockFetch(() => success({ message: confirmMessage }));
            mousedown(link);
            await flush();
            expect(node('s1')).not.toBeNull();
            const dialog = openDialog();
            expect(dialog.textContent).toContain('Lose changes?');

            // Regression: confirm re-emitted mousedown with a dom() wrapper as
            // target, which never matched [data-switch], so nothing happened.
            click(dialog.querySelector('[data-g-delete-confirm]'));
            await flush();
            expect(fetchMock.calls).toHaveLength(2);
            expect(node('s9')).not.toBeNull();
            expect(lm.history.get().preset).toEqual({ name: 'home' });

            // The flag is remembered: the next switch to the same URL skips the question.
            finishModalAnimations();
            mousedown(link);
            await flush();
            expect(fetchMock.calls).toHaveLength(3);
            expect(openDialog()).toBeNull();
        });

        it('cancel closes the dialog and reopens the switcher popover', async () => {
            const link = switcher();
            const trigger = document.querySelector('[data-lm-switcher]');
            fire(trigger, 'mouseover');
            const popover = lm.dom(trigger).getPopover();
            const show = vi.spyOn(popover, 'show').mockImplementation(() => {});
            const fetchMock = mockFetch(() => success({ message: confirmMessage }));
            mousedown(link);
            await flush();

            vi.useFakeTimers();
            click(openDialog().querySelector('[data-g-delete-cancel]'));
            expect(openDialog()).toBeNull();
            vi.advanceTimersByTime(5);
            expect(show).toHaveBeenCalled();
            vi.useRealTimers();
            expect(fetchMock.calls).toHaveLength(1);
            expect(node('s1')).not.toBeNull();
        });

        it('cancel without a hovered switcher just closes the dialog', async () => {
            const link = switcher();
            mockFetch(() => success({ message: confirmMessage }));
            mousedown(link);
            await flush();
            click(openDialog().querySelector('[data-g-delete-cancel]'));
            expect(openDialog()).toBeNull();
            expect(node('s1')).not.toBeNull();
        });

        it('confirm and cancel ignore repeated clicks', async () => {
            // Links, so the browser does not swallow clicks on disabled controls.
            const links = '<p>Lose changes?</p><a href="#" data-g-delete-confirm>Yes</a><a href="#" data-g-delete-cancel>No</a>';
            const link = switcher();
            const fetchMock = mockFetch(() => success({ message: links }));
            mousedown(link);
            await flush();
            const dialog = openDialog();
            const yes = dialog.querySelector('[data-g-delete-confirm]');
            // Regression: the buttons were never disabled (attribute() was called as a getter),
            // so a double click switched twice.
            click(yes);
            click(yes);
            click(dialog.querySelector('[data-g-delete-cancel]'));
            await flush();
            expect(fetchMock.calls).toHaveLength(2);
            expect(yes.disabled).toBe(true);
        });

        it('cancel ignores repeated clicks', async () => {
            const links = '<p>Lose changes?</p><a href="#" data-g-delete-confirm>Yes</a><a href="#" data-g-delete-cancel>No</a>';
            const link = switcher();
            mockFetch(() => success({ message: links }));
            mousedown(link);
            await flush();
            const dialog = openDialog();
            const no = dialog.querySelector('[data-g-delete-cancel]');
            click(no);
            expect(no.disabled).toBe(true);
            const second = click(no);
            expect(second.defaultPrevented).toBe(true);
            expect(node('s1')).not.toBeNull();
        });

        it('a message without confirm buttons is informational only', async () => {
            const link = switcher();
            mockFetch(() => success({ message: '<p>Heads up</p>' }));
            mousedown(link);
            await flush();
            expect(openDialog().textContent).toContain('Heads up');
            expect(node('s1')).not.toBeNull();
        });
    });
});
