import { beforeEach, describe, expect, it, vi } from 'vitest';
import { html } from '../../helpers.js';

// The real Bootstrap 5 runtime (assets/common/node_modules/bootstrap) is loaded
// through the frontend entry point, which publishes it as window.bootstrap.
let Menu;

const markup = ({ breakpoint = '48rem', mobileContainer = false } = {}) => html(`
    <nav class="g-main-nav" data-g-mobile-target>
        <ul class="g-toplevel">
            <li class="g-menu-item g-parent" id="item-1">
                <a class="g-menu-item-container" href="#one" aria-controls="sub-1" data-bs-toggle="dropdown" aria-expanded="false">One</a>
                <ul class="g-dropdown dropdown-menu" id="sub-1"><li class="g-menu-item"><a class="g-menu-item-container" href="/child">Child</a></li></ul>
            </li>
            <li class="g-menu-item g-parent" id="item-2">
                <a class="g-menu-item-container" href="#two" aria-controls="sub-2" data-bs-toggle="dropdown" aria-expanded="false">Two</a>
                <ul class="g-dropdown dropdown-menu" id="sub-2"><li class="g-menu-item"><a class="g-menu-item-container" href="/child-2">Child 2</a></li></ul>
            </li>
            <li class="g-menu-item" id="item-3"><a class="g-menu-item-container" href="/plain">Plain</a></li>
        </ul>
    </nav>
    <div id="g-offcanvas" class="offcanvas" ${breakpoint ? `data-g-menu-breakpoint="${breakpoint}"` : ''}>
        <div class="offcanvas-body">${mobileContainer ? '<div id="g-mobilemenu-container" data-g-menu-breakpoint="768px"></div>' : ''}</div>
    </div>
`);

beforeEach(async () => {
    vi.resetModules();
    html('');
    await import('@frontend/main.js');
    Menu = (await import('@frontend/menu/index.js')).default;
});

describe('frontend Menu', () => {
    it('does nothing without a main menu', () => {
        html('<div id="g-offcanvas"><div class="offcanvas-body"></div></div>');
        const menu = new Menu();
        expect(menu.mainContainer).toBeNull();
        expect(document.querySelector('#g-mobilemenu-container')).toBeNull();
    });

    it('ignores a main nav that lives inside the off-canvas and requires a breakpoint', () => {
        markup({ breakpoint: '' });
        const menu = new Menu();
        expect(menu.mainContainer).toBe(document.querySelector('.g-main-nav'));
        // The mobile container is created, but without a breakpoint no media query is attached.
        expect(document.querySelector('#g-mobilemenu-container')).not.toBeNull();
        expect(menu.mediaQuery).toBeUndefined();
    });

    it('creates the mobile container inside the off-canvas and keeps the menu on desktop', () => {
        markup();
        const menu = new Menu();
        const mobile = document.querySelector('#g-offcanvas .offcanvas-body > #g-mobilemenu-container');

        expect(mobile).not.toBeNull();
        expect(mobile.className).toContain('g-mobilemenu');
        expect(mobile.getAttribute('data-g-menu-breakpoint')).toBe('48rem');
        // Same inclusive query as the CSS that swaps the desktop menu for the off-canvas toggle.
        expect(menu.mediaQuery.media).toBe('only all and (max-width: 48rem)');
        expect(document.querySelector('.g-main-nav > .g-toplevel')).not.toBeNull();
        // Initial desktop mount finds no menu inside the mobile container, so nothing moves.
        expect(mobile.children).toHaveLength(0);
        expect(document.querySelector('#sub-1').classList.contains('dropdown-menu')).toBe(true);
        expect(document.querySelector('#item-1 > a').getAttribute('data-bs-toggle')).toBe('dropdown');
    });

    it('prefers the breakpoint configured on an existing mobile container', () => {
        markup({ mobileContainer: true });
        const menu = new Menu();
        expect(menu.mediaQuery.media).toBe('only all and (max-width: 768px)');
    });

    it('moves the menu between desktop and mobile and switches dropdowns to collapses', () => {
        markup();
        new Menu();
        const main = document.querySelector('.g-main-nav');
        const mobile = document.querySelector('#g-mobilemenu-container');

        window.__setMediaMatches(true);
        expect(mobile.querySelector(':scope > .g-toplevel')).not.toBeNull();
        expect(main.classList.contains('hidden')).toBe(true);
        expect(mobile.classList.contains('hidden')).toBe(false);
        const toggle = document.querySelector('#item-1 > a');
        const submenu = document.querySelector('#sub-1');
        expect(submenu.classList.contains('collapse')).toBe(true);
        expect(submenu.classList.contains('dropdown-menu')).toBe(false);
        expect(toggle.getAttribute('data-bs-toggle')).toBe('collapse');
        expect(toggle.getAttribute('data-bs-target')).toBe('#sub-1');
        expect(toggle.classList.contains('collapsed')).toBe(true);
        expect(toggle.getAttribute('aria-expanded')).toBe('false');

        window.__setMediaMatches(false);
        expect(main.querySelector(':scope > .g-toplevel')).not.toBeNull();
        expect(mobile.classList.contains('hidden')).toBe(true);
        expect(submenu.classList.contains('dropdown-menu')).toBe(true);
        expect(toggle.getAttribute('data-bs-toggle')).toBe('dropdown');
        expect(toggle.hasAttribute('data-bs-target')).toBe(false);
        expect(toggle.classList.contains('collapsed')).toBe(false);
    });

    it('opens the hovered dropdown on desktop and closes its open siblings', () => {
        markup();
        new Menu();
        const { Dropdown } = window.bootstrap;
        const first = document.querySelector('#item-1');
        const second = document.querySelector('#item-2');

        first.dispatchEvent(new MouseEvent('mouseenter'));
        const firstInstance = Dropdown.getInstance(first.querySelector(':scope > a'));
        expect(firstInstance).not.toBeNull();
        expect(document.querySelector('#sub-1').classList.contains('show')).toBe(true);

        second.dispatchEvent(new MouseEvent('mouseenter'));
        expect(document.querySelector('#sub-1').classList.contains('show')).toBe(false);
        expect(document.querySelector('#sub-2').classList.contains('show')).toBe(true);

        second.dispatchEvent(new MouseEvent('mouseleave'));
        expect(document.querySelector('#sub-2').classList.contains('show')).toBe(false);
    });

    it('does not open dropdowns on hover while in mobile mode', () => {
        markup();
        new Menu();
        window.__setMediaMatches(true);
        document.querySelector('#item-1').dispatchEvent(new MouseEvent('mouseenter'));
        expect(window.bootstrap.Dropdown.getInstance(document.querySelector('#item-1 > a'))).toBeNull();
    });

    it('closes the off-canvas when a mobile menu link is followed', () => {
        markup();
        new Menu();
        const hide = vi.spyOn(window.bootstrap.Offcanvas.prototype, 'hide');

        // On desktop the mobile container click is ignored.
        document.querySelector('#g-mobilemenu-container').dispatchEvent(new MouseEvent('click', { bubbles: true }));
        expect(hide).not.toHaveBeenCalled();

        window.__setMediaMatches(true);
        document.querySelector('#g-mobilemenu-container a[href="/plain"]').dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
        expect(hide).toHaveBeenCalledTimes(1);
        expect(hide.mock.contexts[0]._element).toBe(document.querySelector('#g-offcanvas'));
    });

    it('detaches its media query listener', () => {
        markup();
        const menu = new Menu();
        menu.detach();
        window.__setMediaMatches(true);
        expect(document.querySelector('.g-main-nav > .g-toplevel')).not.toBeNull();
    });
});
