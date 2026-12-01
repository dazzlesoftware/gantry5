import { describe, expect, it } from 'vitest';
import validateField from '@admin/utils/field-validation.js';
import { html } from '../../helpers.js';

const field = (markup) => {
    html(markup);
    return document.body.firstElementChild;
};

describe('utils/field-validation', () => {
    it('accepts non-form elements and missing input', () => {
        expect(validateField(null)).toBe(true);
        expect(validateField(field('<div></div>'))).toBe(true);
    });

    it('uses native constraint validation for required, pattern and range', () => {
        expect(validateField(field('<input required value="">'))).toBe(false);
        expect(validateField(field('<input required value="x">'))).toBe(true);
        expect(validateField(field('<input pattern="[0-9]+" value="12a">'))).toBe(false);
        expect(validateField(field('<input type="number" min="1" max="5" value="9">'))).toBe(false);
        expect(validateField([field('<textarea required></textarea>')])).toBe(false);
    });

    it('applies the fallback rules to .custom-validation-field inputs', () => {
        const tooShort = field('<input class="custom-validation-field" minlength="3" value="ab">');
        expect(validateField(tooShort)).toBe(false);
        expect(tooShort.validationMessage).toBe('The field value is invalid');

        const fixed = field('<input class="custom-validation-field" minlength="3" value="abc">');
        expect(validateField(fixed)).toBe(true);
        expect(fixed.validationMessage).toBe('');

        expect(validateField(field('<input class="custom-validation-field" maxlength="2" value="abc">'))).toBe(false);
        expect(validateField(field('<input class="custom-validation-field" pattern="^a" value="ba">'))).toBe(false);
        expect(validateField(field('<input class="custom-validation-field" min="2" value="1">'))).toBe(false);
        expect(validateField(field('<input class="custom-validation-field" max="2" value="3">'))).toBe(false);
        expect(validateField(field('<input class="custom-validation-field" type="checkbox" required>'))).toBe(false);
        expect(validateField(field('<input class="custom-validation-field" required disabled>'))).toBe(true);
    });

    it('falls back to manual validation when checkValidity is unavailable', () => {
        const fake = { tagName: 'INPUT', type: 'text', value: '', required: true, minLength: -1, maxLength: -1, min: '', max: '' };
        expect(validateField(fake)).toBe(false);
        expect(validateField({ ...fake, value: 'ok' })).toBe(true);
        expect(validateField({ ...fake, type: 'radio', checked: true })).toBe(true);
        expect(validateField({ ...fake, disabled: true })).toBe(true);
    });
    it('validates a required select passed as a raw element', () => {
        // Regression: select[0] is the first <option>, so a raw select was replaced
        // by its option and always passed validation.
        const select = field('<select required><option value="">Choose</option><option value="a">A</option></select>');
        expect(validateField(select)).toBe(false);
        select.value = 'a';
        expect(validateField(select)).toBe(true);
        // A wrapped select is still unwrapped.
        expect(validateField([select])).toBe(true);
    });
});
