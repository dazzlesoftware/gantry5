import { describe, expect, it, vi } from 'vitest';
import asyncForEach from '@admin/utils/async-foreach.js';

describe('utils/async-foreach', () => {
    it('iterates synchronously and reports completion', () => {
        const seen = [];
        const done = vi.fn();
        asyncForEach(['a', 'b', 'c'], (value, index, array) => { seen.push([value, index, array.length]); }, done);
        expect(seen).toEqual([['a', 0, 3], ['b', 1, 3], ['c', 2, 3]]);
        expect(done).toHaveBeenCalledWith(true, ['a', 'b', 'c']);
    });

    it('stops when the callback returns false', () => {
        const seen = [];
        const done = vi.fn();
        asyncForEach([1, 2, 3], (value) => { seen.push(value); return value !== 2; }, done);
        expect(seen).toEqual([1, 2]);
        expect(done).toHaveBeenCalledWith(false, [1, 2, 3]);
    });

    it('skips holes in sparse arrays and accepts a missing array', () => {
        const seen = [];
        // eslint-disable-next-line no-sparse-arrays
        asyncForEach([1, , 3], (value) => seen.push(value));
        expect(seen).toEqual([1, 3]);
        const done = vi.fn();
        asyncForEach(null, () => {}, done);
        expect(done).toHaveBeenCalledWith(true, []);
    });

    it('waits for this.async() continuations', async () => {
        const seen = [];
        const finished = new Promise((resolve) => {
            asyncForEach(['x', 'y'], function(value) {
                const next = this.async();
                setTimeout(() => { seen.push(value); next(); }, 1);
            }, resolve);
        });
        expect(seen).toEqual([]);
        await finished;
        expect(seen).toEqual(['x', 'y']);
    });
});
