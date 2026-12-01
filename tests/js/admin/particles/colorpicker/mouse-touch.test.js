import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import { html } from '../../../helpers.js';

// Browsers without Pointer Events: the picker listens to mouse and touch
// events instead. The event names are chosen when the module loads, so this
// file removes PointerEvent before importing it (own jsdom window per file).
const originalRect = Element.prototype.getBoundingClientRect;
const rect = (top, left, width, height) => ({ top, left, width, height, right: left + width, bottom: top + height, x: left, y: top });
const originalPointerEvent = window.PointerEvent;

beforeAll(async () => {
    Element.prototype.getBoundingClientRect = function getBoundingClientRect() {
        if (this.matches('.cp-grid, .cp-slider, .cp-opacity-slider')) return rect(0, 0, 150, 150);
        if (this.matches('.cp-picker')) return rect(parseFloat(this.style.top) || 0, parseFloat(this.style.left) || 0, 0, 0);
        return rect(0, 0, 0, 0);
    };
    delete window.PointerEvent;
    html('<div data-genesis-container><div class="g-colorpicker"><input type="text" id="color" value="#ff0000"><i></i></div><div id="outside"></div></div>');
    await import('@admin/particles/colorpicker/index.js');
});
afterAll(() => {
    Element.prototype.getBoundingClientRect = originalRect;
    window.PointerEvent = originalPointerEvent;
});

const input = () => document.getElementById('color');
const wrapper = () => document.querySelector('.cp-wrapper');
const dispatch = (element, type, props = {}) => {
    const event = new Event(type, { bubbles: true, cancelable: true });
    Object.entries(props).forEach(([key, value]) => Object.defineProperty(event, key, { value }));
    element.dispatchEvent(event);
    return event;
};

describe('particles/colorpicker with mouse and touch events', () => {
    it('opens from the icon on mousedown and picks with the mouse', () => {
        dispatch(document.querySelector('.g-colorpicker i'), 'mousedown');
        expect(wrapper().classList.contains('cp-visible')).toBe(true);

        dispatch(wrapper().querySelector('.cp-grid'), 'mousedown', { pageX: 75, pageY: 75 });
        expect(input().value).toBe('#804040');
        dispatch(document.body, 'mousemove', { pageX: 150, pageY: 0 });
        expect(input().value).toBe('#ff0000');
        dispatch(document.body, 'mouseup');
        dispatch(document.body, 'mousemove', { pageX: 0, pageY: 150 });
        expect(input().value).toBe('#ff0000');
    });

    it('picks with touch events from the first changed touch', () => {
        dispatch(wrapper().querySelector('.cp-slider'), 'touchstart', { changedTouches: [{ pageX: 10, pageY: 100 }] });
        expect(input().value).toBe('#00ff00');
        dispatch(document.body, 'touchmove', { changedTouches: [{ pageX: 10, pageY: 50 }] });
        expect(input().value).toBe('#0000ff');
        dispatch(document.body, 'touchend');
        dispatch(document.body, 'touchmove', { changedTouches: [{ pageX: 10, pageY: 0 }] });
        expect(input().value).toBe('#0000ff');
    });

    it('hides on a touch outside the picker', () => {
        dispatch(document.getElementById('outside'), 'touchstart');
        expect(wrapper().classList.contains('cp-visible')).toBe(false);
    });
});
