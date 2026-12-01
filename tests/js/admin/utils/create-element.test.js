import { describe, expect, it } from 'vitest';
import zen from '@admin/utils/create-element.js';

describe('utils/create-element', () => {
    it('creates an element from a zen expression with id, classes and attributes', () => {
        const element = zen('div#picker.cp-wrapper.cp-with-opacity[data-lm-placeholder][title="A title"][data-x=\'1\'][tabindex=0]')[0];
        expect(element.tagName).toBe('DIV');
        expect(element.id).toBe('picker');
        expect(element.className).toBe('cp-wrapper cp-with-opacity');
        expect(element.getAttribute('data-lm-placeholder')).toBe('');
        expect(element.getAttribute('title')).toBe('A title');
        expect(element.getAttribute('data-x')).toBe('1');
        expect(element.getAttribute('tabindex')).toBe('0');
    });

    it('defaults to a div and supports other tags', () => {
        expect(zen()[0].tagName).toBe('DIV');
        expect(zen('.only-class')[0].tagName).toBe('DIV');
        expect(zen('span.label')[0].outerHTML).toBe('<span class="label"></span>');
    });

    it('returns a dom collection that can be chained', () => {
        const element = zen('div.block').addClass('placeholder').data('lm-id', 'x');
        expect(element[0].outerHTML).toBe('<div class="block placeholder" data-lm-id="x"></div>');
    });

    it('creates elements in another document', () => {
        const other = document.implementation.createHTMLDocument('other');
        expect(zen('p', other)[0].ownerDocument).toBe(other);
    });

    it('is not confused by repeated calls (global regex state is reset)', () => {
        zen('div.a.b[x=1]');
        const element = zen('div.c[y=2]')[0];
        expect(element.className).toBe('c');
        expect(element.getAttribute('y')).toBe('2');
    });
});
