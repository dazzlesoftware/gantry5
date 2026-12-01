import { describe, expect, it } from 'vitest';
import normalizeGridColumns from '@admin/lm/normalize-grid-columns.js';

// Minimal block double exposing the same span API as the real Block class
// (the real Block is exercised end-to-end in builder.test.js).
const makeGrid = (spans) => {
    document.body.innerHTML = '<div data-lm-root><div data-lm-blocktype="grid">' +
        spans.map((span, index) => `<div data-lm-blocktype="block" data-lm-id="b${index}"></div>`).join('') +
        '<span data-lm-blocktype="other"></span></div></div>';
    const blocks = {};
    spans.forEach((span, index) => {
        const attributes = { columns: span == null ? {} : { xs: span } };
        blocks['b' + index] = {
            attributes,
            applied: 0,
            getColumnSpan: () => attributes.columns.xs,
            setAttribute: (key, value) => { attributes.columns[key.split('.')[1]] = value; },
            applyColumnClasses() { this.applied++; }
        };
    });
    return { root: document.querySelector('[data-lm-root]'), blocks, get: (id) => blocks[id] };
};
const spansOf = (blocks) => Object.keys(blocks).map((id) => blocks[id].attributes.columns.xs);

describe('lm/normalize-grid-columns', () => {
    it('keeps spans that already sum to 12', () => {
        const { root, blocks, get } = makeGrid([4, 8]);
        normalizeGridColumns(root, get);
        expect(spansOf(blocks)).toEqual([4, 8]);
        expect(blocks.b0.applied).toBe(1);
    });

    it('distributes 12 columns proportionally with largest remainders', () => {
        const { root, blocks, get } = makeGrid([1, 1, 1, 1, 1]);
        normalizeGridColumns(root, get);
        expect(spansOf(blocks)).toEqual([3, 3, 2, 2, 2]);
        expect(spansOf(blocks).reduce((a, b) => a + b)).toBe(12);
    });

    it('scales weighted spans that overflow 12', () => {
        const { root, blocks, get } = makeGrid([12, 12]);
        normalizeGridColumns(root, get);
        expect(spansOf(blocks)).toEqual([6, 6]);
    });

    it('treats missing spans as weight 1', () => {
        const { root, blocks, get } = makeGrid([null, 2]);
        normalizeGridColumns(root, get);
        expect(spansOf(blocks)).toEqual([4, 8]);
    });

    it('keeps the resized (fixed) block and redistributes its siblings', () => {
        const { root, blocks, get } = makeGrid([8, 4, 4]);
        normalizeGridColumns(root, get, blocks.b0);
        expect(spansOf(blocks)).toEqual([8, 2, 2]);
    });

    it('caps the fixed block so each sibling keeps at least one column', () => {
        const { root, blocks, get } = makeGrid([12, 6, 6]);
        normalizeGridColumns(root, get, blocks.b0);
        expect(spansOf(blocks)).toEqual([10, 1, 1]);
    });

    it('lets rows with more than 12 blocks wrap at one column each', () => {
        const { root, blocks, get } = makeGrid(new Array(13).fill(3));
        normalizeGridColumns(root, get);
        expect(new Set(spansOf(blocks))).toEqual(new Set([1]));
    });

    it('ignores missing roots, getters and blocks without a span API', () => {
        expect(() => normalizeGridColumns(null, () => null)).not.toThrow();
        const { root } = makeGrid([3]);
        expect(() => normalizeGridColumns(root, 'nope')).not.toThrow();
        expect(() => normalizeGridColumns(root, () => ({}))).not.toThrow();
    });

    it('a fixed block alone in its row keeps its span', () => {
        const { root, blocks, get } = makeGrid([7]);
        normalizeGridColumns(root, get, blocks.b0);
        expect(spansOf(blocks)).toEqual([7]);
    });

    it('a fixed block and siblings without spans count as one column each', () => {
        const { root, blocks, get } = makeGrid([null, null, 2]);
        normalizeGridColumns(root, get, blocks.b0);
        // The fixed block keeps one column; the 11 others go 1:2 to its siblings.
        expect(spansOf(blocks)).toEqual([1, 4, 7]);
    });
});
