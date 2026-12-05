import EventEmitter from '../utils/event-emitter.js';
import dom from '../utils/dom-effects.js';
import flags from '../utils/flags-state.js';
import deepEquals from '../utils/deep-equals.js';
import LayoutOperations from './operations.js';

'use strict';

/**
 * The layout page's state: the builder (the layout), its history (undo / redo) and the saved
 * state (the unsaved changes indicator), plus Clear Layout.
 *
 * Every rearrangement goes through LayoutOperations (operations.js), driven by the controls of
 * lm/editor.js. The layout manager has no drag and drop: nothing changes the layout until a
 * destination or an action has been chosen.
 */

const CONTENT = ['particle', 'spacer', 'position', 'widget', 'system', 'block'];

class LayoutManager extends EventEmitter {
    /**
     * @param {string} element  the layout container ([data-lm-container])
     * @param {{builder: object, history: object, savestate?: object, operations?: object}} options
     */
    constructor(element, options = {}) {
        super();
        this.refElement = element;
        this.options = Object.assign({}, options);
        this.builder = this.options.builder;
        this.history = this.options.history;
        this.savestate = this.options.savestate || null;
        // lm/editor.js replaces this with its own instance (with announcements).
        this.operations = this.options.operations || new LayoutOperations({ builder: this.builder, history: this.history });
    }

    /**
     * Removes the rows left without columns (a row still followed by another row, or every one
     * with dropLast). Used by Clear Layout and before a layout preset is loaded.
     *
     * @param {boolean} dropLast  also remove the last empty row of a section
     * @param {object} [start]  limit to the rows of this element (dom-effects collection)
     */
    removeEmptyRows(dropLast, start) {
        let rows = start ? start.search('> .row') : dom('[data-lm-blocktype="section"] > .row, [data-lm-blocktype="container"] > .row, [data-lm-blocktype="offcanvas"] > .row');
        if (!rows) { return; }

        rows.forEach((grid) => {
            if (grid.querySelector(':scope > [data-lm-id]')) { return; }
            grid = dom(grid);
            if (grid.nextSibling('[data-lm-id]') || dropLast) {
                this.builder.remove(grid.data('lm-id'));
                grid.remove();
            }
        });
    }

    /**
     * Clear Layout: removes the content of the layout (or of `parent`), keeping the page regions
     * and, unless emptyInherits, the inheriting sections.
     */
    clear(parent, options) {
        let filter = !parent ? [] : (parent.search('[data-lm-id]') || []).map((element) => dom(element).data('lm-id'));

        options = options || { save: true, dropLastGrid: false, emptyInherits: false };

        Object.keys(this.builder.map || {}).forEach((id) => {
            let obj = this.builder.map[id];
            if (!obj || (filter.length && filter.indexOf(id) === -1)) { return; }
            if (!options.emptyInherits && obj.block.parent('.g-inheriting')) { return; }

            let type = obj.getType(),
                child = obj.block.find('> [data-lm-id]');
            if (child) { child = child.data('lm-blocktype'); }
            if (CONTENT.indexOf(type) !== -1 && (type == 'block' && (child && (child !== 'section' && child !== 'container')))) {
                this.builder.remove(id);
                obj.block.remove();
            } else if (options.emptyInherits && (type == 'section' || type == 'offcanvas' || type == 'container')) {
                if (obj.hasInheritance()) {
                    obj.inherit = {};
                    obj.disableInheritance();
                }
            }
        });

        this.removeEmptyRows(options.dropLastGrid, parent);
        if (options.save) { this.history.push(this.builder.serialize(), this.history.get().preset); }
    }

    /** Shows the unsaved changes indicator of the save button and marks the changed elements. */
    updatePendingChanges() {
        let saveData = this.savestate.getData(),
            serialData = this.builder.serialize(null, true),
            equals = deepEquals(saveData, serialData),
            save = dom('[data-save="Layout"]'),
            indicator = save.find('.changes-indicator');

        if (equals && indicator) { save.hideIndicator(); }
        if (!equals && !indicator) { save.showIndicator('changes-indicator far fa-fw fa-circle'); }
        flags.set('pending', !equals);

        // Each element is told whether it differs from the saved state (its changed marker).
        serialData.forEach((block) => {
            let id = Object.keys(block)[0],
                saved = (saveData || []).find((data) => data[id]),
                current = serialData.find((data) => data[id]),
                mapped = this.builder.get(id);
            if (mapped) { mapped.emit('changed', !deepEquals(saved, current)); }
        });
    }
}

export default LayoutManager;
