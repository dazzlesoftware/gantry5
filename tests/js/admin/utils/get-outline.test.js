import { describe, expect, it } from 'vitest';
import outline from '@admin/utils/get-outline.js';
import { html } from '../../helpers.js';

const selectizeSelector = (value, options) => {
    html('<select id="configuration-selector"><option value="native">Native</option></select>');
    const select = document.querySelector('#configuration-selector');
    select.value = '';
    select.selectizeInstance = { Options: options, getValue: () => value };
    return select;
};

describe('utils/get-outline', () => {
    it('resolves outline names from the selectize options', () => {
        selectizeSelector('default', { default: { text: '  Default Outline ' }, home: { text: 'Home' } });
        expect(outline.getOutlineNameById('default')).toBe('Default Outline');
        expect(outline.getOutlineNameById('missing')).toBe('');
        expect(outline.getOutlineNameById(null)).toBe('');
    });

    it('returns an empty name without a selector', () => {
        html('');
        expect(outline.getOutlineNameById('default')).toBe('');
    });

    it('prefers the selectize value for the current outline', () => {
        selectizeSelector(' home ', {});
        expect(outline.getCurrentOutline()).toBe('home');
    });

    it('falls back to the native select value', () => {
        html('<select id="configuration-selector"><option value="native" selected>Native</option></select>');
        expect(outline.getCurrentOutline()).toBe('native');
    });

    it('falls back to the style parameter of the page URL, then the AJAX URL', () => {
        selectizeSelector('', {});
        window.history.replaceState({}, '', '/admin?view=layout&style=fromPage');
        expect(outline.getCurrentOutline()).toBe('fromPage');

        window.history.replaceState({}, '', '/admin?view=layout');
        window.GENESIS_AJAX_CONF_URL = '/admin?view=configurations/%ajax%&style=fromAjax';
        expect(outline.getCurrentOutline()).toBe('fromAjax');
    });

    it('returns an empty string when nothing identifies the outline', () => {
        html('');
        window.history.replaceState({}, '', '/admin');
        window.GENESIS_AJAX_CONF_URL = 'http://[invalid';
        expect(outline.getCurrentOutline()).toBe('');
    });
});
