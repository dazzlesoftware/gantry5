import { describe, expect, it, vi } from 'vitest';
import domUtils from '@admin/utils/dom.js';
import { html } from '../../helpers.js';

describe('utils/dom', () => {
    it('runs ready callbacks immediately once the document is loaded', () => {
        const callback = vi.fn();
        domUtils.ready(callback);
        expect(callback).toHaveBeenCalledTimes(1);
    });

    it('defers ready callbacks until DOMContentLoaded while loading', () => {
        const state = vi.spyOn(document, 'readyState', 'get').mockReturnValue('loading');
        const callback = vi.fn();
        domUtils.ready(callback);
        expect(callback).not.toHaveBeenCalled();
        state.mockRestore();
        document.dispatchEvent(new Event('DOMContentLoaded'));
        document.dispatchEvent(new Event('DOMContentLoaded'));
        expect(callback).toHaveBeenCalledTimes(1);
    });

    it('delegates to the closest matching ancestor inside the root and can be removed', () => {
        html('<div id="root"><a class="link"><span>text</span></a></div><a class="link" id="outside"></a>');
        const root = document.querySelector('#root');
        const handler = vi.fn();
        const remove = domUtils.delegate(root, 'click', '.link', handler);

        root.querySelector('span').click();
        expect(handler).toHaveBeenCalledTimes(1);
        expect(handler.mock.calls[0][1]).toBe(root.querySelector('.link'));

        document.querySelector('#outside').click();
        expect(handler).toHaveBeenCalledTimes(1);

        remove();
        root.querySelector('span').click();
        expect(handler).toHaveBeenCalledTimes(1);
    });

    it('ignores events whose target is not an element', () => {
        const handler = vi.fn();
        domUtils.delegate(document, 'custom', '*', handler);
        document.dispatchEvent(new Event('custom'));
        expect(handler).not.toHaveBeenCalled();
    });
});
