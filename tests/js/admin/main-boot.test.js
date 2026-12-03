import { afterEach, describe, expect, it, vi } from 'vitest';
import { adminContainer, click, flush, mockFetch } from '../helpers.js';

// main.js reads the save sentence once, when the page is ready, so these
// scenarios load the bundle on a prepared page.
const page = `<button data-g-extras>Extras</button>
    <form><button type="submit" class="button-save" data-save="Settings">Save</button></form>`;

const boot = async (translations = {}) => {
    vi.resetModules();
    window.GenesisTranslate = (key) => translations[key] || key;
    await import('@admin/main.js');
};

afterEach(() => {
    window.localStorage.clear();
    document.documentElement.removeAttribute('data-bs-theme');
    document.documentElement.removeAttribute('style');
});

describe('main.js on page load', () => {
    // Every boot registers its delegated handlers again, and the first handler
    // to see a save click runs it: this scenario must load the bundle first.
    it('leaves unknown placeholders of the save sentence empty', async () => {
        adminContainer(page);
        await boot({
            GENESIS_PLATFORM_JS_SAVE_SUCCESS: '[{{type}}|{{user.name}}|{{type.length}}]',
            GENESIS_PLATFORM_SAVED: 'saved'
        });
        mockFetch(() => ({ success: true }));
        click(document.querySelector('.button-save'));
        await flush();
        expect(document.querySelector('#g-notifications-container').textContent).toContain('[Settings||8]');
    });

    // The host administration owns the appearance (Joomla's Atum sets data-bs-theme on <html>):
    // Genesis neither stores a colour mode of its own nor overrides the host's.
    it('leaves the colour mode to the host administration', async () => {
        document.documentElement.setAttribute('data-bs-theme', 'dark');
        const setItem = vi.spyOn(Storage.prototype, 'setItem');
        adminContainer(page);
        await boot();
        click(document.querySelector('[data-g-extras]'));
        await flush();

        expect(document.documentElement.getAttribute('data-bs-theme')).toBe('dark');
        expect(document.documentElement.style.colorScheme).toBe('');
        expect(document.querySelector('[data-genesis-container]').className).not.toContain('dark');
        expect(document.body.className).not.toContain('dark');
        expect(setItem).not.toHaveBeenCalled();
        setItem.mockRestore();
    });
});
