import { beforeAll, beforeEach, describe, expect, it } from 'vitest';
import { adminContainer, click, flush, formBody, mockFetch } from '../../helpers.js';

beforeAll(async () => {
    adminContainer();
    await import('@admin/changelog/index.js');
});

beforeEach(() => {
    adminContainer('<a href="#" data-changelog="5.4.0">Changelog</a>');
});

const changelog = `<div id="g-changelog"><ol>
    <li><a href="#common">Common</a><div class="common-details">common</div></li>
    <li><a href="#joomla">Joomla</a><div class="joomla-details">joomla</div></li>
    <li><a href="#wordpress">WordPress</a><div class="wp-details">wp</div></li>
    <li><a href="#empty"> </a><div class="empty-details">x</div></li>
</ol></div>`;

describe('changelog modal', () => {
    it('posts the version to the changelog endpoint and expands the relevant platforms', async () => {
        const fetch = mockFetch(() => ({ success: true, html: changelog }));
        click(document.querySelector('[data-changelog]'));
        await flush();

        expect(fetch).toHaveBeenCalledTimes(1);
        const call = fetch.calls[0];
        expect(call.url).toBe('/administrator/index.php?option=com_genesis&view=changelog&format=json');
        expect(call.method).toBe('POST');
        expect(formBody(call.body)).toEqual({ version: '5.4.0' });

        const modal = document.querySelector('.genesis-modal-changelog');
        expect(modal).not.toBeNull();
        const toggle = (name) => modal.querySelector(`a[href="#${name}"] .g-changelog-toggle`);
        expect(toggle('common').classList.contains('fa-chevron-up')).toBe(true);
        expect(toggle('joomla').classList.contains('fa-chevron-up')).toBe(true);
        expect(toggle('wordpress').classList.contains('fa-chevron-down')).toBe(true);
        expect(modal.querySelector('.wp-details').hidden).toBe(true);
        expect(modal.querySelector('.wp-details').style.height).toBe('0px');
        expect(modal.querySelector('.joomla-details').hidden).toBe(false);
        // Empty section titles get no toggle.
        expect(modal.querySelector('a[href="#empty"] .g-changelog-toggle')).toBeNull();
    });

    it('toggles a section when its title is clicked', async () => {
        mockFetch(() => ({ success: true, html: changelog }));
        click(document.querySelector('[data-changelog]'));
        await flush();

        const modal = document.querySelector('.genesis-modal-changelog');
        const title = modal.querySelector('a[href="#wordpress"]');
        const event = click(title);
        expect(event.defaultPrevented).toBe(true);
        expect(modal.querySelector('.wp-details').hidden).toBe(false);
        expect(title.querySelector('.g-changelog-toggle').classList.contains('fa-chevron-up')).toBe(true);

        click(title);
        expect(modal.querySelector('.wp-details').hidden).toBe(true);
    });

    it('leaves an unsuccessful response untouched', async () => {
        mockFetch(() => ({ success: false, html: changelog }));
        click(document.querySelector('[data-changelog]'));
        await flush();
        expect(document.querySelector('.genesis-modal-changelog .g-changelog-toggle')).toBeNull();
    });
});
