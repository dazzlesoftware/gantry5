'use strict';

/**
 * A menu of actions (role="menu") opened from a button, used for every layout element in the
 * layout and in the reorder tree. It is keyboard operable (arrow keys, Home, End, Escape, Tab),
 * closes on an outside click and returns the focus to its button.
 */

const escapeHTML = (value) => {
    let node = document.createElement('div');
    node.textContent = value == null ? '' : String(value);
    return node.innerHTML;
};

let current = null;

const hostOf = (anchor) => (anchor && anchor.closest('[data-genesis-container]')) || document.querySelector('[data-genesis-container]') || document.body;

export const closeMenu = (returnFocus = true) => {
    if (!current) { return; }
    let { menu, anchor, cleanup } = current;
    current = null;
    cleanup();
    menu.remove();
    if (anchor && anchor.isConnected) {
        anchor.setAttribute('aria-expanded', 'false');
        if (returnFocus) { anchor.focus(); }
    }
};

export const isMenuOpen = () => !!current;

/**
 * @param {Element} anchor  the button that opens the menu (aria-haspopup="menu")
 * @param {Array<{label: string, icon?: string, run?: function, danger?: boolean, separator?: boolean, shortcut?: string}>} items
 * @param {{label: string}} options
 */
export const openMenu = (anchor, items, options = {}) => {
    closeMenu(false);
    items = items.filter((item) => item);
    // Leading, trailing and repeated separators are dropped.
    items = items.filter((item, index) => !item.separator || (index > 0 && index < items.length - 1 && !items[index - 1].separator));
    if (!items.length) { return null; }

    let menu = document.createElement('div');
    menu.className = 'lm-action-menu';
    menu.setAttribute('role', 'menu');
    menu.setAttribute('aria-label', options.label || '');
    menu.innerHTML = items.map((item, index) => {
        if (item.separator) { return '<div class="lm-action-menu-separator" role="separator"></div>'; }
        return '<button type="button" role="menuitem" tabindex="-1" class="lm-action-menu-item' + (item.danger ? ' danger' : '') +
            '" data-lm-menu-index="' + index + '"' + (item.shortcut ? ' aria-keyshortcuts="' + escapeHTML(item.shortcut) + '"' : '') + '>' +
            '<i class="fa fa-fw ' + escapeHTML(item.icon || 'fa-circle') + '" aria-hidden="true"></i>' +
            '<span class="lm-action-menu-label">' + escapeHTML(item.label) + '</span>' +
            (item.hint ? '<span class="lm-action-menu-hint" aria-hidden="true">' + escapeHTML(item.hint) + '</span>' : '') +
            '</button>';
    }).join('');

    hostOf(anchor).appendChild(menu);
    position(menu, anchor);

    let buttons = Array.from(menu.querySelectorAll('[role="menuitem"]')),
        focusAt = (index) => {
            if (!buttons.length) { return; }
            index = (index + buttons.length) % buttons.length;
            buttons[index].focus();
        };

    let onKey = (event) => {
        let index = buttons.indexOf(document.activeElement);
        switch (event.key) {
            case 'ArrowDown': event.preventDefault(); focusAt(index + 1); break;
            case 'ArrowUp': event.preventDefault(); focusAt(index - 1); break;
            case 'Home': event.preventDefault(); focusAt(0); break;
            case 'End': event.preventDefault(); focusAt(buttons.length - 1); break;
            case 'Escape': event.preventDefault(); event.stopPropagation(); closeMenu(true); break;
            case 'Tab': closeMenu(false); break;
            default:
                // Type-ahead: the next item starting with the typed letter.
                if (event.key.length === 1 && /\S/.test(event.key)) {
                    let letter = event.key.toLowerCase(),
                        order = buttons.slice(index + 1).concat(buttons.slice(0, index + 1)),
                        match = order.find((button) => button.textContent.trim().toLowerCase().startsWith(letter));
                    if (match) { match.focus(); }
                }
        }
    };

    let onClick = (event) => {
        let button = event.target.closest('[data-lm-menu-index]');
        if (!button) { return; }
        event.preventDefault();
        let item = items[parseInt(button.getAttribute('data-lm-menu-index'), 10)];
        closeMenu(!item.keepFocus);
        if (item && typeof item.run === 'function') { item.run(); }
    };

    let onOutside = (event) => {
        if (menu.contains(event.target) || anchor.contains(event.target)) { return; }
        closeMenu(false);
    };

    let onScroll = () => position(menu, anchor);

    menu.addEventListener('keydown', onKey);
    menu.addEventListener('click', onClick);
    document.addEventListener('pointerdown', onOutside, true);
    window.addEventListener('resize', onScroll);
    window.addEventListener('scroll', onScroll, true);

    current = {
        menu: menu,
        anchor: anchor,
        cleanup: () => {
            document.removeEventListener('pointerdown', onOutside, true);
            window.removeEventListener('resize', onScroll);
            window.removeEventListener('scroll', onScroll, true);
        }
    };

    anchor.setAttribute('aria-expanded', 'true');
    focusAt(0);
    return menu;
};

/** Below the button, right-aligned with it; above it or inside the viewport when there is no room. */
const position = (menu, anchor) => {
    let rect = anchor.getBoundingClientRect(),
        width = menu.offsetWidth || 240,
        height = menu.offsetHeight || 0,
        viewportWidth = document.documentElement.clientWidth || window.innerWidth,
        viewportHeight = document.documentElement.clientHeight || window.innerHeight,
        left = Math.min(Math.max(8, rect.right - width), Math.max(8, viewportWidth - width - 8)),
        top = rect.bottom + 4;

    if (height && top + height > viewportHeight - 8 && rect.top - height - 4 > 8) { top = rect.top - height - 4; }
    menu.style.left = Math.round(left) + 'px';
    menu.style.top = Math.round(Math.max(8, top)) + 'px';
};

export default { open: openMenu, close: closeMenu, isOpen: isMenuOpen };
