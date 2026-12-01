import { describe, expect, it, vi } from 'vitest';
import LMHistory from '@admin/lm/history.js';

describe('lm/history', () => {
    it('starts empty or with one cloned snapshot', () => {
        expect(new LMHistory().session).toEqual([]);
        const data = [{ id: 'a' }];
        const history = new LMHistory(data, { name: 'default' });
        data[0].id = 'changed';
        expect(history.get().data).toEqual([{ id: 'a' }]);
        expect(history.get().preset).toEqual({ name: 'default' });
        expect(history.index).toBe(0);
    });

    it('pushes changed snapshots and emits push with index and slice flag', () => {
        const history = new LMHistory([1]);
        const push = vi.fn();
        history.on('push', push);
        history.push([1, 2], { name: 'p' });
        expect(history.index).toBe(1);
        expect(push).toHaveBeenCalledWith(expect.objectContaining({ data: [1, 2], preset: { name: 'p' } }), 1, false);
    });

    it('does not push a snapshot equal to the current one', () => {
        const history = new LMHistory([{ a: 1 }]);
        const push = vi.fn();
        history.on('push', push);
        history.push([{ a: 1 }]);
        expect(history.session).toHaveLength(1);
        expect(push).not.toHaveBeenCalled();
    });

    it('undoes and redoes within bounds', () => {
        const history = new LMHistory(['a']);
        history.push(['b']);
        history.push(['c']);
        const undo = vi.fn(), redo = vi.fn();
        history.on('undo', undo).on('redo', redo);

        expect(history.undo().data).toEqual(['b']);
        expect(history.undo().data).toEqual(['a']);
        expect(history.undo()).toBeUndefined();
        expect(undo).toHaveBeenCalledTimes(2);
        expect(history.redo().data).toEqual(['b']);
        expect(redo).toHaveBeenLastCalledWith(expect.objectContaining({ data: ['b'] }), 1);
        history.redo();
        expect(history.redo()).toBeUndefined();
    });

    it('drops the redo branch when pushing after an undo', () => {
        const history = new LMHistory(['a']);
        history.push(['b']);
        history.undo();
        const push = vi.fn();
        history.on('push', push);
        history.push(['x']);
        expect(history.session.map((s) => s.data)).toEqual([['a'], ['x']]);
        expect(push.mock.calls[0][2]).toBe(true);
    });

    it('reset goes back to the first snapshot', () => {
        const history = new LMHistory(['a']);
        history.push(['b']);
        const reset = vi.fn();
        history.on('reset', reset);
        expect(history.reset().data).toEqual(['a']);
        expect(reset).toHaveBeenCalledWith(expect.anything(), 0);
    });

    it('get returns isolated copies and false for missing indexes', () => {
        const history = new LMHistory([{ a: 1 }]);
        history.get().data[0].a = 2;
        expect(history.get().data[0].a).toBe(1);
        expect(history.get(5)).toBe(false);
    });

    it('compares deeply, including dates, regexps, NaN, cycles and constructor mismatches', () => {
        const history = new LMHistory();
        expect(history.equals({ d: new Date(5) }, { d: new Date(5) })).toBe(true);
        expect(history.equals({ d: new Date(5) }, { d: new Date(6) })).toBe(false);
        expect(history.equals(/a/g, /a/g)).toBe(true);
        expect(history.equals(/a/g, /a/i)).toBe(false);
        expect(history.equals(NaN, NaN)).toBe(true);
        expect(history.equals([], {})).toBe(false);
        expect(history.equals({ a: 1 }, { a: 1, b: 2 })).toBe(false);
        expect(history.equals({ a: 1, c: 1 }, { a: 1, b: 1 })).toBe(false);
        const cyclic = { a: 1 }; cyclic.self = cyclic;
        const other = { a: 1 }; other.self = other;
        expect(history.equals(cyclic, other)).toBe(true);
    });

    it('diffs snapshots into N/D/E records', () => {
        const history = new LMHistory();
        expect(history.diff()).toBe('Not enough sessions to diff');
        const diff = history.diff({ a: 1, b: [1], gone: true }, { a: 2, b: [1, 2], added: 'x' });
        expect(diff).toEqual(expect.arrayContaining([
            { kind: 'E', path: ['a'], lhs: 1, rhs: 2 },
            { kind: 'N', path: ['b', 1], rhs: 2 },
            { kind: 'D', path: ['gone'], lhs: true },
            { kind: 'N', path: ['added'], rhs: 'x' }
        ]));
        expect(diff).toHaveLength(4);
        expect(history.diff({ a: 1 }, { a: 1 })).toBeUndefined();
        expect(history.diff(1, 'x')).toEqual([{ kind: 'E', path: undefined, lhs: 1, rhs: 'x' }]);
    });

    it('diffs the current snapshot against the previous one by default', () => {
        const history = new LMHistory({ a: 1 });
        history.push({ a: 2 }, { name: 'p' });
        // Whole sessions are compared (time is excluded only when equal), so
        // the data path and the preset change are both reported.
        const diff = history.diff();
        expect(diff).toContainEqual({ kind: 'E', path: ['data', 'a'], lhs: 1, rhs: 2 });
        expect(diff).toContainEqual({ kind: 'E', path: ['preset'], lhs: undefined, rhs: { name: 'p' } });
    });

    it('off removes listeners; import/export are no-ops', () => {
        const history = new LMHistory([1]);
        const push = vi.fn();
        history.on('push', push).off('push', push).off('none', push);
        history.push([2]);
        expect(push).not.toHaveBeenCalled();
        expect(history.import()).toBeUndefined();
        expect(history.export()).toBeUndefined();
    });

    it('clones snapshots through JSON when structuredClone is unavailable', () => {
        vi.stubGlobal('structuredClone', undefined);
        const data = [{ id: 'a', children: [{ id: 'b' }] }];
        const history = new LMHistory(data, { name: 'default' });
        data[0].children[0].id = 'changed';
        expect(history.get().data).toEqual([{ id: 'a', children: [{ id: 'b' }] }]);
        expect(history.get()).not.toBe(history.session[0]);
    });

    it('push without data or preset stores empty values; an empty history compares to nothing', () => {
        const empty = new LMHistory();
        expect(empty.get()).toBe(false);
        expect(empty.equals(undefined)).toBe(true);
        expect(empty.equals([])).toBe(false);

        const listener = vi.fn();
        const history = new LMHistory([{ id: 'a' }]);
        history.on('push', listener);
        history.push();
        expect(history.get().data).toEqual([]);
        expect(history.get().preset).toEqual({});
        expect(listener).toHaveBeenCalledTimes(1);
    });
});
