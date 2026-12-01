import { beforeEach, describe, expect, it, vi } from 'vitest';
import openRowPicker from '@admin/lm/row-picker.js';
import { adminContainer, click, finishModalAnimations, fire } from '../../helpers.js';

const dialog = () => document.querySelector('.genesis-dialog:not(.genesis-closing) .lm-row-picker');
const presets = () => Array.from(dialog().querySelectorAll('[data-lm-row-preset]'));

describe('lm/row-picker', () => {
    beforeEach(() => {
        finishModalAnimations();
        adminContainer();
    });

    it('lists the ten Bootstrap presets with proportional preview bars', () => {
        openRowPicker({});
        const labels = presets().map((button) => button.querySelector('.lm-row-preset-label').textContent);
        expect(labels).toEqual(['12', '6+6', '4+4+4', '3+3+3+3', '4+8', '3+9', '3+6+3', '2+6+4', '2+10', '2+3+7']);
        const bars = presets()[4].querySelectorAll('.lm-row-preset-bar');
        expect(Array.from(bars, (bar) => bar.style.width)).toEqual(['33.3333%', '66.6667%']);
        expect(dialog().querySelector('[data-lm-row-breakpoint]')).toBeNull();
        expect(dialog().closest('.genesis-dialog').classList.contains('lm-row-picker-dialog')).toBe(true);
    });

    it('calls onSelect with a copy of the clicked preset and closes', () => {
        const onSelect = vi.fn();
        openRowPicker({ onSelect });
        click(presets()[6]);
        expect(onSelect).toHaveBeenCalledWith([3, 6, 3], 'xs');
        expect(document.querySelector('.genesis-dialog').classList.contains('genesis-closing')).toBe(true);
    });

    it('generates valid custom splits written with + , or spaces', () => {
        const onSelect = vi.fn();
        openRowPicker({ onSelect, current: [4, 8] });
        const input = dialog().querySelector('.lm-row-picker-custom-input');
        expect(input.value).toBe('4+8');
        input.value = '2, 5 + 5';
        click(dialog().querySelector('[data-lm-row-generate]'));
        expect(onSelect).toHaveBeenCalledWith([2, 5, 5], 'xs');
    });

    it.each([['13'], ['6+7'], ['0+12'], ['1.5+4'], ['abc'], ['']])('rejects invalid custom split %j', (value) => {
        const onSelect = vi.fn();
        openRowPicker({ onSelect });
        const input = dialog().querySelector('.lm-row-picker-custom-input');
        input.value = value;
        click(dialog().querySelector('[data-lm-row-generate]'));
        expect(onSelect).not.toHaveBeenCalled();
        const error = dialog().querySelector('.lm-row-picker-error');
        expect(error.hidden).toBe(false);
        expect(error.textContent).toBe('GENESIS_PLATFORM_JS_LM_ROW_PICKER_INVALID');
    });

    it('allows splits that do not fill the row', () => {
        const onSelect = vi.fn();
        openRowPicker({ onSelect });
        const input = dialog().querySelector('.lm-row-picker-custom-input');
        input.value = '3+3';
        fire(input, 'keydown', { key: 'Enter' }, KeyboardEvent);
        expect(onSelect).toHaveBeenCalledWith([3, 3], 'xs');
    });

    it('responsive mode switches breakpoints, filters presets by column count and supports inherit', () => {
        const onSelect = vi.fn();
        openRowPicker({
            onSelect,
            responsive: true,
            columnCount: 2,
            currentByBreakpoint: { xs: [6, 6], md: [4, 8], sm: null }
        });
        const tabs = Array.from(dialog().querySelectorAll('[data-lm-row-breakpoint]'));
        expect(tabs.map((tab) => tab.textContent)).toEqual(['XS', 'SM', 'MD', 'LG', 'XL']);
        const inherit = dialog().querySelector('[data-lm-row-inherit]');
        const help = dialog().querySelector('[data-lm-row-breakpoint-help]');
        expect(inherit.hidden).toBe(true);
        expect(help.textContent).toBe('GENESIS_PLATFORM_JS_LM_ROW_XS_HELP');
        expect(presets().every((button) => !button.hidden)).toBe(true);

        click(tabs[2]);
        expect(tabs[2].getAttribute('aria-selected')).toBe('true');
        expect(tabs[0].getAttribute('aria-selected')).toBe('false');
        expect(dialog().querySelector('.lm-row-picker-custom-input').value).toBe('4+8');
        expect(inherit.hidden).toBe(false);
        expect(help.textContent).toBe('GENESIS_PLATFORM_JS_LM_ROW_BREAKPOINT_HELP');
        const visible = presets().filter((button) => !button.hidden).map((button) => button.querySelector('.lm-row-preset-label').textContent);
        expect(visible).toEqual(['6+6', '4+8', '3+9', '2+10']);

        // A split with the wrong number of columns is rejected outside xs.
        dialog().querySelector('.lm-row-picker-custom-input').value = '4+4+4';
        click(dialog().querySelector('[data-lm-row-generate]'));
        expect(onSelect).not.toHaveBeenCalled();

        click(tabs[1]);
        expect(dialog().querySelector('.lm-row-picker-custom-input').value).toBe('');
        click(inherit);
        expect(onSelect).toHaveBeenCalledWith(null, 'sm');
    });

    it('works without options and without an onSelect callback', () => {
        openRowPicker();
        expect(dialog().querySelector('.lm-row-picker-custom-input').value).toBe('');
        click(presets()[1]);
        expect(document.querySelector('.genesis-dialog').classList.contains('genesis-closing')).toBe(true);
    });

    it('only Enter in the custom input generates the split', () => {
        const onSelect = vi.fn();
        openRowPicker({ onSelect });
        const input = dialog().querySelector('.lm-row-picker-custom-input');
        input.value = '6+6';
        const other = fire(input, 'keydown', { key: 'a' }, KeyboardEvent);
        expect(other.defaultPrevented).toBe(false);
        expect(onSelect).not.toHaveBeenCalled();
        fire(input, 'keydown', { key: 'Enter' }, KeyboardEvent);
        expect(onSelect).toHaveBeenCalledWith([6, 6], 'xs');
    });

    it('per-breakpoint values without an xs split show every preset', () => {
        openRowPicker({ responsive: true, currentByBreakpoint: { md: [6, 6] } });
        click(dialog().querySelector('[data-lm-row-breakpoint="md"]'));
        expect(dialog().querySelector('.lm-row-picker-custom-input').value).toBe('6+6');
        expect(presets().every((button) => !button.hidden)).toBe(true);
    });
});
