import { beforeEach, describe, expect, it, vi } from 'vitest';
import '@admin/ui/togglers.js';
import toastr from '@admin/ui/toastr.js';
import modal from '@admin/ui/modal.js';
import { adminContainer, click, fire, finishModalAnimations, flush, formBody, jsonResponse, mockFetch, textResponse } from '../../helpers.js';

const enabler = (value = '0', attrs = '') => `
    <span class="enabler" role="switch" tabindex="0" aria-checked="${value === '1'}" ${attrs}>
        <input type="hidden" name="enabled" value="${value}">
        <span class="toggle"><span class="knob"></span></span>
    </span>`;

describe('ui/togglers', () => {
    beforeEach(() => {
        modal.closeAll();
        finishModalAnimations();
    });

    describe('enabler switches', () => {
        beforeEach(() => adminContainer(enabler('0')));

        it('toggles the hidden value on pointerup, updates aria-checked and emits change', () => {
            const input = document.querySelector('input[name="enabled"]');
            const onChange = vi.fn();
            input.addEventListener('change', onChange);

            fire(document.querySelector('.knob'), 'pointerup');
            expect(input.value).toBe('1');
            expect(document.querySelector('.enabler').getAttribute('aria-checked')).toBe('true');
            expect(onChange).toHaveBeenCalledTimes(1);

            fire(document.querySelector('.toggle'), 'pointerup');
            expect(input.value).toBe('0');
            expect(document.querySelector('.enabler').getAttribute('aria-checked')).toBe('false');
        });

        it('toggles with Space and Enter but not other keys', () => {
            const input = document.querySelector('input[name="enabled"]');
            const space = fire(document.querySelector('.enabler'), 'keydown', { key: ' ' }, KeyboardEvent);
            expect(space.defaultPrevented).toBe(true);
            expect(input.value).toBe('1');
            fire(document.querySelector('.enabler'), 'keydown', { key: 'Enter' }, KeyboardEvent);
            expect(input.value).toBe('0');
            fire(document.querySelector('.enabler'), 'keydown', { key: 'a' }, KeyboardEvent);
            expect(input.value).toBe('0');
        });

        it('prevents the default click so wrapping labels/links do not react', () => {
            expect(click(document.querySelector('.toggle')).defaultPrevented).toBe(true);
        });

        it('ignores switches without a hidden input', () => {
            adminContainer('<span class="enabler" aria-checked="false"><span class="toggle"></span></span>');
            const onChange = vi.fn();
            document.body.addEventListener('change', onChange);
            fire(document.querySelector('.toggle'), 'pointerup');
            expect(document.querySelector('.enabler').getAttribute('aria-checked')).toBe('false');
            expect(onChange).not.toHaveBeenCalled();
            document.body.removeEventListener('change', onChange);
        });

        it('keyboard activation of a switch without a toggle control is a no-op', () => {
            adminContainer('<span class="enabler" tabindex="0" aria-checked="false"><input type="hidden" value="0"></span>');
            const event = fire(document.querySelector('.enabler'), 'keydown', { key: 'Enter' }, KeyboardEvent);
            expect(event.defaultPrevented).toBe(true);
            expect(document.querySelector('input').value).toBe('0');
            expect(document.querySelector('.enabler').getAttribute('aria-checked')).toBe('false');
        });

        it('does nothing for disabled switches', () => {
            adminContainer(enabler('1', 'disabled'));
            fire(document.querySelector('.toggle'), 'pointerup');
            expect(document.querySelector('input[name="enabled"]').value).toBe('1');
        });
    });

    describe('development/production mode switch', () => {
        const markup = () => adminContainer(`
            <div data-g-devprod='{"1":"Production","0":"Development"}'>
                <span class="devprod-mode">Development</span>
                ${enabler('0')}
            </div>`);

        beforeEach(markup);

        it('posts the new mode to the devprod endpoint and updates the label', async () => {
            const fetchMock = mockFetch(() => ({ success: true, mode: '1', html: 'Production mode enabled', title: 'Mode' }));
            const success = vi.spyOn(toastr, 'success');

            fire(document.querySelector('.toggle'), 'pointerup');
            const wrapper = document.querySelector('[data-g-devprod]');
            expect(wrapper.querySelector(':scope > i').className).toBe('fa fa-fw fa-spin-fast fa-spinner');
            await flush();

            expect(fetchMock.calls[0].url).toBe('/administrator/index.php?option=com_genesis&view=devprod&format=json');
            expect(fetchMock.calls[0].method).toBe('POST');
            expect(formBody(fetchMock.calls[0].body)).toEqual({ mode: '1' });
            expect(document.querySelector('.devprod-mode').textContent).toBe('Production');
            expect(success).toHaveBeenCalledWith('Production mode enabled', 'Mode');
            // the created spinner is removed again
            expect(wrapper.querySelector(':scope > i')).toBeNull();
        });

        it('restores the previous value and shows the error when the server refuses', async () => {
            mockFetch(() => jsonResponse({ success: false, message: 'Not allowed' }, 403));
            fire(document.querySelector('.toggle'), 'pointerup');
            await flush();

            expect(document.querySelector('input[name="enabled"]').value).toBe('0');
            expect(document.querySelector('.genesis-dialog .genesis-content').textContent).toContain('Not allowed');
            expect(document.querySelector('.devprod-mode').textContent).toBe('Development');
        });

        it('reverts aria-checked together with the value after a refused request', async () => {
            mockFetch(() => jsonResponse({ success: false, message: 'Not allowed' }, 403));
            const switchElement = document.querySelector('.enabler');
            fire(document.querySelector('.toggle'), 'pointerup');
            expect(switchElement.getAttribute('aria-checked')).toBe('true');
            await flush();

            expect(document.querySelector('input[name="enabled"]').value).toBe('0');
            expect(switchElement.getAttribute('aria-checked')).toBe('false');
        });

        it('reverts a refused switch to production back on', async () => {
            adminContainer(`<div data-g-devprod='{"1":"Production","0":"Development"}'><span class="devprod-mode">Production</span>${enabler('1')}</div>`);
            mockFetch(() => ({ success: false, html: '<p class="refused">Cannot leave production</p>' }));
            fire(document.querySelector('.toggle'), 'pointerup');
            await flush();

            expect(document.querySelector('input[name="enabled"]').value).toBe('1');
            expect(document.querySelector('.enabler').getAttribute('aria-checked')).toBe('true');
            const content = document.querySelector('.genesis-dialog .genesis-content');
            expect(content.querySelector('.refused').textContent).toBe('Cannot leave production');
            // an html/message answer keeps the default dialog width
            expect(content.style.width).toBe('');
        });

        it('shows a raw (non JSON) error page in a wide dialog', async () => {
            mockFetch(() => textResponse('<b>Fatal error</b> in devprod', 500));
            fire(document.querySelector('.toggle'), 'pointerup');
            await flush();

            const content = document.querySelector('.genesis-dialog .genesis-content');
            expect(content.querySelector('b').textContent).toBe('Fatal error');
            expect(content.style.width).toBe('90%');
            expect(document.querySelector('input[name="enabled"]').value).toBe('0');
        });

        it('reverts a hidden input that is not inside a switch', async () => {
            adminContainer(`<div data-g-devprod='{}'><input type="hidden" value="1"></div>`);
            mockFetch(() => ({ success: false, message: 'No' }));
            const input = document.querySelector('input');
            fire(input, 'change');
            await flush();
            expect(input.value).toBe('0');
            expect(document.querySelector('.genesis-dialog .genesis-content').textContent).toContain('No');
        });

        it('labels an unknown mode when the labels attribute is empty', async () => {
            adminContainer(`<div data-g-devprod=""><span class="devprod-mode">Development</span>${enabler('0')}</div>`);
            mockFetch(() => ({ success: true, mode: '1', html: 'ok' }));
            fire(document.querySelector('.toggle'), 'pointerup');
            await flush();
            expect(document.querySelector('.devprod-mode').textContent).toBe('Unknown');
        });

        it('shows the network error when the request fails', async () => {
            mockFetch(() => { throw new TypeError('Network down'); });
            fire(document.querySelector('.toggle'), 'pointerup');
            await flush();
            expect(document.querySelector('.genesis-dialog .genesis-content').textContent).toContain('Network down');
            expect(document.querySelector('input[name="enabled"]').value).toBe('0');
        });

        it('keeps an existing icon and restores its class after the request', async () => {
            adminContainer(`<div data-g-devprod='{}'><i class="fa fa-cog"></i>${enabler('1')}</div>`);
            mockFetch(() => ({ success: true, mode: '9' }));
            fire(document.querySelector('.toggle'), 'pointerup');
            await flush();
            expect(document.querySelector('[data-g-devprod] > i').className).toBe('fa fa-cog');

            // a second round trip still restores the original class, not the spinner
            fire(document.querySelector('.toggle'), 'pointerup');
            expect(document.querySelector('[data-g-devprod] > i').className).toBe('fa fa-fw fa-spin-fast fa-spinner');
            await flush();
            expect(document.querySelector('[data-g-devprod] > i').className).toBe('fa fa-cog');
        });

        it('restores an existing icon that had no class', async () => {
            adminContainer(`<div data-g-devprod='{}'><i></i>${enabler('1')}</div>`);
            mockFetch(() => ({ success: true, mode: '0' }));
            fire(document.querySelector('.toggle'), 'pointerup');
            await flush();
            const icon = document.querySelector('[data-g-devprod] > i');
            expect(icon).not.toBeNull();
            expect(icon.className).toBe('');
        });

        it('copes with the indicator being removed while the request runs', async () => {
            mockFetch(() => ({ success: true, mode: '1' }));
            fire(document.querySelector('.toggle'), 'pointerup');
            document.querySelector('[data-g-devprod] > i').remove();
            await flush();
            expect(document.querySelector('.devprod-mode').textContent).toBe('Production');
            expect(document.querySelector('[data-g-devprod] > i')).toBeNull();
        });
    });
});
