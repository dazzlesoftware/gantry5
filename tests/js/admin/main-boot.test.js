import { afterEach, describe, expect, it, vi } from 'vitest';
import { adminContainer, click, flush, mockFetch } from '../helpers.js';

// main.js reads the admin colour mode and the save sentence once, when the
// page is ready, so these scenarios load the bundle on a prepared page.
const themeToggle = `<div data-g-admin-theme><span class="enabler" aria-checked="false"><input type="hidden" name="admin_color_mode" value="0"></span><i class="fa fa-moon"></i></div>
    <button data-g-extras>Extras</button>
    <form><button type="submit" class="button-save" data-save="Settings">Save</button></form>`;

const boot = async (translations = {}) => {
    vi.resetModules();
    window.GenesisTranslate = (key) => translations[key] || key;
    await import('@admin/main.js');
};

afterEach(() => {
    window.localStorage.clear();
    document.body.classList.remove('genesis-dark-mode');
});

describe('main.js on page load', () => {
    // Every boot registers its delegated handlers again, and the first handler
    // to see a save click runs it: this scenario must load the bundle first.
    it('leaves unknown placeholders of the save sentence empty', async () => {
        adminContainer(themeToggle);
        await boot({
            GENESIS_PLATFORM_JS_SAVE_SUCCESS: '[{{type}}|{{user.name}}|{{type.length}}]',
            GENESIS_PLATFORM_SAVED: 'saved'
        });
        mockFetch(() => ({ success: true }));
        click(document.querySelector('.button-save'));
        await flush();
        expect(document.querySelector('#g-notifications-container').textContent).toContain('[Settings||8]');
    });

    it('applies the stored dark mode to the page and every theme toggle', async () => {
        window.localStorage.setItem('genesis-admin-color-mode', 'dark');
        adminContainer(themeToggle);
        await boot();

        expect(document.querySelector('[data-genesis-container]').classList.contains('genesis-dark-mode')).toBe(true);
        expect(document.documentElement.style.colorScheme).toBe('dark');
        expect(document.querySelector('.enabler').getAttribute('aria-checked')).toBe('true');
        expect(document.querySelector('[name="admin_color_mode"]').value).toBe('1');
        expect(document.querySelector('[data-g-admin-theme] .fa').classList.contains('fa-sun')).toBe(true);
    });

    it('re-applies the theme from the container after the extras menu is used', async () => {
        adminContainer(themeToggle);
        await boot();
        expect(document.body.classList.contains('genesis-dark-mode')).toBe(false);

        // Something in the extras menu switched the container to dark mode.
        document.querySelector('[data-genesis-container]').classList.add('genesis-dark-mode');
        click(document.querySelector('[data-g-extras]'));
        await flush();
        expect(document.body.classList.contains('genesis-dark-mode')).toBe(true);
        expect(document.querySelector('.enabler').getAttribute('aria-checked')).toBe('true');
    });

    it('falls back to the light theme when storage is unavailable', async () => {
        adminContainer(themeToggle);
        const getItem = vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => { throw new Error('SecurityError'); });
        const setItem = vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => { throw new Error('SecurityError'); });
        await boot();
        expect(getItem).toHaveBeenCalled();
        expect(document.documentElement.style.colorScheme).toBe('light');

        // Switching still works for the current page.
        const input = document.querySelector('[name="admin_color_mode"]');
        input.value = '1';
        input.dispatchEvent(new Event('change', { bubbles: true }));
        expect(setItem).toHaveBeenCalled();
        expect(document.body.classList.contains('genesis-dark-mode')).toBe(true);
    });

});
