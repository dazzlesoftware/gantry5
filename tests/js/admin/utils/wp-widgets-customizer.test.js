import { describe, expect, it, vi } from 'vitest';
import notifyCustomizer from '@admin/utils/wp-widgets-customizer.js';
import { html } from '../../helpers.js';

describe('utils/wp-widgets-customizer', () => {
    it('does nothing outside the WordPress customizer and widgets screens', () => {
        html('<div><input id="f"></div>');
        const listener = vi.fn();
        document.body.addEventListener('change', listener);
        expect(notifyCustomizer(document.querySelector('#f'))).toBe(false);
        expect(listener).not.toHaveBeenCalled();
        expect(notifyCustomizer(null)).toBe(false);
    });

    it('dispatches a bubbling change event and removes the title spinner', () => {
        vi.useFakeTimers();
        document.body.className = 'widgets-php';
        html('<div><span class="g-instancepicker-title"><i class="fa fa-spinner"></i>Title</span><input id="f"></div>');
        const listener = vi.fn();
        document.body.addEventListener('change', listener);

        expect(notifyCustomizer([document.querySelector('#f')])).toBe(true);
        expect(listener).toHaveBeenCalledTimes(1);
        expect(listener.mock.calls[0][0].bubbles).toBe(true);
        expect(document.querySelector('.fa-spinner')).not.toBeNull();
        vi.advanceTimersByTime(5);
        expect(document.querySelector('.fa-spinner')).toBeNull();
        document.body.className = '';
    });

    it('works in the customizer without a title', () => {
        document.body.className = 'wp-customizer';
        html('<input id="f">');
        expect(notifyCustomizer(document.querySelector('#f'))).toBe(true);
        document.body.className = '';
    });
});
