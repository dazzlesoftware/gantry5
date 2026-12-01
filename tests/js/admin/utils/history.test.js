import { describe, expect, it, vi } from 'vitest';
import History from '@admin/utils/history.js';

describe('utils/history', () => {
    it('is exposed as window.History', () => {
        expect(window.History).toBe(History);
    });

    it('pushes absolute URLs, updates the title and announces a statechange', () => {
        const listener = vi.fn();
        window.addEventListener('statechange', listener);

        expect(History.pushState({ uuid: 'a' }, 'Layout', '/admin?view=layout')).toBe(true);

        expect(window.location.pathname + window.location.search).toBe('/admin?view=layout');
        expect(document.title).toBe('Layout');
        expect(window.history.state).toEqual({ uuid: 'a' });
        expect(History.getState()).toEqual({ data: { uuid: 'a' }, title: 'Layout', url: `${window.location.origin}/admin?view=layout` });
        expect(listener.mock.calls[0][0].detail.state.url).toBe(`${window.location.origin}/admin?view=layout`);
        window.removeEventListener('statechange', listener);
    });

    it('replaces state and normalises non-object data', () => {
        History.replaceState('not-an-object', '', '/admin?view=styles#anchor');
        const state = History.getState();
        expect(state.data).toEqual({});
        expect(state.title).toBe(document.title);
        expect(History.getPageUrl()).toBe(`${window.location.origin}/admin?view=styles`);
    });

    it('re-reads the browser state on popstate', () => {
        window.history.replaceState({ from: 'browser' }, '', '/admin?view=about');
        window.dispatchEvent(new PopStateEvent('popstate', { state: { from: 'browser' } }));
        expect(History.getState().data).toEqual({ from: 'browser' });
        expect(History.getState().url).toBe(`${window.location.origin}/admin?view=about`);
    });

    it('delegates navigation to window.history', () => {
        const back = vi.spyOn(window.history, 'back').mockImplementation(() => {});
        const forward = vi.spyOn(window.history, 'forward').mockImplementation(() => {});
        const go = vi.spyOn(window.history, 'go').mockImplementation(() => {});
        History.back();
        History.forward();
        History.go(-2);
        expect(back).toHaveBeenCalled();
        expect(forward).toHaveBeenCalled();
        expect(go).toHaveBeenCalledWith(-2);
    });
});
