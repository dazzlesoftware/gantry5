'use strict';

/**
 * Layout hierarchy of the Layout Manager: what an element is, where it sits and where it may go.
 *
 * The rendered layout (the children of [data-lm-root]) is the layout state: the builder serializes
 * it for saving and for the undo history. These helpers only read that tree; the operations
 * (operations.js) change it. Every interaction (menus, click-to-move, the Move To dialog, the
 * reorder tree, keyboard shortcuts and drag and drop) asks plan() whether a destination is valid,
 * so the rules live in one place.
 *
 * Hierarchy (data-lm-blocktype):
 *   root
 *     section | offcanvas | container   page regions ("containers" in the interface)
 *       grid                              row (sections may hold a container that holds the rows)
 *         block                           Bootstrap column (attributes.columns.{xs..xl})
 *           particle | position | spacer | system | widget   content
 *           div                           structural div, holds rows
 *           section                       nested section (in the columns of a container row)
 *           grid                          nested row
 */

export const BREAKPOINTS = ['xs', 'sm', 'md', 'lg', 'xl'];
export const CONTENT_TYPES = ['particle', 'position', 'spacer', 'system', 'widget'];
export const REGION_TYPES = ['section', 'offcanvas', 'container'];
export const MAX_COLUMNS = 12;

const ID_SELECTOR = '[data-lm-id]';

export const getRoot = () => document.querySelector('[data-lm-root]');

export const typeOf = (node) => (node && node.getAttribute ? node.getAttribute('data-lm-blocktype') || '' : '');

export const idOf = (node) => (node && node.getAttribute ? node.getAttribute('data-lm-id') : null);

export const isElement = (node) => !!(node && node.nodeType === 1 && node.hasAttribute('data-lm-id'));

/** The layout children of an element (or of the root), without placeholders, slots and chrome. */
export const childrenOf = (node) => Array.from(node ? node.children : []).filter((child) => (
    child.hasAttribute('data-lm-id')
    && !child.classList.contains('original-placeholder')
    && !child.hasAttribute('data-lm-placeholder')
));

/** The layout parent of an element: null at the top level. */
export const parentOf = (node, root = getRoot()) => {
    let parent = node && node.parentElement;
    if (!parent || parent === root) { return null; }
    return parent.closest(ID_SELECTOR);
};

export const isTopLevel = (node, root = getRoot()) => !!node && node.parentElement === root;

export const isContent = (node) => CONTENT_TYPES.includes(typeOf(node));

/** Movable things that live inside a column: particles, positions, divs and nested sections. */
export const isColumnContent = (node, root = getRoot()) => (
    isContent(node) || typeOf(node) === 'div' || (typeOf(node) === 'section' && !isTopLevel(node, root))
);

export const isHidden = (node) => !!node && (typeOf(node) === 'atoms' || !!node.closest('[data-lm-blocktype="atoms"]'));

/** A section whose children come from another outline: its rows and particles cannot be edited. */
export const inheritsChildren = (node) => !!node && node.classList.contains('g-inheriting-children');

/**
 * Locked elements cannot be moved, removed or duplicated, and nothing can be placed in them:
 * the children of a section that inherits its children, and the hidden atoms section.
 */
export const isLocked = (node, root = getRoot()) => {
    if (!node || isHidden(node)) { return true; }
    let parent = parentOf(node, root);
    while (parent) {
        if (inheritsChildren(parent)) { return true; }
        parent = parentOf(parent, root);
    }
    return false;
};

/** Whether new children can be placed in an element (or in the root, null). */
export const acceptsChildren = (node, root = getRoot()) => !node || (!isLocked(node, root) && !inheritsChildren(node));

export const topLevelOf = (node, root = getRoot()) => {
    let current = node;
    while (current && !isTopLevel(current, root)) { current = parentOf(current, root); }
    return current || null;
};

export const closestOfType = (node, types, root = getRoot()) => {
    types = [].concat(types);
    let current = node;
    while (current) {
        if (types.includes(typeOf(current))) { return current; }
        current = parentOf(current, root);
    }
    return null;
};

export const contains = (ancestor, node) => !!ancestor && !!node && ancestor !== node && ancestor.contains(node);

export const blocksOf = (grid) => childrenOf(grid).filter((child) => typeOf(child) === 'block');

export const gridsOf = (node) => {
    // A section can wrap its rows in a container child.
    let holder = rowHolderOf(node);
    return holder ? childrenOf(holder).filter((child) => typeOf(child) === 'grid') : [];
};

/** The element rows are placed in: a section's container child when it has one, else the element. */
export const rowHolderOf = (node) => {
    if (!node) { return null; }
    if (['section', 'offcanvas'].includes(typeOf(node))) {
        let container = childrenOf(node).find((child) => typeOf(child) === 'container');
        if (container) { return container; }
    }
    return node;
};

export const isEmptyBlock = (node) => typeOf(node) === 'block' && !childrenOf(node).length;

export const isEmptyGrid = (node) => typeOf(node) === 'grid' && !blocksOf(node).length;

/** A row of a page container (container-main): its columns hold the nested sections. */
export const isSectionRow = (grid, root = getRoot()) => {
    if (typeOf(grid) !== 'grid') { return false; }
    let parent = parentOf(grid, root);
    return !!parent && typeOf(parent) === 'container' && isTopLevel(parent, root);
};

export const holdsSections = (node) => !!node && (typeOf(node) === 'section' || !!node.querySelector('[data-lm-blocktype="section"]'));

export const holdsContent = (node) => !!node && (isContent(node) || typeOf(node) === 'div'
    || !!node.querySelector(CONTENT_TYPES.map((type) => '[data-lm-blocktype="' + type + '"]').concat('[data-lm-blocktype="div"]').join(', ')));

/** Whether a grid can receive an element (a column, or what a new column will wrap). */
export const gridAccepts = (grid, payload, root = getRoot()) => {
    if (!acceptsChildren(grid, root)) { return false; }
    let sections = holdsSections(payload),
        sectionRow = isSectionRow(grid, root),
        siblings = blocksOf(grid).filter((block) => !contains(block, payload) && block !== payload);

    // Nested sections only live in the columns of a page container's row, and never share it
    // with content; content rows never hold sections.
    if (sections) {
        if (!sectionRow) { return false; }
        if (siblings.some((block) => holdsContent(block) && !holdsSections(block))) { return false; }
    } else if (holdsContent(payload) || typeOf(payload) === 'grid') {
        if (siblings.some((block) => holdsSections(block))) { return false; }
    }
    return true;
};

/** Whether an element can hold rows (grids) directly. */
export const holdsRows = (node, root = getRoot()) => {
    let type = typeOf(node);
    if (['section', 'offcanvas', 'container', 'div'].includes(type)) { return true; }
    // A column holds nested rows when it is empty or already holds rows.
    if (type === 'block') { return childrenOf(node).every((child) => typeOf(child) === 'grid'); }
    return false;
};

/** Whether a row (or something wrapped into a new row) can be placed in an element. */
export const rowParentAccepts = (parent, payload, root = getRoot()) => {
    if (!parent || !acceptsChildren(parent, root) || !holdsRows(parent, root)) { return false; }
    if (contains(payload, parent) || payload === parent) { return false; }
    let sections = holdsSections(payload);
    // Rows holding sections stay directly in a page container.
    if (sections) { return typeOf(parent) === 'container' && isTopLevel(parent, root); }
    // A nested row in a column of a section row would sit next to sections.
    if (typeOf(parent) === 'block') {
        let grid = parentOf(parent, root);
        if (grid && isSectionRow(grid, root)) { return false; }
    }
    return true;
};

/**
 * The element a move relocates. Content that is the only child of its column moves with its
 * column, so the column keeps its width and settings; content sharing a column moves alone.
 */
export const unitOf = (node, root = getRoot()) => {
    if (!isColumnContent(node, root)) { return node; }
    let parent = parentOf(node, root);
    if (parent && typeOf(parent) === 'block' && childrenOf(parent).length === 1) { return parent; }
    return node;
};

/** The element an action is about, for a clicked or focused node (a column shows its content). */
export const subjectOf = (node) => {
    if (!node) { return null; }
    node = node.closest(ID_SELECTOR);
    if (!node) { return null; }
    if (typeOf(node) === 'block') {
        let content = childrenOf(node);
        if (content.length === 1 && typeOf(content[0]) !== 'grid') { return content[0]; }
    }
    return node;
};

export const kindOf = (node, root = getRoot()) => {
    let type = typeOf(node);
    if (type === 'grid') { return 'row'; }
    if (type === 'block') { return 'column'; }
    if (type === 'container') { return 'container'; }
    if (type === 'offcanvas') { return 'offcanvas'; }
    if (type === 'section') { return 'section'; }
    if (type === 'div') { return 'div'; }
    if (type === 'system') { return 'system'; }
    if (type === 'position') { return 'position'; }
    if (isContent(node)) { return 'particle'; }
    return type || 'element';
};

/**
 * Resolves a destination into the DOM change it needs, or returns null when it is invalid.
 *
 * @param {Element} node  the element to move (as the user picked it: a particle, a row, ...)
 * @param {{target: (Element|null), position: ('before'|'after'|'inside')}} destination
 *        target null with position "inside" is the layout root.
 * @returns {null|{unit: Element, parent: (Element|null), reference: (Element|null), wrap: (null|'column'|'row'), fill: boolean}}
 *          parent null is the root; the unit is inserted before reference (null: at the end),
 *          wrapped first in a new column ("column") or a new row and column ("row").
 */
export const plan = (node, destination, root = getRoot()) => {
    if (!node || !destination || !root || isLocked(node, root)) { return null; }

    let target = destination.target || null,
        position = destination.position,
        type = typeOf(node),
        topLevel = isTopLevel(node, root),
        unit = unitOf(node, root),
        result = null;

    if (target && (target === node || contains(node, target) || target === unit || contains(unit, target))) { return null; }
    if (target && isLocked(target, root) && position === 'inside') { return null; }
    if (target && isLocked(target, root)) { return null; }

    let targetType = typeOf(target),
        targetParent = target ? parentOf(target, root) : null,
        between = position === 'before' || position === 'after',
        reference = (anchor) => (position === 'before' ? anchor : nextElement(anchor));

    // 1. Page regions: before or after a top-level element, or into an empty root.
    if (!target) {
        if (position !== 'inside' || childrenOf(root).some((child) => !isHidden(child))) { return null; }
        if (!REGION_TYPES.includes(type)) { return null; }
        return finish(node, { unit: node, parent: null, reference: null, wrap: null, fill: false }, root);
    }

    if (between && isTopLevel(target, root)) {
        if (isHidden(target) || !REGION_TYPES.includes(type)) { return null; }
        return finish(node, { unit: node, parent: null, reference: reference(target), wrap: null, fill: false }, root);
    }

    // Containers and offcanvas sections stay at the top level.
    if (type === 'container' || type === 'offcanvas' || type === 'atoms') { return null; }

    // Payload: what ends up in the destination (decides the compatibility rules).
    let payload = type === 'section' ? node : unit;

    if (between && targetType === 'grid') {
        // 2. Between rows.
        if (!rowParentAccepts(targetParent, payload, root)) { return null; }
        if (type === 'grid') {
            result = { unit: node, parent: targetParent, reference: reference(target), wrap: null, fill: false };
        } else if (type === 'block' || isColumnContent(node, root) || (type === 'section' && topLevel)) {
            let moving = type === 'section' && topLevel ? node : unit;
            // A column gets a new row; anything else a new row and column.
            result = { unit: moving, parent: targetParent, reference: reference(target), wrap: typeOf(moving) === 'block' ? 'grid' : 'row', fill: false };
        }
    } else if (between && targetType === 'block') {
        // 3. Between columns.
        let grid = targetParent;
        if (!grid || !gridAccepts(grid, payload, root)) { return null; }
        if (type === 'grid') { return null; }
        let moving = type === 'section' && topLevel ? node : unit;
        let siblings = blocksOf(grid).filter((block) => block !== moving);
        if (siblings.length >= MAX_COLUMNS) { return null; }
        result = { unit: moving, parent: grid, reference: reference(target), wrap: typeOf(moving) === 'block' ? null : 'column', fill: false };
    } else if (between && isColumnContent(target, root) && targetParent && typeOf(targetParent) === 'block') {
        // 4. Between content sharing a column.
        // A column with a single item is reached through the gaps between columns instead.
        if (childrenOf(targetParent).length < 2) { return null; }
        if (!isContent(node) && type !== 'div') { return null; }
        if (holdsSections(targetParent)) { return null; }
        result = { unit: node, parent: targetParent, reference: reference(target), wrap: null, fill: false };
    } else if (position === 'inside') {
        if (!acceptsChildren(target, root)) { return null; }
        if (targetType === 'block') {
            // 5. Into an empty column.
            if (!isEmptyBlock(target)) { return null; }
            let grid = targetParent;
            if (type === 'grid') {
                if (!rowParentAccepts(target, node, root)) { return null; }
                result = { unit: node, parent: target, reference: null, wrap: null, fill: true };
            } else if (isColumnContent(node, root) || (type === 'section' && topLevel)) {
                if (!grid || !gridAccepts(grid, node, root)) { return null; }
                result = { unit: node, parent: target, reference: null, wrap: null, fill: true };
            } else {
                return null;
            }
        } else if (targetType === 'grid') {
            // 6. Into an empty row.
            if (!isEmptyGrid(target) || type === 'grid') { return null; }
            if (!gridAccepts(target, payload, root)) { return null; }
            let moving = type === 'section' && topLevel ? node : unit;
            result = { unit: moving, parent: target, reference: null, wrap: typeOf(moving) === 'block' ? null : 'column', fill: false };
        } else if (['section', 'offcanvas', 'container', 'div'].includes(targetType)) {
            // 7. Into a section, container or div without rows.
            let holder = rowHolderOf(target);
            if (gridsOf(target).length) { return null; }
            if (!rowParentAccepts(holder, payload, root)) { return null; }
            if (type === 'grid') {
                result = { unit: node, parent: holder, reference: null, wrap: null, fill: false };
            } else if (type === 'block' || isColumnContent(node, root) || (type === 'section' && topLevel)) {
                let moving = type === 'section' && topLevel ? node : unit;
                result = { unit: moving, parent: holder, reference: null, wrap: typeOf(moving) === 'block' ? 'grid' : 'row', fill: false };
            }
        }
    }

    return result ? finish(node, result, root) : null;
};

const nextElement = (node) => {
    let next = node.nextElementSibling;
    while (next && (!next.hasAttribute('data-lm-id') || next.classList.contains('original-placeholder'))) { next = next.nextElementSibling; }
    return next || null;
};

/** Rejects plans that change nothing. */
const finish = (node, result, root) => {
    let parent = result.parent || root;
    if (result.wrap === 'grid') {
        // The only column of a row, put in a new row right next to its own row: nothing changes
        // once the emptied row is removed.
        let grid = result.unit.parentElement;
        if (blocksOf(grid).length === 1 && grid.parentElement === parent
            && (result.reference === grid || result.reference === nextElement(grid))) { return null; }
        return result;
    }
    if (result.wrap) { return result; }
    if (result.unit.parentElement === parent) {
        if (result.reference === result.unit || nextElement(result.unit) === result.reference) { return null; }
    }
    return result;
};

/** Whether moving the element anywhere is possible at all. */
export const isMovable = (node, root = getRoot()) => !!node && !isLocked(node, root) && typeOf(node) !== 'atoms';

/**
 * Every valid destination of an element, in document order:
 * [{target, position}], target null for the root.
 */
export const destinations = (node, root = getRoot()) => {
    if (!isMovable(node, root)) { return []; }
    let list = [];
    let add = (target, position) => {
        let destination = { target: target, position: position };
        if (plan(node, destination, root)) { list.push(destination); }
    };

    if (!childrenOf(root).some((child) => !isHidden(child))) { add(null, 'inside'); }

    Array.from(root.querySelectorAll(ID_SELECTOR)).forEach((element) => {
        if (element.classList.contains('original-placeholder') || isHidden(element)) { return; }
        add(element, 'before');
        add(element, 'inside');
        add(element, 'after');
    });

    return dedupe(list, node, root);
};

/** "After A" and "before B" are the same place when B follows A: keep one of them. */
const dedupe = (list, node, root) => {
    let seen = new Set();
    return list.filter((destination) => {
        let result = plan(node, destination, root),
            key = [
                result.parent ? idOf(result.parent) : '#root',
                result.reference ? idOf(result.reference) : '#end',
                result.wrap || '',
                result.fill ? 'fill' : ''
            ].join('|');
        if (seen.has(key)) { return false; }
        seen.add(key);
        return true;
    });
};
