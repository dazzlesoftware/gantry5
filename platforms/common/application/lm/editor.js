import EventEmitter from '../utils/event-emitter.js';
import translate from '../utils/translate.js';
import * as S from './structure.js';
import LayoutOperations from './operations.js';
import MoveMode from './move-mode.js';
import { openMoveDialog } from './move-dialog.js';
import { openColumnSettings, openRowSettings } from './layout-settings.js';
import ReorderTree from './reorder-tree.js';
import { openMenu, closeMenu, isMenuOpen } from './action-menu.js';
import { openAddContent } from './add-content.js';

'use strict';

/**
 * The Layout Manager editor: element selection, the actions menu of every element, keyboard
 * shortcuts, click-to-move, the Move To dialog and reorder mode.
 * Every change goes through one LayoutOperations instance (operations.js); the layout manager
 * has no drag and drop.
 */

const t = (key, value) => translate('GENESIS_PLATFORM_JS_LM_' + key, value);

const isMac = () => /Mac|iPhone|iPad/.test((navigator.userAgentData && navigator.userAgentData.platform) || navigator.platform || '');

const isTextField = (element) => !!element && (element.isContentEditable
    || (element.tagName === 'INPUT' && !['button', 'submit', 'checkbox', 'radio', 'reset'].includes(element.type))
    || element.tagName === 'TEXTAREA' || element.tagName === 'SELECT');

const storage = {
    get(key, fallback) { try { let value = window.localStorage.getItem(key); return value === null ? fallback : value; } catch (error) { return fallback; } },
    set(key, value) { try { window.localStorage.setItem(key, value); } catch (error) { /* private mode */ } }
};

class LayoutEditor extends EventEmitter {
    /**
     * @param {{builder: object, history: object, layoutmanager: object,
     *          changeRowLayout?: function(Element): void,
     *          pickContent?: function(function({type, subtype, title}): void): void}} options
     */
    constructor(options) {
        super();
        this.options = options;
        this.builder = options.builder;
        this.history = options.history;
        this.layoutmanager = options.layoutmanager;
        this.operations = new LayoutOperations({ builder: this.builder, history: this.history, announce: (message) => this.announce(message) });
        if (this.layoutmanager) { this.layoutmanager.operations = this.operations; }
        this.moveMode = new MoveMode(this);
        this.selected = null;
        this.tree = null;

        this.operations.on('change', () => this.afterChange());
        ['push', 'undo', 'redo', 'reset'].forEach((event) => this.history.on(event, () => this.afterChange(event)));

        this.bind();
        this.refresh();
    }

    // ---------------------------------------------------------------- setup

    bind() {
        if (this.bound) { return; }
        this.bound = true;

        // Delegated on <body>: an editor only answers while it owns a page
        // (a page reloaded into a new body drops the old editor's listeners).
        let body = document.body;
        const live = () => body.isConnected;
        body.addEventListener('click', (event) => { if (live()) { this.onClick(event); } });
        body.addEventListener('keydown', (event) => { if (live()) { this.onKeyDown(event); } });
        body.addEventListener('focusin', (event) => {
            let root = S.getRoot();
            if (root && root.contains(event.target) && !this.moveMode.active) { this.select(S.subjectOf(event.target), { quiet: true }); }
        });
    }

    /** After the page (or the outline) was loaded: restore the toolbar state and controls. */
    refresh() {
        let panel = document.querySelector('[data-lm-reorder-panel]');
        if (!panel) { this.tree = null; }
        else if (!this.tree || this.tree.panel !== panel) { this.tree = new ReorderTree(this, panel); }

        let reorder = document.querySelector('[data-lm-reorder]');
        if (reorder) { this.setReorderMode(reorder.getAttribute('aria-pressed') === 'true' || storage.get('genesis:lm:reorder', '0') === '1', false); }
        this.updateControls();
        this.updateUnsaved();
    }

    afterChange(event) {
        if ((event === 'undo' || event === 'redo' || event === 'reset') && this.moveMode.active) { this.moveMode.cancel(false); }
        if (event === 'undo' || event === 'redo') { this.announce(t(event === 'undo' ? 'UNDONE' : 'REDONE')); }
        if (this.selected && !this.selected.isConnected) {
            let id = S.idOf(this.selected);
            this.selected = id ? S.getRoot().querySelector('[data-lm-id="' + CSS.escape(id) + '"]') : null;
            if (this.selected) { this.selected.classList.add('lm-selected'); }
        }
        this.updateControls();
        this.updateUnsaved();
        if (this.tree) { this.tree.render(); }
    }

    // ---------------------------------------------------------------- announcements

    announce(message) {
        let region = document.querySelector('[data-lm-announcer]');
        if (!region) {
            region = document.createElement('div');
            region.className = 'lm-visually-hidden';
            region.setAttribute('data-lm-announcer', '');
            region.setAttribute('role', 'status');
            region.setAttribute('aria-live', 'polite');
            (document.querySelector('[data-lm-container]') || document.body).appendChild(region);
        }
        // Clearing first makes screen readers announce a repeated message.
        region.textContent = '';
        setTimeout(() => { region.textContent = message; }, 30);
    }

    // ---------------------------------------------------------------- selection and focus

    select(node, options = {}) {
        let root = S.getRoot();
        if (!root) { return; }
        root.querySelectorAll('.lm-selected').forEach((element) => element.classList.remove('lm-selected'));
        this.selected = node && root.contains(node) ? node : null;
        if (this.selected) {
            this.selected.classList.add('lm-selected');
            if (options.fromTree) { S.unitOf(this.selected).scrollIntoView({ block: 'nearest', inline: 'nearest' }); }
        }
        if (this.tree && !options.fromTree && this.selected && !this.tree.panel.hidden) { this.tree.focusedId = S.idOf(this.selected); }
    }

    /** Puts the focus back on an element after a change: on its tree item or its actions button. */
    focusElement(node) {
        if (!node) { return; }
        let id = S.idOf(node),
            root = S.getRoot(),
            current = id ? root.querySelector('[data-lm-id="' + CSS.escape(id) + '"]') : null;
        if (!current) { return; }
        this.select(current);
        let inTree = this.tree && !this.tree.panel.hidden && this.tree.panel.contains(document.activeElement);
        if (this.tree && !this.tree.panel.hidden && (inTree || this.lastFocusInTree)) { this.tree.focusId(id); return; }
        let button = this.actionsButton(current);
        if (button) { button.focus(); } else { current.scrollIntoView({ block: 'nearest' }); }
    }

    actionsButton(node) {
        return Array.from(node.querySelectorAll('[data-lm-actions]')).find((button) => button.closest('[data-lm-id]') === node) || null;
    }

    // ---------------------------------------------------------------- actions

    ownSettings(node) {
        return Array.from(node.querySelectorAll('[data-lm-settings]')).find((control) => control.closest('[data-lm-id]') === node) || null;
    }

    configure(node) {
        let type = S.typeOf(node);
        if (type === 'grid') { return openRowSettings(this, node); }
        if (type === 'block') { return openColumnSettings(this, node); }
        let control = this.ownSettings(node);
        if (control) { control.click(); }
    }

    /** Add Particle: picker, place, then settings (add-content.js). */
    addContent(node) { return openAddContent(this, node); }

    changeRowLayout(grid) {
        if (typeof this.options.changeRowLayout === 'function') { this.options.changeRowLayout(grid); }
    }

    openMoveDialog(nodes) { return openMoveDialog(this, nodes); }

    /** The menu entries valid for an element. */
    itemsFor(node) {
        let ops = this.operations,
            type = S.typeOf(node),
            kind = S.kindOf(node),
            unit = S.unitOf(node),
            column = S.typeOf(unit) === 'block' ? unit : null,
            steps = ops.steps(node),
            locked = ops.isLocked(node),
            horizontal = !!column,
            items = [],
            mod = isMac() ? 'Option' : 'Alt',
            stepItem = (direction, label, icon, key) => steps[direction] ? {
                label: label, icon: icon, hint: key ? mod + '+' + key : '', shortcut: key ? 'Alt+' + key : '',
                run: () => { ops.step(node, direction); this.focusElement(node); }
            } : null;

        if (!locked) {
            if (type === 'grid') {
                items.push({ label: t('ROW_SETTINGS'), icon: 'fa-cog', run: () => openRowSettings(this, node) });
                items.push({ label: t('ROW_CHANGE_LAYOUT'), icon: 'fa-columns', run: () => this.changeRowLayout(node) });
            } else if (this.ownSettings(node)) {
                items.push({ label: t('CONFIGURE'), icon: 'fa-cog', run: () => this.configure(node) });
            }
            if (column && type !== 'section') {
                items.push({ label: t('RESPONSIVE_SETTINGS'), icon: 'fa-mobile-alt', run: () => openColumnSettings(this, column) });
            } else if (type === 'block') {
                items.push({ label: t('RESPONSIVE_SETTINGS'), icon: 'fa-mobile-alt', run: () => openColumnSettings(this, node) });
            }
            if (type === 'block' && !S.childrenOf(node).length) {
                let add = node.querySelector(':scope > [data-lm-column-add]');
                if (add) { items.push({ label: t('ADD_CONTENT'), icon: 'fa-plus', run: () => add.click() }); }
            } else if (['grid', 'block', 'section', 'offcanvas', 'container', 'div'].includes(type) && ops.addPlaces(node).length) {
                items.push({ label: t('ADD_PARTICLE'), icon: 'fa-cube', run: () => this.addContent(node) });
            }
            let addRow = ['section', 'offcanvas'].includes(type) ? node.querySelector(':scope > .section-header .section-addrow i')
                : (type === 'div' ? node.querySelector(':scope > .g-lm-div-header [data-lm-div-addrow]') : null);
            if (addRow) { items.push({ label: t('ADD_ROW_ITEM'), icon: 'fa-plus', run: () => addRow.click() }); }

            // Column widths, without dragging: the column of the element, or every column of a row.
            let sized = column && type !== 'section' ? column : (type === 'block' ? node : null);
            if (sized && (ops.canResize(sized, 1) || ops.canResize(sized, -1))) {
                items.push({ separator: true });
                if (ops.canResize(sized, 1)) { items.push({ label: t('COLUMN_WIDER'), icon: 'fa-expand-alt', run: () => { ops.resize(sized, 1); this.focusElement(node); } }); }
                if (ops.canResize(sized, -1)) { items.push({ label: t('COLUMN_NARROWER'), icon: 'fa-compress-alt', run: () => { ops.resize(sized, -1); this.focusElement(node); } }); }
            }
            if (type === 'grid' && ops.canArrangeColumns(node) && S.blocksOf(node).length > 1) {
                items.push({ separator: true });
                items.push({ label: t('COLUMNS_EQUAL'), icon: 'fa-grip-lines-vertical', run: () => { ops.equalizeColumns(node); this.focusElement(node); } });
                items.push({ label: t('COLUMNS_RESET_ITEM'), icon: 'fa-undo', run: () => { ops.resetColumns(node); this.focusElement(node); } });
            }

            items.push({ separator: true });
            if (ops.canMove(node)) {
                items.push({ label: t('MOVE'), icon: 'fa-arrows-alt', hint: t('MOVE_HINT_SHORT'), run: () => this.moveMode.start([node]) });
                items.push({ label: t('MOVE_TO'), icon: 'fa-share-square', run: () => this.openMoveDialog([node]) });
            }
            if (horizontal) {
                items.push(stepItem('left', t('MOVE_LEFT'), 'fa-arrow-left', 'ArrowLeft'));
                items.push(stepItem('right', t('MOVE_RIGHT'), 'fa-arrow-right', 'ArrowRight'));
                items.push(stepItem('up', t('MOVE_TO_ROW_ABOVE'), 'fa-arrow-up', 'ArrowUp'));
                items.push(stepItem('down', t('MOVE_TO_ROW_BELOW'), 'fa-arrow-down', 'ArrowDown'));
            } else {
                items.push(stepItem('up', t('MOVE_UP'), 'fa-arrow-up', 'ArrowUp'));
                items.push(stepItem('down', t('MOVE_DOWN'), 'fa-arrow-down', 'ArrowDown'));
            }
            items.push(stepItem('first', t(horizontal ? 'MOVE_FIRST' : 'MOVE_TOP'), 'fa-angle-double-' + (horizontal ? 'left' : 'up'), 'Home'));
            items.push(stepItem('last', t(horizontal ? 'MOVE_LAST' : 'MOVE_BOTTOM'), 'fa-angle-double-' + (horizontal ? 'right' : 'down'), 'End'));

            items.push({ separator: true });
            if (ops.canDuplicate(node)) { items.push({ label: t('DUPLICATE'), icon: 'fa-copy', run: () => { let result = ops.duplicate(node); if (result && result.node) { this.focusElement(S.subjectOf(result.node)); } } }); }
            if (ops.canToggle(node)) {
                let enabled = ops.isEnabled(node);
                items.push({ label: t(enabled ? 'DISABLE' : 'ENABLE'), icon: enabled ? 'fa-eye-slash' : 'fa-eye', run: () => { ops.setEnabled(node, !enabled); this.focusElement(node); } });
            }
            items.push({ separator: true });
            if (ops.canRemove(node)) { items.push({ label: t('REMOVE'), icon: 'fa-trash', danger: true, run: () => this.remove(node) }); }
        } else {
            items.push({ label: t('LOCKED_NOTE'), icon: 'fa-lock', run: () => {} });
        }
        return items;
    }

    openActions(node, anchor) {
        if (!node) { return; }
        anchor = anchor || this.actionsButton(node) || node;
        this.lastFocusInTree = !!(this.tree && this.tree.panel.contains(anchor));
        this.select(node, { fromTree: this.lastFocusInTree });
        openMenu(anchor, this.itemsFor(node), { label: t('ACTIONS_FOR', this.operations.title(node)) });
    }

    remove(node) {
        let parent = S.parentOf(node),
            unit = S.unitOf(node),
            next = unit.nextElementSibling && unit.nextElementSibling.closest('[data-lm-id]');
        if (!this.operations.remove(node)) { return; }
        let focus = (next && next.isConnected && next) || (parent && parent.isConnected && parent) || null;
        if (focus) { this.focusElement(S.subjectOf(focus)); }
    }

    // ---------------------------------------------------------------- toolbar

    setReorderMode(enabled, persist = true) {
        let toggle = document.querySelector('[data-lm-reorder]'),
            panel = document.querySelector('[data-lm-reorder-panel]'),
            workspace = document.querySelector('.lm-layout-workspace');
        if (!toggle || !panel) { return; }
        if (persist) { storage.set('genesis:lm:reorder', enabled ? '1' : '0'); }
        toggle.setAttribute('aria-pressed', enabled ? 'true' : 'false');
        panel.hidden = !enabled;
        if (workspace) { workspace.classList.toggle('lm-reorder-active', enabled); }
        if (enabled && this.tree) {
            this.tree.render();
            if (persist) {
                let first = this.selected ? this.tree.focusId(S.idOf(this.selected)) : false;
                if (!first) { let item = panel.querySelector('[role="treeitem"]'); if (item) { item.focus(); } }
            }
        } else if (persist) {
            toggle.focus();
        }
    }

    updateUnsaved() {
        let status = document.querySelector('[data-lm-unsaved]'),
            save = document.querySelector('[data-save="Layout"]');
        if (!status || !save) { return; }
        let pending = !!save.querySelector('.changes-indicator');
        status.hidden = !pending;
    }

    /** The row header buttons are disabled where the move is not possible. */
    updateControls() {
        let root = S.getRoot();
        if (!root) { return; }
        let steps = new Map(),
            stepsOf = (node) => { if (!steps.has(node)) { steps.set(node, this.operations.steps(node)); } return steps.get(node); };
        root.querySelectorAll('[data-lm-step]').forEach((button) => {
            let node = button.closest('[data-lm-id]'),
                direction = button.getAttribute('data-lm-step'),
                possible = !!stepsOf(node)[direction];
            button.setAttribute('aria-disabled', possible ? 'false' : 'true');
            // Particle toolbars only show the moves that are possible, along the way the
            // particle is laid out: side by side (its own column) or stacked in a column.
            if (button.classList.contains('particle-step')) {
                let sideBySide = S.typeOf(S.unitOf(node, root)) === 'block',
                    axis = direction === 'left' || direction === 'right' ? sideBySide : !sideBySide;
                button.hidden = !(possible && axis);
            }
        });
        root.querySelectorAll('[data-lm-move-start]').forEach((button) => {
            let node = button.closest('[data-lm-id]');
            button.setAttribute('aria-disabled', this.operations.canMove(node) ? 'false' : 'true');
        });
        let undo = document.querySelector('[data-lm-back]'), redo = document.querySelector('[data-lm-forward]');
        if (undo) { undo.setAttribute('aria-keyshortcuts', isMac() ? 'Meta+Z' : 'Control+Z'); }
        if (redo) { redo.setAttribute('aria-keyshortcuts', isMac() ? 'Meta+Shift+Z' : 'Control+Shift+Z Control+Y'); }
    }

    // ---------------------------------------------------------------- events

    onClick(event) {
        let target = event.target;
        if (!(target instanceof Element)) { return; }

        let toolbar = target.closest('[data-lm-reorder]');
        if (toolbar) {
            event.preventDefault();
            this.setReorderMode(toolbar.getAttribute('aria-pressed') !== 'true');
            return;
        }

        let root = S.getRoot();
        if (!root || !root.contains(target) || this.moveMode.active) { return; }

        let actions = target.closest('[data-lm-actions]');
        if (actions) {
            event.preventDefault();
            event.stopPropagation();
            this.openActions(S.subjectOf(actions.closest('[data-lm-id]')), actions);
            return;
        }

        let step = target.closest('[data-lm-step]');
        if (step) {
            event.preventDefault();
            if (step.getAttribute('aria-disabled') === 'true') { return; }
            let node = step.closest('[data-lm-id]');
            this.operations.step(node, step.getAttribute('data-lm-step'));
            let fresh = root.querySelector('[data-lm-id="' + CSS.escape(S.idOf(node)) + '"] [data-lm-step="' + step.getAttribute('data-lm-step') + '"]');
            if (fresh && fresh.getAttribute('aria-disabled') !== 'true') { fresh.focus(); } else { this.focusElement(node); }
            return;
        }

        let start = target.closest('[data-lm-move-start]');
        if (start) {
            event.preventDefault();
            if (start.getAttribute('aria-disabled') !== 'true') { this.moveMode.start([start.closest('[data-lm-id]')]); }
            return;
        }

        this.select(S.subjectOf(target));
    }

    onKeyDown(event) {
        if (!S.getRoot() || event.defaultPrevented) { return; }
        let target = event.target,
            modalOpen = document.querySelector('.genesis-dialog:not(.genesis-closing)'),
            ctrl = isMac() ? event.metaKey : event.ctrlKey;

        // Undo / redo, except while typing or in a dialog.
        if (ctrl && !event.altKey && !modalOpen && !isTextField(target) && !this.moveMode.active) {
            let key = event.key.toLowerCase();
            if (key === 'z' || (key === 'y' && !isMac())) {
                let redo = key === 'y' || event.shiftKey,
                    button = document.querySelector(redo ? '[data-lm-forward]' : '[data-lm-back]');
                event.preventDefault();
                if (button && !button.classList.contains('disabled')) { button.click(); }
                else { this.announce(t(redo ? 'NOTHING_TO_REDO' : 'NOTHING_TO_UNDO')); }
                return;
            }
        }

        let root = S.getRoot();
        if (modalOpen || isMenuOpen() || this.moveMode.active || !root.contains(target)) { return; }
        let node = this.selected && this.selected.isConnected ? this.selected : S.subjectOf(target);
        if (!node) { return; }

        if ((event.shiftKey && event.key === 'F10') || event.key === 'ContextMenu') {
            event.preventDefault();
            this.openActions(node);
            return;
        }

        if (event.altKey && !event.ctrlKey && !event.metaKey) {
            let horizontal = S.typeOf(S.unitOf(node)) === 'block',
                map = horizontal
                    ? { ArrowLeft: 'left', ArrowRight: 'right', ArrowUp: 'up', ArrowDown: 'down', Home: 'first', End: 'last' }
                    : { ArrowUp: 'up', ArrowDown: 'down', Home: 'first', End: 'last' },
                direction = map[event.key];
            if (!direction) { return; }
            event.preventDefault();
            if (this.operations.step(node, direction)) { this.focusElement(node); }
            else { this.announce(t('CANNOT_MOVE')); }
            return;
        }

        if (event.key === 'Escape' && this.selected) {
            this.select(null);
        }
    }
}

export { closeMenu };
export default LayoutEditor;
