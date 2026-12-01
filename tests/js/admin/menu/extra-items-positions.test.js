import { describe, expect, it, vi } from 'vitest';
import '@admin/menu/extra-items.js';
import toastr from '@admin/ui/toastr.js';
import flags from '@admin/utils/flags-state.js';
import { click, flush, html, mockFetch } from '../../helpers.js';

// extra-items.js is also used by the Positions page to add a module or
// particle to a position. There the menu manager never ran StepOne, so the
// module-level manager is still null: this needs a fresh module registry.
const extras = `
    <div class="menu-editor-extras" data-mm-particle-stepone="/admin/positions/particle">
        <div data-lm-blocktype="particle" data-mm-type="particle" data-lm-subtype="logo">Logo</div>
        <button class="button" data-mm-select disabled>Select</button>
    </div>`;

const form = '<form method="post" action="/admin/positions/particle/validate"><input name="title" value="Logo"><button type="submit">Add</button></form>';

const page = () => html(`<div data-genesis-container>
    <div data-genesis-position='{"name":"sidebar","title":"Sidebar"}' data-genesis-position-name="sidebar">
        <ul><li data-pm-data='{"id":"m1"}'>Existing</li></ul>
    </div>
    <div class="genesis-content">${extras}</div>
</div>`);

const add = async (validate) => {
    const fetchMock = mockFetch((url) => (url.includes('validate') ? validate : { success: true, html: form }));
    click(document.querySelector('[data-lm-subtype="logo"]'));
    click(document.querySelector('[data-mm-select]'));
    await flush();
    click(document.querySelector('.genesis-content button[type="submit"]'));
    await flush();
    return fetchMock;
};

describe('menu/extra-items on the Positions page', () => {
    it('appends the new module card to its position and flags the pending change', async () => {
        page();
        const success = vi.spyOn(toastr, 'success');
        flags.set('pending', false);
        const fetchMock = await add({ success: true, position: 'sidebar', html: '<li data-pm-data=\'{"id":"m2"}\'>Logo</li>' });

        expect(fetchMock.calls[1].url).toBe('/admin/positions/particle/validate');
        const cards = Array.from(document.querySelectorAll('[data-genesis-position-name="sidebar"] > ul > li')).map((card) => card.textContent);
        expect(cards).toEqual(['Existing', 'Logo']);
        expect(flags.get('pending')).toBe(true);
        expect(success).toHaveBeenCalled();
    });

    it('does not add anything when the position is unknown or the answer has no markup', async () => {
        page();
        await add({ success: true, position: 'footer' });
        expect(document.querySelectorAll('[data-genesis-position-name="sidebar"] li')).toHaveLength(1);

        page();
        await add({ success: true, position: 'sidebar' });
        expect(document.querySelectorAll('[data-genesis-position-name="sidebar"] li')).toHaveLength(1);
    });
});
