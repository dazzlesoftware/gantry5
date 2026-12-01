/**
 * @vitest-environment-options {"url": "http://admin.example.test/administrator/"}
 */
// A real host name is needed: utils/cookie.js scopes the cookie to the parent
// domain, which jsdom only accepts for a dotted host.
import { beforeEach, describe, expect, it } from 'vitest';
import loadFromStorage from '@admin/ui/collapse.js';
import Cookie from '@admin/utils/cookie.js';
import { click, fire, html } from '../../helpers.js';

// Same structure as platforms/common/templates/pages/configurations/settings/settings.html.twig:
// the header toggles its following ".inner-params" sibling ("~ .inner-params").
const card = (id, extra = '') => `
    <div class="card" id="card-${id}">
        <h4 data-g-collapse='{"id":"${id}","target":"~ .inner-params","collapse":"Collapse","expand":"Expand"${extra}}' data-g-collapse-id="${id}">
            <span class="g-title">${id} title</span>
            <i class="fa g-collapse"></i>
        </h4>
        <div class="inner-params" style="height: 10px">body</div>
    </div>`;

const clearCookie = () => {
    document.cookie = 'genesis-collapsed=; expires=Thu, 01 Jan 1970 00:00:00 GMT; domain=.example.test; path=/';
};

describe('ui/collapse', () => {
    beforeEach(() => {
        clearCookie();
        html(`
            <div class="g-filter-actions">
                <input data-g-collapse-filter='{"element":".card","title":"h4 .g-title"}'>
                <button data-g-collapse-all="true">collapse all</button>
                <button data-g-collapse-all="false">expand all</button>
            </div>
            <div class="cards">${card('alpha')}${card('beta')}${card('gamma', ',"store":false')}</div>`);
    });

    it('collapses through the handle, updates classes/tooltip and stores the state in a cookie', () => {
        const header = document.querySelector('#card-alpha h4');
        click(header.querySelector('.g-collapse'));

        const body = document.querySelector('#card-alpha .inner-params');
        expect(document.getElementById('card-alpha').classList.contains('g-collapsed')).toBe(true);
        expect(body.classList.contains('g-collapsed')).toBe(true);
        expect(body.hasAttribute('style')).toBe(false);
        expect(header.classList.contains('g-collapsed-main')).toBe(true);
        expect(JSON.parse(header.getAttribute('data-g-collapse')).collapsed).toBe(true);
        expect(header.querySelector('.g-collapse').dataset.tip).toBe('Expand');
        expect(Cookie.read('genesis-collapsed')).toEqual({ alpha: true });

        click(header.querySelector('.g-collapse'));
        expect(header.classList.contains('g-collapsed-main')).toBe(false);
        expect(header.querySelector('.g-collapse').dataset.tip).toBe('Collapse');
        expect(Cookie.read('genesis-collapsed')).toEqual({ alpha: false });
    });

    it('ignores clicks outside the handle', () => {
        click(document.querySelector('#card-alpha .g-title'));
        expect(document.getElementById('card-alpha').classList.contains('g-collapsed')).toBe(false);
    });

    it('does not persist cards with store:false', () => {
        click(document.querySelector('#card-gamma .g-collapse'));
        expect(document.getElementById('card-gamma').classList.contains('g-collapsed')).toBe(true);
        expect(Cookie.read('genesis-collapsed')).toBeNull();
    });

    it('restores the stored state on load', () => {
        Cookie.write('genesis-collapsed', { beta: true, missing: true });
        loadFromStorage();
        expect(document.getElementById('card-beta').classList.contains('g-collapsed')).toBe(true);
        expect(document.getElementById('card-alpha').classList.contains('g-collapsed')).toBe(false);
    });

    it('collapses and expands every card of the following container', () => {
        click(document.querySelector('[data-g-collapse-all="true"]'));
        expect(document.querySelectorAll('.card.g-collapsed')).toHaveLength(3);
        expect(Cookie.read('genesis-collapsed')).toEqual({ alpha: true, beta: true });

        click(document.querySelector('[data-g-collapse-all="false"]'));
        expect(document.querySelectorAll('.card.g-collapsed')).toHaveLength(0);
        expect(Cookie.read('genesis-collapsed')).toEqual({ alpha: false, beta: false });
    });

    it('filters cards by title prefix or word start', () => {
        const input = document.querySelector('[data-g-collapse-filter]');
        input.value = 'be';
        fire(input, 'input');
        expect(document.getElementById('card-alpha').style.display).toBe('none');
        expect(document.getElementById('card-beta').style.display).toBe('');

        input.value = 'title';
        fire(input, 'input');
        expect(document.querySelectorAll('.card[style*="none"]')).toHaveLength(0);

        input.value = 'itle';
        fire(input, 'input');
        expect(document.querySelectorAll('.card[style*="none"]')).toHaveLength(3);

        input.value = '';
        fire(input, 'input');
        expect(document.querySelectorAll('.card[style*="none"]')).toHaveLength(0);
    });
});

describe('ui/collapse target resolution', () => {
    it('resolves descendant, child and adjacent-sibling targets', () => {
        html(`
            <div class="card" id="desc"><div data-g-collapse='{"id":"d","target":".body","store":false}'><i class="g-collapse"></i><div class="body"></div></div></div>
            <div class="card" id="child"><div data-g-collapse='{"id":"c","target":"> .body","store":false}'><i class="g-collapse"></i><div class="body"></div></div></div>
            <div class="card" id="adjacent"><h4 data-g-collapse='{"id":"a","target":"+ .body","store":false}'><i class="g-collapse"></i></h4><div class="body"></div></div>`);
        ['desc', 'child', 'adjacent'].forEach((id) => {
            click(document.querySelector(`#${id} .g-collapse`));
            expect(document.querySelector(`#${id} .body`).classList.contains('g-collapsed')).toBe(true);
            expect(document.getElementById(id).classList.contains('g-collapsed')).toBe(true);
        });
    });
});

describe('ui/collapse edge cases', () => {
    const collapsed = (selector) => document.querySelector(selector).classList.contains('g-collapsed');

    it('collapses the toggle itself when no target is configured, outside of any card', () => {
        html(`<section id="panel" data-g-collapse='{"id":"self","store":false,"collapse":"Hide","expand":"Show"}'><i class="g-collapse"></i></section>`);
        click(document.querySelector('#panel .g-collapse'));
        expect(collapsed('#panel')).toBe(true);
        expect(document.getElementById('panel').classList.contains('g-collapsed-main')).toBe(true);
        expect(document.querySelector('#panel .g-collapse').dataset.tip).toBe('Show');
    });

    it('a "~" target skips non-matching siblings', () => {
        html(`<div class="card" id="c"><h4 data-g-collapse='{"id":"s","target":"~ .body","store":false}'><i class="g-collapse"></i></h4><p class="note"></p><div class="body"></div></div>`);
        click(document.querySelector('#c .g-collapse'));
        expect(collapsed('#c .body')).toBe(true);
        expect(collapsed('#c .note')).toBe(false);
    });

    it('a "+" or ">" target that matches nothing leaves the page untouched instead of throwing', () => {
        clearCookie();
        html(`<div class="card" id="c"><h4 data-g-collapse='{"id":"p","target":"+ .body"}'><i class="g-collapse"></i></h4><p class="note"></p><div class="body"></div></div>
              <div class="card" id="d"><h4 data-g-collapse='{"id":"q","target":"> .body","store":false}'><i class="g-collapse"></i></h4></div>`);
        // listener exceptions are reported on the window, not thrown by dispatchEvent
        const errors = [];
        const onError = (event) => { errors.push(event.error); event.preventDefault(); };
        window.addEventListener('error', onError);
        click(document.querySelector('#c .g-collapse'));
        click(document.querySelector('#d .g-collapse'));
        window.removeEventListener('error', onError);
        expect(errors).toEqual([]);
        expect(document.querySelectorAll('.g-collapsed, .g-collapsed-main')).toHaveLength(0);
        // nothing was toggled, so nothing is remembered
        expect(Cookie.read('genesis-collapsed')).toBeNull();
    });

    it('uses a custom handle and only reacts to clicks on it', () => {
        html(`<div class="card" id="c"><h4 data-g-collapse='{"id":"h","target":"~ .body","handle":".toggle-btn","store":false,"collapse":"Collapse","expand":"Expand"}'>
                <i class="g-collapse"></i><button class="toggle-btn"><span>v</span></button></h4><div class="body"></div></div>`);
        click(document.querySelector('#c .g-collapse'));
        expect(collapsed('#c .body')).toBe(false);
        click(document.querySelector('#c .toggle-btn span'));
        expect(collapsed('#c .body')).toBe(true);
        expect(document.querySelector('#c .toggle-btn').dataset.title).toBe('Expand');
    });

    it('without a handle the whole toggle reacts and no tooltip is written', () => {
        html(`<div class="card" id="c"><h4 data-g-collapse='{"id":"n","target":"~ .body","store":false}'><span class="label">Title</span></h4><div class="body"></div></div>`);
        click(document.querySelector('#c .label'));
        expect(collapsed('#c .body')).toBe(true);
        expect(document.querySelector('#c [data-tip]')).toBeNull();
    });

    it('restores a stored state for a toggle without configuration', () => {
        clearCookie();
        html(`<div class="card" id="c"><div data-g-collapse="" data-g-collapse-id="bare"></div></div>`);
        Cookie.write('genesis-collapsed', { bare: 1 });
        loadFromStorage();
        expect(collapsed('#c')).toBe(true);
        expect(JSON.parse(document.querySelector('[data-g-collapse-id]').getAttribute('data-g-collapse'))).toEqual({ collapsed: true });
        clearCookie();
    });

    it('collapse-all and the filter do nothing without a following container', () => {
        clearCookie();
        html(`<div class="g-filter-actions"><input data-g-collapse-filter><button data-g-collapse-all="true">all</button></div>`);
        const event = click(document.querySelector('[data-g-collapse-all]'));
        expect(event.defaultPrevented).toBe(true);
        expect(Cookie.read('genesis-collapsed')).toBeNull();

        const input = document.querySelector('[data-g-collapse-filter]');
        input.value = 'x';
        expect(() => fire(input, 'input')).not.toThrow();
    });

    it('the filter falls back to .card / "h4 .g-title" and hides cards without a title', () => {
        html(`<div class="g-filter-actions"><input data-g-collapse-filter></div>
              <div><div class="card" id="a"><h4><span class="g-title">Alpha</span></h4></div><div class="card" id="u"><p>untitled</p></div></div>`);
        const input = document.querySelector('[data-g-collapse-filter]');
        input.value = 'al';
        fire(input, 'input');
        expect(document.getElementById('a').style.display).toBe('');
        expect(document.getElementById('u').style.display).toBe('none');
    });
});
