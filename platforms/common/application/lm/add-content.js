import translate from '../utils/translate.js';
import ui from '../ui/index.js';
import * as S from './structure.js';

'use strict';

/**
 * Add Particle, without dragging: from the menu of a row, column, section, container or div.
 *   1. the particle picker (searchable) chooses the content;
 *   2. when the element offers more than one place (operations.addPlaces), a dialog chooses
 *      where it goes;
 *   3. the content is added as one undoable step, then its settings open.
 * Nothing changes before the place is confirmed: cancelling either dialog leaves the layout as it was.
 */

const t = (key, value) => translate('GENESIS_PLATFORM_JS_LM_' + key, value);
const modal = ui.modal;

const escapeHTML = (value) => {
    let node = document.createElement('div');
    node.textContent = value == null ? '' : String(value);
    return node.innerHTML;
};

/** A readable label for a place from operations.addPlaces(). */
export const describeAddPlace = (ops, place) => {
    let type = S.typeOf(place.target);
    if (type === 'block') {
        return S.childrenOf(place.target).length ? t('ADD_PLACE_COLUMN', ops.title(place.target)) : t('ADD_PLACE_EMPTY_COLUMN');
    }
    if (type === 'grid') {
        return t(place.position === 'start' ? 'ADD_PLACE_ROW_START' : 'ADD_PLACE_ROW_END');
    }
    return t(place.position === 'start' ? 'ADD_PLACE_REGION_START' : 'ADD_PLACE_REGION_END', ops.title(place.target));
};

/** Asks where the content goes; onChoose receives the chosen place. */
export const choosePlace = (ops, item, places, onChoose) => {
    if (places.length === 1) { return onChoose(places[0]); }

    let options = places.map((place, index) => '<label class="lm-add-place">' +
        '<input type="radio" name="lm-add-place" value="' + index + '"' + (index === 0 ? ' checked' : '') + '>' +
        '<span>' + escapeHTML(describeAddPlace(ops, place)) + '</span></label>').join('');

    modal.open({
        content: '<form class="lm-add-place-dialog" data-lm-add-place-form>' +
            '<h3>' + escapeHTML(t('ADD_PLACE_TITLE', item.title)) + '</h3>' +
            '<fieldset><legend class="sr-only">' + escapeHTML(t('ADD_PLACE_TITLE', item.title)) + '</legend>' + options + '</fieldset>' +
            '<div class="lm-layout-settings-actions">' +
                '<button type="button" class="button" data-lm-add-place-cancel>' + escapeHTML(t('CANCEL')) + '</button>' +
                '<button type="submit" class="button button-primary" data-lm-add-place-confirm>' + escapeHTML(t('ADD')) + '</button>' +
            '</div></form>',
        className: 'genesis-dialog-theme-default lm-add-place-modal',
        afterOpen: (content) => {
            let form = content[0].querySelector('[data-lm-add-place-form]');
            form.querySelector('[data-lm-add-place-cancel]').addEventListener('click', () => modal.close());
            form.addEventListener('submit', (event) => {
                event.preventDefault();
                let chosen = form.querySelector('input[name="lm-add-place"]:checked');
                modal.close();
                onChoose(places[parseInt(chosen ? chosen.value : '0', 10)]);
            });
            form.querySelector('input[name="lm-add-place"]:checked').focus();
        }
    });
};

/** The whole flow, from the menu of `node`. */
export const openAddContent = (editor, node) => {
    let ops = editor.operations,
        places = ops.addPlaces(node),
        pick = editor.options && editor.options.pickContent;
    if (!places.length || typeof pick !== 'function') { return false; }

    pick((item) => {
        choosePlace(ops, item, places, (place) => {
            let result = ops.addContent(item, place);
            if (!result || !result.node) { return; }
            editor.focusElement(result.node);
            if (editor.ownSettings(result.node)) { setTimeout(() => editor.configure(result.node), 0); }
        });
    });
    return true;
};

export default { openAddContent, choosePlace, describeAddPlace };
