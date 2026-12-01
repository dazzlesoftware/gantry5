import { describe, expect, it, vi } from 'vitest';
import SaveState from '@admin/utils/save-state.js';

describe('utils/save-state', () => {
    it('stores a deep copy of the session with a timestamp', () => {
        vi.spyOn(Date, 'now').mockReturnValue(1234);
        const data = [{ id: 'a', children: [] }];
        const state = new SaveState(data);
        data[0].id = 'changed';

        expect(state.getTime()).toBe(1234);
        expect(state.getData()).toEqual([{ id: 'a', children: [] }]);
        expect(state.getSession()).toEqual({ time: 1234, data: [{ id: 'a', children: [] }] });
        expect(state.getDiff('x')).toBe('x');
    });

    it('resets to an empty session without data', () => {
        const state = new SaveState();
        expect(state.getSession()).toEqual({});
        expect(state.getData()).toBeUndefined();
        expect(state.setSession({ a: 1 }).data).toEqual({ a: 1 });
    });
});
