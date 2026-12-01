import { beforeAll, describe, expect, it } from 'vitest';
import { html } from '../../../helpers.js';

// Regression: colorpicker/index.js called .style(), .sibling() and .position()
// on dom-collection wrappers without importing utils/dom-effects.js and
// ui/popover.js, which install those methods. It only worked inside the admin
// bundle because main.js happened to load both first; loaded on its own, the
// first focus threw "picker.style is not a function". This file runs in its
// own module registry and imports nothing but the colorpicker.
beforeAll(async () => {
    html('<div data-genesis-container><div class="g-colorpicker"><input type="text" id="color" value="#00f"><i></i></div></div>');
    await import('@admin/particles/colorpicker/index.js');
});

describe('particles/colorpicker loaded on its own', () => {
    it('builds, positions and paints the picker on focus (regression)', () => {
        const errors = [];
        const onError = (event) => errors.push(event.error);
        window.addEventListener('error', onError);
        const input = document.getElementById('color');
        input.dispatchEvent(new FocusEvent('focusin', { bubbles: true }));
        window.removeEventListener('error', onError);

        expect(errors).toEqual([]);
        const wrapper = document.querySelector('.cp-wrapper');
        expect(wrapper.classList.contains('cp-visible')).toBe(true);
        expect(input.value).toBe('#0000ff');
        expect(input.style.backgroundColor).toBe('rgb(0, 0, 255)');
        // jsdom has no layout: the wrapper sits at the input's (0, 0) box.
        expect(wrapper.style.top).toBe('0px');
        expect(wrapper.style.left).toBe('0px');
    });
});
