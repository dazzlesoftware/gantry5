import { describe, expect, it, vi } from 'vitest';
import HistoryAdapter from '@admin/utils/history-adapter.js';

describe('utils/history-adapter', () => {
    it('binds and triggers non-bubbling custom events with extra data', () => {
        document.body.innerHTML = '<div id="target"></div>';
        const listener = vi.fn();
        HistoryAdapter.Adapter.bind('#target', 'statechangeBefore', listener);
        HistoryAdapter.Adapter.trigger(document.querySelector('#target'), 'statechangeBefore', { url: '/x' });

        expect(listener).toHaveBeenCalledTimes(1);
        const event = listener.mock.calls[0][0];
        expect(event.detail).toEqual({ url: '/x' });
        expect(event.bubbles).toBe(false);
        expect(event.cancelable).toBe(true);
    });

    it('ignores missing targets', () => {
        expect(() => HistoryAdapter.Adapter.bind('#missing', 'x', () => {})).not.toThrow();
        expect(() => HistoryAdapter.Adapter.trigger('#missing', 'x')).not.toThrow();
    });

    it('extracts event data from extra, detail or the event itself', () => {
        const { extractEventData } = HistoryAdapter.Adapter;
        expect(extractEventData('state', {}, { state: 1 })).toBe(1);
        expect(extractEventData('state', { detail: { state: 2 } })).toBe(2);
        expect(extractEventData('state', { state: 3 })).toBe(3);
        expect(extractEventData('state', {})).toBeUndefined();
    });

    it('runs DOM-load callbacks immediately once the document is ready', () => {
        const callback = vi.fn();
        HistoryAdapter.Adapter.onDomLoad(callback);
        expect(callback).toHaveBeenCalledTimes(1);
    });
});
