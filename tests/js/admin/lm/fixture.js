// Shared admin page markup for the lm/index.js tests (index*.test.js).
import { vi } from 'vitest';
import { finishModalAnimations } from '../../helpers.js';

export const layout = () => [{
    id: 's1', type: 'section', subtype: 'main', title: 'Main', children: [
        { id: 'g1', type: 'grid', attributes: { layoutPreset: 'bootstrap' }, children: [
            { id: 'b1', type: 'block', attributes: { columns: { xs: 4 } }, children: [{ id: 'logo-1', type: 'particle', subtype: 'logo', title: 'Logo', attributes: { enabled: 1 } }] },
            { id: 'b2', type: 'block', attributes: { columns: { xs: 8 } }, children: [] }
        ] }
    ]
}];

export const page = (data = layout(), preset = { name: 'default' }) => {
    const body = document.createElement('body');
    document.documentElement.replaceChild(body, document.body);
    body.innerHTML = '<div data-genesis-container>' +
        '<a href="#" data-lm-back class="disabled">Undo</a><a href="#" data-lm-forward class="disabled">Redo</a>' +
        '<div class="layout-title"><span class="title"><small></small></span></div><div id="lm-no-layout"></div>' +
        '<button data-save="Layout" class="button-save"><span>Save</span></button>' +
        '<div data-lm-eraseblock><div class="trash-zone"></div></div>' +
        '<div class="genesis-lm-particles-picker"><div class="particles-container">' +
            '<div data-lm-blocktype="particle" data-lm-subtype="logo" data-lm-icon="fa-image" data-lm-category="branding" data-lm-category-label="Branding"><span class="particle-title">Logo</span></div>' +
            '<div data-lm-blocktype="particle" data-lm-subtype="menu" data-lm-icon="fa-bars" data-lm-category="navigation" data-lm-category-label="Navigation"><span class="particle-title">Menu</span></div>' +
            '<div data-lm-blocktype="position" data-lm-subtype="module" data-lm-category="positions" data-lm-category-label="Positions"><span class="particle-title">Module Position</span></div>' +
            '<div data-lm-blocktype="particle" data-lm-subtype="hidden" data-lm-disabled><span class="particle-title">Disabled</span></div>' +
        '</div></div>' +
        '<div data-lm-container><div data-lm-root data-lm-page="default"></div></div>' +
        '</div>';
    const root = body.querySelector('[data-lm-root]');
    root.setAttribute('data-lm-root', JSON.stringify(data));
    root.setAttribute('data-lm-preset', JSON.stringify(preset));
    return root;
};

/**
 * lm/index.js wires everything on DOM ready at import time, so each test
 * mounts a fresh admin page, swaps in a new <body> (dropping listeners a
 * previous module instance delegated) and imports a fresh module graph.
 */
export const load = async (data, preset, beforeImport) => {
    finishModalAnimations();
    page(data, preset);
    if (beforeImport) beforeImport();
    vi.resetModules();
    return (await import('@admin/lm/index.js')).default;
};

export const node = (id) => document.querySelector('[data-lm-root] [data-lm-id="' + id + '"]');
export const openDialog = () => document.querySelector('.genesis-dialog:not(.genesis-closing) .genesis-content');
export const openDialogs = () => Array.from(document.querySelectorAll('.genesis-dialog:not(.genesis-closing) .genesis-content'));
export const childIds = (id) => Array.from(node(id).children).map((child) => child.getAttribute('data-lm-id')).filter(Boolean);

/** The actions menu button of a layout element (lm/editor.js). */
export const actionsButton = (id) => Array.from(node(id).querySelectorAll('[data-lm-actions]')).find((button) => button.closest('[data-lm-id]') === node(id));
export const openMenu = () => document.querySelector('.lm-action-menu');
/** A menu entry by its translation key (tests run without translations: the labels are the keys). */
export const menuItem = (key) => Array.from(document.querySelectorAll('.lm-action-menu [role="menuitem"]'))
    .find((item) => item.querySelector('.lm-action-menu-label').textContent === 'GENESIS_PLATFORM_JS_LM_' + key) || null;
export const menuLabels = () => Array.from(document.querySelectorAll('.lm-action-menu [role="menuitem"] .lm-action-menu-label'))
    .map((label) => label.textContent.replace('GENESIS_PLATFORM_JS_LM_', ''));
/** Opens the actions menu of an element and runs one of its entries. */
export const runAction = (id, key) => {
    actionsButton(id).dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
    const item = menuItem(key);
    if (!item) throw new Error('No "' + key + '" action for ' + id + ': ' + menuLabels().join(', '));
    item.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
};
