import { beforeEach, describe, expect, it, vi } from 'vitest';
import tips from '@admin/ui/tooltips.js';
import { html } from '../../helpers.js';

const rect = (left, top, width, height) => ({ left, top, width, height, right: left + width, bottom: top + height, x: left, y: top });

const tipFor = (target) => tips.get(target).element;

describe('ui/tooltips', () => {
    beforeEach(() => {
        html('<button id="t" data-tip="Hello &lt;b&gt;world&lt;/b&gt;" data-tip-place="bottom">x</button><span id="plain">no tip</span>');
        window.innerWidth = 1024;
        window.innerHeight = 768;
    });

    it('shows a tooltip on mouseover and hides it on mouseout', () => {
        vi.useFakeTimers();
        const target = document.getElementById('t');
        target.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }));

        const tip = tipFor(target);
        expect(tip.isConnected).toBe(true);
        expect(tip.getAttribute('role')).toBe('tooltip');
        expect(tip.className).toBe('g-tips g-fade bottom');
        expect(tip.style.display).toBe('block');
        // data-tip is HTML by design (inheritance tips contain <strong>)
        expect(tip.querySelector("b").textContent).toBe("world");
        vi.advanceTimersByTime(20); // rAF
        expect(tip.classList.contains('g-tip-in')).toBe(true);

        target.dispatchEvent(new MouseEvent('mouseout', { bubbles: true }));
        expect(tip.classList.contains('g-tip-in')).toBe(false);
        vi.advanceTimersByTime(200);
        expect(tip.style.display).toBe('none');
    });

    it('ignores mouse moves between children of the same target', () => {
        const target = document.getElementById('t');
        target.innerHTML = '<i>icon</i>';
        tips.show(target);
        target.dispatchEvent(new MouseEvent('mouseout', { bubbles: true, relatedTarget: target.firstChild }));
        expect(tips.get(target).hidden).toBe(false);
    });

    it('shows and hides on focus for keyboard users', () => {
        const target = document.getElementById('t');
        target.dispatchEvent(new FocusEvent('focusin', { bubbles: true }));
        expect(tips.get(target).hidden).toBe(false);
        target.dispatchEvent(new FocusEvent('focusout', { bubbles: true }));
        expect(tips.get(target).hidden).toBe(true);
    });

    it('does not create tooltips for elements without data-tip', () => {
        expect(tips.get(document.getElementById('plain'))).toBeUndefined();
        expect(tips.get(null)).toBeNull();
        expect(tips.get(document.createTextNode('x'))).toBeNull();
    });

    it('does not show an empty tooltip or one whose target left the page', () => {
        const target = document.getElementById('t');
        const tooltip = tips.get(target);
        tooltip.content('');
        tooltip.show();
        expect(tooltip.hidden).toBe(true);
        tooltip.content('again');
        target.remove();
        tooltip.show();
        expect(tooltip.hidden).toBe(true);
    });

    it('accepts DOM nodes as content', () => {
        const tooltip = tips.get(document.getElementById('t'));
        const strong = document.createElement('strong');
        strong.textContent = 'node';
        tooltip.content(strong);
        expect(tooltip.element.firstChild).toBe(strong);
        tooltip.content(null);
        expect(tooltip.element.innerHTML).toBe('');
    });

    it('positions relative to the target for each placement', () => {
        const target = document.getElementById('t');
        target.getBoundingClientRect = () => rect(400, 300, 100, 20);
        const tooltip = tips.get(target);
        tooltip.element.getBoundingClientRect = () => rect(0, 0, 50, 30);

        const place = (value, data = {}) => {
            target.dataset.tipPlace = value;
            Object.assign(target.dataset, data);
            tooltip.show();
            return [parseFloat(tooltip.element.style.left), parseFloat(tooltip.element.style.top)];
        };

        // centered below, shifted by the default offset (-3)
        expect(place('bottom')).toEqual([400 + 25 - 3, 320 + 10]);
        expect(place('top')).toEqual([422, 300 - 30 - 10]);
        expect(place('right')).toEqual([510, 300 - 5 - 3]);
        expect(place('left')).toEqual([400 - 50 - 10, 292]);
        // aligned to the right edge for top-left, to the left edge for top-right
        expect(place('top-left', { tipOffset: '0' })).toEqual([450, 260]);
        expect(place('top-right', { tipOffset: '8', tipSpacing: '2' })).toEqual([408, 268]);
        expect(place('right-top', { tipOffset: '0', tipSpacing: '10' })).toEqual([510, 290]);
        expect(place('left-bottom', { tipOffset: '5' })).toEqual([340, 305]);
    });

    it('keeps the tooltip inside the viewport', () => {
        const target = document.getElementById('t');
        target.getBoundingClientRect = () => rect(1000, 0, 20, 20);
        const tooltip = tips.get(target);
        tooltip.element.getBoundingClientRect = () => rect(0, 0, 100, 30);
        target.dataset.tipPlace = 'top';
        tooltip.show();
        expect(parseFloat(tooltip.element.style.left)).toBe(1024 - 100 - 4);
        expect(parseFloat(tooltip.element.style.top)).toBe(4);
    });

    it('toggle, place, remove and destroy manage the instance', () => {
        const target = document.getElementById('t');
        tips.toggle(target);
        const tooltip = tips.get(target);
        expect(tooltip.hidden).toBe(false);
        tooltip.place();
        expect(tooltip.options.place).toBe('top');
        tips.toggle(target);
        expect(tooltip.hidden).toBe(true);
        expect(tips.add()).toBe(tips);
        expect(tips.reload()).toBe(tips);

        tips.remove(target);
        expect(tooltip.element.isConnected).toBe(false);
        expect(tooltip.target).toBeNull();
        expect(tips.get(target)).not.toBe(tooltip);
    });

    it('stops listening after destroy()', () => {
        const target = document.getElementById('t');
        tips.destroy();
        target.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }));
        expect(tips.instances.get(target)).toBeUndefined();
    });
});

describe('ui/tooltips edge cases', () => {
    beforeEach(() => {
        html('<button id="t" data-tip="Tip">x</button><span id="plain">no tip</span>');
        window.innerWidth = 1024;
        window.innerHeight = 768;
    });

    it('keeps the default placement when the target has none', () => {
        const target = document.getElementById('t');
        tips.show(target);
        expect(tipFor(target).className).toBe('g-tips g-fade top');
    });

    it('adds the type class from data-tip-type', () => {
        const target = document.getElementById('t');
        target.dataset.tipType = 'warning';
        tips.show(target);
        expect(tipFor(target).className).toBe('g-tips g-fade warning top');
    });

    it('changing the placement of a hidden tooltip does not position it', () => {
        const target = document.getElementById('t');
        const tooltip = tips.get(target);
        tooltip.place('bottom');
        expect(tooltip.options.place).toBe('bottom');
        expect(tooltip.element.style.left).toBe('');
        tooltip.position();
        expect(tooltip.element.style.top).toBe('');
    });

    it('hiding an already hidden tooltip schedules nothing', () => {
        vi.useFakeTimers();
        const tooltip = tips.get(document.getElementById('t'));
        tooltip.hide();
        expect(tooltip.hideTimer).toBeNull();
        expect(vi.getTimerCount()).toBe(0);
    });

    it('showing again before the fade-out ends keeps the tooltip visible', () => {
        vi.useFakeTimers();
        const target = document.getElementById('t');
        tips.show(target);
        tips.hide(target);
        vi.advanceTimersByTime(100);
        tips.show(target);
        vi.advanceTimersByTime(300);
        expect(tipFor(target).style.display).toBe('block');
        expect(tips.get(target).hidden).toBe(false);
    });

    it('can be positioned outside the viewport when auto-fitting is off', () => {
        const target = document.getElementById('t');
        target.getBoundingClientRect = () => rect(1000, 0, 20, 20);
        const tooltip = tips.get(target);
        tooltip.options.auto = false;
        tooltip.element.getBoundingClientRect = () => rect(0, 0, 100, 30);
        tooltip.show();
        expect(parseFloat(tooltip.element.style.left)).toBe(1000 + 10 - 50 - 3);
        expect(parseFloat(tooltip.element.style.top)).toBe(-40);
    });

    it('ignores pointer and focus events on elements without a tip or outside elements', () => {
        // the shared instance was destroyed above; a second manager listens on the document
        const manager = new tips.constructor(document);
        try {
            const plain = document.getElementById('plain');
            plain.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }));
            plain.dispatchEvent(new MouseEvent('mouseout', { bubbles: true }));
            plain.dispatchEvent(new FocusEvent('focusin', { bubbles: true }));
            plain.dispatchEvent(new FocusEvent('focusout', { bubbles: true }));
            document.dispatchEvent(new MouseEvent('mouseover'));
            expect(manager.instances.get(plain)).toBeUndefined();
            expect(document.querySelector('[role="tooltip"]')).toBeNull();

            // while a target with a tip still works through the same listeners
            const target = document.getElementById('t');
            target.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }));
            expect(manager.get(target).hidden).toBe(false);
        } finally {
            manager.destroy();
        }
    });

    it('the instance methods are no-ops for elements without a tooltip', () => {
        const plain = document.getElementById('plain');
        expect(tips.show(plain)).toBe(tips);
        expect(tips.hide(plain)).toBe(tips);
        expect(tips.toggle(plain)).toBe(tips);
        expect(tips.remove(plain)).toBe(tips);
        expect(document.querySelector('[role="tooltip"]')).toBeNull();
    });
});
