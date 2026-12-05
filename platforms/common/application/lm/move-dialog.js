import translate from '../utils/translate.js';
import ui from '../ui/index.js';
import * as S from './structure.js';

'use strict';

/**
 * The Move To dialog: picks a destination by container, section, row and position instead of
 * pointing at it in the layout. The lists only hold valid destinations of the element(s), from
 * the same rules as click-to-move (structure.plan()), and narrow each other: choosing a
 * container lists its sections, a section its rows, a row the positions in it.
 */

const t = (key, value) => translate('GENESIS_PLATFORM_JS_LM_' + key, value);
const modal = ui.modal;

const escapeHTML = (value) => {
    let node = document.createElement('div');
    node.textContent = value == null ? '' : String(value);
    return node.innerHTML;
};

/** Where a destination lands: its container, section, row and a position label. */
export const describePlaces = (editor, nodes, destinations) => {
    let ops = editor.operations,
        root = S.getRoot();

    return destinations.map((destination) => {
        let plan = ops.plan(nodes[0], destination),
            parent = plan.parent,
            target = destination.target,
            region = parent ? S.topLevelOf(parent, root) : null,
            section = parent ? S.closestOfType(parent, ['section', 'offcanvas'], root) : null,
            row = parent ? S.closestOfType(parent, 'grid', root) : null,
            siblings = S.childrenOf(plan.parent || root).filter((child) => !S.isHidden(child)),
            label;

        // A destination between rows belongs to the section, not to a row.
        if (destination.position !== 'inside' && S.typeOf(target) === 'grid') { row = null; }
        if (destination.position === 'inside' && S.typeOf(target) === 'grid') { row = target; }

        if (destination.position === 'inside') {
            label = t('POSITION_INSIDE', ops.title(target));
        } else if (destination.position === 'before' && siblings[0] === target) {
            label = t('POSITION_START', ops.title(target));
        } else if (destination.position === 'after' && siblings[siblings.length - 1] === target) {
            label = t('POSITION_END', ops.title(target));
        } else {
            label = t(destination.position === 'before' ? 'DEST_BEFORE' : 'DEST_AFTER', ops.title(target));
        }

        return {
            destination: destination,
            region: region,
            regionLabel: region ? ops.title(region) : t('PAGE'),
            section: section && section !== region ? section : null,
            sectionLabel: section && section !== region ? ops.title(section) : (region ? t('WHOLE_REGION', ops.title(region)) : t('PAGE')),
            row: row,
            rowLabel: row ? ops.title(row) : t('BETWEEN_ROWS'),
            label: label
        };
    });
};

const unique = (places, key, labelKey) => {
    let seen = new Map();
    places.forEach((place) => {
        let value = place[key];
        if (!seen.has(value)) { seen.set(value, place[labelKey]); }
    });
    return Array.from(seen.entries());
};

export const openMoveDialog = (editor, nodes) => {
    nodes = [].concat(nodes).filter(Boolean);
    if (!nodes.length) { return; }
    let ops = editor.operations,
        destinations = editor.moveMode.destinationsFor(nodes),
        name = nodes.length > 1 ? t('SELECTED_COUNT', String(nodes.length)) : ops.title(nodes[0]);

    if (!destinations.length) {
        editor.announce(t('NO_DESTINATIONS', name));
        return;
    }

    let places = describePlaces(editor, nodes, destinations),
        idFor = (() => { let ids = new Map(), next = 0; return (value) => { if (!ids.has(value)) { ids.set(value, 'k' + (next++)); } return ids.get(value); }; })();

    let field = (key, label) => '<div class="lm-move-dialog-field"><label for="lm-move-' + key + '">' + escapeHTML(label) + '</label>' +
        '<select id="lm-move-' + key + '" data-lm-move-field="' + key + '"></select></div>';

    modal.open({
        content: '<form class="lm-move-dialog" novalidate>' +
            '<h3>' + escapeHTML(t('MOVE_TO_TITLE', name)) + '</h3>' +
            '<p class="lm-move-dialog-help">' + escapeHTML(t('MOVE_TO_HELP')) + '</p>' +
            field('region', t('DEST_CONTAINER')) +
            field('section', t('DEST_SECTION')) +
            field('row', t('DEST_ROW')) +
            field('position', t('DEST_POSITION')) +
            '<p class="lm-move-dialog-summary" aria-live="polite"></p>' +
            '<div class="lm-move-dialog-actions">' +
                '<button type="button" class="button" data-lm-move-dialog-cancel>' + escapeHTML(t('CANCEL')) + '</button>' +
                '<button type="submit" class="button button-primary" data-lm-move-dialog-submit><i class="fa fa-fw fa-arrows-alt" aria-hidden="true"></i> ' + escapeHTML(t('MOVE')) + '</button>' +
            '</div></form>',
        className: 'genesis-dialog-theme-default lm-move-dialog-modal',
        afterOpen: function(content) {
            let container = content[0] || content,
                form = container.querySelector('form'),
                selects = {};
            ['region', 'section', 'row', 'position'].forEach((key) => { selects[key] = form.querySelector('[data-lm-move-field="' + key + '"]'); });

            let fill = (select, options) => {
                let previous = select.value;
                select.innerHTML = options.map((option) => '<option value="' + escapeHTML(option[0]) + '">' + escapeHTML(option[1]) + '</option>').join('');
                if (options.some((option) => option[0] === previous)) { select.value = previous; }
                select.closest('.lm-move-dialog-field').hidden = options.length < 2 && select !== selects.position;
            };

            let keyed = places.map((place, index) => Object.assign({}, place, {
                index: String(index),
                regionKey: idFor(place.region),
                sectionKey: idFor(place.section),
                rowKey: idFor(place.row)
            }));

            let update = (from) => {
                if (from === 'init') { fill(selects.region, unique(keyed, 'regionKey', 'regionLabel')); }
                let inRegion = keyed.filter((place) => place.regionKey === selects.region.value);
                if (from === 'init' || from === 'region') { fill(selects.section, unique(inRegion, 'sectionKey', 'sectionLabel')); }
                let inSection = inRegion.filter((place) => place.sectionKey === selects.section.value);
                if (from !== 'row' && from !== 'position') { fill(selects.row, unique(inSection, 'rowKey', 'rowLabel')); }
                let inRow = inSection.filter((place) => place.rowKey === selects.row.value);
                if (from !== 'position') { fill(selects.position, inRow.map((place) => [place.index, place.label])); }
                let place = keyed[parseInt(selects.position.value, 10)];
                form.querySelector('.lm-move-dialog-summary').textContent = place ? ops.describeDestination(nodes[0], place.destination) : '';
            };

            ['region', 'section', 'row', 'position'].forEach((key) => {
                selects[key].addEventListener('change', () => update(key));
            });
            update('init');

            form.querySelector('[data-lm-move-dialog-cancel]').addEventListener('click', () => modal.close());
            form.addEventListener('submit', (event) => {
                event.preventDefault();
                let place = keyed[parseInt(selects.position.value, 10)];
                if (!place) { return; }
                modal.close();
                if (nodes.length > 1) { ops.moveMany(nodes, place.destination); } else { ops.move(nodes[0], place.destination); }
                setTimeout(() => editor.focusElement(nodes[0]), 0);
            });

            selects.region.focus();
        }
    });
};

export default openMoveDialog;
