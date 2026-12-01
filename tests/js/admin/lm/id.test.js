import { afterEach, describe, expect, it, vi } from 'vitest';
import ID from '@admin/lm/id.js';

describe('lm/id', () => {
    afterEach(() => vi.restoreAllMocks());

    it('prefixes non-particle ids with type and subtype', () => {
        expect(ID({ type: 'section', subtype: 'header' })).toMatch(/^section-header-\d{4}$/);
        expect(ID({ type: 'grid' })).toMatch(/^grid-\d{4}$/);
    });

    it('uses only the subtype for particles', () => {
        expect(ID({ type: 'particle', subtype: 'logo' })).toMatch(/^logo-\d{4}$/);
    });

    it('keeps the numeric part within 1000-9999', () => {
        for (let i = 0; i < 50; i++) {
            const n = Number(ID({ type: 'block' }).split('-').pop());
            expect(n).toBeGreaterThanOrEqual(1000);
            expect(n).toBeLessThanOrEqual(9999);
        }
    });

    it('retries until the id is not already in the builder map', () => {
        const values = [0, 0, 1]; // 1000, 1000, 1001
        vi.spyOn(window.crypto, 'getRandomValues').mockImplementation((array) => {
            array[0] = values.shift();
            return array;
        });
        const id = ID({ type: 'block', builder: { map: { 'block-1000': {} } } });
        expect(id).toBe('block-1001');
    });

    it('falls back to Math.random when crypto is unavailable', () => {
        const original = window.crypto;
        Object.defineProperty(window, 'crypto', { value: undefined, configurable: true });
        vi.spyOn(Math, 'random').mockReturnValue(0.5);
        try {
            expect(ID({ type: 'grid' })).toBe('grid-5500');
        } finally {
            Object.defineProperty(window, 'crypto', { value: original, configurable: true });
        }
    });
});
