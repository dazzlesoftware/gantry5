import { afterAll, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { fire, html } from '../../../helpers.js';

// jsdom has no layout engine. The picker maps colours to marker positions in
// 150x150 panels, so emulate exactly that geometry: panels are 150px squares
// at the origin and markers sit where their inline top/left put them.
const originalRect = Element.prototype.getBoundingClientRect;
const rect = (top, left, width, height) => ({ top, left, width, height, right: left + width, bottom: top + height, x: left, y: top });
beforeAll(() => {
    Element.prototype.getBoundingClientRect = function getBoundingClientRect() {
        if (this.matches('.cp-grid, .cp-slider, .cp-opacity-slider')) return rect(0, 0, 150, 150);
        if (this.matches('.cp-picker')) return rect(parseFloat(this.style.top) || 0, parseFloat(this.style.left) || 0, 0, 0);
        if (this.matches('input')) return rect(10, 20, 100, 30);
        return rect(0, 0, 0, 0);
    };
});
afterAll(() => { Element.prototype.getBoundingClientRect = originalRect; });

let dom;
// The picker is a page-wide singleton appended once to the container, so the
// container stays and only the field region is replaced between tests.
const page = (value = '#ff0000') => {
    if (!document.getElementById('region')) html('<div data-genesis-container><div id="region"></div></div>');
    document.getElementById('region').innerHTML = `
        <div class="g-colorpicker"><input type="text" id="color" value="${value}"><i class="picker-icon"></i></div>
        <div id="outside"></div>`;
};

beforeAll(async () => {
    page();
    // colorpicker/index.js imports utils/dom-effects.js and ui/popover.js for
    // .style(), .sibling() and .position() (see standalone.test.js).
    await import('@admin/particles/colorpicker/index.js');
    dom = (await import('@admin/utils/dom-collection.js')).default;
});

const input = () => document.getElementById('color');
const wrapper = () => document.querySelector('.cp-wrapper');
const tab = (name) => wrapper().querySelector(`.cp-tab-${name}`);
const open = (value) => {
    page(value);
    if (wrapper() && !tab('hue').classList.contains('active')) pointer(tab('hue'), 'pointerdown');
    input().dispatchEvent(new FocusEvent('focusin', { bubbles: true }));
};
const pointer = (element, type, x = 0, y = 0) => {
    const event = new PointerEvent(type, { bubbles: true, cancelable: true, button: 0, clientX: x, clientY: y });
    Object.defineProperty(event, 'pageX', { value: x });
    Object.defineProperty(event, 'pageY', { value: y });
    element.dispatchEvent(event);
    return event;
};

beforeEach(() => {
    if (wrapper()) pointer(document.body, 'pointerup');
});

describe('particles/colorpicker input', () => {
    it('normalizes the value, paints the field and shows the picker on focus', () => {
        open('F00');
        expect(wrapper().classList.contains('cp-visible')).toBe(true);
        expect(input().value).toBe('#ff0000');
        expect(input().style.backgroundColor).toBe('rgb(255, 0, 0)');
        // red: black text contrasts more (5.25:1) than white text (4:1)
        expect(input().closest('.g-colorpicker').classList.contains('light-text')).toBe(false);
        // hue mode: saturation 100 / brightness 100 put the marker top-right, the hue slider at 0
        expect(wrapper().querySelector('.cp-grid > .cp-picker').style.cssText).toBe('top: 0px; left: 150px;');
        expect(wrapper().querySelector('.cp-slider > .cp-picker').style.top).toBe('150px');
        // positioned under the input, relative to the container
        expect(wrapper().style.top).toBe('40px');
        expect(wrapper().style.left).toBe('20px');
    });

    it('picks black or white text, whichever contrasts more with the colour (WCAG)', () => {
        // Colours of the theme defaults that had white text below 4.5:1 with the former YIQ rule.
        const light = (value) => {
            open(value);
            return input().closest('.g-colorpicker').classList.contains('light-text');
        };
        expect(['#e91e63', '#1877f2', '#ff4500', '#1da851', '#ff5500', '#777777', '#888888', '#f52d2d'].filter(light)).toEqual([]);
        expect(['#000000', '#1a237e', '#cc0000', '#2d75b2', '#666666'].filter((value) => !light(value))).toEqual([]);
    });

    it('chooses the text for a translucent colour as drawn over the checkerboard', () => {
        const light = (value) => {
            open(value);
            return input().closest('.g-colorpicker').classList.contains('light-text');
        };
        // Half blue over the white and #cacaca squares: black 4.54:1 at worst, white 3.27:1.
        expect(light('rgba(0, 0, 255, 0.5)')).toBe(false);
        // Mostly transparent black and transparent: the light checkerboard shows through.
        expect(light('rgba(0, 0, 0, 0.2)')).toBe(false);
        expect(light('rgba(0, 0, 0, 0)')).toBe(false);
        // Nearly opaque dark colours keep white text.
        expect(light('rgba(0, 0, 0, 0.8)')).toBe(true);
        expect(light('rgba(0, 0, 128, 0.9)')).toBe(true);
    });

    it('picks the text when the opacity slider changes the colour', () => {
        open('#000000');
        expect(input().closest('.g-colorpicker').classList.contains('light-text')).toBe(true);
        // Drag the opacity marker to the bottom: fully transparent, black text on the checkerboard.
        const slider = wrapper().querySelector('.cp-opacity-slider');
        pointer(slider, 'pointerdown', 0, 150);
        pointer(document.body, 'pointerup', 0, 150);
        expect(input().value).toBe('rgba(0, 0, 0, 0)');
        expect(input().closest('.g-colorpicker').classList.contains('light-text')).toBe(false);
    });

    it('keeps rgba values and their opacity', () => {
        open('rgba(0, 0, 255, 0.5)');
        expect(input().value).toBe('rgba(0, 0, 255, 0.5)');
        expect(input().style.backgroundColor).toBe('rgba(0, 0, 255, 0.5)');
        expect(wrapper().querySelector('.cp-opacity-slider > .cp-picker').style.top).toBe('75px');
    });

    it('falls back to white for invalid values and uses dark text on light colours', () => {
        open('not a colour');
        expect(input().value).toBe('#ffffff');
        expect(input().closest('.g-colorpicker').classList.contains('light-text')).toBe(false);
    });

    it('repaints on keyup and paste without rewriting what is being typed', () => {
        vi.useFakeTimers();
        open('#ff0000');
        input().value = '0f0';
        fire(input(), 'keyup');
        expect(input().value).toBe('0f0');
        expect(input().style.backgroundColor).toBe('rgb(0, 255, 0)');

        input().value = 'rgb(0,0,255)';
        fire(input(), 'paste');
        vi.advanceTimersByTime(2);
        expect(input().style.backgroundColor).toBe('rgb(0, 0, 255)');
    });

    it('emits a debounced input event on the field and the body', () => {
        vi.useFakeTimers();
        open('#123456');
        const field = vi.fn();
        const body = vi.fn();
        dom(input()).on('input', field);
        dom(document.body).on('input', body);
        fire(input(), 'keyup');
        fire(input(), 'keyup');
        vi.advanceTimersByTime(149);
        expect(field).not.toHaveBeenCalled();
        vi.advanceTimersByTime(1);
        expect(field).toHaveBeenCalledOnce();
        expect(body.mock.calls[0][0].target[0]).toBe(input());
        dom(input()).off('input', field);
        dom(document.body).off('input', body);
    });

    it('hides on Enter, Escape and Tab and on clicks outside the picker', () => {
        open('#ff0000');
        fire(input(), 'keydown', { keyCode: 13 }, KeyboardEvent);
        expect(wrapper().classList.contains('cp-visible')).toBe(false);

        input().dispatchEvent(new FocusEvent('focusin', { bubbles: true }));
        fire(input(), 'keydown', { keyCode: 9 }, KeyboardEvent);
        expect(wrapper().classList.contains('cp-visible')).toBe(false);

        input().dispatchEvent(new FocusEvent('focusin', { bubbles: true }));
        pointer(wrapper(), 'pointerdown');
        expect(wrapper().classList.contains('cp-visible')).toBe(true);
        pointer(document.getElementById('outside'), 'pointerdown');
        expect(wrapper().classList.contains('cp-visible')).toBe(false);
    });

    it('opens from the icon and focuses the input', () => {
        page('#00ff00');
        pointer(document.querySelector('.g-colorpicker i'), 'pointerdown');
        expect(document.activeElement).toBe(input());
        expect(wrapper().classList.contains('cp-visible')).toBe(true);
    });
});

describe('particles/colorpicker picking', () => {
    it('picks saturation and brightness from the grid in hue mode', () => {
        open('#ff0000');
        const grid = wrapper().querySelector('.cp-grid');
        pointer(grid, 'pointerdown', 75, 75);
        expect(input().value).toBe('#804040');

        // dragging keeps updating until the pointer is released
        pointer(document.body, 'pointermove', 150, 0);
        expect(input().value).toBe('#ff0000');
        pointer(document.body, 'pointerup');
        pointer(document.body, 'pointermove', 0, 150);
        expect(input().value).toBe('#ff0000');
    });

    it('picks the hue from the slider and clamps the pointer to the panel', () => {
        open('#ff0000');
        pointer(wrapper().querySelector('.cp-slider'), 'pointerdown', 10, 100);
        // y = 100 of 150 -> hue 360 - 240 = 120 (green)
        expect(input().value).toBe('#00ff00');
        pointer(document.body, 'pointermove', 10, -40);
        expect(wrapper().querySelector('.cp-slider > .cp-picker').style.top).toBe('0px');
        pointer(document.body, 'pointerup');
    });

    it('picks the opacity from the opacity slider', () => {
        open('#0000ff');
        pointer(wrapper().querySelector('.cp-opacity-slider'), 'pointerdown', 0, 75);
        expect(input().value).toBe('rgba(0, 0, 255, 0.5)');
        pointer(document.body, 'pointerup');
    });

    it('switches modes from the tabs and lays the markers out for each mode', () => {
        open('#336699');
        const grid = () => wrapper().querySelector('.cp-grid > .cp-picker').style;

        pointer(tab('brightness'), 'pointerdown');
        expect(wrapper().classList.contains('cp-mode-brightness')).toBe(true);
        expect(tab('brightness').classList.contains('active')).toBe(true);
        expect(tab('hue').classList.contains('active')).toBe(false);
        expect([grid().left, grid().top]).toEqual(['87.5px', '49px']);
        pointer(wrapper().querySelector('.cp-grid'), 'pointerdown', 87.5, 49);
        // whole-pixel marker positions make the round trip slightly lossy
        expect(input().value).toBe('#316399');
        input().value = '#336699';
        pointer(document.body, 'pointerup');

        pointer(tab('saturation'), 'pointerdown');
        expect(wrapper().classList.contains('cp-mode-saturation')).toBe(true);
        expect([grid().left, grid().top]).toEqual(['87.5px', '60px']);
        pointer(wrapper().querySelector('.cp-grid'), 'pointerdown', 87.5, 60);
        expect(input().value).toBe('#326499');
        input().value = '#336699';
        pointer(document.body, 'pointerup');

        pointer(tab('wheel'), 'pointerdown');
        expect(wrapper().classList.contains('cp-mode-wheel')).toBe(true);
        expect(wrapper().querySelector('.cp-grid').style.backgroundColor).toBe('transparent');
        pointer(wrapper().querySelector('.cp-grid'), 'pointerdown', 75, 75);
        // the centre of the wheel has no saturation: grey at the current brightness
        expect(input().value).toBe('#999999');
        pointer(document.body, 'pointerup');
    });

    it('makes the colour fully transparent from the TRANSPARENT tab (regression)', () => {
        // Regression: the tab handler compared a fresh dom wrapper with the
        // stored tab wrapper, so TRANSPARENT was treated as a mode switch.
        open('#ff0000');
        pointer(tab('transp'), 'pointerdown');
        expect(input().value).toBe('rgba(255, 0, 0, 0)');
        expect(wrapper().classList.contains('cp-mode-hue')).toBe(true);
        expect(wrapper().classList.contains('cp-mode-transp')).toBe(false);
        expect(tab('hue').classList.contains('active')).toBe(true);
        expect(wrapper().querySelector('.cp-opacity-slider > .cp-picker').style.top).toBe('150px');
    });
});

describe('particles/colorpicker edge cases', () => {
    const gridMarker = () => wrapper().querySelector('.cp-grid > .cp-picker').style;

    it('clamps grid picks to the panel on every side', () => {
        open('#ff0000');
        const grid = wrapper().querySelector('.cp-grid');
        pointer(grid, 'pointerdown', -20, 200);
        expect([gridMarker().left, gridMarker().top]).toEqual(['0px', '150px']);
        expect(input().value).toBe('#000000');
        pointer(document.body, 'pointerup');

        pointer(grid, 'pointerdown', 200, -10);
        expect([gridMarker().left, gridMarker().top]).toEqual(['150px', '0px']);
        expect(input().value).toBe('#ff0000');
        pointer(document.body, 'pointerup');
    });

    it('keeps wheel picks on the wheel', () => {
        open('#ff0000');
        pointer(tab('wheel'), 'pointerdown');
        const grid = wrapper().querySelector('.cp-grid');

        // A corner of the panel is outside the wheel: the marker moves onto its edge.
        pointer(grid, 'pointerdown', 150, 150);
        expect([gridMarker().left, gridMarker().top]).toEqual(['128px', '128px']);
        pointer(document.body, 'pointerup');
        const corner = input().value;

        // Just below the centre line on the left edge, rounding puts the marker
        // a hair outside the wheel: saturation is capped at 100.
        pointer(grid, 'pointerdown', 0, 76);
        expect([gridMarker().left, gridMarker().top]).toEqual(['0px', '76px']);
        pointer(document.body, 'pointerup');
        expect(input().value).toBe('#ff0004');
        expect(corner).not.toBe(input().value);
        pointer(tab('hue'), 'pointerdown');
    });

    it('starts from white when the field holds an invalid colour while picking', () => {
        open('#ff0000');
        input().value = 'junk';
        pointer(wrapper().querySelector('.cp-opacity-slider'), 'pointerdown', 0, 75);
        expect(input().value).toBe('rgba(255, 255, 255, 0.5)');
        pointer(document.body, 'pointerup');
    });

    it('paints the hue panel for every hue range', () => {
        const panel = () => wrapper().querySelector('.cp-grid').style.backgroundColor;
        open('#80ff00');
        expect(panel()).toBe('rgb(128, 255, 0)');
        open('#00ffff');
        expect(panel()).toBe('rgb(0, 255, 255)');
        open('#8000ff');
        expect(panel()).toBe('rgb(128, 0, 255)');
        open('#ff00aa');
        expect(panel()).toBe('rgb(255, 0, 170)');
    });

    it('handles black: no saturation, hue at the top of the slider and light text', () => {
        open('#000000');
        expect(input().value).toBe('#000000');
        expect(wrapper().querySelector('.cp-slider > .cp-picker').style.top).toBe('0px');
        expect([gridMarker().left, gridMarker().top]).toEqual(['0px', '150px']);
        expect(input().closest('.g-colorpicker').classList.contains('light-text')).toBe(true);
    });

    it('hides when the page is clicked on bare text', () => {
        open('#ff0000');
        const text = document.createTextNode('outside text');
        document.getElementById('outside').appendChild(text);
        pointer(text, 'pointerdown');
        expect(wrapper().classList.contains('cp-visible')).toBe(false);
    });
});
