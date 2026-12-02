// Settings tabs (forms/fields/container/tabs.html.twig) are switched by the
// delegated '.g-tabs a' handlers in lm/index.js.
import { beforeAll, describe, expect, it } from 'vitest';
import { html } from '../../helpers.js';

const tabs = () => html(`
    <div class="genesis-tabs-container">
        <div class="g-tabs" role="tablist">
            <ul role="presentation">
                <li role="presentation" class="active"><a href="#" id="t0" role="tab" aria-controls="p0" aria-expanded="true" aria-selected="true"><span>Content</span></a></li>
                <li role="presentation"><a href="#" id="t1" role="tab" aria-controls="p1" aria-expanded="false" aria-selected="false"><span>Style</span></a></li>
                <li role="presentation"><a href="#" id="t2" role="tab" aria-controls="p2" aria-expanded="false" aria-selected="false"><span>Advanced</span></a></li>
            </ul>
        </div>
        <div class="g-panes">
            <div class="g-pane active" role="tabpanel" id="p0" aria-expanded="true"></div>
            <div class="g-pane" role="tabpanel" id="p1" aria-expanded="false"></div>
            <div class="g-pane" role="tabpanel" id="p2" aria-expanded="false"></div>
        </div>
    </div>`);

const state = () => ['0', '1', '2'].map((index) => {
    const tab = document.querySelector('#t' + index);
    const pane = document.querySelector('#p' + index);
    return {
        tabActive: tab.parentElement.classList.contains('active'),
        selected: tab.getAttribute('aria-selected'),
        expanded: tab.getAttribute('aria-expanded'),
        paneActive: pane.classList.contains('active'),
        paneExpanded: pane.getAttribute('aria-expanded')
    };
});

const activeOnly = (active) => [0, 1, 2].map((index) => index === active
    ? { tabActive: true, selected: 'true', expanded: 'true', paneActive: true, paneExpanded: 'true' }
    : { tabActive: false, selected: 'false', expanded: 'false', paneActive: false, paneExpanded: 'false' });

describe('lm/index: settings tabs', () => {
    beforeAll(async () => {
        await import('@admin/lm/index.js');
    });

    it('activates the clicked tab and its pane with aria-selected and aria-expanded', () => {
        tabs();
        document.querySelector('#t1 span').dispatchEvent(new MouseEvent('mouseup', { bubbles: true, cancelable: true }));
        expect(state()).toEqual(activeOnly(1));

        document.querySelector('#t2').dispatchEvent(new MouseEvent('mouseup', { bubbles: true, cancelable: true }));
        expect(state()).toEqual(activeOnly(2));
    });

    it('switches tabs from the keyboard with Enter and Space', () => {
        tabs();
        const enter = new KeyboardEvent('keydown', { bubbles: true, cancelable: true, keyCode: 13 });
        document.querySelector('#t2').dispatchEvent(enter);
        expect(enter.defaultPrevented).toBe(true);
        expect(state()).toEqual(activeOnly(2));

        document.querySelector('#t0').dispatchEvent(new KeyboardEvent('keydown', { bubbles: true, cancelable: true, keyCode: 32 }));
        expect(state()).toEqual(activeOnly(0));

        document.querySelector('#t1').dispatchEvent(new KeyboardEvent('keydown', { bubbles: true, cancelable: true, keyCode: 65 }));
        expect(state()).toEqual(activeOnly(0));

        // Legacy key code reported through 'which'.
        const legacy = new KeyboardEvent('keydown', { bubbles: true, cancelable: true });
        Object.defineProperty(legacy, 'which', { value: 13 });
        document.querySelector('#t1').dispatchEvent(legacy);
        expect(state()).toEqual(activeOnly(1));
    });

    it('moves to and selects the next, previous, first and last tab with the arrow, Home and End keys', () => {
        tabs();
        const key = (id, keyCode) => {
            const event = new KeyboardEvent('keydown', { bubbles: true, cancelable: true, keyCode });
            document.querySelector('#' + id).dispatchEvent(event);
            return event;
        };

        expect(key('t0', 39).defaultPrevented).toBe(true); // Right
        expect(state()).toEqual(activeOnly(1));
        expect(document.activeElement.id).toBe('t1');

        key('t1', 39);
        key('t2', 39); // wraps to the first tab
        expect(state()).toEqual(activeOnly(0));
        expect(document.activeElement.id).toBe('t0');

        key('t0', 37); // Left wraps to the last tab
        expect(state()).toEqual(activeOnly(2));

        key('t2', 36); // Home
        expect(state()).toEqual(activeOnly(0));
        key('t0', 35); // End
        expect(state()).toEqual(activeOnly(2));
        expect(document.activeElement.id).toBe('t2');

        // Up and Down are left to the page.
        expect(key('t2', 40).defaultPrevented).toBe(false);
        expect(state()).toEqual(activeOnly(2));
    });

    it('prevents the default navigation of tab links', () => {
        tabs();
        const click = new MouseEvent('click', { bubbles: true, cancelable: true });
        document.querySelector('#t1').dispatchEvent(click);
        expect(click.defaultPrevented).toBe(true);
    });
});
