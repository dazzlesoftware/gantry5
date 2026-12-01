import { describe, expect, it, vi } from 'vitest';
import dom from '@admin/utils/dom-collection.js';
import { html } from '../../helpers.js';

const tree = () => html(`
    <div id="root" class="b a">
        <ul class="list">
            <li class="item first" data-id="1"><a href="#one">One</a></li>
            <li class="item" data-id="2"><a href="#two">Two</a><span class="note">n</span></li>
            <li class="item last" data-id="3"><a href="#three">Three</a></li>
        </ul>
        <input id="field" name="title" value="Hello" type="text">
        <input id="check" type="checkbox">
    </div>`);

describe('utils/dom-collection: construction', () => {
    it('wraps selectors, nodes, node lists and HTML strings', () => {
        tree();
        expect(dom('.item').length).toBe(3);
        expect(dom(document.querySelector('#root'))[0].id).toBe('root');
        expect(dom(document.querySelectorAll('li')).length).toBe(3);
        const created = dom('<p class="x">a</p><p>b</p>');
        expect(created.length).toBe(2);
        expect(created[0].className).toBe('x');
        expect(dom(window)[0]).toBe(window);
    });

    it('returns null for empty results and passes collections through', () => {
        tree();
        expect(dom('.nothing')).toBeNull();
        expect(dom(null)).toBeNull();
        expect(dom(undefined)).toBeNull();
        const items = dom('.item');
        expect(dom(items)).toBe(items);
    });

    it('deduplicates nodes and resolves relative selectors within a context', () => {
        tree();
        const list = document.querySelector('.list');
        expect(dom([list, list]).length).toBe(1);
        expect(dom('> li', list).length).toBe(3);
        expect(dom('a, > li', list).length).toBe(6);
    });

    it('creates a new wrapper per call (wrappers are not cached per node)', () => {
        tree();
        // Unlike prime/elements, identity comparisons between two wrappers of the
        // same node are always false; compare wrapper[0] instead. See tests/js/README.md.
        expect(dom('#root')).not.toBe(dom('#root'));
        expect(dom('#root')[0]).toBe(dom('#root')[0]);
    });

    it('iterates like an array', () => {
        tree();
        const items = dom('.item');
        expect(items.map((node) => node.getAttribute('data-id'))).toEqual(['1', '2', '3']);
        expect(items.filter((node) => node.classList.contains('last')).length).toBe(1);
        expect(items.every((node) => node.tagName === 'LI')).toBe(true);
        expect(items.some((node) => node.id === 'x')).toBe(false);
        expect(items.unlink()).toEqual(Array.from(document.querySelectorAll('.item')));
        const seen = [];
        expect(items.forEach((node) => seen.push(node))).toBe(items);
        expect(seen).toHaveLength(3);
    });

    it('can be extended with dom.implement', () => {
        tree();
        dom.implement({ countChildren() { return this[0].children.length; } });
        expect(dom('.list').countChildren()).toBe(3);
    });
});

describe('utils/dom-collection: attributes and content', () => {
    it('reads and writes properties, booleans and attributes', () => {
        tree();
        const field = dom('#field');
        expect(field.value()).toBe('Hello');
        field.value('World');
        expect(document.querySelector('#field').value).toBe('World');
        expect(field.name()).toBe('title');
        expect(field.type()).toBe('text');

        const check = dom('#check');
        expect(check.checked()).toBe(false);
        check.check();
        expect(check.checked()).toBe(true);
        check.uncheck().disable();
        expect(check.disabled()).toBe(true);
        check.enable();
        expect(document.querySelector('#check').disabled).toBe(false);
    });

    it('handles generic attributes, data attributes and removal with null', () => {
        tree();
        const root = dom('#root');
        root.attribute({ 'data-x': '1', title: 'T' });
        expect(root.attribute('data-x')).toBe('1');
        expect(root.attribute('title')).toBe('T');
        expect(root.hasAttribute('data-x')).toBe(true);
        root.attribute('data-x', null);
        expect(root.getAttribute('data-x')).toBeNull();

        root.data('lm-id', 'abc');
        expect(root.data('lm-id')).toBe('abc');
        root.data('lm-id', null);
        expect(root.data('lm-id')).toBeNull();

        expect(dom('#check').attribute('checked')).toBe(false);
        dom('#check').attribute('checked', 'yes');
        expect(document.querySelector('#check').checked).toBe(true);
        dom('#field').attribute('value', 'Set');
        expect(dom('#field').attribute('value')).toBe('Set');
    });

    it('manages classes and returns the toggled state', () => {
        tree();
        const root = dom('#root');
        expect(root.classNames()).toEqual(['a', 'b']);
        root.addClass(' c  d ').removeClass('a');
        expect(root.classNames()).toEqual(['b', 'c', 'd']);
        expect(root.hasClass('c')).toBe(true);
        expect(root.toggleClass('c')).toBe(false);
        expect(root.hasClass('c')).toBe(false);
        expect(root.toggleClass('z', true)).toBe(true);
        expect(root.hasClass('z')).toBe(true);
    });

    it('gets and sets HTML and text', () => {
        tree();
        const note = dom('.note');
        expect(note.text()).toBe('n');
        note.html('<b>bold</b>');
        expect(note.html()).toBe('<b>bold</b>');
        note.text('<i>');
        expect(note.html()).toBe('&lt;i&gt;');
        expect(note.tag()).toBe('span');
    });
});

describe('utils/dom-collection: traversal', () => {
    it('searches descendants in document order and finds the first match', () => {
        tree();
        const root = dom('#root');
        expect(root.search('a').map((node) => node.textContent)).toEqual(['One', 'Two', 'Three']);
        expect(root.find('a').text()).toBe('One');
        expect(root.find('.missing')).toBeNull();
        expect(dom('.list').search('> li').length).toBe(3);
        const note = document.querySelector('.note');
        expect(root.find(note)[0]).toBe(note);
        expect(dom('.note').find(note)).toBeNull();
    });

    it('walks siblings with optional filters', () => {
        tree();
        const second = dom('[data-id="2"]');
        expect(second.nextSibling()[0].getAttribute('data-id')).toBe('3');
        expect(second.previousSibling('.first')[0].getAttribute('data-id')).toBe('1');
        expect(second.nextSibling('.missing')).toBeNull();
        expect(dom('.first').nextSiblings().length).toBe(2);
        expect(dom('.last').previousSiblings('.item').map((n) => n.getAttribute('data-id'))).toEqual(['1', '2']);
    });

    it('lists children and first/last children by selector', () => {
        tree();
        const list = dom('.list');
        expect(list.children().length).toBe(3);
        expect(list.firstChild()[0].getAttribute('data-id')).toBe('1');
        expect(list.lastChild('.item')[0].getAttribute('data-id')).toBe('3');
        expect(list.firstChild('.missing')).toBeNull();
        expect(dom('.note').children()).toBeNull();
    });

    it('finds parents, including the :first shortcut', () => {
        tree();
        const link = dom('[data-id="2"] a');
        expect(link.parent()[0].tagName).toBe('LI');
        expect(link.parent('#root')[0].id).toBe('root');
        expect(link.parent('.missing')).toBeNull();
        expect(link.parents().map((node) => node.tagName)).toEqual(['HTML', 'BODY', 'DIV', 'UL', 'LI']);
        expect(link.parents('div, ul:first').length).toBe(1);
        expect(link.parents('div, ul:first')[0].tagName).toBe('UL');
    });

    it('matches selectors, nodes and the false sentinel', () => {
        tree();
        const first = dom('.first');
        expect(first.matches('.item')).toBe(true);
        expect(first.matches(document.querySelector('.first'))).toBe(true);
        expect(first.matches(false)).toBe(false);
        expect(first.matches()).toBe(true);
        expect(dom('#root').contains(document.querySelector('.note'))).toBe(true);
        expect(dom('.note').contains(null)).toBe(false);
    });

    it('sorts collections into document order', () => {
        tree();
        const reversed = dom([document.querySelector('.last'), document.querySelector('.first')]);
        expect(reversed.sort().map((node) => node.getAttribute('data-id'))).toEqual(['1', '3']);
    });
});

describe('utils/dom-collection: manipulation', () => {
    it('inserts nodes before, after, at the top and bottom of targets', () => {
        tree();
        const list = document.querySelector('.list');
        dom('<li id="new-top"></li>').top(list);
        dom('<li id="new-bottom"></li>').bottom('.list');
        dom('<li id="before-2"></li>').before(list.querySelector('[data-id="2"]'));
        dom('<li id="after-2"></li>').after(dom('[data-id="2"]'));
        const ids = Array.from(list.children).map((node) => node.id || node.getAttribute('data-id'));
        expect(ids).toEqual(['new-top', '1', 'before-2', '2', 'after-2', '3', 'new-bottom']);

        expect(dom('<b></b>').after(document.createElement('div'))[0].isConnected).toBe(false);
        expect(dom('<b></b>').top('.missing')[0].isConnected).toBe(false);
        dom('<li id="inserted"></li>').insert(list);
        expect(list.lastElementChild.id).toBe('inserted');
    });

    it('appends, inserts, removes and replaces children', () => {
        tree();
        const list = dom('.list');
        const extra = document.createElement('li');
        list.appendChild(dom(extra));
        expect(list[0].lastElementChild).toBe(extra);
        const head = document.createElement('li');
        list.insertBefore(head, list[0].firstElementChild);
        expect(list[0].firstElementChild).toBe(head);
        list.removeChild(head);
        expect(head.parentNode).toBeNull();
        const swap = document.createElement('li');
        list.replaceChild(swap, extra);
        expect(list[0].lastElementChild).toBe(swap);

        const replacement = dom('<li id="replacement"></li>');
        replacement.replace(swap);
        expect(list[0].lastElementChild.id).toBe('replacement');
        dom('.first').remove();
        expect(document.querySelector('.first')).toBeNull();
    });
});

describe('utils/dom-collection: events', () => {
    it('binds a handler once per event/capture and calls it with the wrapper as this', () => {
        tree();
        const root = dom('#root');
        const handler = vi.fn(function() { return this; });
        root.on('click', handler).on('click', handler);
        document.querySelector('#root').click();
        expect(handler).toHaveBeenCalledTimes(1);
        expect(handler.mock.contexts[0][0]).toBe(document.querySelector('#root'));

        root.off('click', handler);
        document.querySelector('#root').click();
        expect(handler).toHaveBeenCalledTimes(1);
    });

    it('removes all handlers of an event when no handle is given', () => {
        tree();
        const a = vi.fn();
        const b = vi.fn();
        dom('#root').on('custom', a).on('custom', b).off('custom');
        document.querySelector('#root').dispatchEvent(new Event('custom'));
        expect(a).not.toHaveBeenCalled();
        expect(b).not.toHaveBeenCalled();
    });

    it('emits to registered handlers without a native event', () => {
        tree();
        const handler = vi.fn();
        dom('#root').on('input', handler);
        dom('#root').emit('input', { target: 'x' }, 2);
        expect(handler).toHaveBeenCalledWith({ target: 'x' }, 2);
    });

    it('delegates events to matching descendants and supports direct-child selectors', () => {
        tree();
        const handler = vi.fn();
        dom('.list').delegate('click', 'a', handler);
        document.querySelector('[data-id="2"] a').click();
        expect(handler).toHaveBeenCalledTimes(1);
        expect(handler.mock.calls[0][1][0]).toBe(document.querySelector('[data-id="2"] a'));
        expect(handler.mock.contexts[0][0]).toBe(document.querySelector('.list'));

        const direct = vi.fn();
        dom('#root').delegate('click', '> ul', direct);
        document.querySelector('.note').click();
        expect(direct).toHaveBeenCalledTimes(1);
        dom('.list').delegate('click', '> li', direct);
        document.querySelector('.note').click();
        expect(direct).toHaveBeenCalledTimes(3);
    });

    it('ignores clicks outside the delegate root and can be undelegated', () => {
        tree();
        const handler = vi.fn();
        dom('.note').delegate('click', 'li', handler);
        document.querySelector('.note').click();
        expect(handler).not.toHaveBeenCalled();

        const link = vi.fn();
        const list = dom('.list');
        list.delegate('click', 'a', link).delegate('click', 'a', link);
        document.querySelector('.first a').click();
        expect(link).toHaveBeenCalledTimes(1);
        list.undelegate('click', 'a', link);
        document.querySelector('.first a').click();
        expect(link).toHaveBeenCalledTimes(1);
    });

    it('delegates text-node targets to their parent element', () => {
        tree();
        const handler = vi.fn();
        dom(document.body).delegate('custom', '.note', handler);
        document.querySelector('.note').firstChild.dispatchEvent(new Event('custom', { bubbles: true }));
        expect(handler).toHaveBeenCalledTimes(1);
    });
});

describe('utils/dom-collection: edge cases', () => {
    it('selects and deselects options and enables controls', () => {
        html('<select id="s"><option id="o1">1</option><option id="o2">2</option></select><input id="i" disabled>');
        dom('#o2').select();
        expect(document.querySelector('#s').value).toBe('2');
        dom('#o2').deselect();
        expect(document.querySelector('#o2').selected).toBe(false);
        dom('#i').enable();
        expect(document.querySelector('#i').disabled).toBe(false);
    });

    it('returns a plain array of nodes from unlink', () => {
        tree();
        const nodes = dom('.item').unlink();
        expect(nodes.map((node) => node.getAttribute('data-id'))).toEqual(['1', '2', '3']);
    });

    it('does not insert next to a detached reference or into a non-container', () => {
        tree();
        const item = dom('.item.first');
        const detached = document.createElement('div');
        item.before(detached).after(detached).bottom({});
        expect(document.querySelector('.list').firstElementChild).toBe(item[0]);
        expect(detached.childNodes).toHaveLength(0);
    });

    it('skips non-matching siblings and children when looking for one', () => {
        tree();
        expect(dom('.item.last').previousSibling('.first')[0].getAttribute('data-id')).toBe('1');
        expect(dom('.item.first').previousSibling()).toBeNull();
        expect(dom('.list').firstChild('.last')[0].getAttribute('data-id')).toBe('3');
        expect(dom('.list').lastChild('.first')[0].getAttribute('data-id')).toBe('1');
        expect(dom('.list').firstChild('.missing')).toBeNull();
        expect(dom('.list').lastChild('.missing')).toBeNull();
        expect(dom('.list').children('.missing')).toBeNull();
    });

    it('keeps other delegated handlers when one is undelegated', () => {
        tree();
        const first = vi.fn();
        const second = vi.fn();
        const root = dom('#root');
        root.delegate('click', 'a', first);
        root.delegate('click', 'a', second);
        root.undelegate('click', 'a', first);
        document.querySelector('a').click();
        expect(first).not.toHaveBeenCalled();
        expect(second).toHaveBeenCalledTimes(1);
        root.undelegate('click', 'a', second);
        document.querySelector('a').click();
        expect(second).toHaveBeenCalledTimes(1);
        // Undelegating from a node without registrations is harmless.
        expect(() => dom('.list').undelegate('click', 'a', second)).not.toThrow();
    });
});
