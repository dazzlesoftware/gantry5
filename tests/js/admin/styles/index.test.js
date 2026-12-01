import { beforeAll, describe, expect, it } from 'vitest';
import { click, html } from '../../helpers.js';

beforeAll(async () => {
    html('<div data-genesis-container></div>');
    await import('@admin/styles/index.js');
});

const page = () => html(`
<div data-genesis-container>
    <div class="settings-block">
        <input type="hidden" name="styles[preset]" value="preset1">
        <div class="settings-param"><input type="text" name="styles[accent]" value="#ffffff"></div>
        <div class="settings-param"><select name="styles[font]"><option value="a">A</option><option value="b">B</option></select></div>
        <div class="settings-param"><input type="text" name="styles[sel]" value="x"></div>
    </div>
    <ul><li><div data-g-styles='{"styles[missing]":"z"}'></div></li><li><div data-g-styles='{"styles[preset]":"preset2","styles[accent]":"#000000","styles[font]":"b","styles[sel]":"y"}'>
        <img src="preview.png" width="300"><span class="swatch-preview">zoom</span>
    </div></li></ul>
</div>`);

describe('styles/index', () => {
    it('applies every preset value with the matching event type and forceOverride', () => {
        page();
        const events = [];
        document.body.addEventListener('change', (event) => events.push(['change', event.target.name, event.forceOverride]));
        document.body.addEventListener('input', (event) => events.push(['input', event.target.name, event.forceOverride]));
        let selectized = null;
        const sel = document.querySelector('[name="styles[sel]"]');
        sel.selectizeInstance = { setValue: (value) => { selectized = value; sel.value = value; } };

        click(document.querySelector('[data-g-styles*=accent]'));

        expect(document.querySelector('[name="styles[preset]"]').value).toBe('preset2');
        expect(document.querySelector('[name="styles[accent]"]').value).toBe('#000000');
        expect(document.querySelector('[name="styles[font]"]').value).toBe('b');
        expect(selectized).toBe('y');
        expect(events).toEqual([
            ['change', 'styles[preset]', true],
            ['input', 'styles[accent]', true],
            ['change', 'styles[font]', true],
            ['input', 'styles[sel]', true]
        ]);
        // After applying, the clicked preset matches the fields again.
        expect(document.querySelector('[data-g-styles*=accent]').parentElement.classList.contains('g-preset-match')).toBe(true);
    });

    it('does not fire events for values that are already applied', () => {
        page();
        click(document.querySelector('[data-g-styles*=accent]'));
        const events = [];
        document.body.addEventListener('input', () => events.push('input'));
        document.body.addEventListener('change', () => events.push('change'));
        click(document.querySelector('[data-g-styles*=accent]'));
        expect(events).toEqual([]);
    });

    it('ignores preset keys that have no field on the page', () => {
        page();
        const events = [];
        document.body.addEventListener('change', () => events.push('change'));
        click(document.querySelector('[data-g-styles*=missing]'));
        expect(events).toEqual([]);
    });

    it('opens the swatch preview in a modal instead of applying the preset', () => {
        page();
        click(document.querySelector('.swatch-preview'));
        expect(document.querySelector('[name="styles[accent]"]').value).toBe('#ffffff');
        const content = document.querySelector('.genesis-dialog .genesis-content');
        expect(content.querySelector('img').getAttribute('src')).toBe('preview.png');
        expect(content.style.maxWidth).toBe('80%');
        expect(content.style.width).toBe('300px');
    });
});
