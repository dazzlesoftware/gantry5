import translate from '../utils/translate.js';
import * as S from './structure.js';

'use strict';

/**
 * Reorder mode: the layout as an outline (WAI-ARIA tree) next to the visual layout.
 *
 * It reads the same rendered layout and changes it through the same layout operations, and it
 * is rebuilt after every change (operations, undo, redo, settings), so both views always show
 * the same state. Columns that only hold one item are shown as that item (with its width), so
 * the outline follows the structure users think in: containers, sections, rows, particles.
 *
 * Keyboard: Up / Down (previous / next item), Right / Left (expand / collapse, or child /
 * parent), Home / End, Enter (actions menu), Space (select, for moving or removing several
 * items at once), Alt + arrow keys (move the item), * (expand the siblings).
 */

const t = (key, value) => translate('GENESIS_PLATFORM_JS_LM_' + key, value);

const escapeHTML = (value) => {
    let node = document.createElement('div');
    node.textContent = value == null ? '' : String(value);
    return node.innerHTML;
};

const ICONS = {
    container: 'fa-box', section: 'fa-th-large', offcanvas: 'fa-bars', row: 'fa-columns', column: 'fa-square',
    div: 'fa-vector-square', particle: 'fa-cube', position: 'fa-th', system: 'fa-cog'
};

class ReorderTree {
    constructor(editor, panel) {
        this.editor = editor;
        this.panel = panel;
        this.expanded = new Set();
        this.collapsed = new Set();
        this.selected = new Set();
        this.focusedId = null;
        this.query = '';
        this.build();
    }

    get ops() { return this.editor.operations; }

    build() {
        let panel = this.panel;
        panel.classList.add('lm-reorder-panel');
        panel.innerHTML = '<div class="lm-reorder-header">' +
                '<h3 id="lm-reorder-title">' + escapeHTML(t('REORDER_TITLE')) + '</h3>' +
                '<button type="button" class="lm-reorder-close" data-lm-reorder-close aria-label="' + escapeHTML(t('REORDER_CLOSE')) + '"><i class="fa fa-times" aria-hidden="true"></i></button>' +
            '</div>' +
            '<p class="lm-reorder-help" id="lm-reorder-help">' + escapeHTML(t('REORDER_HELP')) + '</p>' +
            '<div class="lm-reorder-tools">' +
                '<label class="lm-reorder-search"><i class="fa fa-search" aria-hidden="true"></i><span class="lm-visually-hidden">' + escapeHTML(t('REORDER_SEARCH')) + '</span>' +
                '<input type="search" data-lm-reorder-search placeholder="' + escapeHTML(t('REORDER_SEARCH')) + '" aria-controls="lm-reorder-tree"></label>' +
                '<button type="button" class="button" data-lm-reorder-expand>' + escapeHTML(t('EXPAND_ALL')) + '</button>' +
                '<button type="button" class="button" data-lm-reorder-collapse>' + escapeHTML(t('COLLAPSE_ALL')) + '</button>' +
            '</div>' +
            '<div class="lm-reorder-selection" data-lm-reorder-selection hidden></div>' +
            '<ul class="lm-reorder-tree" id="lm-reorder-tree" role="tree" aria-labelledby="lm-reorder-title" aria-describedby="lm-reorder-help" aria-multiselectable="true"></ul>' +
            '<p class="lm-reorder-empty" hidden>' + escapeHTML(t('REORDER_NO_MATCH')) + '</p>';

        this.tree = panel.querySelector('[role="tree"]');
        this.search = panel.querySelector('[data-lm-reorder-search]');
        this.selectionBar = panel.querySelector('[data-lm-reorder-selection]');

        this.search.addEventListener('input', () => { this.query = this.search.value.trim().toLowerCase(); this.render(); });
        panel.querySelector('[data-lm-reorder-expand]').addEventListener('click', () => { this.collapsed.clear(); this.allIds().forEach((id) => this.expanded.add(id)); this.render(); });
        panel.querySelector('[data-lm-reorder-collapse]').addEventListener('click', () => { this.expanded.clear(); this.allIds().forEach((id) => this.collapsed.add(id)); this.render(); });
        panel.querySelector('[data-lm-reorder-close]').addEventListener('click', () => this.editor.setReorderMode(false));

        this.tree.addEventListener('keydown', (event) => this.onKey(event));
        this.tree.addEventListener('click', (event) => this.onClick(event));
        this.tree.addEventListener('focusin', (event) => {
            let item = event.target.closest('[role="treeitem"]');
            if (item) { this.setFocused(item, false); }
        });
        this.tree.addEventListener('mouseover', (event) => this.highlight(event.target.closest('[role="treeitem"]')));
        this.tree.addEventListener('mouseleave', () => this.highlight(null));
    }

    // ---------------------------------------------------------------- model

    /** The outline: page regions, sections, rows, columns (when they hold more than one item) and content. */
    model(container) {
        return S.childrenOf(container).filter((child) => !S.isHidden(child)).reduce((list, element) => {
            let type = S.typeOf(element);
            if (type === 'block') {
                let content = S.childrenOf(element);
                // A column with one item is that item.
                if (content.length === 1 && S.typeOf(content[0]) !== 'grid') {
                    let item = this.item(content[0]);
                    item.column = element;
                    return list.concat(item);
                }
            }
            if (type === 'section' || type === 'offcanvas') {
                let holder = S.rowHolderOf(element);
                if (holder !== element) {
                    let item = this.item(element);
                    item.children = this.model(holder);
                    return list.concat(item);
                }
            }
            return list.concat(this.item(element));
        }, []);
    }

    item(element) {
        let ops = this.ops,
            type = S.typeOf(element),
            kind = S.kindOf(element),
            children = ['grid', 'block', 'section', 'offcanvas', 'container', 'div'].includes(type) ? this.model(element) : [];
        return { element: element, id: S.idOf(element), kind: kind, title: ops.title(element), subtype: element.getAttribute('data-lm-blocksubtype') || '', children: children };
    }

    allIds() { return Array.from(S.getRoot().querySelectorAll('[data-lm-id]')).map((element) => S.idOf(element)); }

    isExpanded(item, depth) {
        if (this.query) { return true; }
        if (this.expanded.has(item.id)) { return true; }
        if (this.collapsed.has(item.id)) { return false; }
        // By default: page regions and sections are open, rows and columns closed.
        return depth < 1 || ['section', 'offcanvas', 'container'].includes(item.kind);
    }

    matches(item) {
        if (!this.query) { return true; }
        // The title, the kind and the particle type ("custom" finds a custom HTML particle whatever its title).
        let text = (item.title + ' ' + t('KIND_' + item.kind.toUpperCase()) + ' ' + item.subtype).toLowerCase();
        return text.indexOf(this.query) !== -1 || item.children.some((child) => this.matches(child));
    }

    // ---------------------------------------------------------------- rendering

    render() {
        let root = S.getRoot();
        if (!root || this.panel.hidden) { return; }
        let previous = this.focusedId,
            items = this.model(root);

        // Drop selections of elements that no longer exist.
        this.selected.forEach((id) => { if (!root.querySelector('[data-lm-id="' + CSS.escape(id) + '"]')) { this.selected.delete(id); } });

        this.tree.innerHTML = this.renderItems(items, 1);
        let visible = this.visibleItems();
        this.panel.querySelector('.lm-reorder-empty').hidden = visible.length > 0;
        let focus = (previous && this.tree.querySelector('[data-lm-tree-id="' + CSS.escape(previous) + '"]')) || visible[0];
        if (focus) { this.setFocused(focus, false); }
        this.renderSelection();
    }

    renderItems(items, depth) {
        return items.filter((item) => this.matches(item)).map((item, index, list) => {
            let element = item.element,
                ops = this.ops,
                expandable = item.children.length > 0,
                expanded = expandable && this.isExpanded(item, depth - 1),
                locked = ops.isLocked(element),
                flags = [];

            if (element.classList.contains('g-inheriting')) { flags.push(['inherited', 'fa-lock', t('FLAG_INHERITED')]); }
            else if (locked) { flags.push(['locked', 'fa-lock', t('FLAG_LOCKED')]); }
            if (S.typeOf(element) === 'system') { flags.push(['system', 'fa-cog', t('FLAG_SYSTEM')]); }
            if (S.isContent(element) && !ops.isEnabled(element)) { flags.push(['disabled', 'fa-eye-slash', t('FLAG_DISABLED')]); }

            let span = '';
            let column = item.column || (S.typeOf(element) === 'block' ? element : null);
            if (column) {
                let mapped = ops.mapped(column);
                if (mapped && mapped.getColumnSpan) { span = mapped.getColumnSpan('xs') + '/12'; }
            }

            let label = item.title + ', ' + t('KIND_' + item.kind.toUpperCase()) + (span ? ', ' + span : '') + (flags.length ? ', ' + flags.map((flag) => flag[2]).join(', ') : '');
            let title = escapeHTML(item.title);
            if (this.query) {
                let lower = item.title.toLowerCase(), at = lower.indexOf(this.query);
                if (at !== -1) {
                    title = escapeHTML(item.title.slice(0, at)) + '<mark>' + escapeHTML(item.title.slice(at, at + this.query.length)) + '</mark>' + escapeHTML(item.title.slice(at + this.query.length));
                }
            }

            return '<li role="treeitem" tabindex="-1" data-lm-tree-id="' + escapeHTML(item.id) + '" data-lm-tree-kind="' + escapeHTML(item.kind) + '"' +
                ' aria-level="' + depth + '" aria-setsize="' + list.length + '" aria-posinset="' + (index + 1) + '"' +
                ' aria-selected="' + (this.selected.has(item.id) ? 'true' : 'false') + '"' +
                (expandable ? ' aria-expanded="' + (expanded ? 'true' : 'false') + '"' : '') +
                ' aria-label="' + escapeHTML(label) + '"' + (locked ? ' data-lm-tree-locked' : '') + '>' +
                '<div class="lm-tree-row" style="--lm-tree-depth: ' + (depth - 1) + '">' +
                    (expandable
                        ? '<span class="lm-tree-toggle" data-lm-tree-toggle aria-hidden="true"><i class="fa fa-fw ' + (expanded ? 'fa-caret-down' : 'fa-caret-right') + '"></i></span>'
                        : '<span class="lm-tree-toggle lm-tree-toggle-empty" aria-hidden="true"></span>') +
                    '<i class="fa fa-fw ' + (ICONS[item.kind] || 'fa-cube') + ' lm-tree-icon" aria-hidden="true"></i>' +
                    '<span class="lm-tree-title">' + title + '</span>' +
                    // The icon and the title show the kind (screen readers get it from the item's label); columns show their width.
                    (span ? '<span class="lm-tree-kind" aria-hidden="true">' + escapeHTML(span) + '</span>' : '') +
                    flags.map((flag) => '<span class="lm-tree-flag lm-tree-flag-' + flag[0] + '" aria-hidden="true" title="' + escapeHTML(flag[2]) + '"><i class="fa fa-fw ' + flag[1] + '"></i><span>' + escapeHTML(flag[2]) + '</span></span>').join('') +
                    (locked ? '' : this.renderActions(item)) +
                '</div>' +
                (expandable && expanded ? '<ul role="group">' + this.renderItems(item.children, depth + 1) + '</ul>' : '') +
            '</li>';
        }).join('');
    }

    /** Earlier / later (up/down or left/right, as the item moves), move to, more actions. */
    renderActions(item) {
        let steps = this.ops.steps(item.element),
            horizontal = S.typeOf(S.unitOf(item.element)) === 'block',
            earlier = horizontal ? 'left' : 'up',
            later = horizontal ? 'right' : 'down',
            button = (action, icon, label, disabled) => '<button type="button" tabindex="-1" class="lm-tree-action" data-lm-tree-action="' + action + '"' +
                ' aria-label="' + escapeHTML(label + ': ' + item.title) + '" title="' + escapeHTML(label) + '"' + (disabled ? ' aria-disabled="true"' : '') + '>' +
                '<i class="fa fa-fw ' + icon + '" aria-hidden="true"></i></button>';

        return '<span class="lm-tree-actions">' +
            button(earlier, horizontal ? 'fa-arrow-left' : 'fa-arrow-up', t(horizontal ? 'MOVE_LEFT' : 'MOVE_UP'), !steps[earlier]) +
            button(later, horizontal ? 'fa-arrow-right' : 'fa-arrow-down', t(horizontal ? 'MOVE_RIGHT' : 'MOVE_DOWN'), !steps[later]) +
            button('moveto', 'fa-share-square', t('MOVE_TO'), !this.ops.canMove(item.element)) +
            button('menu', 'fa-ellipsis-h', t('MORE_ACTIONS'), false).replace('<button ', '<button aria-haspopup="menu" aria-expanded="false" ') +
        '</span>';
    }

    renderSelection() {
        let count = this.selected.size,
            bar = this.selectionBar;
        bar.hidden = count < 2;
        if (count < 2) { bar.innerHTML = ''; return; }
        let nodes = this.selectedNodes(),
            safe = this.isSafeSelection(nodes);
        bar.innerHTML = '<span>' + escapeHTML(t('SELECTED_COUNT', String(count))) + '</span>' +
            '<button type="button" class="button" data-lm-selection="move"' + (safe ? '' : ' disabled') + '><i class="fa fa-fw fa-share-square" aria-hidden="true"></i> ' + escapeHTML(t('MOVE_TO')) + '</button>' +
            '<button type="button" class="button" data-lm-selection="place"' + (safe ? '' : ' disabled') + '><i class="fa fa-fw fa-arrows-alt" aria-hidden="true"></i> ' + escapeHTML(t('MOVE')) + '</button>' +
            '<button type="button" class="button danger" data-lm-selection="remove"' + (nodes.every((node) => this.ops.canRemove(node)) ? '' : ' disabled') + '><i class="fa fa-fw fa-trash" aria-hidden="true"></i> ' + escapeHTML(t('REMOVE')) + '</button>' +
            '<button type="button" class="button" data-lm-selection="clear">' + escapeHTML(t('CLEAR_SELECTION')) + '</button>' +
            (safe ? '' : '<span class="lm-reorder-selection-note">' + escapeHTML(t('SELECTION_MIXED')) + '</span>');
        bar.querySelectorAll('[data-lm-selection]').forEach((button) => button.addEventListener('click', () => this.selectionAction(button.getAttribute('data-lm-selection'))));
    }

    /** Several items move together only when they are of one kind and none holds another. */
    isSafeSelection(nodes) {
        if (nodes.length < 2) { return false; }
        let kind = S.kindOf(nodes[0]),
            unitType = S.typeOf(S.unitOf(nodes[0]));
        return nodes.every((node) => S.isMovable(node) && S.kindOf(node) === kind && S.typeOf(S.unitOf(node)) === unitType
            && !nodes.some((other) => S.contains(other, node)));
    }

    selectedNodes() {
        let root = S.getRoot();
        return Array.from(this.selected).map((id) => root.querySelector('[data-lm-id="' + CSS.escape(id) + '"]')).filter(Boolean);
    }

    selectionAction(action) {
        let nodes = this.selectedNodes();
        if (action === 'clear') { this.selected.clear(); this.render(); return; }
        if (action === 'remove') { this.ops.removeMany(nodes); this.selected.clear(); return; }
        if (action === 'move') { this.editor.openMoveDialog(nodes); return; }
        if (action === 'place') { this.editor.moveMode.start(nodes); }
    }

    // ---------------------------------------------------------------- interaction

    visibleItems() { return Array.from(this.tree.querySelectorAll('[role="treeitem"]')).filter((item) => !item.closest('[role="group"][hidden]')); }

    elementOf(item) {
        let id = item && item.getAttribute('data-lm-tree-id');
        return id ? S.getRoot().querySelector('[data-lm-id="' + CSS.escape(id) + '"]') : null;
    }

    setFocused(item, focus) {
        this.tree.querySelectorAll('[role="treeitem"][tabindex="0"]').forEach((other) => { if (other !== item) { other.setAttribute('tabindex', '-1'); } });
        this.tree.querySelectorAll('.lm-tree-action[tabindex="0"]').forEach((button) => button.setAttribute('tabindex', '-1'));
        item.setAttribute('tabindex', '0');
        // The focused item's buttons are reachable with Tab.
        item.querySelector(':scope > .lm-tree-row').querySelectorAll('.lm-tree-action').forEach((button) => button.setAttribute('tabindex', '0'));
        this.focusedId = item.getAttribute('data-lm-tree-id');
        this.tree.querySelectorAll('.lm-tree-current').forEach((other) => other.classList.remove('lm-tree-current'));
        item.classList.add('lm-tree-current');
        if (focus) { item.focus(); }
        let element = this.elementOf(item);
        if (element) { this.editor.select(element, { fromTree: true }); }
    }

    focusId(id) {
        if (this.panel.hidden) { return false; }
        let item = this.tree.querySelector('[data-lm-tree-id="' + CSS.escape(id) + '"]');
        if (!item) {
            // Open the ancestors of a collapsed item.
            let element = S.getRoot().querySelector('[data-lm-id="' + CSS.escape(id) + '"]'),
                parent = element && S.parentOf(element);
            while (parent) { this.expanded.add(S.idOf(parent)); this.collapsed.delete(S.idOf(parent)); parent = S.parentOf(parent); }
            this.render();
            item = this.tree.querySelector('[data-lm-tree-id="' + CSS.escape(id) + '"]');
        }
        if (item) { this.setFocused(item, true); }
        return !!item;
    }

    highlight(item) {
        let root = S.getRoot();
        root.querySelectorAll('.lm-tree-highlight').forEach((element) => element.classList.remove('lm-tree-highlight'));
        let element = this.elementOf(item);
        if (element) { S.unitOf(element).classList.add('lm-tree-highlight'); }
    }

    toggle(item, expand) {
        let id = item.getAttribute('data-lm-tree-id'),
            open = item.getAttribute('aria-expanded') === 'true';
        if (!item.hasAttribute('aria-expanded')) { return false; }
        expand = typeof expand === 'boolean' ? expand : !open;
        if (expand === open) { return false; }
        if (expand) { this.expanded.add(id); this.collapsed.delete(id); } else { this.collapsed.add(id); this.expanded.delete(id); }
        this.focusedId = id;
        this.render();
        let fresh = this.tree.querySelector('[data-lm-tree-id="' + CSS.escape(id) + '"]');
        if (fresh) { fresh.focus(); }
        return true;
    }

    toggleSelection(item) {
        let id = item.getAttribute('data-lm-tree-id');
        if (item.hasAttribute('data-lm-tree-locked')) { return; }
        if (this.selected.has(id)) { this.selected.delete(id); } else { this.selected.add(id); }
        item.setAttribute('aria-selected', this.selected.has(id) ? 'true' : 'false');
        this.renderSelection();
        this.editor.announce(t(this.selected.has(id) ? 'SELECTED_X' : 'UNSELECTED_X', item.querySelector('.lm-tree-title').textContent) + ' ' + t('SELECTED_COUNT', String(this.selected.size)));
    }

    onClick(event) {
        let item = event.target.closest('[role="treeitem"]');
        if (!item) { return; }
        let action = event.target.closest('[data-lm-tree-action]');
        let element = this.elementOf(item);
        if (action) {
            event.preventDefault();
            if (action.getAttribute('aria-disabled') === 'true') { return; }
            this.runAction(action.getAttribute('data-lm-tree-action'), element, action);
            return;
        }
        if (event.target.closest('[data-lm-tree-toggle]')) { this.toggle(item); return; }
        if (event.ctrlKey || event.metaKey || event.shiftKey) { this.toggleSelection(item); }
        this.setFocused(item, true);
    }

    runAction(action, element, button) {
        if (!element) { return; }
        this.focusedId = S.idOf(element);
        if (action === 'menu') { this.editor.openActions(element, button); return; }
        if (action === 'moveto') { this.editor.openMoveDialog([element]); return; }
        this.ops.step(element, action);
        this.focusId(S.idOf(element));
    }

    onKey(event) {
        let item = event.target.closest('[role="treeitem"]');
        if (!item) { return; }
        // Keys typed on the item's buttons keep their usual meaning.
        if (event.target.closest('.lm-tree-action') && ['Enter', ' '].includes(event.key)) { return; }

        let visible = this.visibleItems(),
            index = visible.indexOf(item),
            element = this.elementOf(item),
            focusAt = (next) => { if (next) { this.setFocused(next, true); } };

        if (event.altKey && ['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) {
            event.preventDefault();
            let horizontal = S.typeOf(S.unitOf(element)) === 'block',
                map = {
                    ArrowUp: horizontal ? 'left' : 'up', ArrowDown: horizontal ? 'right' : 'down',
                    ArrowLeft: horizontal ? 'left' : 'up', ArrowRight: horizontal ? 'right' : 'down',
                    Home: 'first', End: 'last'
                };
            // Columns and the content they carry also move to the rows above / below.
            if (horizontal && event.shiftKey && (event.key === 'ArrowUp' || event.key === 'ArrowDown')) { map[event.key] = event.key === 'ArrowUp' ? 'up' : 'down'; }
            let id = S.idOf(element);
            if (!this.ops.step(element, map[event.key])) { this.editor.announce(t('CANNOT_MOVE')); }
            this.focusId(id);
            return;
        }

        switch (event.key) {
            case 'ArrowDown': event.preventDefault(); focusAt(visible[index + 1]); break;
            case 'ArrowUp': event.preventDefault(); focusAt(visible[index - 1]); break;
            case 'Home': event.preventDefault(); focusAt(visible[0]); break;
            case 'End': event.preventDefault(); focusAt(visible[visible.length - 1]); break;
            case 'ArrowRight':
                event.preventDefault();
                if (item.getAttribute('aria-expanded') === 'false') { this.toggle(item, true); }
                else if (item.getAttribute('aria-expanded') === 'true') { focusAt(item.querySelector('[role="group"] > [role="treeitem"]')); }
                break;
            case 'ArrowLeft':
                event.preventDefault();
                if (item.getAttribute('aria-expanded') === 'true') { this.toggle(item, false); }
                else { focusAt(item.parentElement.closest('[role="treeitem"]')); }
                break;
            case '*':
                event.preventDefault();
                Array.from(item.parentElement.children).forEach((sibling) => { if (sibling.hasAttribute('aria-expanded')) { this.expanded.add(sibling.getAttribute('data-lm-tree-id')); } });
                this.render();
                break;
            case ' ':
                event.preventDefault();
                this.toggleSelection(item);
                break;
            case 'Enter':
            case 'F10':
            case 'ContextMenu':
                if (event.key === 'F10' && !event.shiftKey) { return; }
                event.preventDefault();
                this.editor.openActions(element, item.querySelector('[data-lm-tree-action="menu"]') || item);
                break;
            case 'Escape':
                if (this.selected.size) { event.preventDefault(); this.selected.clear(); this.render(); }
                break;
        }
    }
}

export default ReorderTree;
