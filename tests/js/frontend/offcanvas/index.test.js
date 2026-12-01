import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flush, html } from '../../helpers.js';

let Offcanvas;

beforeEach(async () => {
    vi.resetModules();
    html('');
    await import('@frontend/main.js');
    Offcanvas = (await import('@frontend/offcanvas/index.js')).default;
});

const page = (body) => html(`
    <button class="toggler" data-bs-toggle="offcanvas" data-bs-target="#g-offcanvas">Menu</button>
    <div id="g-offcanvas" class="offcanvas"><div class="offcanvas-body">${body}</div></div>
`);

describe('frontend Offcanvas', () => {
    it('is unavailable without #g-offcanvas and close() is a no-op', () => {
        const offcanvas = new Offcanvas();
        expect(offcanvas.available).toBe(false);
        expect(offcanvas.close()).toBe(offcanvas);
    });

    it('hides the togglers when the off-canvas has no content', async () => {
        page('<div class="g-content hidden">ignored</div>');
        new Offcanvas();
        await flush();
        expect(document.querySelector('.toggler').classList.contains('g-offcanvas-hide')).toBe(true);
    });

    it('keeps the togglers when the off-canvas holds a menu', async () => {
        page('<div class="g-mobilemenu-wrap"><div class="col"><div id="g-mobilemenu-container"><ul><li class="g-menu-item">Home</li></ul></div></div></div>');
        new Offcanvas();
        await flush();
        expect(document.querySelector('.toggler').classList.contains('g-offcanvas-hide')).toBe(false);
        expect(document.querySelector('.col').classList.contains('hidden')).toBe(false);
    });

    it('hides the column that wraps an empty mobile-menu container', async () => {
        page('<div class="row"><div class="col"><div id="g-mobilemenu-container"></div></div></div>');
        new Offcanvas();
        await flush();
        expect(document.querySelector('.col').classList.contains('hidden')).toBe(true);
    });

    it('hides the togglers when the only content is an empty mobile-menu container inside a row (regression)', async () => {
        // The row around the empty container used to count as content.
        page('<div class="g-grid"><div class="col"><div class="g-content">\n<div id="g-mobilemenu-container"></div>\n</div></div></div>');
        new Offcanvas();
        await flush();
        expect(document.querySelector('.toggler').classList.contains('g-offcanvas-hide')).toBe(true);
        expect(document.querySelector('.col').classList.contains('hidden')).toBe(true);
    });

    it('keeps the togglers for content next to an empty mobile-menu container in the same row', async () => {
        page('<div class="g-grid"><div class="col"><div id="g-mobilemenu-container"></div></div><div class="col"><p>Login</p></div></div>');
        new Offcanvas();
        await flush();
        expect(document.querySelector('.toggler').classList.contains('g-offcanvas-hide')).toBe(false);
    });

    it('keeps the togglers for text next to an empty mobile-menu container', async () => {
        page('<div class="g-grid">Follow us<div id="g-mobilemenu-container"></div></div>');
        new Offcanvas();
        await flush();
        expect(document.querySelector('.toggler').classList.contains('g-offcanvas-hide')).toBe(false);
    });

    it('re-checks the togglers when content is added to an empty off-canvas', async () => {
        page('<div id="g-mobilemenu-container"></div>');
        new Offcanvas();
        await flush();
        const toggler = document.querySelector('.toggler');
        expect(toggler.classList.contains('g-offcanvas-hide')).toBe(true);

        const other = document.createElement('div');
        other.textContent = 'Login';
        document.querySelector('.offcanvas-body').append(other);
        await flush();
        expect(toggler.classList.contains('g-offcanvas-hide')).toBe(false);
    });

    it('closes through the Bootstrap Offcanvas API', () => {
        page('<p>Content</p>');
        const hide = vi.spyOn(window.bootstrap.Offcanvas.prototype, 'hide');
        const offcanvas = new Offcanvas();
        expect(offcanvas.close()).toBe(offcanvas);
        expect(hide).toHaveBeenCalledTimes(1);
        expect(hide.mock.contexts[0]._element).toBe(document.querySelector('#g-offcanvas'));
    });
});
