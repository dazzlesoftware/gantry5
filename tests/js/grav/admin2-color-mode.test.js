import { afterEach, describe, expect, it, vi } from 'vitest';

// platforms/grav/genesis/admin/js/admin2-color-mode.js: a classic script (one function run once, no exports),
// loaded afresh for each scenario as the page's <head> runs it.
const run = async () => {
    vi.resetModules();
    await import('../../../platforms/grav/genesis/admin/js/admin2-color-mode.js');
};

const root = document.documentElement;

/** A matchMedia stub for (prefers-color-scheme: dark) whose answer can change. */
function mediaQuery(dark) {
    const listeners = [];
    const query = {
        matches: dark,
        media: '(prefers-color-scheme: dark)',
        addEventListener: (type, listener) => type === 'change' && listeners.push(listener),
        set(value) {
            query.matches = value;
            listeners.forEach((listener) => listener({ matches: value }));
        }
    };
    vi.stubGlobal('matchMedia', vi.fn(() => query));
    return query;
}

afterEach(() => {
    root.removeAttribute('data-bs-theme');
    root.removeAttribute('data-genesis-color-mode');
});

describe('admin2-color-mode.js (Genesis page of Grav 2)', () => {
    it('follows the operating system with Admin2 set to "system", also when it changes', async () => {
        root.setAttribute('data-genesis-color-mode', 'system');
        const query = mediaQuery(true);
        await run();
        expect(window.matchMedia).toHaveBeenCalledWith('(prefers-color-scheme: dark)');
        expect(root.getAttribute('data-bs-theme')).toBe('dark');

        query.set(false);
        expect(root.getAttribute('data-bs-theme')).toBe('light');
        query.set(true);
        expect(root.getAttribute('data-bs-theme')).toBe('dark');
    });

    it.each(['light', 'dark'])('leaves the server\'s mode alone with Admin2 set to %s', async (mode) => {
        root.setAttribute('data-genesis-color-mode', mode);
        root.setAttribute('data-bs-theme', mode);
        const query = mediaQuery(mode !== 'dark');
        await run();
        query.set(mode === 'dark');
        query.set(mode !== 'dark');
        expect(root.getAttribute('data-bs-theme')).toBe(mode);
        expect(window.matchMedia).not.toHaveBeenCalled();
    });

    it('does nothing on other pages (no data-genesis-color-mode)', async () => {
        mediaQuery(true);
        await run();
        expect(root.hasAttribute('data-bs-theme')).toBe(false);
    });

    it('stays light without matchMedia', async () => {
        root.setAttribute('data-genesis-color-mode', 'system');
        vi.stubGlobal('matchMedia', undefined);
        await expect(run()).resolves.toBeUndefined();
        expect(root.hasAttribute('data-bs-theme')).toBe(false);
    });
});
