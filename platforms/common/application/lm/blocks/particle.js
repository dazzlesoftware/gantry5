import __module0 from './atom.js';
import __module1 from '../../utils/get-ajax-url.js';
import __module2 from '../../utils/get-outline.js';
import __module3 from '../../utils/translate.js';

"use strict";

let Atom               = __module0,
    getAjaxURL         = __module1.config,
    getOutlineNameById = __module2.getOutlineNameById,
    translate          = __module3;

let forOwn = function(object, callback) {
        Object.keys(object || {}).forEach(function(key) {
            callback(object[key], key);
        });
    };

class Particle extends Atom {
    layout() {
        // Step buttons: lm/editor.js shows the ones that are possible (left / right for a particle alone
        // in its column, up / down for particles stacked in a column).
        let step = (direction, icon, key) => '<button type="button" class="particle-step" data-lm-nodrag data-lm-step="' + direction + '" hidden aria-label="' +
            translate(key) + '" title="' + translate(key) + '"><i class="fa ' + icon + '" aria-hidden="true"></i></button>';
        let settingsUri = getAjaxURL(this.getPageId() + '/layout/' + this.getType() + '/' + this.getId()),
            subtype = this.getSubType() ? 'data-lm-blocksubtype="' + this.getSubType() + '"' : '',
            klass = this.getCategoryClass();

        if (this.hasInheritance()) {
            klass = ' g-inheriting';
            if (this.inherit.include.length) {
                klass += ' g-inheriting-' + this.inherit.include.join(' g-inheriting-');
            }
        }

        return '<div class="' + this.getType() + klass + '" data-lm-id="' + this.getId() + '" data-lm-blocktype="' + this.getType() + '" ' + subtype + '><span><span class="icon" ' + this.addInheritanceTip(true) + '><i class="fa ' + this.getIcon() + '" aria-hidden="true"></i></span><span class="title">' + this.getTitle() + '</span><span class="font-small">' + (this.getKey() || this.getSubType() || this.getType()) + '</span></span><div class="float-end lm-particle-toolbar"><span class="particle-actions">' + step('left', 'fa-arrow-left', 'GENESIS_PLATFORM_JS_LM_MOVE_LEFT') + step('right', 'fa-arrow-right', 'GENESIS_PLATFORM_JS_LM_MOVE_RIGHT') + step('up', 'fa-arrow-up', 'GENESIS_PLATFORM_JS_LM_MOVE_UP') + step('down', 'fa-arrow-down', 'GENESIS_PLATFORM_JS_LM_MOVE_DOWN') + '<i role="button" tabindex="0" aria-label="' + translate('GENESIS_PLATFORM_JS_LM_CONFIGURE_SETTINGS', 'Particle') + '" class="fa fa-cog" data-lm-nodrag data-lm-settings="' + settingsUri + '"></i><button type="button" class="particle-menu" data-lm-nodrag data-lm-actions aria-haspopup="menu" aria-expanded="false" aria-label="' + translate('GENESIS_PLATFORM_JS_LM_ACTIONS_FOR', this.getTitle()) + '"><i class="fa fa-ellipsis-v" aria-hidden="true"></i></button></span></div></div>';
    }

    enableInheritance() {
        let block = this.block[0];
        block.className = this.cleanKlass(block.className);
        if (!this.hasInheritance()) { return; }

        let icon = block.querySelector('.icon');
        block.classList.add('g-inheriting');
        if (this.inherit.include.length) {
            this.inherit.include.forEach(function(name) { block.classList.add('g-inheriting-' + name); });
        }
        let iconGlyph = block.querySelector('.icon .fa');
        if (iconGlyph) { iconGlyph.className = 'fa ' + this.getIcon(); }
        forOwn(this.getInheritanceTip(), function(value, key) { icon.setAttribute('data-' + key, value); });
        window.Genesis.tips.reload();
    }

    disableInheritance() {
        let block = this.block[0],
            icon = block.querySelector('.icon'),
            iconGlyph = block.querySelector('.icon .fa');
        block.className = this.cleanKlass(block.className);
        block.classList.remove('g-inheriting');
        if (iconGlyph) { iconGlyph.className = 'fa ' + this.getIcon(); }
        forOwn(this.getInheritanceTip(), function(value, key) { icon.removeAttribute('data-' + key); });
        window.Genesis.tips.reload();
    }

    refreshInheritance() {
        let block = this.block[0];
        block.classList.toggle('g-inheritance', !this.hasInheritance());
        if (this.hasInheritance()) {
            block.className = this.cleanKlass(block.className);
        }
    }

    addInheritanceTip(html) {
        let tooltip = this.getInheritanceTip();
        if (html) {
            let tooltipHTML = '';
            forOwn(tooltip, function(value, key) { tooltipHTML += 'data-' + key + '="' + value + '" '; });
            tooltip = tooltipHTML;
        }
        return this.hasInheritance() ? tooltip : '';
    }

    getInheritanceTip() {
        let outline = getOutlineNameById(this.inherit ? this.inherit.outline : null),
            particle = this.inherit.particle || '',
            include = (this.inherit.include || []).join(', ');

        return {
            tip: translate('GENESIS_PLATFORM_INHERITING_FROM_X', '<strong>' + outline + '</strong>') + '<br />ID: ' + particle + '<br />Replace: ' + include,
            'tip-offset': -10,
            'tip-place': 'top-right'
        };
    }

    cleanKlass(klass) {
        return (klass || '').split(' ').filter(function(item) {
            return !item.match(/^g-inheriting-/);
        }).join(' ');
    }

    onRendered(element, parent) {
        let globallyDisabled = document.querySelector('[data-lm-disabled][data-lm-subtype="' + CSS.escape(this.getSubType() || '') + '"]');

        if (globallyDisabled || this.getAttribute('enabled') === 0) { this.disable(); }
    }

    getParent() {
        let parent = this.block[0].parentElement && this.block[0].parentElement.closest('[data-lm-id]');
        return parent ? this.options.builder.get(parent.getAttribute('data-lm-id')) : null;
    }

    getIcon() {
        if (this.hasInheritance()) { return 'fa-lock'; }

        let type = this.getType(),
            subtype = this.getSubType(),
            template = document.querySelector('.particles-container [data-lm-blocktype="' + CSS.escape(type) + '"][data-lm-subtype="' + CSS.escape(subtype || '') + '"]');

        return template ? template.getAttribute('data-lm-icon') : 'fa-cube';
    }

    getCategoryClass() {
        let type = this.getType(),
            subtype = this.getSubType(),
            template = document.querySelector('.particles-container [data-lm-blocktype="' + CSS.escape(type) + '"][data-lm-subtype="' + CSS.escape(subtype || '') + '"]');

        return template ? ' particle-category-' + (template.getAttribute('data-lm-category') || 'general') : '';
    }

}

Particle.prototype.options = {
    type: 'particle'
};

export default Particle;
