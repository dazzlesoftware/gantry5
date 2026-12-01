import { afterEach, describe, expect, it, vi } from 'vitest';
import dom from '@admin/utils/dom-effects.js';
import { html, installAnimate } from '../../helpers.js';

describe('utils/dom-effects', () => {
    let animate;
    afterEach(() => { if (animate) animate.uninstall(); animate = null; });

    it('applies styles, adding px to unit-bearing numbers only', () => {
        html('<div id="box"></div>');
        const box = dom('#box');
        box.style({ width: 120, opacity: 0.5, zIndex: 3, left: '10%' }).style('height', 40);
        const style = document.querySelector('#box').style;
        expect(style.width).toBe('120px');
        expect(style.height).toBe('40px');
        expect(style.opacity).toBe('0.5');
        expect(style.zIndex).toBe('3');
        expect(style.left).toBe('10%');
    });

    it('hides and shows', () => {
        html('<div id="box"></div>');
        dom('#box').hide();
        expect(document.querySelector('#box').style.display).toBe('none');
        dom('#box').show('flex');
        expect(document.querySelector('#box').style.display).toBe('flex');
        dom('#box').show();
        expect(document.querySelector('#box').style.display).toBe('inherit');
    });

    it('applies the final animation state immediately without Web Animations', () => {
        html('<div id="a"></div><div id="b"></div>');
        const callback = vi.fn();
        dom('#a, #b').animate({ opacity: 0, height: 10 }, { duration: '150ms', callback });
        expect(document.querySelector('#a').style.opacity).toBe('0');
        expect(document.querySelector('#b').style.height).toBe('10px');
        expect(callback).toHaveBeenCalledTimes(1);
    });

    it('animates with element.animate and calls back once every element finished', () => {
        animate = installAnimate();
        html('<div id="a"></div><div id="b"></div>');
        const callback = vi.fn();
        dom('#a, #b').animate({ opacity: 0 }, { duration: '0.2s', easing: 'linear', callback });

        expect(animate.animations).toHaveLength(2);
        expect(animate.animations[0].options).toEqual({ duration: 200, easing: 'linear', fill: 'forwards' });
        expect(animate.animations[0].keyframes[1]).toEqual({ opacity: '0' });
        animate.animations[0].finish();
        expect(callback).not.toHaveBeenCalled();
        animate.animations[1].finish();
        expect(callback).toHaveBeenCalledTimes(1);
        expect(document.querySelector('#b').style.opacity).toBe('0');
    });

    it('skips animation when the user prefers reduced motion', () => {
        animate = installAnimate();
        window.__setMediaMatches(true);
        html('<div id="a"></div>');
        dom('#a').animate({ opacity: 0 }, '500ms');
        expect(animate.animations).toHaveLength(0);
        expect(document.querySelector('#a').style.opacity).toBe('0');
    });

    it('computes styles and reads a single property', () => {
        html('<div id="a" style="display: inline-block; color: red"></div>');
        expect(dom('#a').compute('display')).toBe('inline-block');
        expect(dom('#a').compute().color).toBe('rgb(255, 0, 0)');
    });

    it('shows and hides button indicators', () => {
        html('<button id="save">Save</button>');
        dom('#save').showIndicator();
        const button = document.querySelector('#save');
        expect(button.querySelector('i').className).toBe('fa fa-fw fa-spin-fast fa-spinner');
        dom('#save').hideIndicator();
        expect(button.querySelector('i')).toBeNull();
        expect(button.textContent).toBe('Save');
    });

    it('finds adjacent and matching siblings', () => {
        html('<ul><li id="a" class="x"></li><li id="b"></li><li id="c" class="x"></li><li id="d" class="x"></li></ul>');
        expect(dom('#b').sibling('.x').map((node) => node.id)).toEqual(['a', 'c']);
        expect(dom('#a').siblings('.x').map((node) => node.id)).toEqual(['c', 'd']);
        expect(dom('#a').siblings('.missing')).toBeNull();
        const detached = document.createElement('li');
        expect(dom(detached).siblings()).toBeNull();
    });

    it('measures the natural size and restores the inline style', () => {
        html('<div id="panel" style="height: 0px; color: blue"></div>');
        const panel = dom('#panel');
        const size = panel.getRealSize();
        expect(size).toEqual({ width: expect.any(Number), height: expect.any(Number) });
        const style = document.querySelector('#panel').style;
        expect(style.height).toBe('0px');
        expect(style.color).toBe('blue');
        expect(style.position).toBe('');
        expect(style.top).toBe('');
    });

    it('slides up and back down, toggling aria-hidden and visibility', () => {
        html('<div id="panel" style="color: blue">content</div>');
        const panel = dom('#panel');
        const up = vi.fn();
        panel.slideUp(up);
        const node = document.querySelector('#panel');
        expect(up).toHaveBeenCalledTimes(1);
        expect(node.style.visibility).toBe('hidden');
        expect(node.getAttribute('aria-hidden')).toBe('true');
        expect(node.style.height).toBe('0px');
        expect(node.gSlideCollapsed).toBe(true);

        const upAgain = vi.fn();
        panel.slideUp(upAgain);
        expect(upAgain).toHaveBeenCalledTimes(1);

        const down = vi.fn();
        panel.slideDown(down);
        expect(down).toHaveBeenCalledTimes(1);
        expect(node.gSlideCollapsed).toBe(false);
        expect(node.getAttribute('style')).toBe('color: blue');

        const downAgain = vi.fn();
        panel.slideDown(downAgain);
        expect(downAgain).toHaveBeenCalledTimes(1);
    });

    it('creates or updates a progress indicator per node', () => {
        html('<div><span id="target"></span></div>');
        const target = dom('#target');
        target.progresser({ value: 0.5, animation: false });
        const instance = document.querySelector('#target').ProgresserInstance;
        expect(instance.options.value).toBe(0.5);
        expect(document.querySelector('canvas')).not.toBeNull();
        target.progresser({ value: 1, animation: false });
        expect(document.querySelector('#target').ProgresserInstance).toBe(instance);
        expect(instance.options.value).toBe(1);
        expect(document.querySelectorAll('canvas')).toHaveLength(1);
    });
    it('keeps the slide state on the element across dom() wrappers', () => {
        // Regression: the collapsed state and the original style were stored on the
        // dom() wrapper, and every dom() call returns a new wrapper.
        html('<div id="panel" style="color: blue">content</div>');
        const node = document.querySelector('#panel');
        dom('#panel').slideUp();
        expect(node.style.visibility).toBe('hidden');

        const again = vi.fn();
        dom('#panel').slideUp(again);
        expect(again).toHaveBeenCalledTimes(1);

        dom('#panel').slideDown();
        expect(node.getAttribute('style')).toBe('color: blue');
        expect(node.getAttribute('aria-hidden')).toBe('false');
    });

    it('toggles between collapsed and expanded', () => {
        html('<div id="panel" style="color: blue">content</div>');
        const node = document.querySelector('#panel');
        // jsdom has no layout: report a natural height so the panel counts as open.
        node.getBoundingClientRect = () => ({ height: 40 });
        const compute = vi.spyOn(window, 'getComputedStyle').mockImplementation((element) => ({
            height: element.style.height === '0px' ? '0px' : '40px', width: '100px', getPropertyValue: () => ''
        }));
        dom('#panel').slideToggle();
        expect(node.gSlideCollapsed).toBe(true);
        dom('#panel').slideToggle();
        expect(node.gSlideCollapsed).toBe(false);
        expect(node.style.color).toBe('blue');
        expect(node.style.height).toBe('');
        compute.mockRestore();
    });

    it('uses a named duration without a completion callback', () => {
        html('<div id="panel">content</div>');
        const node = document.querySelector('#panel');
        dom('#panel').slideUp('fast');
        // Without a callback object the end state is applied, but the collapsed flag is not set.
        expect(node.style.height).toBe('0px');
        expect(node.gSlideCollapsed).toBeUndefined();
    });

    it('treats numeric and missing durations as milliseconds and defaults', () => {
        animate = installAnimate();
        html('<div id="a"></div>');
        dom('#a').animate({ opacity: 0 }, { duration: 120 });
        dom('#a').animate({ opacity: 1 });
        expect(animate.animations[0].options.duration).toBe(120);
        expect(animate.animations[1].options.duration).toBe(250);
        expect(animate.animations[1].options.easing).toBe('ease');
    });

    it('calls back at once when animating an empty collection', () => {
        html('<div id="a"></div><div id="b"></div>');
        const empty = dom('#a, #b');
        empty.length = 0;
        const callback = vi.fn();
        empty.animate({ opacity: 0 }, { callback });
        expect(callback).toHaveBeenCalledTimes(1);
        expect(document.querySelector('#a').style.opacity).toBe('');
    });

    it('returns null when computing the style of an empty collection', () => {
        html('<div id="a"></div>');
        const collection = dom('#a');
        collection[0] = undefined;
        expect(collection.compute('display')).toBeNull();
    });
});
