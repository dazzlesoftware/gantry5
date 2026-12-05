import EventEmitter from '../utils/event-emitter.js';
import translate from '../utils/translate.js';
import * as S from './structure.js';

'use strict';

/**
 * Layout operations: the single place where the Layout Manager changes the layout structure.
 *
 * Every user interface (element menus, click-to-move, the Move To dialog, the reorder tree,
 * keyboard shortcuts) calls these methods; none of them moves elements itself.
 * An operation:
 *   1. validates the request with structure.plan() (invalid requests change nothing),
 *   2. relocates the rendered elements (their builder objects, settings, inheritance and ids
 *      move with them; nothing is re-created),
 *   3. tidies the structure (emptied columns and rows, column spans that no longer sum to 12),
 *   4. records one undo step for the whole operation, however many elements it touched,
 *   5. emits "change" and announces the result to screen readers.
 */

const t = (key, value) => translate('GENESIS_PLATFORM_JS_LM_' + key, value);

const clone = (value) => JSON.parse(JSON.stringify(value));

const LAYOUT_TYPES = ['section', 'offcanvas', 'container', 'grid', 'block', 'div', 'wrapper'];

/** Attributes the column layout controls own: settings forms must not overwrite them. */
export const COLUMN_LAYOUT_KEYS = ['columns', 'sizing', 'offset', 'order', 'align'];

class LayoutOperations extends EventEmitter {
    /**
     * @param {{builder: object, history: object, announce?: function(string): void}} options
     */
    constructor(options) {
        super();
        this.builder = options.builder;
        this.history = options.history;
        this.announce = options.announce || function() {};
        this.depth = 0;
    }

    get root() { return S.getRoot(); }

    // ---------------------------------------------------------------- queries

    plan(node, destination) { return S.plan(node, destination, this.root); }

    destinations(node) { return S.destinations(node, this.root); }

    isLocked(node) { return S.isLocked(node, this.root); }

    mapped(node) { return node ? this.builder.get(S.idOf(node)) : null; }

    title(node) {
        if (!node) { return ''; }
        let mapped = this.mapped(node),
            type = S.typeOf(node);

        if (type === 'grid') {
            let names = this.contentTitles(node);
            return names.length ? t('ROW_NAMED', names.slice(0, 3).join(', ') + (names.length > 3 ? ', …' : '')) : t('ROW_EMPTY');
        }
        if (type === 'block') {
            let names = this.contentTitles(node),
                span = mapped && mapped.getColumnSpan ? mapped.getColumnSpan('xs') : 12;
            return (names.length ? t('COLUMN_NAMED', names.join(', ')) : t('COLUMN_EMPTY')) + ' (' + span + '/12)';
        }
        if (type === 'container' && mapped && (!mapped.getTitle() || mapped.getTitle() === 'Untitled')) { return t('CONTAINER'); }
        if (type === 'div') { return t('DIV'); }
        return mapped && typeof mapped.getTitle === 'function' ? mapped.getTitle() : (type || '');
    }

    contentTitles(node) {
        return S.childrenOf(node).reduce((names, child) => {
            let type = S.typeOf(child);
            if (type === 'block' || type === 'grid') { return names.concat(this.contentTitles(child)); }
            return names.concat(this.title(child));
        }, []);
    }

    /** "Before Logo", "Inside Mainbar", ... with the section the place belongs to. */
    describeDestination(node, destination) {
        if (!destination.target) { return t('DEST_PAGE'); }
        let target = destination.target,
            key = { before: 'DEST_BEFORE', after: 'DEST_AFTER', inside: 'DEST_INSIDE' }[destination.position],
            text = t(key, this.title(target)),
            context = this.contextOf(target);
        return context && context !== target ? text + ' — ' + this.title(context) : text;
    }

    /** The section (or page region) an element belongs to. */
    contextOf(node) {
        let parent = S.parentOf(node, this.root);
        return parent ? S.closestOfType(parent, ['section', 'offcanvas', 'container', 'div'], this.root) : null;
    }

    /** The destinations of the directional moves, or null when a move is not possible. */
    steps(node) {
        let root = this.root,
            none = { up: null, down: null, left: null, right: null, first: null, last: null };
        if (!S.isMovable(node, root)) { return none; }

        let unit = S.unitOf(node, root),
            type = S.typeOf(unit),
            siblings = S.childrenOf(unit.parentElement).filter((sibling) => !S.isHidden(sibling)),
            index = siblings.indexOf(unit),
            check = (destination) => (destination && this.plan(node, destination) ? destination : null),
            previous = index > 0 ? { target: siblings[index - 1], position: 'before' } : null,
            next = index < siblings.length - 1 ? { target: siblings[index + 1], position: 'after' } : null,
            first = index > 0 ? { target: siblings[0], position: 'before' } : null,
            last = index < siblings.length - 1 ? { target: siblings[siblings.length - 1], position: 'after' } : null,
            steps = Object.assign({}, none);

        if (type === 'block') {
            // Columns (and the content they carry) move left and right in their row, and up and
            // down into the neighbouring rows of the same section.
            steps.left = check(previous);
            steps.right = check(next);
            steps.first = check(first);
            steps.last = check(last);

            let grid = unit.parentElement,
                rows = S.childrenOf(grid.parentElement).filter((child) => S.typeOf(child) === 'grid'),
                rowIndex = rows.indexOf(grid),
                into = (row, atStart) => {
                    if (!row) { return null; }
                    let blocks = S.blocksOf(row);
                    if (!blocks.length) { return { target: row, position: 'inside' }; }
                    return atStart ? { target: blocks[0], position: 'before' } : { target: blocks[blocks.length - 1], position: 'after' };
                };
            steps.up = check(into(rows[rowIndex - 1], false));
            steps.down = check(into(rows[rowIndex + 1], true));
        } else {
            // Page regions, rows and content sharing a column move up and down.
            steps.up = check(previous);
            steps.down = check(next);
            steps.first = check(first);
            steps.last = check(last);
        }
        return steps;
    }

    canMove(node) { return S.isMovable(node, this.root) && this.destinations(node).length > 0; }

    canRemove(node) { return !!node && !this.isLocked(node); }

    canDuplicate(node) {
        if (!node || this.isLocked(node)) { return false; }
        // A page has one content area and one message area: copies of structures leave them out.
        if (S.typeOf(node) === 'system') { return false; }
        let unit = S.unitOf(node, this.root);
        if (S.typeOf(unit) === 'block' && S.blocksOf(unit.parentElement).length >= S.MAX_COLUMNS) { return false; }
        return true;
    }

    canToggle(node) {
        if (!node || this.isLocked(node) || !S.isContent(node)) { return false; }
        let mapped = this.mapped(node);
        return !!mapped && !this.isGloballyDisabled(node);
    }

    isEnabled(node) {
        let mapped = this.mapped(node);
        return !(mapped && mapped.getAttribute && mapped.getAttribute('enabled') === 0) && !this.isGloballyDisabled(node);
    }

    isGloballyDisabled(node) {
        let subtype = node.getAttribute('data-lm-blocksubtype') || '';
        return !!subtype && !!document.querySelector('.particles-container [data-lm-disabled][data-lm-subtype="' + CSS.escape(subtype) + '"]');
    }

    // ---------------------------------------------------------------- transactions

    /**
     * Runs a change as one undoable step. Nested transactions join the outer one.
     * The callback returns false (or throws) to cancel: nothing is recorded then.
     */
    transaction(message, callback) {
        if (!this.depth) { this.rowsBefore = this.rowSignatures(); }
        this.depth++;
        let result;
        try {
            result = callback.call(this);
        } finally {
            this.depth--;
        }
        if (this.depth || result === false) { return result; }

        this.tidy(result && result.fixedBlock);
        this.history.push(this.builder.serialize(), (this.history.get() || {}).preset || {});
        this.emit('change', { message: message, result: result });
        if (message) { this.announce(message); }
        return result;
    }

    // ---------------------------------------------------------------- operations

    /**
     * Moves an element to a destination ({target, position}). Returns the element that was
     * placed (the element itself, or the column / row created around it), or null.
     */
    move(node, destination, options) {
        let plan = this.plan(node, destination);
        if (!plan) { return null; }
        options = options || {};
        let message = options.silent ? '' : t('MOVED', this.title(node)) + ' ' + this.describeDestination(node, destination);

        return this.transaction(message, function() {
            return this.apply(node, plan);
        });
    }

    /** Moves several elements, in their document order, to one place. */
    moveMany(nodes, destination) {
        nodes = this.sortByDocument(nodes).filter((node, index, all) => !all.some((other) => S.contains(other, node)));
        if (!nodes.length || destination.position === 'inside') {
            return nodes.length === 1 ? this.move(nodes[0], destination) : null;
        }
        if (!nodes.every((node) => this.plan(node, destination))) { return null; }

        let message = t('MOVED_MANY', String(nodes.length)) + ' ' + this.describeDestination(nodes[0], destination);
        return this.transaction(message, function() {
            // Inserting "before" in order, or "after" in reverse order, keeps their order.
            let ordered = destination.position === 'after' ? nodes.slice().reverse() : nodes;
            ordered.forEach((node) => {
                let plan = this.plan(node, destination);
                if (plan) { this.apply(node, plan); }
            });
            return { nodes: nodes };
        });
    }

    step(node, direction) {
        let destination = this.steps(node)[direction];
        return destination ? this.move(node, destination) : null;
    }

    remove(node) {
        if (!this.canRemove(node)) { return false; }
        let title = this.title(node);
        return this.transaction(t('REMOVED', title), function() {
            let parent = node.parentElement;
            this.discard(node);
            this.tidyColumn(parent);
            return true;
        });
    }

    removeMany(nodes) {
        nodes = this.sortByDocument(nodes).filter((node, index, all) => this.canRemove(node) && !all.some((other) => S.contains(other, node)));
        if (!nodes.length) { return false; }
        return this.transaction(t('REMOVED_MANY', String(nodes.length)), function() {
            nodes.forEach((node) => {
                let parent = node.parentElement;
                this.discard(node);
                this.tidyColumn(parent);
            });
            return true;
        });
    }

    /** Duplicates an element (a particle with its column) right after itself. */
    duplicate(node) {
        if (!this.canDuplicate(node)) { return null; }
        let unit = S.unitOf(node, this.root);
        return this.transaction(t('DUPLICATED', this.title(node)), function() {
            let copy = this.copy(unit);
            unit.after(copy);
            this.refresh(copy);
            return { node: copy, fixedBlock: null };
        });
    }

    setEnabled(node, enabled) {
        if (!this.canToggle(node)) { return false; }
        let mapped = this.mapped(node);
        return this.transaction(t(enabled ? 'ENABLED' : 'DISABLED', this.title(node)), function() {
            mapped.setAttribute('enabled', enabled ? 1 : 0);
            mapped[enabled ? 'enable' : 'disable']();
            return true;
        });
    }

    /** Changes attributes of an element as one undoable step (settings, column layout). */
    update(node, message, callback) {
        let mapped = this.mapped(node);
        if (!mapped || this.isLocked(node)) { return false; }
        return this.transaction(message, function() {
            let result = callback.call(this, mapped, node);
            if (result === false) { return false; }
            return { fixedBlock: S.typeOf(node) === 'block' ? mapped : null };
        });
    }

    // ---------------------------------------------------------------- adding content

    /**
     * Where new content can be added from the menu of an element, as {target, position}:
     *   a column:                    'inside' (below what it holds)
     *   a row:                       'start' / 'end' (a new column), and 'inside' each of its columns
     *   a section, container or div: 'start' / 'end' (a new full-width row)
     */
    addPlaces(node) {
        if (!node || this.isLocked(node) || S.inheritsChildren(node)) { return []; }
        let type = S.typeOf(node),
            holdsContent = (column) => !S.childrenOf(column).some((child) => ['grid', 'div'].includes(S.typeOf(child)));

        if (type === 'block') {
            return holdsContent(node) ? [{ target: node, position: 'inside' }] : [];
        }
        if (type === 'grid') {
            let blocks = S.blocksOf(node),
                places = blocks.length < S.MAX_COLUMNS ? [{ target: node, position: 'start' }, { target: node, position: 'end' }] : [];
            return places.concat(blocks.filter(holdsContent).map((block) => ({ target: block, position: 'inside' })));
        }
        if (['section', 'offcanvas', 'container', 'div'].includes(type)) {
            let container = S.childrenOf(node).find((child) => S.typeOf(child) === 'container');
            if (container) { return this.addPlaces(container); }
            return [{ target: node, position: 'start' }, { target: node, position: 'end' }];
        }
        return [];
    }

    /**
     * Adds new content ({type, subtype, title, attributes}) at a place from addPlaces(), as one
     * undoable step. A new column in a row takes its share of the row: the spans of the row are
     * rebalanced proportionally, like a column moved into it.
     */
    addContent(item, place) {
        if (!item || !item.type || !place || !place.target || this.isLocked(place.target)) { return null; }
        let title = item.title || item.subtype || item.type;

        return this.transaction(t('ADDED', title), function() {
            let element = this.builder.insert(undefined, {
                    type: item.type, subtype: item.subtype || false, title: title, attributes: clone(item.attributes || {})
                }, undefined).block[0],
                target = place.target,
                placed = element;

            if (S.typeOf(target) === 'block') {
                target.appendChild(element);
            } else if (S.typeOf(target) === 'grid') {
                placed = this.create('block', { columns: { xs: this.spanFor(target) } });
                placed.appendChild(element);
                target.insertBefore(placed, place.position === 'start' ? S.blocksOf(target)[0] || null : null);
            } else {
                let column = this.create('block', { columns: { xs: S.MAX_COLUMNS } });
                placed = this.create('grid', { layoutPreset: 'bootstrap' });
                placed.appendChild(column);
                column.appendChild(element);
                target.insertBefore(placed, place.position === 'start' ? S.childrenOf(target)[0] || null : null);
            }
            this.refresh(placed);
            return { node: element };
        });
    }

    // ---------------------------------------------------------------- column widths

    /**
     * Wider (+1) takes one twelfth from the next column of the row (the previous one for the
     * last column); Narrower (-1) gives one twelfth to that same column. No other column changes.
     */
    resizeTarget(block, delta) {
        if (S.typeOf(block) !== 'block' || this.isLocked(block) || S.typeOf(block.parentElement) !== 'grid') { return null; }
        let blocks = S.blocksOf(block.parentElement),
            index = blocks.indexOf(block),
            neighbor = blocks[index + 1] || blocks[index - 1],
            own = this.mapped(block),
            other = neighbor ? this.mapped(neighbor) : null;
        if (!own || !other) { return null; }

        let span = own.getColumnSpan('xs'),
            neighborSpan = other.getColumnSpan('xs');
        if (delta > 0 ? neighborSpan <= 1 : span <= 1) { return null; }
        return { own: own, other: other, span: span + delta, neighborSpan: neighborSpan - delta };
    }

    canResize(block, delta) { return !!this.resizeTarget(block, delta); }

    resize(block, delta) {
        let target = this.resizeTarget(block, delta);
        if (!target) { return false; }
        return this.transaction(t('COLUMN_WIDTH', String(target.span)), function() {
            target.own.setColumnSpan(target.span, true, 'xs');
            target.other.setColumnSpan(target.neighborSpan, true, 'xs');
            return true;
        });
    }

    canArrangeColumns(grid) {
        let count = S.typeOf(grid) === 'grid' ? S.blocksOf(grid).length : 0;
        return count > 0 && count <= S.MAX_COLUMNS && !this.isLocked(grid);
    }

    /** Spans that split the 12 columns equally; the first columns get the remainder. */
    equalSpans(count) {
        let base = Math.floor(S.MAX_COLUMNS / count),
            extra = S.MAX_COLUMNS % count;
        return Array.from({ length: count }, (value, index) => base + (index < extra ? 1 : 0));
    }

    /** Gives every column of a row the same span; responsive widths and offsets are kept. */
    equalizeColumns(grid) {
        if (!this.canArrangeColumns(grid)) { return false; }
        let blocks = S.blocksOf(grid).map((block) => this.mapped(block)),
            spans = this.equalSpans(blocks.length);
        return this.transaction(t('COLUMNS_EQUALIZED'), function() {
            blocks.forEach((block, index) => { if (block) { block.setColumnSpan(spans[index], true, 'xs'); } });
            return true;
        });
    }

    /**
     * Resets the columns of a row: equal spans, and no responsive widths, auto / fill sizing,
     * offsets, order or alignment.
     */
    resetColumns(grid) {
        if (!this.canArrangeColumns(grid)) { return false; }
        let blocks = S.blocksOf(grid).map((block) => this.mapped(block)),
            spans = this.equalSpans(blocks.length);
        return this.transaction(t('COLUMNS_RESET'), function() {
            blocks.forEach((block, index) => {
                if (!block) { return; }
                let attributes = clone(block.getAttributes() || {});
                COLUMN_LAYOUT_KEYS.forEach((key) => { delete attributes[key]; });
                attributes.columns = { xs: spans[index] };
                block.setAttributes(attributes);
                block.applyColumnClasses();
            });
            return true;
        });
    }

    // ---------------------------------------------------------------- internals

    apply(node, plan) {
        let unit = plan.unit,
            sourceParent = unit.parentElement,
            parent = plan.parent || this.root,
            placed = unit,
            fixedBlock = null;

        if (plan.wrap === 'row') {
            let grid = this.create('grid', { layoutPreset: 'bootstrap' }),
                block = this.create('block', { columns: { xs: 12 } });
            grid.appendChild(block);
            block.appendChild(unit);
            placed = grid;
        } else if (plan.wrap === 'grid') {
            let grid = this.create('grid', { layoutPreset: 'bootstrap' });
            grid.appendChild(unit);
            placed = grid;
        } else if (plan.wrap === 'column') {
            let block = this.create('block', { columns: { xs: this.spanFor(parent) } });
            block.appendChild(unit);
            placed = block;
        }

        parent.insertBefore(placed, plan.reference && plan.reference.parentElement === parent ? plan.reference : null);

        // Spans are rebalanced proportionally: a column joining a full row takes its share.

        this.tidyColumn(sourceParent);
        this.refresh(placed);
        return { node: node, placed: placed, fixedBlock: fixedBlock };
    }

    /** The span a new column gets: an equal share of the row it joins. */
    spanFor(grid) {
        let count = S.typeOf(grid) === 'grid' ? S.blocksOf(grid).length : 0;
        return Math.max(1, Math.round(S.MAX_COLUMNS / (count + 1)));
    }

    create(type, attributes) {
        let element = this.builder.insert(undefined, { type: type, subtype: type, attributes: attributes || {} }, undefined);
        return element.block[0];
    }

    copy(node) {
        let data = this.builder.serialize(node.parentElement).filter((item) => item.id === S.idOf(node))[0];
        data = this.withoutIds(clone(data));
        let parent = S.parentOf(node, this.root);
        this.builder.recursiveLoad([data], this.builder.insert, 0, parent ? S.idOf(parent) : false);
        let container = parent || this.root,
            copy = S.childrenOf(container).pop();
        return copy;
    }

    /**
     * New ids for a copy; layout elements also lose their CSS id (ids must be unique). System
     * particles (page content, messages) are left out, with the columns and rows that only held them.
     */
    withoutIds(item) {
        delete item.id;
        if (LAYOUT_TYPES.includes(item.type) && item.attributes && typeof item.attributes === 'object') {
            delete item.attributes.id;
        }
        if (Array.isArray(item.children)) {
            item.children = item.children.filter((child) => {
                if (child.type === 'system') { return false; }
                let had = (child.children || []).length;
                this.withoutIds(child);
                return !(['block', 'grid'].includes(child.type) && had && !child.children.length);
            });
        }
        return item;
    }

    discard(node) {
        Array.from(node.querySelectorAll('[data-lm-id]')).reverse().forEach((child) => this.builder.remove(S.idOf(child)));
        this.builder.remove(S.idOf(node));
        node.remove();
    }

    /** A column emptied by a move or removal goes away, unless it is a slot of a generated row. */
    tidyColumn(element) {
        if (!element || S.typeOf(element) !== 'block' || S.childrenOf(element).length) { return; }
        let grid = element.parentElement;
        if (grid && grid.getAttribute('data-lm-preset-grid') === 'bootstrap') { return; }
        this.discard(element);
    }

    /**
     * After every operation: rows without columns go away when their parent has other rows,
     * every section, container and div keeps at least one row, and column spans sum to 12.
     */
    tidy(fixedBlock) {
        let root = this.root;
        if (!root) { return; }

        root.querySelectorAll('[data-lm-blocktype="grid"]').forEach((grid) => {
            if (!grid.isConnected || S.blocksOf(grid).length || S.isLocked(grid, root)) { return; }
            let siblings = S.childrenOf(grid.parentElement).filter((child) => S.typeOf(child) === 'grid');
            if (siblings.length > 1 || S.typeOf(grid.parentElement) === 'block') { this.discard(grid); }
        });

        root.querySelectorAll('[data-lm-blocktype="section"], [data-lm-blocktype="offcanvas"], [data-lm-blocktype="container"], [data-lm-blocktype="div"]').forEach((element) => {
            if (S.isLocked(element, root) || S.inheritsChildren(element)) { return; }
            if (S.typeOf(element) === 'container' && !S.isTopLevel(element, root)) { return; }
            if (S.childrenOf(element).some((child) => S.typeOf(child) === 'container')) { return; }
            if (S.childrenOf(element).length) { return; }
            let grid = this.create('grid', S.typeOf(element) === 'div' ? { layoutPreset: 'bootstrap' } : {});
            element.appendChild(grid);
            if (S.typeOf(element) === 'div') { grid.appendChild(this.create('block', { columns: { xs: 12 } })); }
            this.refresh(grid);
        });

        // Only rows this change touched get their spans summed to 12 again: rows left alone
        // keep what they store (a column without a stored span stays without one).
        let before = this.rowsBefore || new Map(),
            fixedGrid = fixedBlock && fixedBlock.block ? fixedBlock.block[0].parentElement : null,
            touched = Array.from(root.querySelectorAll('[data-lm-blocktype="grid"]'))
                .filter((grid) => grid === fixedGrid || before.get(grid) !== this.rowSignature(grid));
        this.rowsBefore = null;
        if (touched.length) { this.builder.normalizeGridColumns(touched, fixedBlock || undefined); }
        this.refresh(root);
    }

    /** The columns of a row, in order: tells which rows an operation changed. */
    rowSignature(grid) {
        return S.blocksOf(grid).map((block) => block.getAttribute('data-lm-id')).join('|');
    }

    rowSignatures() {
        let rows = new Map();
        if (this.root) { this.root.querySelectorAll('[data-lm-blocktype="grid"]').forEach((grid) => rows.set(grid, this.rowSignature(grid))); }
        return rows;
    }

    /** Inheritance labels of sections follow the new place of moved elements. */
    refresh(element) {
        if (!element || !this.root) { return; }
        let elements = [element].concat(Array.from(element.querySelectorAll ? element.querySelectorAll('[data-lm-blocktype="section"]') : []));
        elements.forEach((node) => {
            if (!node.hasAttribute || !node.hasAttribute('data-lm-id') || S.typeOf(node) !== 'section') { return; }
            let mapped = this.mapped(node);
            if (mapped && typeof mapped.refreshInheritance === 'function' && mapped.hasInheritance()) { mapped.refreshInheritance(); }
        });
    }

    sortByDocument(nodes) {
        return Array.from(new Set(nodes)).filter(Boolean).sort((a, b) => (
            a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1
        ));
    }
}

export default LayoutOperations;
