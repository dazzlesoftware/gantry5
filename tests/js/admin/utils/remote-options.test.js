import { describe, expect, it, vi } from 'vitest';
import remoteOptions from '@admin/utils/remote-options.js';
import { flush, html, jsonResponse, mockFetch } from '../../helpers.js';

const form = () => {
    html(`<form>
        <select name="particles[content][source]"><option value="joomla" selected>Joomla</option></select>
        <input id="field" name="particles[content][items]" value="12, 7,">
    </form>`);
    return document.querySelector('#field');
};

const remote = { view: 'content/search', params: { taxonomy: 'category' }, source: 'particles[content][source]' };

describe('utils/remote-options: remoteLoader', () => {
    it('does not search below the minimum query length', () => {
        const fetchMock = mockFetch();
        const callback = vi.fn();
        const load = remoteOptions.remoteLoader(form(), remote);
        load('a', callback);
        load('', callback);
        expect(callback).toHaveBeenCalledTimes(2);
        expect(callback).toHaveBeenCalledWith();
        expect(fetchMock).not.toHaveBeenCalled();
    });

    it('requests the remote view with params, query and content source', async () => {
        const fetchMock = mockFetch(() => ({ items: [{ value: '1', text: 'News' }] }));
        const callback = vi.fn();

        remoteOptions.remoteLoader(form(), remote)('ne', callback);
        await flush();

        const url = new URL(fetchMock.calls[0].url);
        expect(url.pathname).toBe('/administrator/index.php');
        expect(url.searchParams.get('view')).toBe('content/search');
        expect(url.searchParams.get('taxonomy')).toBe('category');
        expect(url.searchParams.get('q')).toBe('ne');
        expect(url.searchParams.get('source')).toBe('joomla');
        expect(fetchMock.calls[0].headers).toEqual({ Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' });
        expect(fetchMock.calls[0].credentials).toBe('same-origin');
        expect(callback).toHaveBeenCalledWith([{ value: '1', text: 'News' }]);
    });

    it('unwraps JsonResponse data envelopes and honours minLength', async () => {
        mockFetch(() => ({ data: [{ items: [{ value: 'x', text: 'X' }] }] }));
        const callback = vi.fn();
        remoteOptions.remoteLoader(form(), { view: 'v', minLength: 1 })('x', callback);
        await flush();
        expect(callback).toHaveBeenCalledWith([{ value: 'x', text: 'X' }]);

        mockFetch(() => ({ data: { items: [{ value: 'y' }] } }));
        const second = vi.fn();
        remoteOptions.remoteLoader(form(), { view: 'v', minLength: 1 })('y', second);
        await flush();
        expect(second).toHaveBeenCalledWith([{ value: 'y' }]);
    });

    it('keeps the field usable and logs a warning when the search fails', async () => {
        mockFetch(() => jsonResponse({}, 500));
        const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
        const callback = vi.fn();

        remoteOptions.remoteLoader(form(), remote)('news', callback);
        await flush();

        expect(callback).toHaveBeenCalledWith();
        expect(warn).toHaveBeenCalledWith('Genesis: searching options failed.', expect.objectContaining({
            message: 'Remote options request failed with status 500'
        }));
    });

    it('omits the source when the source field is absent', async () => {
        const fetchMock = mockFetch(() => ({ items: [] }));
        html('<input id="lonely">');
        remoteOptions.remoteLoader(document.querySelector('#lonely'), { view: 'v', source: 'missing' })('abc', () => {});
        await flush();
        expect(new URL(fetchMock.calls[0].url).searchParams.has('source')).toBe(false);
    });
});

describe('utils/remote-options: resolveSelected', () => {
    it('resolves the titles of the selected ids and refreshes the items', async () => {
        const fetchMock = mockFetch(() => ({ items: [{ value: '12', text: 'Twelve' }, { value: '7', text: 'Seven' }] }));
        const instance = {
            options: { 12: { value: '12', text: '12' } },
            updateOption: vi.fn(),
            addOption: vi.fn(),
            refreshItems: vi.fn()
        };

        remoteOptions.resolveSelected(form(), remote, instance);
        await flush();

        expect(new URL(fetchMock.calls[0].url).searchParams.get('ids')).toBe('12,7');
        expect(instance.updateOption).toHaveBeenCalledWith('12', { value: '12', text: 'Twelve' });
        expect(instance.addOption).toHaveBeenCalledWith({ value: '7', text: 'Seven' });
        expect(instance.refreshItems).toHaveBeenCalledTimes(1);
    });

    it('does nothing without selected values or an instance', () => {
        const fetchMock = mockFetch();
        const input = form();
        remoteOptions.resolveSelected(input, remote, null);
        input.value = ' , ';
        remoteOptions.resolveSelected(input, remote, {});
        expect(fetchMock).not.toHaveBeenCalled();
    });

    it('logs a warning when titles cannot be loaded', async () => {
        mockFetch(() => { throw new TypeError('offline'); });
        const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
        remoteOptions.resolveSelected(form(), remote, { refreshItems: vi.fn() });
        await flush();
        expect(warn).toHaveBeenCalledWith('Genesis: loading the titles of selected options failed.', expect.any(TypeError));
    });
});
