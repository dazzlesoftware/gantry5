import { describe, expect, it } from 'vitest';
import SearchIndex from '@admin/utils/search-index.js';

describe('utils/search-index', () => {
    const items = {
        a: { text: 'Default Outline', value: 'default', meta: { group: 'Base' } },
        b: { text: 'Home Page', value: 'home', meta: { group: 'Pages' } },
        c: { text: 'Café Été', value: 'cafe', meta: { group: 'Pages' } },
        d: { text: 'Outline Two', value: 'two', meta: { group: 'Base' } }
    };

    it('tokenizes queries and strips diacritics by default', () => {
        const index = new SearchIndex(items);
        expect(index.tokenize('  Café   ÉTÉ ')).toEqual(['cafe', 'ete']);
        expect(index.tokenize('   ')).toEqual([]);
    });

    it('matches all tokens by default and ranks prefix matches first', () => {
        const index = new SearchIndex(items);
        const result = index.search('outline', { fields: ['text'] });
        expect(result.query).toBe('outline');
        expect(result.tokens).toEqual(['outline']);
        expect(result.items.map((item) => item.id)).toEqual(['d', 'a']);
        expect(result.total).toBe(2);
    });

    it('supports the "or" conjunction', () => {
        const index = new SearchIndex(items);
        expect(index.search('home cafe', { fields: 'text' }).total).toBe(0);
        const or = index.search('home cafe', { fields: 'text', conjunction: 'or' });
        expect(or.items.map((item) => item.id).sort()).toEqual(['b', 'c']);
    });

    it('matches accents only when diacritics are enabled', () => {
        expect(new SearchIndex(items).search('ete', { fields: ['text'] }).total).toBe(1);
        expect(new SearchIndex(items, { diacritics: false }).search('ete', { fields: ['text'] }).total).toBe(0);
    });

    it('sorts by fields, supports nesting, limits and returns everything for an empty query', () => {
        const index = new SearchIndex(items);
        const all = index.search('', { fields: ['text'], sort: [{ field: 'meta.group', direction: 'desc' }, { field: 'value' }], nesting: true });
        expect(all.items.map((item) => item.id)).toEqual(['c', 'b', 'a', 'd']);
        expect(all.items.every((item) => item.score === 1)).toBe(true);

        const limited = index.search('', { fields: ['text'], limit: 2 });
        expect(limited.items).toHaveLength(2);
        expect(limited.total).toBe(4);
    });

    it('keeps non-matching items when filtering is disabled and honours custom scores', () => {
        const index = new SearchIndex(items);
        expect(index.search('home', { fields: ['text'], filter: false }).total).toBe(4);
        const custom = index.search('anything', { score: (item) => (item.value === 'two' ? 1 : 0) });
        expect(custom.items.map((item) => item.id)).toEqual(['d']);
    });

    it('scores zero without searchable fields and compares numbers numerically', () => {
        const index = new SearchIndex({ x: { n: 10 }, y: { n: 9 } });
        expect(index.getScoreFunction('a', { fields: [] })({})).toBe(0);
        const sorted = index.search('', { sort: [{ field: 'n' }] });
        expect(sorted.items.map((item) => item.id)).toEqual(['y', 'x']);
    });
});
