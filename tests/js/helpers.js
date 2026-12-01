// Shared helpers for the Genesis JavaScript unit tests.
import { vi } from 'vitest';

/**
 * Replace the page body markup. Listeners the modules delegated on <body>
 * survive because the <body> element itself is kept.
 */
export const html = (markup) => {
    document.body.innerHTML = markup;
    return document.body;
};

/** Let pending promise callbacks and zero-delay timers run. */
export const flush = async (rounds = 3) => {
    for (let index = 0; index < rounds; index++) {
        await new Promise((resolve) => setTimeout(resolve, 0));
    }
};

/**
 * Mock the network at the fetch() boundary. `handler(url, options)` returns
 * either a Response, a plain object (sent as JSON, status 200), or throws to
 * simulate a network failure. Every call is recorded in `calls` with the
 * decoded URL, method, headers and body.
 */
export const mockFetch = (handler = () => ({ success: true })) => {
    const calls = [];
    const fetchMock = vi.fn(async (url, options = {}) => {
        const call = {
            url: String(url),
            method: options.method || 'GET',
            headers: options.headers || {},
            body: options.body,
            credentials: options.credentials,
            signal: options.signal
        };
        calls.push(call);
        const result = await handler(call.url, options, call);
        if (result instanceof Response) return result;
        return jsonResponse(result);
    });
    vi.stubGlobal('fetch', fetchMock);
    fetchMock.calls = calls;
    return fetchMock;
};

export const jsonResponse = (body, status = 200, headers = {}) => new Response(JSON.stringify(body), {
    status,
    headers: { 'content-type': 'application/json', ...headers }
});

export const textResponse = (text, status = 200, headers = {}) => new Response(text, {
    status,
    headers: { 'content-type': 'text/html', ...headers }
});

/** Parse an application/x-www-form-urlencoded body into an object of arrays-or-strings. */
export const formBody = (body) => {
    const result = {};
    new URLSearchParams(body || '').forEach((value, key) => {
        if (Object.prototype.hasOwnProperty.call(result, key)) {
            result[key] = [].concat(result[key], value);
        } else {
            result[key] = value;
        }
    });
    return result;
};

/** Dispatch a bubbling DOM event, optionally of a given constructor, with extra properties. */
export const fire = (element, type, init = {}, EventType = Event) => {
    const event = new EventType(type, { bubbles: true, cancelable: true, ...init });
    Object.keys(init).forEach((key) => {
        if (!(key in event)) Object.defineProperty(event, key, { value: init[key] });
    });
    element.dispatchEvent(event);
    return event;
};

export const click = (element, init = {}) => fire(element, 'click', { button: 0, ...init }, MouseEvent);

/**
 * Finish the closing animation of every open Genesis modal. jsdom reports CSS
 * animation support, so ui/modal.js waits for animationend before removing
 * the dialog from the page.
 */
export const finishModalAnimations = () => {
    document.querySelectorAll('.genesis-dialog.genesis-closing').forEach((dialog) => {
        dialog.dispatchEvent(new Event('animationend'));
    });
};

/** Fake Web Animations API for modules that call element.animate() unconditionally. */
export const installAnimate = () => {
    const animations = [];
    Element.prototype.animate = function animate(keyframes, options) {
        const listeners = new Map();
        let resolveFinished;
        const animation = {
            element: this,
            keyframes,
            options,
            finished: new Promise((resolve) => { resolveFinished = resolve; }),
            addEventListener: (type, listener) => listeners.set(type, listener),
            cancel: vi.fn(),
            finish() {
                const listener = listeners.get('finish');
                if (listener) listener();
                resolveFinished(animation);
            }
        };
        animations.push(animation);
        return animation;
    };
    return {
        animations,
        finishAll: () => animations.splice(0).forEach((animation) => animation.finish()),
        uninstall: () => { delete Element.prototype.animate; }
    };
};

/** Install the Admin bootstrap container that modals, toasts and popovers attach to. */
export const adminContainer = (inner = '') => html(`<div data-genesis-container>${inner}</div>`);
