import { describe, expect, it, vi } from 'vitest';
import request from '@admin/utils/request.js';
import { flush, formBody, jsonResponse, mockFetch, textResponse } from '../../helpers.js';

const send = (instance) => new Promise((resolve) => instance.send((error, response) => resolve({ error, response })));

describe('utils/request', () => {
    it('defaults to POST with form-encoded nested data and same-origin credentials', async () => {
        const fetchMock = mockFetch(() => ({ success: true, html: 'ok' }));

        const { error, response } = await send(request().url('/ajax/save').data({
            title: 'Home & Away',
            settings: { enabled: 1, tags: ['a', 'b'] },
            skip: null
        }));

        expect(error).toBeNull();
        expect(fetchMock).toHaveBeenCalledTimes(1);
        const call = fetchMock.calls[0];
        expect(call.url).toBe('/ajax/save');
        expect(call.method).toBe('POST');
        expect(call.credentials).toBe('same-origin');
        expect(call.headers['Content-Type']).toBe('application/x-www-form-urlencoded');
        expect(formBody(call.body)).toEqual({
            title: 'Home & Away',
            'settings[enabled]': '1',
            'settings[tags][0]': 'a',
            'settings[tags][1]': 'b'
        });
        expect(response.ok).toBe(true);
        expect(response.body).toEqual({ success: true, html: 'ok' });
        expect(response.header['Content-Type']).toBe('application/json');
    });

    it('appends data to the query string for GET and sends no body', async () => {
        const fetchMock = mockFetch(() => ({ success: true }));

        await new Promise((resolve) => request('get', '/ajax/list?page=2', { q: 'x y' }, resolve));

        expect(fetchMock.calls[0].url).toBe('/ajax/list?page=2&q=x+y');
        expect(fetchMock.calls[0].method).toBe('GET');
        expect(fetchMock.mock.calls[0][1]).not.toHaveProperty('body');
    });

    it('sends a request without a URL to the current page, like a form without action (regression)', async () => {
        const fetchMock = mockFetch(() => ({ success: true }));

        await send(request('post', undefined, { a: 1 }));
        await new Promise((resolve) => request('get', null, { q: 'x' }, resolve));

        // fetch(undefined) used to request the relative URL "undefined".
        expect(fetchMock.calls.map((call) => call.url)).toEqual(['', '?q=x']);
    });

    it('serialises JSON when the content type asks for it', async () => {
        const fetchMock = mockFetch(() => ({ success: true }));
        const instance = request().method('put').url('/ajax/json')
            .header('Content-Type', 'application/json; charset=utf-8')
            .data({ layout: [{ id: 'a' }] });

        await send(instance);

        expect(fetchMock.calls[0].method).toBe('PUT');
        expect(JSON.parse(fetchMock.calls[0].body)).toEqual({ layout: [{ id: 'a' }] });
    });

    it('passes pre-encoded string bodies through untouched', async () => {
        const fetchMock = mockFetch(() => ({ success: true }));

        await new Promise((resolve) => request('/ajax/particle', 'a=1&b=%20', resolve));

        expect(fetchMock.calls[0].method).toBe('POST');
        expect(fetchMock.calls[0].body).toBe('a=1&b=%20');
    });

    it('reports HTTP errors with the parsed body and status flags', async () => {
        mockFetch(() => jsonResponse({ success: false, message: 'Nope' }, 404));

        const { error, response } = await new Promise((resolve) =>
            request.post('/ajax/missing', {}, (err, res) => resolve({ error: err, response: res })));

        expect(error).toBeInstanceOf(Error);
        expect(error.message).toBe('POST /ajax/missing 404');
        expect(response.notFound).toBe(true);
        expect(response.clientError).toBe(true);
        expect(response.error).toBe(true);
        expect(response.ok).toBe(false);
        expect(response.body.message).toBe('Nope');
    });

    it('flags server errors and keeps non-JSON bodies as text', async () => {
        mockFetch(() => textResponse('<p>Fatal</p>', 500));

        const { error, response } = await send(request('post', '/ajax/x'));

        expect(error.message).toBe('POST /ajax/x 500');
        expect(response.serverError).toBe(true);
        expect(response.body).toBe('<p>Fatal</p>');
    });

    it('falls back to the raw text when a JSON response cannot be parsed', async () => {
        mockFetch(() => new Response('{broken', { status: 200, headers: { 'content-type': 'application/json' } }));

        const { response } = await send(request('post', '/ajax/x'));

        expect(response.body).toBe('{broken');
    });

    it('treats empty and 204 responses as no content', async () => {
        mockFetch(() => new Response(null, { status: 204, headers: { 'content-type': 'application/json' } }));

        const { error, response } = await send(request('post', '/ajax/x'));

        expect(error).toBeNull();
        expect(response.noContent).toBe(true);
        expect(response.body).toBe('');
    });

    it('turns network failures into an error response the UI can render', async () => {
        mockFetch(() => { throw new TypeError('Failed to fetch'); });
        const instance = request('post', '/ajax/offline');
        const onError = vi.fn();
        const onLoadEnd = vi.fn();
        instance.on('error', onError).on('loadend', onLoadEnd);

        const { error, response } = await send(instance);
        await flush();

        expect(error.message).toBe('Failed to fetch');
        expect(response).toEqual({
            body: { success: false, message: 'Failed to fetch' },
            error: true,
            ok: false,
            status: 0
        });
        expect(onError).toHaveBeenCalledTimes(1);
        expect(onLoadEnd).toHaveBeenCalledTimes(1);
        expect(instance.running()).toBe(false);
    });

    it('aborts a running request when it is sent again and emits abort', async () => {
        const fetchMock = mockFetch((url, options) => new Promise((resolve, reject) => {
            options.signal.addEventListener('abort', () => reject(new DOMException('aborted', 'AbortError')));
            if (url.endsWith('second')) resolve(jsonResponse({ success: true }));
        }));
        const instance = request().url('/ajax/first');
        const onAbort = vi.fn();
        instance.on('abort', onAbort);

        const first = vi.fn();
        instance.send(first);
        expect(instance.running()).toBe(true);
        const firstSignal = fetchMock.calls[0].signal;

        instance.url('/ajax/second');
        const second = await send(instance);
        await flush();

        expect(firstSignal.aborted).toBe(true);
        expect(onAbort).toHaveBeenCalledTimes(1);
        expect(first).toHaveBeenCalledWith(expect.objectContaining({ name: 'AbortError' }), expect.objectContaining({ status: 0 }));
        expect(second.error).toBeNull();
        expect(second.response.body).toEqual({ success: true });
    });

    it('emits load before invoking the callback and supports removing listeners', async () => {
        mockFetch(() => ({ success: true }));
        const order = [];
        const removed = vi.fn();
        const instance = request('post', '/ajax/x');
        instance.on('load', () => order.push('load')).on('load', removed).off('load', removed);

        await new Promise((resolve) => instance.send(() => { order.push('callback'); resolve(); }));

        expect(order).toEqual(['load', 'callback']);
        expect(removed).not.toHaveBeenCalled();
    });

    it('exposes chainable accessors and header management', () => {
        const instance = request();
        expect(instance.header('Content-Type')).toBe('application/x-www-form-urlencoded');

        instance.header({ 'X-Token': 'abc', Accept: 'application/json' }).header('Content-Type', null);
        instance.user('admin').password('secret').method('patch');

        expect(instance.header()).toEqual({ 'X-Token': 'abc', Accept: 'application/json' });
        expect(instance.user()).toBe('admin');
        expect(instance.password()).toBe('secret');
        expect(instance.method()).toBe('PATCH');
        expect(instance.data()).toBeUndefined();
        expect(instance.url()).toBeUndefined();
    });

    it('sends credentials when a user is configured', async () => {
        const fetchMock = mockFetch(() => ({ success: true }));
        await send(request('post', '/ajax/x').user('admin'));
        expect(fetchMock.calls[0].credentials).toBe('include');
    });

    it('does not send when no callback is given', () => {
        const fetchMock = mockFetch();
        const instance = request('post', '/ajax/x', { a: 1 });
        expect(fetchMock).not.toHaveBeenCalled();
        expect(instance.data()).toEqual({ a: 1 });
        expect(instance.method()).toBe('POST');
    });

    it('provides helpers for every HTTP verb', async () => {
        const fetchMock = mockFetch(() => ({ success: true }));
        for (const verb of ['get', 'post', 'put', 'delete', 'head', 'patch', 'options']) {
            await new Promise((resolve) => request[verb](`/ajax/${verb}`, resolve));
        }
        expect(fetchMock.calls.map((call) => call.method)).toEqual(['GET', 'POST', 'PUT', 'DELETE', 'HEAD', 'PATCH', 'OPTIONS']);
    });

    it('computes response status helpers', () => {
        const { Response: GenesisResponse } = request;
        const accepted = new GenesisResponse('x', 202, new Headers());
        expect(accepted.accepted).toBe(true);
        expect(accepted.ok).toBe(true);

        const badRequest = new GenesisResponse('x', 400, new Headers());
        expect(badRequest.badRequest).toBe(true);

        const unauthorized = new GenesisResponse('x', 401, new Headers());
        expect(unauthorized.unauthorized).toBe(true);

        const notAcceptable = new GenesisResponse('x', 406, new Headers());
        expect(notAcceptable.notAcceptable).toBe(true);

        const info = new GenesisResponse('x', 101, new Headers());
        expect(info.info).toBe(true);
    });
});
