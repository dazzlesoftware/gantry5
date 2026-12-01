import { beforeAll, describe, expect, it } from 'vitest';
import { flush, html } from '../../helpers.js';

let showWhen;
beforeAll(async () => {
    showWhen = (await import('@admin/fields/show-when.js')).default;
});

const providers = {
    manual: { capabilities: [], orderings: {} },
    joomla: { capabilities: ['categories', 'tags'], orderings: { date: 'Date', title: 'Title' } },
    wordpress: { capabilities: ['categories'], orderings: { title: 'Title', random: 'Random' } }
};

const setup = (source = 'manual') => html(`
<form>
    <select name="content.source" data-content-providers='${JSON.stringify(providers)}'>
        <option value="manual">Manual</option>
        <option value="joomla">Joomla</option>
        <option value="wordpress">WordPress</option>
    </select>
    <div id="manual" data-show-when='{"field":"content.source","value":"manual"}'></div>
    <div id="not-manual" data-show-when='{"field":"content.source","not":["manual"]}'></div>
    <div id="tags" data-show-when='{"field":"content.source","not":"manual","capability":"tags"}'></div>
    <div id="both" data-show-when='{"field":"content.source","capability":["categories","tags"]}'></div>
    <div id="orphan" data-show-when='{"field":"missing","value":"x"}'></div>
    <div id="broken" data-show-when='{not json' style="display:none" hidden></div>
    <select name="ordering" data-content-ordering="content.source">
        <option value="date">Date</option><option value="title">Title</option><option value="random">Random</option>
    </select>
</form>`).querySelector('select').value = source;

const visible = (id) => {
    const element = document.getElementById(id);
    return !element.hidden && element.style.display !== 'none';
};

const choose = (value) => {
    const select = document.querySelector('[name="content.source"]');
    select.value = value;
    select.dispatchEvent(new Event('change', { bubbles: true }));
};

describe('fields/show-when', () => {
    it('applies value / not / capability rules', () => {
        setup('manual');
        showWhen.update();
        expect(['manual', 'not-manual', 'tags', 'both', 'orphan'].map(visible)).toEqual([true, false, false, false, true]);

        choose('joomla');
        expect(['manual', 'not-manual', 'tags', 'both'].map(visible)).toEqual([false, true, true, true]);

        choose('wordpress');
        expect(['manual', 'not-manual', 'tags', 'both'].map(visible)).toEqual([false, true, false, false]);
    });

    it('keeps fields visible without their controlling field and ignores malformed rules', () => {
        setup('manual');
        showWhen.update();
        expect(visible('orphan')).toBe(true);
        // A malformed rule is left exactly as it was.
        expect(document.getElementById('broken').hidden).toBe(true);
    });

    it('disables orderings the provider does not support and moves the selection', () => {
        setup('joomla');
        const ordering = document.querySelector('[name="ordering"]');
        ordering.value = 'random';
        showWhen.update();
        const state = () => Array.from(ordering.options).map((option) => [option.value, option.disabled, option.hidden]);
        expect(state()).toEqual([['date', false, false], ['title', false, false], ['random', true, true]]);
        expect(ordering.value).toBe('date');

        choose('wordpress');
        expect(state()).toEqual([['date', true, true], ['title', false, false], ['random', false, false]]);
        expect(ordering.value).toBe('title');

        // A provider without orderings leaves the select alone.
        choose('manual');
        expect(ordering.value).toBe('title');
    });

    it('treats invalid provider JSON as no capabilities', () => {
        html(`<form><input name="src" value="x" data-content-providers="{oops">
            <div id="cap" data-show-when='{"field":"src","capability":"tags"}'></div></form>`);
        showWhen.update();
        expect(visible('cap')).toBe(false);
    });

    it('re-evaluates when settings markup is injected later (modals)', async () => {
        html('<form><input name="mode" value="a"></form>');
        const form = document.querySelector('form');
        form.insertAdjacentHTML('beforeend', '<div id="later" data-show-when=\'{"field":"mode","value":"b"}\'></div>');
        await flush();
        expect(visible('later')).toBe(false);
    });
});
