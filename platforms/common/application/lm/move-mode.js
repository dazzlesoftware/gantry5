import translate from '../utils/translate.js';
import * as S from './structure.js';

'use strict';

/**
 * Click-to-move: choose an element, then a destination.
 *
 * start() marks the element(s) to move and shows an insertion indicator at every valid
 * destination: a thin line with a button between page regions, rows, columns and stacked content,
 * and a highlighted outline inside empty sections, rows and columns. The indicators live in an
 * overlay layer positioned over the layout: the layout itself does not change (no placeholder, no
 * resized row or column) until a destination is chosen. Choosing one moves the element(s) through
 * the layout operations (one undo step); Escape, the Cancel button or choosing the moving element
 * again leaves without changes. The indicator buttons are in document order, so the keyboard
 * (Tab, Enter) and touch work as well as the mouse.
 */

const t = (key, value) => translate('GENESIS_PLATFORM_JS_LM_' + key, value);

const escapeHTML = (value) => {
    let node = document.createElement('div');
    node.textContent = value == null ? '' : String(value);
    return node.innerHTML;
};

class MoveMode {
    constructor(editor) {
        this.editor = editor;
        this.nodes = [];
        this.slots = [];
        this.layer = null;
        this.bar = null;
        this.onKey = this.onKey.bind(this);
        this.onClick = this.onClick.bind(this);
        this.position = this.position.bind(this);
    }

    get active() { return this.nodes.length > 0; }

    /** Destinations shared by every element (several elements: only before / after). */
    destinationsFor(nodes) {
        let ops = this.editor.operations,
            list = ops.destinations(nodes[0]);
        if (nodes.length > 1) {
            list = list.filter((destination) => destination.position !== 'inside'
                && nodes.every((node) => node !== destination.target && !S.contains(node, destination.target) && ops.plan(node, destination)));
        }
        return list;
    }

    start(nodes) {
        nodes = [].concat(nodes).filter(Boolean);
        this.cancel(false);
        let root = S.getRoot();
        if (!nodes.length || !root) { return false; }

        let destinations = this.destinationsFor(nodes),
            ops = this.editor.operations,
            name = nodes.length > 1 ? t('SELECTED_COUNT', String(nodes.length)) : ops.title(nodes[0]);

        if (!destinations.length) {
            this.editor.announce(t('NO_DESTINATIONS', name));
            return false;
        }

        this.nodes = nodes;
        this.returnFocus = document.activeElement;
        root.classList.add('lm-move-active');
        nodes.forEach((node) => S.unitOf(node, root).classList.add('lm-move-source'));

        this.layer = document.createElement('div');
        this.layer.className = 'lm-move-layer';
        this.layer.setAttribute('data-lm-move-layer', '');
        root.appendChild(this.layer);
        this.slots = destinations.map((destination) => this.createSlot(destination, name));
        this.position();
        this.showBar(name, destinations.length);

        document.addEventListener('keydown', this.onKey, true);
        root.addEventListener('click', this.onClick, true);
        window.addEventListener('resize', this.position);
        if (typeof ResizeObserver === 'function') {
            this.observer = new ResizeObserver(this.position);
            this.observer.observe(root);
        }

        this.editor.announce(t('MOVE_START', name) + ' ' + t('MOVE_COUNT', String(destinations.length)));
        let first = this.slots[0];
        if (first) { first.focus({ preventScroll: false }); }
        this.editor.emit('movemode', true);
        return true;
    }

    /** Where an indicator goes: a line before / after the target, or the target's outline. */
    orientationOf(destination) {
        if (destination.position === 'inside' || !destination.target) { return 'inside'; }
        // Columns sit side by side; rows, page regions and stacked content one above the other.
        return S.typeOf(destination.target) === 'block' ? 'vertical' : 'horizontal';
    }

    createSlot(destination, name) {
        let ops = this.editor.operations,
            slot = document.createElement('button'),
            where = ops.describeDestination(this.nodes[0], destination),
            orientation = this.orientationOf(destination);

        slot.type = 'button';
        slot.className = 'lm-drop-slot lm-drop-slot-' + orientation + ' lm-drop-slot-' + destination.position;
        slot.setAttribute('data-lm-drop-slot', '');
        slot.setAttribute('data-lm-slot-position', destination.position);
        if (destination.target) { slot.setAttribute('data-lm-slot-target', S.idOf(destination.target)); }
        slot.setAttribute('aria-label', t('MOVE_HERE', name) + ' ' + where);
        slot.setAttribute('title', where);
        slot.innerHTML = '<span class="lm-drop-slot-line" aria-hidden="true"></span>' +
            '<span class="lm-drop-slot-icon" aria-hidden="true"><i class="fa fa-fw ' + (orientation === 'inside' ? 'fa-plus' : 'fa-arrow-right') + '"></i></span>' +
            '<span class="lm-drop-slot-label" aria-hidden="true">' + escapeHTML(where) + '</span>';
        slot.destination = destination;
        this.layer.appendChild(slot);
        return slot;
    }

    /** Places the indicators over the layout (after a resize too); nothing in the layout moves. */
    position() {
        let root = S.getRoot();
        if (!root || !this.layer) { return; }
        let origin = root.getBoundingClientRect(),
            GAP = 4;
        this.slots.forEach((slot) => {
            let destination = slot.destination,
                target = destination.target || root,
                rect = target.getBoundingClientRect(),
                left = rect.left - origin.left,
                top = rect.top - origin.top,
                box;
            switch (this.orientationOf(destination)) {
                case 'vertical':
                    box = { left: (destination.position === 'before' ? left : left + rect.width) - GAP, top: top, width: GAP * 2, height: rect.height };
                    break;
                case 'horizontal':
                    box = { left: left, top: (destination.position === 'before' ? top : top + rect.height) - GAP, width: rect.width, height: GAP * 2 };
                    break;
                default:
                    box = { left: left, top: top, width: rect.width, height: rect.height };
            }
            slot.style.left = Math.round(box.left) + 'px';
            slot.style.top = Math.round(box.top) + 'px';
            slot.style.width = Math.round(box.width) + 'px';
            slot.style.height = Math.round(box.height) + 'px';
        });
    }

    showBar(name, count) {
        // A floating bar (fixed to the window): the layout does not shift while moving.
        let page = document.querySelector('#page') || S.getRoot().parentElement;
        this.bar = document.createElement('div');
        this.bar.className = 'lm-move-bar';
        this.bar.setAttribute('role', 'region');
        this.bar.setAttribute('aria-label', t('MOVE_MODE'));
        this.bar.innerHTML = '<i class="fa fa-fw fa-arrows-alt" aria-hidden="true"></i>' +
            '<span class="lm-move-bar-text"><strong>' + escapeHTML(t('MOVE_START', name)) + '</strong> ' + escapeHTML(t('MOVE_COUNT', String(count))) + '</span>' +
            '<span class="lm-move-bar-hint">' + escapeHTML(t('MOVE_HINT')) + '</span>' +
            '<button type="button" class="button" data-lm-move-cancel><i class="fa fa-fw fa-times" aria-hidden="true"></i> ' + escapeHTML(t('CANCEL')) + '</button>';
        page.insertBefore(this.bar, page.firstChild);
        this.bar.querySelector('[data-lm-move-cancel]').addEventListener('click', () => this.cancel(true));
    }

    onKey(event) {
        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            this.cancel(true);
        }
    }

    onClick(event) {
        let slot = event.target.closest('[data-lm-drop-slot]');
        if (slot) {
            event.preventDefault();
            event.stopPropagation();
            this.choose(slot.destination);
            return;
        }
        // Choosing the moving element again cancels; other clicks do nothing while moving.
        let source = event.target.closest('.lm-move-source');
        event.preventDefault();
        event.stopPropagation();
        if (source) { this.cancel(true); }
    }

    choose(destination) {
        let nodes = this.nodes,
            ops = this.editor.operations;
        this.cleanup();
        let result = nodes.length > 1 ? ops.moveMany(nodes, destination) : ops.move(nodes[0], destination);
        this.editor.emit('movemode', false);
        this.editor.focusElement(nodes[0]);
        return result;
    }

    cancel(announce) {
        if (!this.active) { return; }
        let focus = this.returnFocus;
        this.cleanup();
        this.editor.emit('movemode', false);
        if (announce) { this.editor.announce(t('MOVE_CANCELLED')); }
        if (focus && focus.isConnected) { focus.focus(); }
    }

    cleanup() {
        let root = S.getRoot();
        this.slots = [];
        if (this.layer) { this.layer.remove(); }
        this.layer = null;
        if (this.observer) { this.observer.disconnect(); }
        this.observer = null;
        window.removeEventListener('resize', this.position);
        if (this.bar) { this.bar.remove(); }
        this.bar = null;
        if (root) {
            root.classList.remove('lm-move-active');
            root.querySelectorAll('.lm-move-source').forEach((node) => node.classList.remove('lm-move-source'));
            root.removeEventListener('click', this.onClick, true);
        }
        document.removeEventListener('keydown', this.onKey, true);
        this.nodes = [];
    }
}

export default MoveMode;
