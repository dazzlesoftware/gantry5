import { describe, expect, it, vi } from 'vitest';
import flags from '@admin/utils/flags-state.js';
import { adminContainer, flush, mockFetch } from '../../helpers.js';

describe('utils/flags-state', () => {
    it('stores flags and initialises missing ones with the default', () => {
        flags.set('pending', true);
        expect(flags.get('pending')).toBe(true);
        expect(flags.get('free:to:delete:abc', false)).toBe(false);
        expect(flags.keys()).toEqual(expect.arrayContaining(['pending', 'free:to:delete:abc']));
        expect(flags.values()).toEqual(expect.arrayContaining([true, false]));
    });

    it('emits events to listeners until they are removed', () => {
        const listener = vi.fn(function() { return this; });
        flags.on('update', listener).emit('update', 1, 2);
        expect(listener).toHaveBeenCalledWith(1, 2);
        expect(listener.mock.contexts[0]).toBe(flags);
        flags.off('update', listener).emit('update');
        expect(listener).toHaveBeenCalledTimes(1);
        expect(flags.emit('nobody')).toBe(flags);
        expect(flags.off('nobody', listener)).toBe(flags);
    });

    it('opens a confirmation modal with an inline message', async () => {
        adminContainer();
        const callback = vi.fn();
        flags.warning({ message: '<p>Unsaved changes</p><button data-g-delete-confirm>Yes</button>', callback });

        const content = document.querySelector('.genesis-content');
        expect(content.innerHTML).toContain('Unsaved changes');
        expect(callback).toHaveBeenCalledTimes(1);
        expect(callback.mock.calls[0][1][0]).toBe(content);
        await flush();
    });

    it('loads the default "unsaved" warning from the server', async () => {
        adminContainer();
        const fetchMock = mockFetch(() => ({ success: true, html: '<div class="warning">Discard changes?</div>' }));
        const callback = vi.fn();
        const afterclose = vi.fn();

        flags.warning({ callback, afterclose, data: { page: 'layout' } });
        await flush();

        // The optional data is sent along; a GET request carries it in the query string.
        expect(fetchMock.calls[0].url).toBe('/administrator/index.php?option=com_genesis&view=unsaved&format=json&page=layout');
        expect(fetchMock.calls[0].method).toBe('GET');
        expect(document.querySelector('.genesis-content .warning').textContent).toBe('Discard changes?');
        expect(callback).toHaveBeenCalledTimes(1);
        expect(callback.mock.calls[0][0].body.success).toBe(true);
    });

    it('loads a custom warning URL', async () => {
        adminContainer();
        const fetchMock = mockFetch(() => ({ success: true, html: 'Delete outline?' }));
        flags.warning({ url: '/confirm/delete' });
        await flush();
        expect(fetchMock.calls[0].url).toBe('/confirm/delete');
    });
});
