import __module0 from '../utils/event-emitter.js';
import __module1 from '../utils/dom-effects.js';
import __module2 from '../utils/create-element.js';
import __module3 from './blocks/index.js';
import __module4 from '../ui/drag.drop.js';
import __module5 from '../ui/eraser.js';
import __module6 from '../utils/flags-state.js';
import __module7 from '../utils/deep-equals.js';
import LayoutOperations from './operations.js';

"use strict";
let EventEmitter = __module0,
    dom          = __module1,
    zen        = __module2,
    Blocks     = __module3,
    DragDrop   = __module4,
    Eraser     = __module5,
    flags      = __module6,
    deepEquals = __module7;

let get = function(object, key) {
        return object ? object[key] : undefined;
    },
    keys = function(object) {
        return Object.keys(object || {});
    },
    find = function(collection, callback) {
        return Array.prototype.find.call(collection || [], callback);
    },
    contains = function(collection, value) {
        return Array.prototype.indexOf.call(collection || [], value) !== -1;
    },
    forEach = function(collection, callback, context) {
        if (Array.isArray(collection) || (collection && typeof collection.length === 'number')) {
            Array.prototype.forEach.call(collection, callback, context);
        } else {
            Object.keys(collection || {}).forEach(function(key) {
                callback.call(context, collection[key], key, collection);
            });
        }
    };

let singles = {
    disable: function() {
        let grids = dom('[data-lm-root] [data-lm-blocktype="grid"]');
        if (grids) { grids.removeClass('no-hover'); }
    },
    enable: function() {
        let grids = dom('[data-lm-root] [data-lm-blocktype="grid"]');
        if (grids) { grids.addClass('no-hover'); }
    },
    cleanup: function(builder, dropLast, start) {
        // Grids always render a title and a structure menu button, so they
        // are never CSS :empty; a grid is empty when it holds no blocks.
        let emptyGrids = start ? start.search('> .row') : dom('[data-lm-blocktype="section"] > .row, [data-lm-blocktype="container"] > .row, [data-lm-blocktype="offcanvas"] > .row');

        if (emptyGrids) {
            emptyGrids.forEach(function(grid) {
                if (grid.querySelector(':scope > [data-lm-id]')) { return; }
                grid = dom(grid);
                // empty grids should go away unless they are last and/or dropLast is true
                if (grid.nextSibling('[data-lm-id]') || dropLast) {
                    builder.remove(grid.data('lm-id'));
                    grid.remove();
                }
            });
        }
    }

};

/**
 * The destination (structure.js) a drop placeholder stands for: after the layout element before
 * it, before the one after it, or inside its parent when it is alone there.
 */
let destinationAt = function(placeholder, moving) {
    let parent = placeholder.parentElement,
        siblings = Array.from(parent.children),
        index = siblings.indexOf(placeholder),
        usable = function(element) {
            return element !== moving && element.hasAttribute('data-lm-id') && !element.classList.contains('original-placeholder');
        },
        previous = siblings.slice(0, index).reverse().find(usable),
        next = siblings.slice(index + 1).find(usable);

    if (previous) { return { target: previous, position: 'after' }; }
    if (next) { return { target: next, position: 'before' }; }
    let container = parent.hasAttribute('data-lm-root') ? null : parent.closest('[data-lm-id]');
    return { target: container, position: 'inside' };
};

let LayoutManagerDefinition = {
    options: {},

    initialize: function(element, options) {
        this.setOptions(options);
        this.refElement = element;

        if (!element || !dom(element)) { return; }

        this.init(element);
    },

    init: function() {
        if (this.dragdrop) { this.dragdrop.detach(); }
        this.dragdrop = new DragDrop(this.refElement, this.options);
        this.eraser = new Eraser('[data-lm-eraseblock]', this.options);
        this.dragdrop
            .on('dragdrop:start', this.bound('start'))
            .on('dragdrop:location', this.bound('location'))
            .on('dragdrop:nolocation', this.bound('nolocation'))
            .on('dragdrop:stop', this.bound('stop'))
            .on('dragdrop:stop:erase', this.bound('removeElement'))
            .on('dragdrop:stop:animation', this.bound('stopAnimation'));

        this.builder = this.options.builder;
        this.history = this.options.history;
        this.savestate = this.options.savestate || null;
        // Drag and drop changes the layout through the shared layout operations (the editor
        // replaces this instance with its own, see editor.js).
        if (!this.operations) {
            this.operations = this.options.operations || new LayoutOperations({ builder: this.builder, history: this.history });
        }

        singles.disable();
    },

    refresh: function() {
        if (!this.refElement || !dom(this.refElement)) { return; }
        this.init();
    },

    singles: function(mode, builder, dropLast, start) {
        singles[mode](builder, dropLast, start);
    },

    clear: function(parent, options) {
        let type, child,
            filter = !parent ? [] : (parent.search('[data-lm-id]') || []).map(function(element) { return dom(element).data('lm-id'); });

        options = options || { save: true, dropLastGrid: false, emptyInherits: false };

        forEach(this.builder.map, function(obj, id) {
            if (filter.length && !contains(filter, id)) { return; }
            if (!options.emptyInherits && obj.block.parent('.g-inheriting')) { return; }

            type = obj.getType();
            child = obj.block.find('> [data-lm-id]');
            if (child) { child = child.data('lm-blocktype'); }
            if (contains(['particle', 'spacer', 'position', 'widget', 'system', 'block'], type) && (type == 'block' && (child && (child !== 'section' && child !== 'container')))) {
                this.builder.remove(id);
                obj.block.remove();
            } else if (options.emptyInherits && (type == 'section' || type == 'offcanvas' || type == 'container')) {
                if (obj.hasInheritance()) {
                    obj.inherit = {};
                    obj.disableInheritance();
                }
            }
        }, this);

        this.singles('cleanup', this.builder, options.dropLastGrid, parent);
        if (options.save) { this.history.push(this.builder.serialize(), this.history.get().preset); }
    },

    updatePendingChanges: function() {
        let saveData   = this.savestate.getData(),
            serialData = this.builder.serialize(null, true),
            different  = false,

            equals     = deepEquals(saveData, serialData),
            save       = dom('[data-save="Layout"]'),
            icon       = save.find('i'),
            indicator  = save.find('.changes-indicator');

        if (equals && indicator) { save.hideIndicator(); }
        if (!equals && !indicator) { save.showIndicator('changes-indicator far fa-fw fa-circle') }
        flags.set('pending', !equals);

        // Emits the changed event for all particles
        // Used for UI to show particles where there have been differences applied
        // After a saved state
        let saved, current, id;
        serialData.forEach(function(block) {
            id = keys(block)[0];
            saved = find(saveData, function(data) { return data[id]; });
            current = find(serialData, function(data) { return data[id]; });
            different = !deepEquals(saved, current);

            id = this.builder.get(id);
            if (id) { id.emit('changed', different); }
        }, this);
    },

    start: function(event, element) {
        let root = dom('[data-lm-root]'),
            size = dom(element).position(),
            coords = dom(element)[0].getBoundingClientRect();

        let stalePlaceholders = root.search('.original-placeholder');
        if (stalePlaceholders) { stalePlaceholders.remove(); }

        this.block = null;
        this.mode = root.data('lm-root') || 'page';

        root.addClass('moving');

        let type  = dom(element).data('lm-blocktype'),
            clone = element[0].cloneNode(true);

        if (!this.placeholder) { this.placeholder = zen('div.block.placeholder[data-lm-placeholder]'); }
        this.placeholder.style({ display: 'none' });

        clone = dom(clone);
        this.original = clone.after(element).style({
            display: clone.hasClass('row') ? 'flex' : 'block',
            opacity: 0.5
        }).addClass('original-placeholder').data('lm-dropzone', null);

        if (type === 'grid') { this.original.style({ display: 'flex' }); }

        this.originalType = type;

        this.block = get(this.builder.map, element.data('lm-id') || '') || new Blocks[type]({
                builder: this.builder,
                subtype: element.data('lm-subtype'),
                title: element.text()
            });

        if (!this.block.isNew()) {
            // Keep the source dimensions without painting a second copy of the
            // complete layout block while the original follows the pointer.
            this.original.style({
                visibility: 'visible',
                opacity: 1,
                pointerEvents: 'none',
                background: 'repeating-linear-gradient(135deg, #f4f4f4, #f4f4f4 10px, #e9e9e9 10px, #e9e9e9 20px)',
                boxShadow: 'inset 0 0 0 2px #c8c8c8'
            });
            let placeholderContents = this.original.search('*');
            if (placeholderContents) { placeholderContents.style({ visibility: 'hidden' }); }
            element.style({
                position: 'fixed',
                zIndex: 2500,
                opacity: 0.75,
                margin: 0,
                width: Math.ceil(size.width),
                height: Math.ceil(size.height),
                left: coords.left,
                top: coords.top,
                willChange: 'transform, opacity',
                backfaceVisibility: 'hidden'
            }).find('[data-lm-blocktype]');

            if (this.block.getType() === 'grid') {
                let siblings = this.block.block.siblings(':not(.original-placeholder):not(.section-header):not(.g-inherit):not(:empty)');
                if (siblings) {
                    siblings.search('[data-lm-id]').style({ 'pointer-events': 'none' });
                }
            }

            this.placeholder.before(element);
        } else {
            let position = element.position();
            this.original.style({
                position: 'fixed',
                opacity: 0.75,
                willChange: 'transform, opacity',
                backfaceVisibility: 'hidden'
            }).style({
                left: coords.left,
                top: coords.top,
                width: position.width,
                height: position.height
            });
            this.element = this.dragdrop.element;
            this.dragdrop.element = this.original;
        }

        let blocks;
        if (type === 'grid' && (blocks = root.search('[data-lm-dropzone]:not([data-lm-blocktype="grid"])'))) {
            blocks.style({ 'pointer-events': 'none' });
        }

        singles.enable();
    },

    location: function(event, location, target/*, element*/) {
        target = dom(target);
        (!this.block.isNew() ? this.original : this.element).style({ transform: 'translate(0, 0)' });
        if (!this.placeholder) { this.placeholder = zen('div.block.placeholder[data-lm-placeholder]').style({ display: 'none' }); }

        let position,
            dataType     = target.data('lm-blocktype'),
            originalType = this.block.getType();

        if (!dataType && target.data('lm-root')) { dataType = 'root'; }
        if (this.mode !== 'page' && dataType === 'section') { return; }
        if (dataType === 'grid' && (target.parent().data('lm-root') || (target.parent().data('lm-blocktype') === 'container' && target.parent().parent().data('lm-root')))) { return; }

        // Check for adjacents and avoid inserting any placeholder since it would be the same position
        let exclude   = ':not(.placeholder):not([data-lm-id="' + this.original.data('lm-id') + '"])',
            // dom() returns a new wrapper per call, so compare the nearest
            // sibling nodes rather than wrapper objects.
            before = this.original.previousSibling(exclude),
            after = this.original.nextSibling(exclude),
            adjacents = {
                before: before ? before[0] : null,
                after: after ? after[0] : null
            };

        if (dataType === 'block' && ((adjacents.before === target[0] && location.x === 'after') || (adjacents.after === target[0] && location.x === 'before'))) {
            return;
        }
        if (dataType === 'grid' && ((adjacents.before === target[0] && location.y === 'below') || (adjacents.after === target[0] && location.y === 'above'))) {
            return;
        }

        let nonVisible = target.parent('[data-lm-blocktype="atoms"]'),
            child      = this.block.block.find('[data-lm-id]');

        if ((child ? child.data('lm-blocktype') : originalType) == 'atom') {
            if (!nonVisible) { return; }
        } else {
            if (nonVisible) { return; }
        }

        // handles the types cases and normalizes the locations (x and y)
        let grid, block, method;

        switch (dataType) {
            case 'root':
            case 'section':
                break;
            case 'grid':
                let gridBlocks = Array.from(target[0].children).filter(function(child) {
                    return child.getAttribute('data-lm-blocktype') === 'block';
                });
                let presetGrid = target.data('lm-preset-grid') === 'bootstrap' || gridBlocks.some(function(child) {
                    let mapped = get(this.builder.map, child.getAttribute('data-lm-id') || '');
                    return mapped && mapped.getAttribute('columns.xs');
                }, this);
                let empty = !gridBlocks.length;

                // Particles enter a generated Bootstrap row only through an
                // empty column. The row background must never manufacture a
                // sibling column or reuse a placeholder from another row.
                if (originalType !== 'grid' && presetGrid) {
                    this.placeholder.remove();
                    this.dragdrop.matched = false;
                    return;
                }
                // new particles cannot be dropped in existing grids, only empty ones
                if (originalType !== 'grid' && !empty) {
                    this.placeholder.remove();
                    this.dragdrop.matched = false;
                    return;
                }


                if (empty) {
                    if (originalType === 'grid') {
                        this.placeholder.before(target);
                    } else {
                        // we are dropping a new particle into an empty grid, placeholder goes inside
                        this.placeholder.bottom(target);
                    }
                } else {
                    // we are sorting grids ordering, placeholder goes above/below
                    method = (location.y === 'above' ? 'before' : 'after');
                    this.placeholder[method](target);
                }

                break;
            case 'block':
                // Bootstrap preset columns are created ahead of their
                // content. Dropping a new particle over one of those empty
                // blocks must fill that block, not use the legacy left/right
                // zones that create another sibling column beside it.
                let hasDirectContent = target[0].querySelector(':scope > [data-lm-id]:not([data-lm-placeholder]):not(.original-placeholder)');
                let targetBlock = get(this.builder.map, target.data('lm-id') || '');
                let isPresetColumn = targetBlock && targetBlock.getAttribute('columns.xs');
                let isNewContent = this.block.isNew() && originalType !== 'block' && originalType !== 'grid';
                let isMovableContent = originalType !== 'block' && originalType !== 'grid';
                let fillsPresetColumn = isMovableContent && isPresetColumn && !hasDirectContent;

                if (fillsPresetColumn) {
                    this.placeholder.bottom(target);
                } else if (isMovableContent && isPresetColumn && hasDirectContent) {
                    // A generated Bootstrap split has a fixed number of
                    // slots. Occupied slots reject additional particles so
                    // the legacy sibling-insertion path cannot silently add
                    // a seventh column to a six-column preset.
                    this.placeholder.remove();
                    this.dragdrop.matched = false;
                    return;
                } else {
                    method = (location.y === 'above' ? 'top' : 'bottom');
                    position = (location.x === 'other') ? method : location.x;
                    this.placeholder[position](target);
                }

                break;
        }

        // If it's not a block we don't want a small version of the placeholder
        this.placeholder.removeClass('in-between').removeClass('in-between-grids').removeClass('in-between-grids-first').removeClass('in-between-grids-last');
        this.placeholder.style({ display: 'block' })[dataType !== 'block' ? 'removeClass' : 'addClass']('in-between');

        if (originalType === 'grid' && dataType === 'grid') {
            let next     = this.placeholder.nextSibling(),
                previous = this.placeholder.previousSibling();

            this.placeholder.addClass('in-between-grids');
            if (previous && !previous.data('lm-blocktype')) { this.placeholder.addClass('in-between-grids-first'); }
            if (!next || !next.data('lm-blocktype')) { this.placeholder.addClass('in-between-grids-last'); }
        }
    },

    nolocation: function(event) {
        (!this.block.isNew() ? this.original : this.element).style({ transform: 'translate(0, 0)' });
        if (this.placeholder) { this.placeholder.remove(); }
        if (!this.block) { return; }

        let target = event.type.match(/^touch/i) ? document.elementFromPoint(event.touches.item(0).clientX, event.touches.item(0).clientY) : event.target;

        if (!this.block.isNew()) {
            target = dom(target);
            let targetNode = target[0];
            if (targetNode === this.eraser.element || this.eraser.element.contains(targetNode)) {
                this.dragdrop.removeElement = true;
                this.eraser.over();
            } else {
                this.dragdrop.removeElement = false;
                this.eraser.out();
            }
        }
    },

    removeElement: function(event, element) {
        this.dragdrop.removeElement = false;

        let transition = {
            opacity: 0
        };

        element.animate(transition, {
            duration: '150ms'
        });

        let root = dom('[data-lm-root]'), blocks;
        if (this.block.getType() === 'grid' && (blocks = root.search('[data-lm-dropzone]:not([data-lm-blocktype="grid"])'))) {
            blocks.style({ 'pointer-events': 'inherit' });
        }

        this.eraser.hide();

        this.dragdrop.detachDragEvents();

        if (this.placeholder) { this.placeholder.remove(); }
        if (this.original) { this.original.remove(); }

        let node = this.block.block[0];
        this.element = this.block = null;
        singles.disable();
        this.operations.remove(node);
        root.removeClass('moving');

    },

    stop: function(event, target/*, element*/) {
        // we are removing the block
        let lastOvered = dom(this.dragdrop.lastOvered);
        let trashZone = this.eraser.element.querySelector('.trash-zone');
        if (lastOvered && trashZone && trashZone.contains(lastOvered[0])) {
            this.eraser.hide();
            return;
        }

        let siblings = null;
        if (this.block.getType() === 'grid') {
            siblings = this.block.block.siblings(':not(.original-placeholder):not(.section-header):not(.g-inherit):not(:empty)');
            if (siblings) {
                siblings.search('[data-lm-id]').style({ 'pointer-events': 'inherit' });
            }
        }

        if (!this.block.isNew()) { this.eraser.hide(); }
        if (!this.dragdrop.matched) {
            if (this.placeholder) { this.placeholder.remove(); }

            return;
        }

        let placeholder = this.placeholder[0],
            node = this.block.block[0];
        if (!placeholder.parentElement || this.block.isNew()) {
            this.placeholder.remove();
            return;
        }

        this.original.remove();
        let destination = destinationAt(placeholder, node);
        this.placeholder.remove();

        // Moving an existing Bootstrap column only changes its DOM location.
        if (this.originalType === 'block') { this.block.block.attribute('style', null); }

        singles.disable();
        if (!this.operations.move(node, destination)) {
            // An invalid destination changes nothing: the element stays where it was.
            singles.cleanup(this.builder);
        }
    },

    stopAnimation: function(element) {
        let root = dom('[data-lm-root]');
        root.removeClass('moving');

        if (this.original) { this.original.remove(); }
        singles.disable();

        if (!this.block) { this.block = get(this.builder.map, element.data('lm-id')); }
        if (this.block && this.block.getType() === 'block') { this.block.applyColumnClasses(); }
        if (this.block && this.block.isNew() && this.element) { this.element.attribute('style', null); }

        if (this.originalType === 'grid') {
            let blocks, block;
            if (blocks = root.search('[data-lm-dropzone]:not([data-lm-blocktype="grid"])')) {
                blocks.forEach(function(element) {
                    element = dom(element);
                    block = get(this.builder.map, element.data('lm-id'));
                    element.attribute('style', null);
                    block.applyColumnClasses();
                }, this);
            }
        }
    }
};

class LayoutManager extends EventEmitter {
    constructor(element, options) {
        super();
        this._boundMethods = Object.create(null);
        LayoutManagerDefinition.initialize.call(this, element, options);
    }

    setOptions(options) {
        this.options = Object.assign({}, LayoutManagerDefinition.options, options || {});
        return this;
    }

    bound(method) {
        return this._boundMethods[method] || (this._boundMethods[method] = this[method].bind(this));
    }
}

Object.keys(LayoutManagerDefinition).forEach(function(method) {
    if (method !== 'options' && method !== 'initialize') {
        LayoutManager.prototype[method] = LayoutManagerDefinition[method];
    }
});
LayoutManager.prototype.options = LayoutManagerDefinition.options;

export default LayoutManager;
