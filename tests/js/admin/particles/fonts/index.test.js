import { beforeAll, describe, expect, it, vi } from 'vitest';
import { click, fire, flush, html, mockFetch } from '../../../helpers.js';

let Fonts, popovers;

const remote = (family, variants, subsets, category) => `
    <li data-font="${family}" data-variant="${variants[0]}" data-variants="${variants.join(',').replace('regular', 'normal')}"
        data-subsets="${subsets.join(',')}" data-category="${category}">
        <div class="family"><strong>${family}</strong>
            ${subsets.length > 1 ? '<span class="font-charsets">2 charsets <span class="font-charsets-selected">(1 of 2 selected)</span></span>' : ''}
        </div>
        <ul>${variants.map((variant, index) => `
            <li data-font="${family}" data-variant="${variant}"${index ? ' class="g-variant-hide"' : ''}>
                <input type="checkbox" value="${variant}"><div class="preview">Sample</div>
            </li>`).join('')}
        </ul>
    </li>`;

const pickerHTML = `
<div id="g-fonts">
    <div class="g-particles-header">
        <input class="font-preview" type="text" value="Sample">
        <span class="particle-search-wrapper"><input class="font-search" type="text"><span class="particle-search-total">3</span></span>
    </div>
    <ul class="g-fonts-list">
        <li class="g-local-font" data-font="MyLocal" data-variant data-variants="400,700" data-subsets="latin" data-category="local-fonts">
            <input type="checkbox" value="MyLocal"><div class="family"><span class="g-font-variants-list">2 styles</span></div>
        </li>
        ${remote('Open Sans', ['regular', '700', 'italic'], ['latin', 'cyrillic'], 'sans-serif')}
        ${remote('Lora', ['regular'], ['latin'], 'serif')}
        ${remote('Roboto Slab', ['regular', '300'], ['latin', 'greek'], 'serif')}
    </ul>
    <div class="g-particles-footer">
        <span class="button font-category" data-font-categories="sans-serif,serif,local-fonts">Categories (<small>3</small>)</span>
        <span class="button font-subsets" data-font-subsets="latin,cyrillic,greek">Subsets (<small>Latin</small>)</span>
        <span class="font-selected"></span>
        <button class="button button-primary">Select</button>
    </div>
</div>`;

const page = (value = '') => html(`
<div data-genesis-container>
    <input id="font" name="font" value="${value}">
    <span data-genesis-fontpicker='{"field":"#font"}'>pick</span>
</div>`);

const list = () => document.querySelector('.g-fonts-list');
const family = (name) => list().querySelector(`:scope > [data-font="${name}"]`);
const variant = (name, value) => family(name).querySelector(`[data-variant="${value}"]`);
const checked = (name) => Array.from(family(name).querySelectorAll('input:checked'), (input) => input.value);
const visibleFonts = () => Array.from(list().querySelectorAll(':scope > [data-font]:not(.g-font-hide)'), (li) => li.dataset.font);
const field = () => document.getElementById('font');
const selectButton = () => document.querySelector('.g-particles-footer .button-primary');

const open = async (value = '') => {
    page(value);
    const fetchMock = mockFetch(() => ({ success: true, html: pickerHTML }));
    click(document.querySelector('[data-genesis-fontpicker]'));
    await flush();
    return fetchMock;
};

beforeAll(async () => {
    page();
    Fonts = (await import('@admin/particles/fonts/index.js')).default;
    popovers = (await import('@admin/ui/popover.js')).default;
});

describe('particles/fonts picker', () => {
    it('loads the picker, counts the fonts and requests previews for the visible ones', async () => {
        const fetchMock = await open();
        expect(fetchMock.calls[0].url).toBe('/administrator/index.php?option=com_genesis&view=fontpicker&format=json');
        expect(document.querySelector('.particle-search-total').textContent).toBe('4');
        await new Promise((resolve) => setTimeout(resolve, 120));
        const link = document.head.querySelector('link[data-genesis-font-request]');
        expect(link.href).toBe('https://fonts.googleapis.com/css?family=Open+Sans|Lora|Roboto+Slab&display=swap');
    });

    it('restores a Google Fonts value: family, variants and charsets', async () => {
        await open('family=Open+Sans:700,400italic&subset=latin,cyrillic');
        expect(checked('Open Sans').sort()).toEqual(['700', 'italic']);
        expect(family('Open Sans').querySelector('.font-charsets-selected').textContent).toMatch(/2 of 2/);
        expect(document.querySelector('.g-particles-footer .font-selected').innerHTML)
            .toBe('<strong>Open Sans</strong> (<small>700, italic</small>)');
        // Restoring and selecting again keeps the value intact.
        click(selectButton());
        expect(field().value).toBe('family=Open+Sans:700,400italic&subset=latin,cyrillic');
    });

    it('restores a local font value', async () => {
        await open('MyLocal, sans-serif');
        expect(checked('MyLocal')).toEqual(['MyLocal']);
        click(selectButton());
        expect(field().value).toBe('MyLocal');
    });

    it('writes a single regular variant as just the family', async () => {
        await open();
        click(variant('Lora', 'regular'));
        let input = 0;
        field().addEventListener('input', () => input++);
        click(selectButton());
        expect(field().value).toBe('family=Lora');
        expect(document.querySelector('.genesis-dialog').classList.contains('genesis-closing')).toBe(true);
    });

    it('keeps every variant picked within the same font (regression)', async () => {
        // Regression: select() compared fresh dom wrappers, so the second click
        // on the same font discarded the first variant.
        await open();
        click(variant('Open Sans', 'regular'));
        click(variant('Open Sans', '700'));
        expect(checked('Open Sans')).toEqual(['regular', '700']);
        expect(document.querySelector('.g-particles-footer .font-selected').innerHTML)
            .toBe('<strong>Open Sans</strong> (<small>700, normal</small>)');
        click(selectButton());
        expect(field().value).toBe('family=Open+Sans:700,400');
    });

    it('unchecks the variants of the previous font when another font is picked', async () => {
        await open();
        click(variant('Open Sans', '700'));
        click(variant('Lora', 'regular'));
        expect(checked('Open Sans')).toEqual([]);
        expect(family('Open Sans').classList.contains('font-selected')).toBe(false);
        click(selectButton());
        expect(field().value).toBe('family=Lora');
    });

    it('toggles a variant off again', async () => {
        await open();
        click(variant('Open Sans', '700'));
        click(variant('Open Sans', '700'));
        expect(checked('Open Sans')).toEqual([]);
        expect(document.querySelector('.g-particles-footer .font-selected').innerHTML).toBe('');
    });

    it('clears the field when nothing is checked', async () => {
        await open('family=Lora');
        click(variant('Lora', 'regular'));
        click(selectButton());
        expect(field().value).toBe('');
    });

    it('expands the variants of a font when its row is clicked and collapses them again (regression)', async () => {
        await open();
        const hidden = () => Array.from(family('Open Sans').querySelectorAll('[data-variant]'), (li) => li.classList.contains('g-variant-hide'));
        click(family('Open Sans').querySelector('.family'));
        expect(hidden()).toEqual([false, false, false]);
        click(family('Open Sans').querySelector('.family'));
        expect(hidden()).toEqual([false, true, true]);
    });
});

describe('particles/fonts filters', () => {
    it('filters by name prefix or word start, keeping the selected font visible', async () => {
        await open();
        const search = document.querySelector('.font-search');
        search.value = 'slab';
        fire(search, 'keyup');
        expect(visibleFonts()).toEqual(['Roboto Slab']);
        expect(document.querySelector('.particle-search-total').textContent).toBe('1');

        click(variant('Lora', 'regular'));
        search.value = 'open';
        fire(search, 'keyup');
        expect(visibleFonts()).toEqual(['Open Sans', 'Lora']);
    });

    it('does not throw on regular-expression characters in the search (regression)', async () => {
        // Regression: the typed text was compiled into a RegExp unescaped, so "("
        // threw a SyntaxError from the keyup handler and the list never updated.
        await open();
        const search = document.querySelector('.font-search');
        const errors = [];
        const onError = (event) => errors.push(event.error);
        window.addEventListener('error', onError);
        search.value = 'Sans (';
        fire(search, 'keyup');
        search.value = 'Lora.';
        fire(search, 'keyup');
        window.removeEventListener('error', onError);
        expect(errors).toEqual([]);
        expect(visibleFonts()).toEqual([]);
        search.value = 'Open S';
        fire(search, 'keyup');
        expect(visibleFonts()).toEqual(['Open Sans']);
    });

    it('does not throw when a search leaves no font to preview (regression)', async () => {
        // Regression: the throttled preview loader wrapped an empty list with
        // dom([]), which is null, and called forEach on it from a timer.
        await open();
        vi.useFakeTimers();
        const search = document.querySelector('.font-search');
        search.value = 'zzz';
        fire(search, 'keyup');
        expect(visibleFonts()).toEqual([]);
        expect(() => vi.advanceTimersByTime(600)).not.toThrow();
    });

    it('filters by charset and category from the footer popovers', async () => {
        await open();
        const subsets = popovers('.font-subsets').getPopover();
        subsets.show();
        const greek = subsets.$target[0].querySelector('input[value="greek"]');
        greek.checked = true;
        fire(greek, 'change');
        expect(visibleFonts()).toEqual(['Roboto Slab']);
        expect(document.querySelector('.font-subsets small').textContent).toBe('Greek');
        expect(document.querySelector('.font-preview').value).toBe('Τάχιστη αλώπηξ βαφής ψημένη γη, δρασκελίζει υπέρ νωθρού κυνός');
        subsets.hide(null, false);

        const latin = popovers('.font-subsets').getPopover();
        latin.show();
        const latinInput = latin.$target[0].querySelector('input[value="latin"]');
        latinInput.checked = true;
        fire(latinInput, 'change');
        latin.hide(null, false);

        const categories = popovers('.font-category').getPopover();
        categories.show();
        const inputs = Array.from(categories.$target[0].querySelectorAll('input'));
        expect(inputs.map((input) => input.value)).toEqual(['sans-serif', 'serif']);
        inputs[0].checked = false;
        fire(inputs[0], 'change');
        // The local font (latin) stays listed: it has no category checkbox (regression).
        expect(visibleFonts()).toEqual(['MyLocal', 'Lora', 'Roboto Slab']);
        // Only the checked categories are counted (local-fonts is not offered here).
        expect(document.querySelector('.font-category small').textContent).toBe('1');
    });

    it('lets the user pick extra charsets for the selected font', async () => {
        await open();
        click(variant('Open Sans', 'regular'));
        const trigger = family('Open Sans').querySelector('.font-charsets-selected');
        fire(trigger, 'mouseover');
        const target = popovers(trigger).getPopover().$target[0];
        const inputs = Array.from(target.querySelectorAll('input'));
        expect(inputs.map((input) => [input.value, input.checked, input.disabled])).toEqual([['latin', true, true], ['cyrillic', false, false]]);
        inputs[1].checked = true;
        fire(inputs[1], 'change');
        expect(trigger.textContent).toMatch(/2 of 2/);
        click(selectButton());
        expect(field().value).toBe('family=Open+Sans&subset=latin,cyrillic');
    });

    it('updates the preview sentence of every font', async () => {
        await open();
        const preview = document.querySelector('.font-preview');
        preview.value = 'Hello';
        fire(preview, 'keyup');
        expect(Array.from(list().querySelectorAll('.preview'), (element) => element.textContent).every((text) => text === 'Hello')).toBe(true);
        preview.value = '  ';
        fire(preview, 'keyup');
        expect(list().querySelector('.preview').textContent).toBe('Wizard boy Jack loves the grumpy Queen\'s fox.');
    });
});

describe('particles/fonts helpers', () => {
    it('converts font variation descriptions to styles', () => {
        const fonts = new Fonts();
        expect(fonts.fvdToStyle('Lora', 'i7')).toEqual({ fontFamily: 'Lora', fontStyle: 'italic', fontWeight: '700' });
        expect(fonts.fvdToStyle('Lora', 'n4')).toEqual({ fontFamily: 'Lora', fontStyle: 'normal', fontWeight: '400' });
        expect(fonts.fvdToStyle('Lora', 'x')).toBe('');
    });

    it('labels every Google Fonts variant', () => {
        const fonts = new Fonts();
        expect(fonts.mapVariant('regular')).toBe('Normal 400');
        expect(fonts.mapVariant('400italic')).toBe('Normal 400 Italic');
        expect(fonts.mapVariant('900italic')).toBe('Ultra-Bold 900 Italic');
        expect(fonts.mapVariant('150')).toBe('Unknown Variant');
        ['100', '100italic', '200', '200italic', '300', '300italic', '500', '500italic', '600', '600italic', '700', '700italic', '800', '800italic', '900']
            .forEach((value) => expect(fonts.mapVariant(value)).toMatch(/\d00/));
    });

    it('refuses to open without picker data', () => {
        html('<span id="x"></span>');
        expect(() => new Fonts().open(null, { data: () => null })).toThrow('No fontpicker data found');
    });
});

// --- additional scenarios ------------------------------------------------------

const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
const customPicker = (fonts, footer = '<span class="font-selected"></span>') => `
<div id="g-fonts">
    <div class="g-particles-header">
        <input class="font-preview" type="text" value="Sample">
        <span class="particle-search-wrapper"><input class="font-search" type="text"><span class="particle-search-total"></span></span>
    </div>
    <ul class="g-fonts-list">${fonts}</ul>
    <div class="g-particles-footer">
        <span class="button font-category" data-font-categories="sans-serif,serif">Categories (<small>2</small>)</span>
        <span class="button font-subsets" data-font-subsets="latin,greek">Subsets (<small>Latin</small>)</span>
        ${footer}
        <button class="button button-primary">Select</button>
    </div>
</div>`;

const openWith = async (markup, value = '') => {
    page(value);
    const fetchMock = mockFetch(() => ({ success: true, html: markup }));
    click(document.querySelector('[data-genesis-fontpicker]'));
    await flush();
    return fetchMock;
};
const fontLinks = (name) => Array.from(document.head.querySelectorAll('link[data-genesis-font-request]'))
    .filter((link) => link.dataset.genesisFontRequest.split('|').some((request) => request.split(':')[0] === name));
const previewStyle = (name, value) => variant(name, value).querySelector('.preview').style;
const stubDocumentFonts = () => {
    const load = vi.fn(async () => []);
    Object.defineProperty(document, 'fonts', { configurable: true, value: { load } });
    return load;
};
const restoreDocumentFonts = () => { delete document.fonts; };

describe('particles/fonts Google Fonts loading', () => {
    it('styles the previews once the stylesheet and the font faces are loaded, then reuses them', async () => {
        const load = stubDocumentFonts();
        try {
            await openWith(customPicker(
                remote('Alpha', ['300', 'regular'], ['latin'], 'serif')
                + remote('Beta', ['regular', '700'], ['latin'], 'serif')
            ));
            await wait(120);
            const [link] = fontLinks('Alpha');
            expect(link.href).toBe('https://fonts.googleapis.com/css?family=Alpha:300|Beta&display=swap');
            expect(previewStyle('Alpha', '300').fontFamily).toBe('');

            fire(link, 'load', { bubbles: false });
            await flush();
            expect(load.mock.calls.map(([font]) => font)).toEqual(['normal 300 16px "Alpha"', 'normal 400 16px "Beta"']);
            expect(previewStyle('Alpha', '300')).toMatchObject({ fontFamily: 'Alpha', fontStyle: 'normal', fontWeight: '300' });
            expect(previewStyle('Beta', 'regular')).toMatchObject({ fontFamily: 'Beta', fontWeight: '400' });

            // The next pass applies the loaded fonts directly instead of requesting them again.
            const search = document.querySelector('.font-search');
            fire(search, 'keyup');
            await wait(520);
            expect(previewStyle('Beta', 'regular').fontWeight).toBe('normal');
            expect(previewStyle('Alpha', '300').fontWeight).toBe('300');
            expect(fontLinks('Alpha')).toHaveLength(1);
            expect(fontLinks('Beta')).toHaveLength(1);
        } finally {
            restoreDocumentFonts();
        }
    });

    it('warns and allows a retry when the stylesheet fails to load', async () => {
        const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
        await openWith(customPicker(remote('Gamma', ['regular'], ['latin'], 'serif')));
        await wait(120);
        const [link] = fontLinks('Gamma');
        fire(link, 'error', { bubbles: false });
        await flush();
        expect(link.isConnected).toBe(false);
        expect(warn).toHaveBeenCalledWith('Unable to load font variant Gamma.', expect.objectContaining({ message: 'Unable to load Google Fonts stylesheet' }));
        expect(previewStyle('Gamma', 'regular').fontFamily).toBe('');

        fire(document.querySelector('.font-search'), 'keyup');
        await wait(520);
        expect(fontLinks('Gamma')).toHaveLength(1);
        expect(fontLinks('Gamma')[0]).not.toBe(link);
    });

    it('gives up on stylesheets that do not load within ten seconds', async () => {
        const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
        page();
        mockFetch(() => ({ success: true, html: customPicker(remote('Epsilon', ['regular'], ['latin'], 'serif')) }));
        click(document.querySelector('[data-genesis-fontpicker]'));
        await vi.advanceTimersByTimeAsync(150);
        const [link] = fontLinks('Epsilon');
        expect(link.isConnected).toBe(true);

        await vi.advanceTimersByTimeAsync(10000);
        expect(link.isConnected).toBe(false);
        expect(warn).toHaveBeenCalledWith('Unable to load font variant Epsilon.', expect.objectContaining({ message: 'Google Fonts stylesheet request timed out' }));
    });

    it('loads every variant of a font when its row is expanded, only once', async () => {
        await openWith(customPicker(remote('Delta', ['regular', '700', 'italic', '700italic'], ['latin'], 'serif')));
        await wait(120);
        click(family('Delta').querySelector('.family'));
        const links = fontLinks('Delta');
        expect(links.map((link) => link.dataset.genesisFontRequest)).toEqual(['Delta', 'Delta:normal,700,italic,700italic']);
        links.forEach((link) => fire(link, 'load', { bubbles: false }));
        await flush();

        expect(previewStyle('Delta', 'regular')).toMatchObject({ fontStyle: 'normal', fontWeight: '400' });
        expect(previewStyle('Delta', 'italic')).toMatchObject({ fontStyle: 'italic', fontWeight: '400' });
        expect(previewStyle('Delta', '700')).toMatchObject({ fontStyle: 'normal', fontWeight: '700' });
        expect(previewStyle('Delta', '700italic')).toMatchObject({ fontFamily: 'Delta', fontStyle: 'italic', fontWeight: '700' });

        click(family('Delta').querySelector('.family'));
        click(family('Delta').querySelector('.family'));
        expect(variant('Delta', '700').classList.contains('g-variant-hide')).toBe(false);
        expect(fontLinks('Delta')).toHaveLength(2);
    });

    it('does not schedule anything without a list to scroll', () => {
        vi.useFakeTimers();
        const before = document.head.querySelectorAll('link').length;
        const fonts = new Fonts();
        fonts.scroll(null);
        expect(() => vi.advanceTimersByTime(200)).not.toThrow();
        expect(document.head.querySelectorAll('link')).toHaveLength(before);
    });
});

describe('particles/fonts selection edge cases', () => {
    it('resets the charset summary of the previous font to its own subset count (regression)', async () => {
        // Regression: the summary of the previously selected font was rewritten
        // with the subset count of the newly clicked font ("1 of 1" for Lora).
        await open('family=Open+Sans&subset=latin,cyrillic');
        const summary = family('Open Sans').querySelector('.font-charsets-selected');
        expect(summary.textContent).toMatch(/2 of 2/);
        click(variant('Lora', 'regular'));
        expect(summary.textContent).toMatch(/1 of 2/);
    });

    it('switches from a font without charset choices to another font', async () => {
        await open();
        click(variant('Lora', 'regular'));
        click(variant('Open Sans', '700'));
        expect(checked('Lora')).toEqual([]);
        expect(family('Open Sans').querySelector('.font-charsets-selected').textContent).toBe('(1 of 2 selected)');
        click(selectButton());
        expect(field().value).toBe('family=Open+Sans:700');
    });

    it('selects a variant when its checkbox itself is clicked', async () => {
        await open();
        click(variant('Open Sans', '700').querySelector('input'));
        expect(checked('Open Sans')).toEqual(['700']);
        click(selectButton());
        expect(field().value).toBe('family=Open+Sans:700');
    });

    it('keeps every variant visible when collapsing a font whose variants are all selected', async () => {
        await open();
        click(variant('Roboto Slab', 'regular'));
        click(variant('Roboto Slab', '300'));
        click(family('Roboto Slab').querySelector('.family'));
        click(family('Roboto Slab').querySelector('.family'));
        expect(Array.from(family('Roboto Slab').querySelectorAll('[data-variant]'), (li) => li.classList.contains('g-variant-hide'))).toEqual([false, false]);
    });

    it('works without a selection summary in the footer', async () => {
        await openWith(customPicker(remote('Lora', ['regular'], ['latin'], 'serif'), ''));
        click(variant('Lora', 'regular'));
        expect(checked('Lora')).toEqual(['regular']);
        click(selectButton());
        expect(field().value).toBe('family=Lora');
    });

    it('ignores a plain font name that is not one of the local fonts', async () => {
        await openWith(customPicker(remote('Lora', ['regular'], ['latin'], 'serif')), 'Arial, sans-serif');
        expect(checked('Lora')).toEqual([]);
        expect(document.querySelector('.g-particles-footer .font-selected').innerHTML).toBe('');
        click(selectButton());
        expect(field().value).toBe('');
    });

    it('shows the restored charsets as checked in the charset popover', async () => {
        await open('family=Open+Sans:700&subset=latin,cyrillic');
        const trigger = family('Open Sans').querySelector('.font-charsets-selected');
        fire(trigger, 'mouseover');
        const popover = popovers(trigger).getPopover();
        const inputs = Array.from(popover.$target[0].querySelectorAll('input'));
        expect(inputs.map((input) => [input.value, input.checked, input.disabled])).toEqual([['latin', true, true], ['cyrillic', true, false]]);

        // A second hover reuses the popover.
        fire(trigger, 'mouseover');
        expect(popovers(trigger).getPopover()).toBe(popover);
        expect(popover.$target[0].querySelectorAll('input')).toHaveLength(2);
    });

    it('lists the styles of a local font in a popover', async () => {
        await open();
        const trigger = document.querySelector('.g-font-variants-list');
        trigger.closest('[data-variants]').setAttribute('data-variants', '400,700,400italic,250');
        fire(trigger, 'mouseover');
        const popover = popovers(trigger).getPopover();
        fire(trigger, 'mouseover');
        expect(popovers(trigger).getPopover()).toBe(popover);
        popover.show();
        await flush(5);
        expect(Array.from(popover.$target[0].querySelectorAll('.genesis-popover-content > div'), (div) => div.textContent))
            .toEqual(['Normal 400', 'Bold 700', 'Normal 400 Italic', 'Unknown Variant']);
    });

    it('keeps unchecked categories unchecked when the category popover is reopened', async () => {
        await open();
        const categories = popovers('.font-category').getPopover();
        categories.show();
        const serif = categories.$target[0].querySelector('input[value="serif"]');
        serif.checked = false;
        fire(serif, 'change');
        categories.hide(null, false);
        categories.show();
        const states = Array.from(categories.$target[0].querySelectorAll('input'), (input) => [input.value, input.checked]);
        expect(states).toEqual([['sans-serif', true], ['serif', false]]);
        // Local fonts have no category checkbox and stay listed (regression: they were hidden).
        expect(visibleFonts()).toEqual(['MyLocal', 'Open Sans']);
    });

    it('falls back to the script sentence for an empty preview and skips unchanged previews', async () => {
        await open();
        const preview = document.querySelector('.font-preview');
        preview.value = '';
        fire(preview, 'keyup');
        expect(list().querySelector('.preview').textContent).toBe('Wizard boy Jack loves the grumpy Queen\'s fox.');

        list().querySelector('.preview').textContent = 'untouched';
        fire(preview, 'keyup');
        expect(list().querySelector('.preview').textContent).toBe('untouched');
    });

    it('reuses the picker of the same field and keeps its charset filter', async () => {
        await open();
        const subsets = popovers('.font-subsets').getPopover();
        subsets.show();
        const greek = subsets.$target[0].querySelector('input[value="greek"]');
        greek.checked = true;
        fire(greek, 'change');
        subsets.hide(null, false);

        mockFetch(() => ({ success: true, html: pickerHTML }));
        click(document.querySelector('[data-genesis-fontpicker]'));
        await flush();
        const lists = document.querySelectorAll('.g-fonts-list');
        expect(Array.from(lists[lists.length - 1].querySelectorAll(':scope > [data-font]:not(.g-font-hide)'), (li) => li.dataset.font)).toEqual(['Roboto Slab']);
    });

    it('labels the regular weight given as a number', () => {
        expect(new Fonts().mapVariant('400')).toBe('Normal 400');
    });
});

describe('particles/fonts hover popovers', () => {
    // Regression: the delegated handlers received a fresh dom() wrapper on every
    // mouseover, so the "PopoverDefined" guard never held and each hover stacked
    // another beforeshow listener that rebuilt the popover content again.
    const showCount = (trigger) => {
        const popover = popovers(trigger).getPopover();
        popover.hide(null, false);
        const display = vi.spyOn(popover, 'displayContent');
        display.mockClear();
        popover.show();
        return display.mock.calls.length;
    };

    it('builds the charset popover once however often it is hovered (regression)', async () => {
        await open();
        click(variant('Open Sans', 'regular'));
        const trigger = family('Open Sans').querySelector('.font-charsets-selected');
        fire(trigger, 'mouseover');
        const once = showCount(trigger);
        fire(trigger, 'mouseover');
        fire(trigger, 'mouseover');
        expect(showCount(trigger)).toBe(once);
    });

    it('builds the local styles popover once however often it is hovered (regression)', async () => {
        await open();
        const trigger = document.querySelector('.g-font-variants-list');
        fire(trigger, 'mouseover');
        const once = showCount(trigger);
        fire(trigger, 'mouseover');
        fire(trigger, 'mouseover');
        expect(showCount(trigger)).toBe(once);
    });
});
