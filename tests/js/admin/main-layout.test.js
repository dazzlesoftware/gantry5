import { beforeAll, describe, expect, it, vi } from 'vitest';
import { adminContainer, click, flush, formBody, mockFetch } from '../helpers.js';

// Saving from the layout manager page: main.js serialises the layout built by
// lm/index.js. The page markup must exist before the bundle runs, like on a
// real layout page.
let Genesis;

const layout = [{
    id: 's1', type: 'section', attributes: {}, children: [
        { id: 'g1', type: 'grid', attributes: {}, children: [
            { id: 'b1', type: 'block', attributes: { size: 100 }, children: [] }
        ] }
    ]
}];

beforeAll(async () => {
    window.GenesisTranslate = (key) => ({
        GENESIS_PLATFORM_JS_SAVE_SUCCESS: '{{type}} {{verb}} been saved.',
        GENESIS_PLATFORM_SAVED: 'saved'
    })[key] || key;
    window.Genesis = { tips: { reload: vi.fn(), get: vi.fn(), remove: vi.fn() } };
    adminContainer(`<button class="button-save" data-save="Layout">Save</button>
        <div data-lm-container><div data-lm-root data-lm-page="default"></div></div>`);
    const root = document.querySelector('[data-lm-root]');
    root.setAttribute('data-lm-root', JSON.stringify(layout));
    root.setAttribute('data-lm-preset', JSON.stringify({ name: 'my_preset' }));
    Genesis = (await import('@admin/main.js')).default;
    await flush();
});

describe('save button on the layout page', () => {
    it('posts the serialised layout and its preset, then clears the pending changes', async () => {
        const fetch = mockFetch(() => ({ success: true }));
        const pending = vi.spyOn(Genesis.lm.layoutmanager, 'updatePendingChanges');
        click(document.querySelector('.button-save'));
        await flush();

        const body = formBody(fetch.calls[0].body);
        expect(JSON.parse(body.preset)).toEqual({ name: 'my_preset' });
        expect(JSON.parse(body.layout)).toEqual(Genesis.lm.builder.serialize());
        expect(JSON.parse(body.layout)[0].id).toBe('s1');
        // The saved state is what the page compares against to show pending changes.
        expect(Genesis.lm.savestate.getData()).toEqual(Genesis.lm.builder.serialize(null, true));
        expect(pending).toHaveBeenCalledTimes(1);
        expect(document.querySelector('#g-notifications-container').textContent).toContain('Layout has been saved.');
    });

    it('sends the default preset when the page has none', async () => {
        document.querySelector('[data-lm-root]').removeAttribute('data-lm-preset');
        const fetch = mockFetch(() => ({ success: true }));
        click(document.querySelector('.button-save'));
        await flush();
        expect(formBody(fetch.calls[0].body).preset).toBe('default');
    });
});
