import { beforeAll, describe, expect, it } from 'vitest';
import { click, finishModalAnimations, fire, flush, html, mockFetch } from '../../../helpers.js';

const picker = `
<div class="particle-search-wrapper"><input type="text"></div>
<span class="particle-search-total"></span>
<select data-g-icon-library><option value="">All</option><option value="font-awesome">FA</option><option value="custom">Custom</option></select>
<select data-g-icon-style><option value="">All</option><option value="solid">Solid</option><option value="brands">Brands</option></select>
<div data-g-icon-modifiers>
    <input type="checkbox" name="fa-2x" value="fa-2x">
    <input type="checkbox" name="fa-spin" value="fa-spin">
    <select name="rotate"><option value="fa-">none</option><option value="fa-rotate-90">90</option></select>
</div>
<div class="icons-wrapper">
    <span data-g-icon="fa fa-home" data-g-icon-library="font-awesome" data-g-icon-style="solid">home</span>
    <span data-g-icon="fa fa-github" data-g-icon-library="font-awesome" data-g-icon-style="brands">github</span>
    <span data-g-icon="my-star" data-g-icon-library="custom" data-g-icon-style="">star</span>
</div>
<div class="g-icon-preview"></div>
<button data-g-select>Select</button>`;

const page = (value = '') => html(`
<div data-genesis-container>
    <div class="g-icons">
        <input type="text" id="icon" name="icon" value="${value}">
        <span data-genesis-iconpicker="#icon" style="display:inline-block"><i class="far fa-hand-point-up picker"></i></span>
    </div>
</div>`);

const dialog = () => document.querySelector('.genesis-dialog');
const icon = (name) => dialog().querySelector(`[data-g-icon="${name}"]`);
const preview = () => dialog().querySelector('.g-icon-preview');

beforeAll(async () => {
    page();
    await import('@admin/particles/icons/index.js');
});

const open = async (value) => {
    page(value);
    const fetchMock = mockFetch(() => ({ success: true, html: picker }));
    click(document.querySelector('[data-genesis-iconpicker]'));
    await flush();
    return fetchMock;
};

describe('particles/icons', () => {
    it('loads the picker from the icons view', async () => {
        const fetchMock = await open('');
        expect(fetchMock.calls[0].url).toBe('/administrator/index.php?option=com_genesis&view=icons&format=json');
        expect(dialog().querySelector('[data-g-select]').disabled).toBe(true);
    });

    it('preselects the current multi-class icon and its modifiers (regression)', async () => {
        // Regression: stored values such as "fa fa-home fa-2x" were split into
        // tokens and compared with the whole icon name, so nothing was preselected.
        await open('fa fa-home  fa-2x fa-rotate-90');
        expect(icon('fa fa-home').classList.contains('active')).toBe(true);
        expect(icon('fa fa-github').classList.contains('active')).toBe(false);
        expect(dialog().querySelector('[name="fa-2x"]').checked).toBe(true);
        expect(dialog().querySelector('[name="fa-spin"]').checked).toBe(false);
        expect(dialog().querySelector('[name="rotate"]').value).toBe('fa-rotate-90');
        expect(preview().querySelector('i').className).toBe('fa fa-home fa-2x fa-rotate-90');
        expect(dialog().querySelector('[data-g-select]').disabled).toBe(false);

        await open('my-star');
        expect(icon('my-star').classList.contains('active')).toBe(true);
        expect(preview().querySelector('i').className).toBe('my-star');
    });

    it('builds the class list from the active icon and font-awesome modifiers and writes it to the field', async () => {
        await open('');
        click(icon('fa fa-home'));
        const spin = dialog().querySelector('[name="fa-spin"]');
        spin.checked = true;
        fire(spin, 'change');
        const rotate = dialog().querySelector('[name="rotate"]');
        rotate.value = 'fa-rotate-90';
        fire(rotate, 'change');
        expect(preview().querySelector('i').className).toBe('fa fa-home fa-spin fa-rotate-90');
        expect(preview().querySelector('span').textContent).toBe('fa fa-home');

        let input = null;
        document.getElementById('icon').addEventListener('input', () => { input = document.getElementById('icon').value; });
        click(dialog().querySelector('[data-g-select]'));
        expect(input).toBe('fa fa-home fa-spin fa-rotate-90');
        expect(document.querySelector('[data-genesis-iconpicker] i').className).toBe('fa fa-home fa-spin fa-rotate-90');
        expect(document.querySelector('.genesis-dialog').classList.contains('genesis-closing')).toBe(true);
    });

    it('ignores modifiers for non font-awesome icons', async () => {
        await open('');
        dialog().querySelector('[name="fa-2x"]').checked = true;
        click(icon('my-star'));
        expect(preview().querySelector('i').className).toBe('my-star');
    });

    it('filters icons by search, library and style and updates the total', async () => {
        await open('');
        const total = () => dialog().querySelector('.particle-search-total').textContent;
        const visible = () => Array.from(dialog().querySelectorAll('[data-g-icon]:not(.hide-icon)'), (el) => el.textContent);

        const search = dialog().querySelector('.particle-search-wrapper input');
        search.value = 'GIT';
        fire(search, 'keyup');
        expect(visible()).toEqual(['github']);
        expect(total()).toBe('1');

        search.value = '';
        const library = dialog().querySelector('[data-g-icon-library]');
        library.value = 'custom';
        fire(library, 'change');
        expect(visible()).toEqual(['star']);
        expect(dialog().querySelector('[data-g-icon-modifiers]').classList.contains('hide-options')).toBe(true);

        library.value = '';
        const style = dialog().querySelector('[data-g-icon-style]');
        style.value = 'solid';
        fire(style, 'change');
        expect(visible()).toEqual(['home']);
        expect(total()).toBe('1');
    });

    it('attaches a preview popover on first hover and removes it once hidden (regression)', async () => {
        await open('');
        const errors = [];
        const onError = (event) => errors.push(event.error);
        window.addEventListener('error', onError);
        // Regression: the module called popover.on(), which Popover instances do
        // not have; the delegated hover handler threw a TypeError.
        fire(icon('fa fa-github'), 'mouseover');
        window.removeEventListener('error', onError);
        expect(errors).toEqual([]);
        expect(icon('fa fa-github').hasAttribute('data-g-icon-popover')).toBe(true);

        const popover = (await import('@admin/ui/popover.js')).default.create(icon('fa fa-github'));
        popover.show();
        expect(popover.$target[0].isConnected).toBe(true);
        expect(popover.$target.find('h3').text()).toBe('fa fa-github');
        popover.hide(null, false);
        expect(popover.$target[0].isConnected).toBe(false);
    });

    it('shows the server response when there is nothing to pick', async () => {
        page();
        mockFetch(() => ({ success: false, html: '<p>No icon libraries</p>' }));
        click(document.querySelector('[data-genesis-iconpicker]'));
        await flush();
        expect(dialog().querySelector('.genesis-content').textContent).toBe('No icon libraries');
    });

    it('previews the typed classes and falls back for hidden previews', () => {
        page();
        const input = document.getElementById('icon');
        input.value = 'fa fa-star';
        fire(input, 'keyup');
        // jsdom has no layout: offsetWidth is 0, which the module treats as "icon not rendered".
        expect(document.querySelector('[data-genesis-iconpicker] i').className).toBe('far fa-hand-point-up picker');
        Object.defineProperty(document.querySelector('[data-genesis-iconpicker]'), 'offsetWidth', { value: 16 });
        fire(input, 'keyup');
        expect(document.querySelector('[data-genesis-iconpicker] i').className).toBe('fa fa-star');
    });
});

describe('particles/icons edge cases', () => {
    const openWith = async (markup, value = '', trigger = '<span data-genesis-iconpicker="#icon"><i class="far fa-hand-point-up picker"></i></span>') => {
        html(`<div data-genesis-container><div class="g-icons"><input type="text" id="icon" value="${value}">${trigger}</div></div>`);
        const fetchMock = mockFetch(() => (typeof markup === 'function' ? markup() : { success: true, html: markup }));
        click(document.querySelector('[data-genesis-iconpicker]'));
        await flush();
        return fetchMock;
    };

    it('does not open the picker without a matching field', async () => {
        html('<div data-genesis-container><span data-genesis-iconpicker="#missing"></span><span data-genesis-iconpicker="" id="empty"></span></div>');
        const fetchMock = mockFetch();
        click(document.querySelector('[data-genesis-iconpicker="#missing"]'));
        click(document.getElementById('empty'));
        await flush();
        expect(fetchMock).not.toHaveBeenCalled();
        expect(document.querySelector('.genesis-dialog')).toBeNull();
    });

    it('shows a plain text response when the picker cannot be loaded', async () => {
        const { textResponse } = await import('../../../helpers.js');
        await openWith(() => textResponse('Icons are unavailable'));
        expect(dialog().querySelector('.genesis-content').textContent).toBe('Icons are unavailable');
    });

    it('works with a minimal picker: no preview, filters, total or search', async () => {
        await openWith('<span data-g-icon="a">a</span><span data-g-icon="b">b</span><button data-g-select>Select</button>');
        click(icon('a'));
        click(icon('b'));
        expect(Array.from(dialog().querySelectorAll('[data-g-icon].active'), (el) => el.textContent)).toEqual(['b']);
        expect(dialog().querySelector('[data-g-select]').disabled).toBe(false);
        click(dialog().querySelector('[data-g-select]'));
        // Without a preview element there is no class list to write.
        expect(document.getElementById('icon').value).toBe('');
        expect(document.querySelector('[data-genesis-iconpicker] i').className).toBe('');
    });

    it('does not select anything until an icon is active', async () => {
        await openWith('<span data-g-icon="a">a</span><div class="g-icon-preview"></div><button data-g-select>Select</button>', 'old');
        click(dialog().querySelector('[data-g-select]'));
        expect(document.getElementById('icon').value).toBe('old');
        expect(dialog().classList.contains('genesis-closing')).toBe(false);
    });

    it('writes the field even when the trigger has no icon element', async () => {
        await openWith(picker, '', '<span data-genesis-iconpicker="#icon">pick</span>');
        click(icon('my-star'));
        click(dialog().querySelector('[data-g-select]'));
        expect(document.getElementById('icon').value).toBe('my-star');
        expect(document.querySelector('[data-genesis-iconpicker]').textContent).toBe('pick');
    });

    it('preselects icons that are not inside a scrollable wrapper', async () => {
        await openWith('<span data-g-icon="loose">loose</span><div class="g-icon-preview"></div>', 'loose');
        expect(icon('loose').classList.contains('active')).toBe(true);
        expect(preview().querySelector('span').textContent).toBe('loose');
    });

    it('escapes icon names in the preview and the hover popover', async () => {
        await openWith('<span data-g-icon="x&lt;b&gt;y">x</span><div class="g-icon-preview"></div>');
        click(dialog().querySelector('[data-g-icon]'));
        expect(preview().querySelector('span').textContent).toBe('x<b>y');
        expect(preview().querySelector('b')).toBeNull();

        const target = dialog().querySelector('[data-g-icon]');
        fire(target, 'mouseover');
        const popover = (await import('@admin/ui/popover.js')).default.create(target);
        fire(target, 'mouseover');
        expect((await import('@admin/ui/popover.js')).default.create(target)).toBe(popover);
        popover.show();
        expect(popover.$target.find('h3')[0].textContent).toBe('x<b>y');
        expect(popover.$target[0].querySelectorAll('i')).toHaveLength(5);
    });

    it('removes the preview popovers when the picker closes', async () => {
        await open('');
        fire(icon('fa fa-home'), 'mouseover');
        const popover = (await import('@admin/ui/popover.js')).default.create(icon('fa fa-home'));
        popover.show();
        expect(document.querySelectorAll('.genesis-popover').length).toBeGreaterThan(0);
        (await import('@admin/ui/modal.js')).default.close();
        finishModalAnimations();
        expect(document.querySelectorAll('.genesis-popover')).toHaveLength(0);
    });

    it('ignores typing in icon fields without a preview and restores the default icon for an empty value', () => {
        html('<div class="g-icons"><input type="text" id="lonely"></div>');
        expect(() => fire(document.getElementById('lonely'), 'keyup')).not.toThrow();

        page('fa fa-star');
        const trigger = document.querySelector('[data-genesis-iconpicker]');
        Object.defineProperty(trigger, 'offsetWidth', { value: 16 });
        const input = document.getElementById('icon');
        input.value = '';
        fire(input, 'keyup');
        expect(trigger.querySelector('i').className).toBe('far fa-hand-point-up picker');
    });
});

describe('particles/icons partial pickers', () => {
    const openMarkup = async (markup) => {
        page();
        mockFetch(() => ({ success: true, html: markup }));
        click(document.querySelector('[data-genesis-iconpicker]'));
        await flush();
    };
    const visible = () => Array.from(dialog().querySelectorAll('[data-g-icon]:not(.hide-icon)'), (el) => el.textContent);

    it('clears the preview when a modifier changes before any icon is picked', async () => {
        await open('');
        const spin = dialog().querySelector('[name="fa-spin"]');
        spin.checked = true;
        fire(spin, 'change');
        expect(preview().innerHTML).toBe('<i class="" aria-hidden="true"></i> <span></span>');
        expect(dialog().querySelector('[data-g-select]').disabled).toBe(true);
    });

    it('filters by style alone when there is no search, library, modifiers or total', async () => {
        await openMarkup('<select data-g-icon-style><option value="">All</option><option value="solid">Solid</option></select>'
            + '<span data-g-icon="a" data-g-icon-style="solid">a</span><span data-g-icon="b" data-g-icon-style="brands">b</span>');
        const style = dialog().querySelector('[data-g-icon-style]');
        style.value = 'solid';
        fire(style, 'change');
        expect(visible()).toEqual(['a']);
    });

    it('filters by library alone when there is no style field', async () => {
        await openMarkup('<select data-g-icon-library><option value="">All</option><option value="custom">Custom</option></select>'
            + '<span data-g-icon="a" data-g-icon-library="custom">a</span><span data-g-icon="b" data-g-icon-library="font-awesome">b</span>');
        const library = dialog().querySelector('select[data-g-icon-library]');
        library.value = 'custom';
        fire(library, 'change');
        expect(visible()).toEqual(['a']);
    });
});
