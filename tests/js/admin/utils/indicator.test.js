import { describe, expect, it } from 'vitest';
import indicator from '@admin/utils/indicator.js';
import dom from '@admin/utils/dom-collection.js';
import { html } from '../../helpers.js';

describe('utils/indicator', () => {
    it('wraps a text-only button label and adds a spinner, then restores it', () => {
        html('<button id="b">Apply</button>');
        const button = document.querySelector('#b');
        indicator.show(button);
        expect(button.innerHTML).toBe('<i class="fa fa-fw fa-spin-fast fa-spinner"></i><span>Apply</span>');
        indicator.hide(button);
        expect(button.innerHTML).toBe('<span>Apply</span>');
        expect(button.gIndicator).toBeNull();
    });

    it('swaps an existing icon class and puts the original back', () => {
        html('<button id="b"><i class="fa fa-save"></i> Save</button>');
        const button = dom('#b');
        indicator.show(button, 'fa fa-fw fa-exclamation-triangle');
        expect(button[0].querySelector('i').className).toBe('fa fa-fw fa-exclamation-triangle');
        indicator.hide(button);
        expect(button[0].querySelector('i').className).toBe('fa fa-save');
    });

    it('keeps the icon and inserts a new one when asked to', () => {
        html('<button id="b"><i class="fa fa-save"></i> Save</button>');
        const button = document.querySelector('#b');
        indicator.show(button, true);
        const icons = button.querySelectorAll('i');
        expect(icons).toHaveLength(2);
        expect(icons[0].className).toBe('fa fa-fw fa-spin-fast fa-spinner');
        indicator.hide(button);
        expect(button.querySelectorAll('i')).toHaveLength(1);
    });

    it('remembers the first icon class when shown twice', () => {
        html('<button id="b"><i class="fa fa-save"></i></button>');
        const button = document.querySelector('#b');
        indicator.show(button);
        indicator.show(button, 'other');
        indicator.hide(button);
        expect(button.querySelector('i').className).toBe('fa fa-save');
    });

    it('ignores missing elements and hides only when shown', () => {
        expect(() => indicator.show(null)).not.toThrow();
        expect(() => indicator.hide(undefined)).not.toThrow();
        html('<button id="b"><i class="fa fa-save"></i></button>');
        const button = document.querySelector('#b');
        indicator.hide(button);
        expect(button.querySelector('i').className).toBe('fa fa-save');
    });
});
