import { beforeAll, describe, expect, it } from 'vitest';
import { html } from '../../helpers.js';

beforeAll(async () => {
    await import('@admin/fields/multicheckbox.js');
});

const setup = (value = '') => html(`
<div class="input-multicheckbox"><div class="input-group">
    <input type="hidden" name="particles[x][days]" value="${value}">
    <input type="checkbox" data-multicheckbox-field="particles[x][days]" value="mon">
    <input type="checkbox" data-multicheckbox-field="particles[x][days]" value="tue">
    <input type="checkbox" data-multicheckbox-field="particles[x][days]" value="wed">
</div></div>`);

const boxes = () => Array.from(document.querySelectorAll('[data-multicheckbox-field]'));
const hidden = () => document.querySelector('input[type="hidden"]');

describe('fields/multicheckbox', () => {
    it('adds and removes checkbox values in the hidden field and emits change', () => {
        setup('');
        const changes = [];
        hidden().addEventListener('change', () => changes.push(hidden().value));

        boxes()[1].checked = true;
        boxes()[1].dispatchEvent(new Event('change', { bubbles: true }));
        boxes()[0].checked = true;
        boxes()[0].dispatchEvent(new Event('change', { bubbles: true }));
        expect(hidden().value).toBe('tue,mon');

        boxes()[1].checked = false;
        boxes()[1].dispatchEvent(new Event('change', { bubbles: true }));
        expect(hidden().value).toBe('mon');
        expect(changes).toEqual(['tue', 'tue,mon', 'mon']);
    });

    it('re-syncs the hidden value from the checkboxes when it changes', () => {
        setup('wed,fri');
        boxes()[0].checked = true;
        hidden().dispatchEvent(new Event('change', { bubbles: true }));
        // Values without a checkbox (fri) are kept; unchecked boxes are removed.
        expect(hidden().value).toBe('fri,mon');
    });
});
