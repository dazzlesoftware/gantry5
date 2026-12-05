import translate from '../utils/translate.js';
import ui from '../ui/index.js';
import * as S from './structure.js';

'use strict';

/**
 * Bootstrap layout settings of rows and columns, stored in the layout and rendered by the
 * genesis-core layout templates (layout/grid.html.twig, layout/block.html.twig):
 *
 * column (block) attributes
 *   columns.{bp}  1-12          Bootstrap span (xs is required; it stacks below md unless sm/md is set)
 *   sizing.{bp}   auto | fill   .col-{bp}-auto / .col-{bp} instead of the span from that breakpoint up
 *   offset.{bp}   0-11          .offset-{bp}-N
 *   order.{bp}    first | last | 0-5   .order-{bp}-*
 *   align         start | center | end | stretch | baseline   .align-self-*
 *
 * row (grid) attributes
 *   id, class, gutter.x / gutter.y (0-5: .gx-N / .gy-N), justify (.justify-content-*), align (.align-items-*)
 *
 * The values change through the layout operations, so they are one undo step each.
 */

const t = (key, value) => translate('GENESIS_PLATFORM_JS_LM_' + key, value);
const modal = ui.modal;

const escapeHTML = (value) => {
    let node = document.createElement('div');
    node.textContent = value == null ? '' : String(value);
    return node.innerHTML;
};

const range = (from, to) => Array.from({ length: to - from + 1 }, (value, index) => String(from + index));

const options = (list, selected) => list.map((option) => {
    let value = Array.isArray(option) ? option[0] : option,
        label = Array.isArray(option) ? option[1] : option;
    return '<option value="' + escapeHTML(value) + '"' + (String(selected) === String(value) ? ' selected' : '') + '>' + escapeHTML(label) + '</option>';
}).join('');

const clean = (object) => {
    Object.keys(object || {}).forEach((key) => {
        if (object[key] === '' || object[key] == null) { delete object[key]; }
    });
    return object && Object.keys(object).length ? object : null;
};

const breakpointLabel = (breakpoint) => t('BREAKPOINT_' + breakpoint.toUpperCase());

/** The current width choice of a column at a breakpoint: "", "1".."12", "auto" or "fill". */
export const widthOf = (attributes, breakpoint) => {
    let sizing = attributes.sizing && attributes.sizing[breakpoint];
    if (sizing === 'auto' || sizing === 'fill') { return sizing; }
    let span = attributes.columns && attributes.columns[breakpoint];
    return span ? String(span) : '';
};

/** Applies the column dialog values to the attributes of a column. */
export const applyColumnValues = (attributes, values) => {
    let columns = Object.assign({}, attributes.columns || {}),
        sizing = {}, offset = {}, order = {};

    S.BREAKPOINTS.forEach((breakpoint) => {
        let width = values['width-' + breakpoint] || '';
        if (width === 'auto' || width === 'fill') {
            sizing[breakpoint] = width;
            if (breakpoint !== 'xs') { delete columns[breakpoint]; }
        } else if (width) {
            columns[breakpoint] = Math.max(1, Math.min(12, parseInt(width, 10)));
        } else if (breakpoint !== 'xs') {
            delete columns[breakpoint];
        }
        if (values['offset-' + breakpoint] !== undefined && values['offset-' + breakpoint] !== '') { offset[breakpoint] = parseInt(values['offset-' + breakpoint], 10); }
        if (values['order-' + breakpoint]) {
            let value = values['order-' + breakpoint];
            order[breakpoint] = value === 'first' || value === 'last' ? value : parseInt(value, 10);
        }
    });

    if (!columns.xs) { columns.xs = 12; }
    attributes.columns = columns;
    ['sizing', 'offset', 'order'].forEach((key) => {
        let value = clean({ sizing: sizing, offset: offset, order: order }[key]);
        if (value) { attributes[key] = value; } else { delete attributes[key]; }
    });
    if (values.align) { attributes.align = values.align; } else { delete attributes.align; }
    return attributes;
};

export const openColumnSettings = (editor, block) => {
    let ops = editor.operations,
        mapped = ops.mapped(block);
    if (!mapped || S.typeOf(block) !== 'block') { return; }

    let attributes = JSON.parse(JSON.stringify(mapped.getAttributes() || {})),
        widths = [['', t('INHERIT')]].concat(range(1, 12).map((span) => [span, t('SPAN_X', span)]), [['auto', t('WIDTH_AUTO')], ['fill', t('WIDTH_FILL')]]),
        offsets = [['', t('INHERIT')]].concat(range(0, 11).map((value) => [value, value === '0' ? t('NONE') : value])),
        orders = [['', t('INHERIT')], ['first', t('ORDER_FIRST')], ['last', t('ORDER_LAST')]].concat(range(0, 5)),
        aligns = [['', t('DEFAULT')], ['start', t('ALIGN_TOP')], ['center', t('ALIGN_MIDDLE')], ['end', t('ALIGN_BOTTOM')], ['stretch', t('ALIGN_STRETCH')], ['baseline', t('ALIGN_BASELINE')]];

    let rows = S.BREAKPOINTS.map((breakpoint) => {
        let label = breakpointLabel(breakpoint),
            widthList = breakpoint === 'xs' ? widths.slice(1) : widths;
        return '<tr><th scope="row">' + escapeHTML(label) + '</th>' +
            '<td><select name="width-' + breakpoint + '" aria-label="' + escapeHTML(t('WIDTH') + ' — ' + label) + '">' + options(widthList, widthOf(attributes, breakpoint) || (breakpoint === 'xs' ? '12' : '')) + '</select></td>' +
            '<td><select name="offset-' + breakpoint + '" aria-label="' + escapeHTML(t('OFFSET') + ' — ' + label) + '">' + options(offsets, attributes.offset && attributes.offset[breakpoint] !== undefined ? attributes.offset[breakpoint] : '') + '</select></td>' +
            '<td><select name="order-' + breakpoint + '" aria-label="' + escapeHTML(t('ORDER') + ' — ' + label) + '">' + options(orders, attributes.order && attributes.order[breakpoint] !== undefined ? attributes.order[breakpoint] : '') + '</select></td></tr>';
    }).join('');

    modal.open({
        content: '<form class="lm-layout-settings" novalidate>' +
            '<h3>' + escapeHTML(t('COLUMN_SETTINGS_TITLE', ops.title(block))) + '</h3>' +
            '<p class="lm-layout-settings-help">' + escapeHTML(t('COLUMN_SETTINGS_HELP')) + '</p>' +
            '<table class="lm-layout-settings-table"><thead><tr><th scope="col">' + escapeHTML(t('BREAKPOINT')) + '</th><th scope="col">' + escapeHTML(t('WIDTH')) +
            '</th><th scope="col">' + escapeHTML(t('OFFSET')) + '</th><th scope="col">' + escapeHTML(t('ORDER')) + '</th></tr></thead><tbody>' + rows + '</tbody></table>' +
            '<div class="lm-layout-settings-field"><label for="lm-column-align">' + escapeHTML(t('VERTICAL_ALIGNMENT')) + '</label>' +
            '<select id="lm-column-align" name="align">' + options(aligns, attributes.align || '') + '</select></div>' +
            '<p class="lm-layout-settings-note">' + escapeHTML(t('ORDER_NOTE')) + '</p>' +
            '<div class="lm-layout-settings-actions"><button type="button" class="button" data-lm-settings-cancel>' + escapeHTML(t('CANCEL')) + '</button>' +
            '<button type="submit" class="button button-primary">' + escapeHTML(t('APPLY')) + '</button></div></form>',
        className: 'genesis-dialog-theme-default lm-layout-settings-modal',
        afterOpen: function(content) {
            let form = (content[0] || content).querySelector('form');
            form.querySelector('[data-lm-settings-cancel]').addEventListener('click', () => modal.close());
            form.addEventListener('submit', (event) => {
                event.preventDefault();
                let values = {};
                Array.from(form.elements).forEach((element) => { if (element.name) { values[element.name] = element.value; } });
                modal.close();
                ops.update(block, t('COLUMN_SETTINGS_APPLIED', ops.title(block)), function(target) {
                    let next = applyColumnValues(JSON.parse(JSON.stringify(target.getAttributes() || {})), values);
                    target.setAttributes(next);
                    target.applyColumnClasses();
                });
                setTimeout(() => editor.focusElement(S.subjectOf(block)), 0);
            });
            form.querySelector('select').focus();
        }
    });
};

/** Applies the row dialog values to the attributes of a row. */
export const applyRowValues = (attributes, values, gridId) => {
    let id = (values.id || '').trim().replace(/^#/, ''),
        classes = (values.class || '').trim().replace(/\s+/g, ' ');
    if (id && id !== gridId) { attributes.id = id; } else { delete attributes.id; }
    if (classes) { attributes.class = classes; } else { delete attributes.class; }
    let gutter = clean({ x: values['gutter-x'], y: values['gutter-y'] });
    if (gutter) {
        Object.keys(gutter).forEach((key) => { gutter[key] = parseInt(gutter[key], 10); });
        attributes.gutter = gutter;
    } else { delete attributes.gutter; }
    ['justify', 'align'].forEach((key) => { if (values[key]) { attributes[key] = values[key]; } else { delete attributes[key]; } });
    return attributes;
};

export const openRowSettings = (editor, grid) => {
    let ops = editor.operations,
        mapped = ops.mapped(grid);
    if (!mapped || S.typeOf(grid) !== 'grid') { return; }

    let attributes = mapped.getAttributes() || {},
        gridId = S.idOf(grid),
        gutters = [['', t('DEFAULT')]].concat(range(0, 5)),
        justify = [['', t('DEFAULT')], ['start', t('JUSTIFY_START')], ['center', t('JUSTIFY_CENTER')], ['end', t('JUSTIFY_END')], ['between', t('JUSTIFY_BETWEEN')], ['around', t('JUSTIFY_AROUND')], ['evenly', t('JUSTIFY_EVENLY')]],
        aligns = [['', t('DEFAULT')], ['start', t('ALIGN_TOP')], ['center', t('ALIGN_MIDDLE')], ['end', t('ALIGN_BOTTOM')], ['stretch', t('ALIGN_STRETCH')], ['baseline', t('ALIGN_BASELINE')]],
        cssClass = Array.isArray(attributes.class) ? attributes.class.join(' ') : (attributes.class || ''),
        cssId = attributes.id && attributes.id !== gridId ? attributes.id : '',
        gutter = attributes.gutter || {},
        field = (name, label, control) => '<div class="lm-layout-settings-field"><label for="lm-row-' + name + '">' + escapeHTML(label) + '</label>' + control + '</div>';

    modal.open({
        content: '<form class="lm-layout-settings" novalidate>' +
            '<h3>' + escapeHTML(t('ROW_SETTINGS_TITLE', ops.title(grid))) + '</h3>' +
            field('id', t('CSS_ID'), '<input type="text" id="lm-row-id" name="id" value="' + escapeHTML(cssId) + '" autocomplete="off" spellcheck="false">') +
            field('class', t('CSS_CLASSES'), '<input type="text" id="lm-row-class" name="class" value="' + escapeHTML(cssClass) + '" autocomplete="off" spellcheck="false">') +
            '<fieldset class="lm-layout-settings-group"><legend>' + escapeHTML(t('GUTTERS')) + '</legend>' +
                field('gutter-x', t('GUTTER_HORIZONTAL'), '<select id="lm-row-gutter-x" name="gutter-x">' + options(gutters, gutter.x !== undefined ? gutter.x : '') + '</select>') +
                field('gutter-y', t('GUTTER_VERTICAL'), '<select id="lm-row-gutter-y" name="gutter-y">' + options(gutters, gutter.y !== undefined ? gutter.y : '') + '</select>') +
            '</fieldset>' +
            '<fieldset class="lm-layout-settings-group"><legend>' + escapeHTML(t('ALIGNMENT')) + '</legend>' +
                field('justify', t('HORIZONTAL_ALIGNMENT'), '<select id="lm-row-justify" name="justify">' + options(justify, attributes.justify || '') + '</select>') +
                field('align', t('VERTICAL_ALIGNMENT'), '<select id="lm-row-align" name="align">' + options(aligns, attributes.align || '') + '</select>') +
            '</fieldset>' +
            '<div class="lm-layout-settings-actions">' +
                '<button type="button" class="button lm-layout-settings-secondary" data-lm-row-columns><i class="fa fa-fw fa-columns" aria-hidden="true"></i> ' + escapeHTML(t('ROW_CHANGE_LAYOUT')) + '</button>' +
                '<button type="button" class="button" data-lm-settings-cancel>' + escapeHTML(t('CANCEL')) + '</button>' +
                '<button type="submit" class="button button-primary">' + escapeHTML(t('APPLY')) + '</button></div></form>',
        className: 'genesis-dialog-theme-default lm-layout-settings-modal',
        afterOpen: function(content) {
            let form = (content[0] || content).querySelector('form');
            form.querySelector('[data-lm-settings-cancel]').addEventListener('click', () => modal.close());
            form.querySelector('[data-lm-row-columns]').addEventListener('click', () => {
                modal.close();
                setTimeout(() => editor.changeRowLayout(grid), 0);
            });
            form.addEventListener('submit', (event) => {
                event.preventDefault();
                let values = {};
                Array.from(form.elements).forEach((element) => { if (element.name) { values[element.name] = element.value; } });
                modal.close();
                ops.update(grid, t('ROW_SETTINGS_APPLIED', ops.title(grid)), function(target) {
                    target.setAttributes(applyRowValues(JSON.parse(JSON.stringify(target.getAttributes() || {})), values, gridId));
                });
                setTimeout(() => editor.focusElement(grid), 0);
            });
            form.querySelector('input').focus();
        }
    });
};

export default { openColumnSettings, openRowSettings };
