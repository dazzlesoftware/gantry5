import { beforeEach, describe, expect, it, vi } from 'vitest';
import { html } from '../helpers.js';

// Theme particle scripts that used to select one fixed id (one instance per page):
// every instance of the particle on a page is initialised.

beforeEach(() => {
    html('');
    document.body.className = '';
    delete window.GenesisVerticalMenu;
});

const verticalMenu = (id) => `
    <div class="g-particle">
        <button class="action action--open" aria-label="Open Menu"></button>
        <nav id="${id}-ml-menu" class="menu" data-vertical-menu data-all-text="ALL">
            <button class="action action--close" aria-label="Close Menu"></button>
            <div class="menu__wrap">
                <ul data-menu="main" class="menu__level">
                    <li><a class="menu__link" data-submenu="${id}-sub" href="#">Parent</a></li>
                </ul>
                <ul data-menu="${id}-sub" class="menu__level">
                    <li><a class="menu__link" href="#">Child</a></li>
                </ul>
            </div>
        </nav>
    </div>`;

describe('vertical-menu.js (apogee, lilium verticalmenu)', () => {
    it('initialises every menu on the page independently', async () => {
        html(verticalMenu('verticalmenu-1') + verticalMenu('verticalmenu-2'));
        vi.resetModules();
        await import('../../../assets/common/js/vertical-menu.js');

        const menus = Array.from(document.querySelectorAll('[data-vertical-menu]'));
        expect(menus).toHaveLength(2);
        menus.forEach((menu) => {
            expect(window.GenesisVerticalMenu.instances.has(menu)).toBe(true);
            expect(menu.querySelector('.menu__breadcrumbs')).not.toBeNull();
        });

        // Opening a submenu in the second menu leaves the first one on its main level.
        menus[1].querySelector('[data-submenu]').click();
        expect(menus[1].querySelector('[data-menu="verticalmenu-2-sub"]').hidden).toBe(false);
        expect(menus[1].querySelector('[data-menu="main"]').hidden).toBe(true);
        expect(menus[0].querySelector('[data-menu="main"]').hidden).toBe(false);

        // Each mobile toggle opens its own menu.
        document.querySelectorAll('.action--open')[0].click();
        expect(menus[0].classList.contains('menu--open')).toBe(true);
        expect(menus[1].classList.contains('menu--open')).toBe(false);
    });
});

const slidingMenu = (id) => `
    <div id="${id}-slidingmenu" class="slidingmenu">
        <div class="slidingmenu-overlay"></div>
        <nav class="menu"><a href="#">Item</a></nav>
        <button class="close-button" id="${id}-close-button">Close Menu</button>
    </div>
    <button class="slidingmenu-button" id="${id}-open-button" data-slidingmenu-open="${id}-slidingmenu"></button>`;

describe('slidingmenu.init.js (kovana slidingmenu)', () => {
    it('wires the buttons of every sliding menu on the page', async () => {
        html(`<div id="g-page-surround"><p class="text">Content</p>${slidingMenu('slidingmenu-1')}${slidingMenu('slidingmenu-2')}</div>`);
        vi.resetModules();
        await import('../../../themes/kovana/common/js/slidingmenu.init.js');
        document.dispatchEvent(new Event('DOMContentLoaded'));

        const content = document.getElementById('g-page-surround');
        const first = document.getElementById('slidingmenu-1-slidingmenu');
        const second = document.getElementById('slidingmenu-2-slidingmenu');
        // The menus move to the body, their overlays into the content.
        expect(first.parentElement).toBe(document.body);
        expect(second.parentElement).toBe(document.body);
        expect(content.querySelectorAll(':scope > .slidingmenu-overlay')).toHaveLength(2);

        document.getElementById('slidingmenu-2-open-button').click();
        expect(document.body.classList.contains('show-menu')).toBe(true);
        document.getElementById('slidingmenu-2-close-button').click();
        expect(document.body.classList.contains('show-menu')).toBe(false);

        document.getElementById('slidingmenu-1-open-button').click();
        expect(document.body.classList.contains('show-menu')).toBe(true);
        // A click inside a menu keeps it open; a click on the content closes it (once).
        first.querySelector('a').click();
        expect(document.body.classList.contains('show-menu')).toBe(true);
        content.querySelector('.text').click();
        expect(document.body.classList.contains('show-menu')).toBe(false);

        document.getElementById('slidingmenu-1-open-button').click();
        content.querySelector('.slidingmenu-overlay').click();
        expect(document.body.classList.contains('show-menu')).toBe(false);
    });

    it('does nothing without the page content wrapper or menus', async () => {
        html(`<div id="g-page-surround"><p class="text">Content</p></div><button data-slidingmenu-open="missing"></button>`);
        vi.resetModules();
        await import('../../../themes/kovana/common/js/slidingmenu.init.js');
        document.dispatchEvent(new Event('DOMContentLoaded'));
        document.querySelector('.text').click();
        expect(document.body.classList.contains('show-menu')).toBe(false);
    });
});
