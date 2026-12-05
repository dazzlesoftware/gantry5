import __module0 from './base.js';
import __module1 from '../../utils/translate.js';

"use strict";

let Base      = __module0,
    translate = __module1;

class Grid extends Base {
    constructor(options) {
        super(options);
        this.on('changed', this.hasChanged);
    }

    layout() {
        let isPreset = this.getAttribute('layoutPreset') === 'bootstrap',
            preset = isPreset ? ' data-lm-preset-grid="bootstrap"' : '';
        let row = translate('GENESIS_PLATFORM_JS_LM_ROW'),
            button = (attribute, icon, label) => '<button type="button" class="lm-icon-button" data-lm-nodrag ' + attribute +
                ' aria-label="' + label + '" data-tip="' + label + '" data-tip-place="top"><i class="fa fa-fw ' + icon + '" aria-hidden="true"></i></button>';

        // The row header moves the complete row (its columns, particles and settings).
        return '<div class="row nowrap no-gear" data-lm-id="' + this.getId() + '" ' + this.dropzone() + ' data-lm-blocktype="grid"' + preset + '>' +
            '<div class="grid-row-header" data-lm-nodrag>' +
                '<span class="grid-row-title" data-lm-nodrag><i class="fa fa-columns" aria-hidden="true"></i><span>' + row + '</span></span>' +
                '<span class="grid-row-actions" data-lm-nodrag>' +
                    button('data-lm-step="up"', 'fa-arrow-up', translate('GENESIS_PLATFORM_JS_LM_ROW_MOVE_UP')) +
                    button('data-lm-step="down"', 'fa-arrow-down', translate('GENESIS_PLATFORM_JS_LM_ROW_MOVE_DOWN')) +
                    button('data-lm-move-start', 'fa-arrows-alt', translate('GENESIS_PLATFORM_JS_LM_ROW_MOVE')) +
                    // The accessible name starts with the visible text ("Row"), as speech input users say it.
                    '<button type="button" class="grid-structure-menu" data-lm-nodrag data-lm-actions aria-haspopup="menu" aria-expanded="false" aria-label="' +
                        row + ': ' + translate('GENESIS_PLATFORM_JS_LM_MORE_ACTIONS') + '"><span>' + row +
                        '</span><i class="fa fa-ellipsis-h" aria-hidden="true"></i></button>' +
                '</span>' +
            '</div>' +
        '</div>';
    }

    onRendered() {
        let parent = this.block.parent();
        if (parent && parent.data('lm-blocktype') == 'atoms') {
            this.block.removeClass('nowrap');
        }

        if (parent && (parent.data('lm-root') || (parent.data('lm-blocktype') == 'container' && parent.parent().data('lm-root')))) {
            this.removeDropzone();
        }
    }

    hasChanged(state) {
        // Grids forward their indicator to the parent section.
        let parent = this.block.parent('[data-lm-blocktype="section"]'),
            id = parent ? parent.data('lm-id') : false;

        this.changeState = state;
        if (!parent || !id) { return; }
        if (this.options.builder) { this.options.builder.get(id).emit('changed', state, this); }
    }
}

Grid.prototype.options = {
    type: 'grid'
};

export default Grid;
