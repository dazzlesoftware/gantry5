import { describe, expect, it } from 'vitest';
import fixture from '../../../fixtures/color-contrast.json';
import { CHECKERBOARD, composite, contrastRatio, luminance, parseColor, prefersDarkText } from '@admin/utils/color-contrast.js';

// The matrix is shared with tests/integration/Admin/ColorContrastTest.php (same rule in PHP).
const BLACK = { r: 0, g: 0, b: 0 };
const WHITE = { r: 255, g: 255, b: 255 };

describe('utils/color-contrast', () => {
    it.each(fixture.cases.map((entry) => [String(entry.value), entry.dark, entry.note, entry.value]))(
        '%s: dark text %s (%s)', (label, dark, note, value) => {
            expect(prefersDarkText(value)).toBe(dark);
        }
    );

    it('computes the WCAG relative luminance and contrast ratio', () => {
        expect(luminance(BLACK)).toBe(0);
        expect(luminance(WHITE)).toBe(1);
        expect(contrastRatio(BLACK, WHITE)).toBe(21);
        expect(contrastRatio(WHITE, BLACK)).toBe(21);
        expect(contrastRatio({ r: 119, g: 119, b: 119 }, WHITE)).toBeCloseTo(4.48, 2);
        expect(contrastRatio({ r: 255, g: 0, b: 0 }, BLACK)).toBeCloseTo(5.25, 2);
    });

    it('parses CSS colours with their alpha', () => {
        expect(parseColor('#0000ff80')).toEqual({ r: 0, g: 0, b: 255, a: 128 / 255 });
        expect(parseColor('#f008')).toEqual({ r: 255, g: 0, b: 0, a: 136 / 255 });
        expect(parseColor('rgba(10, 20, 30, .25)')).toEqual({ r: 10, g: 20, b: 30, a: 0.25 });
        expect(parseColor('rgb(10 20 30 / 25%)')).toEqual({ r: 10, g: 20, b: 30, a: 0.25 });
        expect(parseColor('rgba(300, -5, 0, 2)')).toEqual({ r: 255, g: 0, b: 0, a: 1 });
        expect(parseColor('hsla(120, 100%, 50%, 0.3)')).toEqual({ r: 0, g: 255, b: 0, a: 0.3 });
        expect(parseColor(' Transparent ')).toEqual({ r: 0, g: 0, b: 0, a: 0 });
        expect(parseColor('aliceblue')).toEqual({ r: 240, g: 248, b: 255, a: 1 });
        expect(parseColor('rgb(1, 2, 3, 4, 5)')).toBe(null);
        expect(parseColor(undefined)).toBe(null);
    });

    it('composites a translucent colour over each square of the checkerboard', () => {
        expect(CHECKERBOARD).toEqual([WHITE, { r: 202, g: 202, b: 202 }]);
        expect(composite({ r: 0, g: 0, b: 0, a: 0.5 }, WHITE)).toEqual({ r: 127.5, g: 127.5, b: 127.5 });
        expect(composite({ r: 0, g: 0, b: 255, a: 1 }, WHITE)).toEqual({ r: 0, g: 0, b: 255 });
        expect(composite({ r: 10, g: 20, b: 30 }, WHITE)).toEqual({ r: 10, g: 20, b: 30 });
    });

    it('chooses for the background the colour is drawn on', () => {
        // Over a black background a transparent colour needs white text.
        expect(prefersDarkText('transparent', [BLACK])).toBe(false);
        expect(prefersDarkText('rgba(255, 255, 255, 0.5)', [BLACK])).toBe(true);
        expect(prefersDarkText({ r: 0, g: 0, b: 255, a: 0.5 })).toBe(true);
        expect(prefersDarkText({ r: 0, g: 0, b: 255, a: 1 })).toBe(false);
        expect(prefersDarkText({ r: 0, g: 0, b: 255 })).toBe(false);
    });

    it('reaches 4.5:1 (WCAG AA) on every opaque colour', () => {
        let lowest = Infinity;
        for (let i = 0; i < 4096; i++) {
            const colour = { r: (i >> 8) * 17, g: ((i >> 4) & 15) * 17, b: (i & 15) * 17, a: 1 };
            lowest = Math.min(lowest, contrastRatio(prefersDarkText(colour) ? BLACK : WHITE, colour));
        }
        expect(lowest).toBeGreaterThanOrEqual(4.5);
    });
});
