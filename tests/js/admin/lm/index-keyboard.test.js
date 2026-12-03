// lm/index.js: the icon actions of the layout blocks are keyboard buttons (Enter / Space).
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flush, mockFetch } from '../../helpers.js';
import { load, node, openDialog } from './fixture.js';

const press = (element, key) => {
    const event = new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true });
    element.dispatchEvent(event);
    return event;
};

describe('lm/index: keyboard access to block actions', () => {
    beforeEach(async () => {
        window.Genesis = { tips: { reload: vi.fn(), get: vi.fn(), remove: vi.fn() } };
        await load();
    });

    it('every icon action is a focusable, named button that is not hidden from assistive technology', () => {
        const icons = [...document.querySelectorAll('[data-lm-root] i[data-lm-settings], [data-lm-root] i[data-lm-particle-remove]')];
        expect(icons.length).toBeGreaterThan(0);
        for (const icon of icons) {
            expect(icon.getAttribute('role')).toBe('button');
            expect(icon.getAttribute('tabindex')).toBe('0');
            expect(icon.getAttribute('aria-label')).toBeTruthy();
            expect(icon.hasAttribute('aria-hidden')).toBe(false);
        }
    });

    it('Enter on a settings icon opens the settings dialog', async () => {
        mockFetch(() => ({ success: true, html: '<p>Settings</p>' }));
        const event = press(node('logo-1').querySelector('[data-lm-settings]'), 'Enter');
        await flush();
        expect(event.defaultPrevented).toBe(true);
        expect(openDialog()).not.toBeNull();
    });

    it('Space on a settings icon opens the settings dialog; other keys do nothing', async () => {
        mockFetch(() => ({ success: true, html: '<p>Settings</p>' }));
        const icon = node('logo-1').querySelector('[data-lm-settings]');
        expect(press(icon, 'a').defaultPrevented).toBe(false);
        await flush();
        expect(openDialog()).toBeNull();
        press(icon, ' ');
        await flush();
        expect(openDialog()).not.toBeNull();
    });
});
