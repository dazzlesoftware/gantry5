// Selectize measures without forcing layouts (regression: the particle defaults page, with about
// 140 selects, took two minutes in Firefox: every selectize changed the DOM and then read an
// offsetWidth, a full layout of the page each time).
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const selects = (count) => {
    document.body.innerHTML = Array.from({ length: count }, (_, i) =>
        `<select name="s${i}"><option value="a">Alpha</option><option value="b">Beta</option></select>`).join('');
    return document.querySelectorAll('select');
};

describe('ui/selectize measuring', () => {
    let restoreWidth;
    let reads;

    beforeEach(() => {
        reads = [];
        const descriptor = Object.getOwnPropertyDescriptor(HTMLElement.prototype, 'offsetWidth');
        Object.defineProperty(HTMLElement.prototype, 'offsetWidth', {
            configurable: true,
            get() {
                // Record how many selectize controls existed when the width was read.
                reads.push([this.tagName, document.querySelectorAll('.g-selectize-control').length]);
                return this.tagName === 'SELECT' ? 100 : 0;
            }
        });
        restoreWidth = () => Object.defineProperty(HTMLElement.prototype, 'offsetWidth', descriptor);
    });

    afterEach(() => {
        restoreWidth();
        vi.resetModules();
        document.body.innerHTML = '';
    });

    it('reads the widths of all the selects before the first one is changed', async () => {
        const Selectize = (await import('@admin/ui/selectize.js')).default;
        const elements = selects(3);

        Selectize.initialize(elements);

        const selectReads = reads.filter(([tag]) => tag === 'SELECT');
        expect(selectReads).toEqual([['SELECT', 0], ['SELECT', 0], ['SELECT', 0]]);
        document.querySelectorAll('.g-selectize-control.g-single').forEach((wrapper) => {
            expect(wrapper.style.width).toBe('136px'); // the select's width + padding compensation
        });
        expect(document.querySelectorAll('.g-selectize-control.g-single')).toHaveLength(3);
        elements.forEach((element) => expect('selectizeInitialWidth' in element).toBe(false));
    });

    it('falls back to measuring with an element when there is no canvas', async () => {
        const getContext = HTMLCanvasElement.prototype.getContext;
        HTMLCanvasElement.prototype.getContext = () => { throw new Error('no canvas'); };
        try {
            const Selectize = (await import('@admin/ui/selectize.js')).default;
            document.body.innerHTML = '<input type="text" name="tags" value="">';
            const instance = new Selectize(document.querySelector('input'), { create: true });
            const input = instance.$control_input[0];
            input.value = 'abc';
            input.dispatchEvent(new Event('update'));

            expect(reads.filter(([tag]) => tag === 'TEST').length).toBeGreaterThan(0);
            expect(input.style.width).toBe('4px'); // the fake layout gives the measuring element no width
        } finally {
            HTMLCanvasElement.prototype.getContext = getContext;
        }
    });

    it('falls back to measuring with an element when the input has no computed font', async () => {
        const getContext = HTMLCanvasElement.prototype.getContext;
        HTMLCanvasElement.prototype.getContext = () => ({ font: '', measureText: () => ({ width: 999 }) });
        const getComputedStyle = window.getComputedStyle;
        try {
            const Selectize = (await import('@admin/ui/selectize.js')).default;
            document.body.innerHTML = '<input type="text" name="tags" value="">';
            const instance = new Selectize(document.querySelector('input'), { create: true });
            const input = instance.$control_input[0];
            window.getComputedStyle = (element, ...rest) => (element === input ? { fontSize: '', fontFamily: '', getPropertyValue: () => '' } : getComputedStyle(element, ...rest));
            input.value = 'abc';
            input.dispatchEvent(new Event('update'));

            expect(input.style.width).toBe('4px'); // not 999: the canvas is not used without a font
        } finally {
            HTMLCanvasElement.prototype.getContext = getContext;
            window.getComputedStyle = getComputedStyle;
        }
    });

    it('measures the typed text on a canvas with the input font, without a layout', async () => {
        const measured = [];
        const getContext = HTMLCanvasElement.prototype.getContext;
        HTMLCanvasElement.prototype.getContext = function (type) {
            const context = { font: '' };
            context.measureText = (text) => {
                measured.push([context.font, text]);
                return { width: text.length * 7.2 };
            };
            return type === '2d' ? context : null;
        };
        try {
            const Selectize = (await import('@admin/ui/selectize.js')).default;
            document.body.innerHTML = '<input type="text" name="tags" value="">';
            const instance = new Selectize(document.querySelector('input'), { create: true, placeholder: 'Add tags' });
            const input = instance.$control_input[0];
            input.style.fontSize = '14px';
            input.style.fontFamily = 'Arial';
            input.style.textTransform = 'uppercase';
            input.style.letterSpacing = '1px';

            input.value = 'abc';
            input.dispatchEvent(new Event('update'));

            expect(measured.at(-1)).toEqual([expect.stringMatching(/14px Arial$/), 'ABC']);
            expect(input.style.width).toBe(`${Math.ceil(3 * 7.2 + 3) + 4}px`);
            expect(reads.filter(([tag]) => tag === 'TEST')).toEqual([]); // the DOM measuring element is not used
        } finally {
            HTMLCanvasElement.prototype.getContext = getContext;
        }
    });
});
