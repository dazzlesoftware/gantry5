import { describe, expect, it } from 'vitest';
import deepEquals from '@admin/utils/deep-equals.js';

describe('utils/deep-equals', () => {
    it('compares primitives with Object.is semantics', () => {
        expect(deepEquals(NaN, NaN)).toBe(true);
        expect(deepEquals(1, '1')).toBe(false);
        expect(deepEquals(null, {})).toBe(false);
        expect(deepEquals('a', 'b')).toBe(false);
    });

    it('compares nested layouts structurally regardless of key order', () => {
        const saved = [{ 'section-1': { id: 'section-1', attributes: { a: 1, b: [1, 2] }, children: ['block-1'] } }];
        const current = [{ 'section-1': { children: ['block-1'], attributes: { b: [1, 2], a: 1 }, id: 'section-1' } }];
        expect(deepEquals(saved, current)).toBe(true);
        current[0]['section-1'].attributes.b.push(3);
        expect(deepEquals(saved, current)).toBe(false);
    });

    it('distinguishes arrays from objects and missing keys', () => {
        expect(deepEquals([1], { 0: 1 })).toBe(false);
        expect(deepEquals({ a: undefined }, { b: undefined })).toBe(false);
        expect(deepEquals({ a: 1 }, { a: 1, b: 2 })).toBe(false);
    });
});
