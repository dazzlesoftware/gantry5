import translate from '../utils/translate.js';
import * as S from './structure.js';

'use strict';

/**
 * Click-to-move: the alternative to drag and drop.
 *
 * start() highlights the element(s) to move and shows a button at every valid destination
 * (between page regions, rows, columns and content, inside empty sections, rows and columns).
 * Choosing one moves the element(s) through the layout operations (one undo step); Escape, the
 * Cancel button or choosing the moving element again leaves without changes. The destinations
 * are real buttons in the layout, in document order, so the keyboard (Tab, Enter) and touch
 * work as well as the mouse.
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
        this.bar = null;
        this.onKey = this.onKey.bind(this);
        this.onClick = this.onClick.bind(this);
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
        if (this.editor.layoutmanager && this.editor.layoutmanager.dragdrop) { this.editor.layoutmanager.dragdrop.detach(); }

        this.slots = destinations.map((destination) => this.createSlot(destination, name));
        this.showBar(name, destinations.length);

        document.addEventListener('keydown', this.onKey, true);
        root.addEventListener('click', this.onClick, true);

        this.editor.announce(t('MOVE_START', name) + ' ' + t('MOVE_COUNT', String(destinations.length)));
        let first = this.slots[0];
        if (first) { first.focus({ preventScroll: false }); }
        this.editor.emit('movemode', true);
        return true;
    }

    createSlot(destination, name) {
        let ops = this.editor.operations,
            target = destination.target,
            targetType = S.typeOf(target),
            slot = document.createElement('button'),
            where = ops.describeDestination(this.nodes[0], destination),
            orientation = destination.position === 'inside'
                ? 'inside'
                : (targetType === 'block' ? 'column' : 'row');

        slot.type = 'button';
        slot.className = 'lm-drop-slot lm-drop-slot-' + orientation + ' lm-drop-slot-' + destination.position;
        slot.setAttribute('data-lm-drop-slot', '');
        slot.setAttribute('aria-label', t('MOVE_HERE', name) + ' ' + where);
        slot.setAttribute('title', where);
        slot.innerHTML = '<span class="lm-drop-slot-icon" aria-hidden="true"><i class="fa fa-fw ' +
            (destination.position === 'inside' ? 'fa-arrow-down' : (orientation === 'column' ? 'fa-arrows-alt-h' : 'fa-arrows-alt-v')) +
            '"></i></span><span class="lm-drop-slot-label" aria-hidden="true">' + escapeHTML(where) + '</span>';
        slot.destination = destination;

        if (!target) {
            S.getRoot().appendChild(slot);
        } else if (destination.position === 'before') {
            target.parentElement.insertBefore(slot, target);
        } else if (destination.position === 'after') {
            target.after(slot);
        } else {
            target.appendChild(slot);
        }
        return slot;
    }

    showBar(name, count) {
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
        this.slots.forEach((slot) => slot.remove());
        this.slots = [];
        if (this.bar) { this.bar.remove(); }
        this.bar = null;
        if (root) {
            root.classList.remove('lm-move-active');
            root.querySelectorAll('.lm-move-source').forEach((node) => node.classList.remove('lm-move-source'));
            root.removeEventListener('click', this.onClick, true);
        }
        document.removeEventListener('keydown', this.onKey, true);
        this.nodes = [];
        if (this.editor.layoutmanager && this.editor.layoutmanager.dragdrop && this.editor.dragEnabled()) { this.editor.layoutmanager.dragdrop.attach(); }
    }
}

export default MoveMode;
