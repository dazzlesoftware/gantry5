import { beforeEach, describe, expect, it, vi } from 'vitest';
import Selectize from '@admin/ui/selectize.js';
import { click, fire, flush, jsonResponse, mockFetch } from '../../helpers.js';

const KEY = { BACKSPACE: 8, TAB: 9, RETURN: 13, ESC: 27, LEFT: 37, UP: 38, RIGHT: 39, DOWN: 40, A: 65 };

const select = (attributes = '', inner = `
    <option value="">Choose…</option>
    <option value="apple">Apple</option>
    <option value="banana" selected>Banana</option>
    <option value="cherry">Cherry</option>`) => {
    document.body.innerHTML = `<form><select name="fruit" ${attributes}>${inner}</select></form>`;
    return document.querySelector('select');
};

const create = (element, options) => {
    Selectize.initialize(element, options);
    return Selectize.getInstance(element);
};

const type = (instance, value) => {
    const input = instance.$control_input[0];
    input.value = value;
    fire(input, 'keyup', { keyCode: value.charCodeAt(value.length - 1) || 0 }, KeyboardEvent);
};

const key = (instance, keyCode, init = {}) => fire(instance.$control_input[0], 'keydown', { keyCode, ...init }, KeyboardEvent);

const optionValues = (instance) => Array.from(instance.$dropdown_content[0].querySelectorAll('[data-selectable]'))
    .map((option) => option.getAttribute('data-value'));

const itemValues = (instance) => Array.from(instance.$control[0].querySelectorAll('.g-item'))
    .map((item) => item.getAttribute('data-value'));

describe('ui/selectize', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
    });

    describe('single select', () => {
        it('reads options and the selected value from the native select and replaces it', () => {
            const element = select();
            const instance = create(element);

            expect(instance).toBeInstanceOf(Selectize);
            expect(instance.options.mode).toBe('single');
            expect(Object.keys(instance.Options)).toEqual(['apple', 'banana', 'cherry']);
            expect(instance.getValue()).toBe('banana');
            expect(element.classList.contains('selectized')).toBe(true);
            expect(element.style.display).toBe('none');
            expect(element.getAttribute('tabindex')).toBe('-1');
            expect(element.previousElementSibling).toBe(instance.$wrapper[0]);
            expect(instance.$wrapper.hasClass('g-selectize-control')).toBe(true);
            expect(instance.$wrapper.attribute('role')).toBe('combobox');
            // the empty option becomes the placeholder, shown only while nothing is selected
            expect(instance.options.placeholder).toBe('Choose…');
            expect(instance.$control_input.attribute('placeholder')).toBeNull();
            expect(itemValues(instance)).toEqual(['banana']);
            expect(instance.$control[0].querySelector('.g-item').textContent).toBe('Banana');
            // the native select only keeps the selected option
            expect(Array.from(element.options).map((option) => [option.value, option.selected])).toEqual([['banana', true]]);
        });

        it('does not initialize the same control twice', () => {
            const element = select();
            const first = create(element);
            Selectize.initialize(element);
            expect(Selectize.getInstance(element)).toBe(first);
            expect(document.querySelectorAll('.g-selectize-control')).toHaveLength(1);
            expect(Selectize.getInstance(null)).toBeNull();
        });

        it('setValue replaces the item, emits change once and updates the native select', () => {
            const element = select();
            const instance = create(element);
            const onChange = vi.fn();
            const nativeChange = vi.fn();
            instance.on('change', onChange);
            instance.input.on('change', nativeChange);

            instance.setValue('cherry');
            expect(instance.getValue()).toBe('cherry');
            expect(itemValues(instance)).toEqual(['cherry']);
            expect(element.value).toBe('cherry');
            expect(onChange).toHaveBeenCalledTimes(1);
            expect(onChange).toHaveBeenCalledWith('cherry');
            expect(nativeChange).toHaveBeenCalledWith('cherry', instance);

            instance.setValue('cherry', true);
            expect(onChange).toHaveBeenCalledTimes(1);

            // unknown values are ignored
            instance.setValue('durian');
            expect(instance.getValue()).toBe('');
            expect(element.innerHTML).toBe('<option value="" selected="selected"></option>');
        });

        it('opens on focus, filters and highlights while typing, selects with Enter', async () => {
            const instance = create(select());
            instance.focus();
            await flush();

            expect(instance.isFocused).toBe(true);
            expect(instance.isOpen).toBe(true);
            expect(instance.$dropdown[0].style.display).toBe('block');
            expect(instance.$wrapper.attribute('aria-expanded')).toBe('true');
            expect(optionValues(instance)).toEqual(['apple', 'banana', 'cherry']);
            // single mode: the selected option is the active one
            expect(instance.$activeOption.attribute('data-value')).toBe('banana');
            expect(instance.getOption('banana').hasClass('g-selected')).toBe(true);

            type(instance, 'ch');
            expect(optionValues(instance)).toEqual(['cherry']);
            const highlighted = instance.$dropdown_content[0].querySelectorAll('.g-highlight');
            expect(Array.from(highlighted).map((span) => span.textContent)).toEqual(['Ch']);

            key(instance, KEY.RETURN);
            expect(instance.getValue()).toBe('cherry');
            expect(instance.$control_input.value()).toBe('');
        });

        it('navigates options with the arrow keys and closes with Escape', async () => {
            const instance = create(select());
            instance.focus();
            await flush();

            key(instance, KEY.DOWN);
            expect(instance.$activeOption.attribute('data-value')).toBe('cherry');
            key(instance, KEY.DOWN); // last option stays active
            expect(instance.$activeOption.attribute('data-value')).toBe('cherry');
            key(instance, KEY.UP);
            key(instance, KEY.UP);
            expect(instance.$activeOption.attribute('data-value')).toBe('apple');
            // ctrl+n / ctrl+p behave like down / up
            key(instance, 78, { ctrlKey: true });
            expect(instance.$activeOption.attribute('data-value')).toBe('banana');
            key(instance, 80, { ctrlKey: true });
            expect(instance.$activeOption.attribute('data-value')).toBe('apple');

            const escape = key(instance, KEY.ESC);
            expect(escape.defaultPrevented).toBe(true);
            expect(instance.isOpen).toBe(false);
            expect(instance.$dropdown[0].style.display).toBe('none');

            key(instance, KEY.DOWN);
            expect(instance.isOpen).toBe(true);
        });

        it('selects the active option with Tab when selectOnTab is enabled (regression)', async () => {
            const instance = create(select(), { selectOnTab: true });
            instance.focus();
            await flush();
            key(instance, KEY.DOWN);
            let tab;
            expect(() => { tab = key(instance, KEY.TAB); }).not.toThrow();
            expect(instance.getValue()).toBe('cherry');
            // a single select is full afterwards: Tab moves on to the next field
            expect(tab.defaultPrevented).toBe(false);
        });

        it('selects an option with the mouse and sets the hovered option active', async () => {
            const instance = create(select());
            instance.focus();
            await flush();
            const apple = instance.getOption('apple')[0];
            fire(apple, 'mouseover', {}, MouseEvent);
            expect(instance.$activeOption[0]).toBe(apple);
            fire(apple, 'mousedown', { button: 0 }, MouseEvent);
            expect(instance.getValue()).toBe('apple');
        });

        it('closes and resets the textbox when focus leaves', async () => {
            const instance = create(select());
            instance.focus();
            await flush();
            type(instance, 'zz');
            expect(instance.hasOptions).toBe(false);
            expect(instance.isOpen).toBe(false);

            const outside = document.createElement('button');
            document.body.appendChild(outside);
            fire(outside, 'mousedown', {}, MouseEvent);
            expect(instance.isFocused).toBe(false);
            expect(instance.$control_input.value()).toBe('');
            expect(instance.getValue()).toBe('banana');
        });

        it('honours a disabled native select', () => {
            const instance = create(select('disabled'));
            expect(instance.isDisabled).toBe(true);
            expect(instance.isLocked).toBe(true);
            expect(instance.$control.hasClass('g-disabled')).toBe(true);
            expect(instance.$control_input.attribute('tabindex')).toBe('-1');
            instance.focus();
            expect(instance.isFocused).toBe(false);

            instance.enable();
            expect(instance.isDisabled).toBe(false);
            expect(instance.input[0].disabled).toBe(false);
            expect(instance.$control.hasClass('g-locked')).toBe(false);
        });

        it('renders option groups with headers', async () => {
            const instance = create(select('', `
                <optgroup label="Fruit"><option value="apple">Apple</option></optgroup>
                <optgroup label="Veg"><option value="leek">Leek</option><option value="apple">Apple</option></optgroup>`));
            expect(instance.Options.apple.optgroup).toEqual(['Fruit', 'Veg']);
            instance.focus();
            await flush();
            const groups = Array.from(instance.$dropdown_content[0].querySelectorAll('.g-optgroup'));
            expect(groups.map((group) => group.getAttribute('data-group'))).toEqual(['Fruit', 'Veg']);
            expect(groups[0].querySelector('.g-optgroup-header').textContent).toBe('Fruit');
            expect(groups[1].getAttribute('role')).toBe('group');
            expect(Array.from(groups[1].querySelectorAll('[data-value]')).map((option) => option.getAttribute('data-value'))).toEqual(['apple', 'leek']);
        });

        it('names its search input like the control it replaces', () => {
            const named = (attributes, before = '') => {
                document.body.innerHTML = `${before}<form><select name="fruit" ${attributes}><option value="apple" selected>Apple</option></select></form>`;
                return create(document.querySelector('select')).$control_input.attribute('aria-label');
            };
            expect(named('aria-label="Outlines" title="Ignored"')).toBe('Outlines');
            expect(named('title="Fruit title"')).toBe('Fruit title');
            expect(named('id="fruit-field"', '<label for="fruit-field"> Fruit label </label>')).toBe('Fruit label');
            expect(named('id="unlabelled" placeholder="Pick a fruit"')).toBe('Pick a fruit');
            expect(named('')).toBeNull();
        });

        it('keeps the tree item role for the options of the dropdown, not for the selected item', async () => {
            const instance = create(select());
            const item = instance.$control[0].querySelector('.g-item');
            expect(item.hasAttribute('role')).toBe(false);
            expect(item.hasAttribute('aria-selected')).toBe(false);
            expect(item.hasAttribute('aria-label')).toBe(false);
            // the combobox is named by the selected item
            expect(instance.$wrapper.attribute('aria-labelledby')).toBe(item.id);

            instance.focus();
            await flush();
            const options = Array.from(instance.$dropdown_content[0].querySelectorAll('[data-selectable]'));
            expect(options.length).toBeGreaterThan(0);
            options.forEach((option) => {
                expect(option.getAttribute('role')).toBe('treeitem');
                expect(option.closest('[role="tree"]')).toBe(instance.$dropdown_content[0]);
            });

            const multi = create(select('multiple'));
            multi.addItem('apple');
            multi.$control[0].querySelectorAll('.g-item').forEach((selected) => {
                expect(selected.hasAttribute('role')).toBe(false);
                expect(selected.hasAttribute('aria-selected')).toBe(false);
            });
        });

        it('escapes labels in rendered options and items', () => {
            const instance = create(select('', '<option value="x" selected>&lt;img src=x onerror=alert(1)&gt;</option>'));
            const item = instance.$control[0].querySelector('.g-item');
            expect(item.querySelector('img')).toBeNull();
            expect(item.textContent).toBe('<img src=x onerror=alert(1)>');
        });
    });

    describe('multi select / tags', () => {
        const tags = (value = 'red green', options = {}) => {
            document.body.innerHTML = `<input type="text" name="tags" value="${value}">`;
            return create(document.querySelector('input'), { create: true, ...options });
        };

        it('initializes items from a delimited input value', () => {
            const instance = tags();
            expect(instance.options.mode).toBe('multi');
            expect(instance.items).toEqual(['red', 'green']);
            expect(itemValues(instance)).toEqual(['red', 'green']);
            expect(instance.$control[0].querySelector('.g-remove-single-item')).not.toBeNull();
            expect(document.querySelector('input[name="tags"]').value).toBe('red green');
        });

        it('creates a tag from typed text with Enter on the create option and with the delimiter', async () => {
            const instance = tags();
            instance.focus();
            await flush();
            type(instance, 'blue');
            const createOption = instance.$dropdown_content[0].querySelector('.g-create');
            expect(createOption.textContent).toBe('Add blue…');
            expect(instance.$activeOption[0]).toBe(createOption);

            key(instance, KEY.RETURN);
            expect(instance.items).toEqual(['red', 'green', 'blue']);
            expect(document.querySelector('input[name="tags"]').value).toBe('red green blue');

            instance.$control_input[0].value = 'pink';
            fire(instance.$control_input[0], 'keypress', { keyCode: 32 }, KeyboardEvent);
            expect(instance.items).toEqual(['red', 'green', 'blue', 'pink']);
        });

        it('honours createFilter and maxItems', async () => {
            const instance = tags('', { createFilter: '^[a-z]+$', maxItems: 2 });
            expect(instance.canCreate('UPPER')).toBe(false);
            expect(instance.canCreate('lower')).toBe(true);
            expect(instance.createItem('UPPER')).toBe(false);
            instance.createItem('one');
            instance.createItem('two');
            expect(instance.isFull()).toBe(true);
            expect(instance.$control.hasClass('g-full')).toBe(true);
            instance.createItem('three');
            expect(instance.items).toEqual(['one', 'two']);

            const filtered = tags('', { createFilter: (input) => input !== 'nope' });
            expect(filtered.canCreate('nope')).toBe(false);
            expect(tags('', { createFilter: /^\d+$/ }).canCreate('12')).toBe(true);
        });

        it('creates options through an async create callback', () => {
            let done;
            const instance = tags('', { create: (input, callback) => { done = callback; } });
            expect(instance.createItem('later')).toBe(true);
            expect(instance.isLocked).toBe(true);
            done({ value: 'later-id', text: 'Later' });
            expect(instance.isLocked).toBe(false);
            expect(instance.items).toEqual(['later-id']);
            expect(instance.$control[0].querySelector('.g-item').textContent).toContain('Later');
        });

        it('removes items with the × button and with Backspace', async () => {
            const instance = tags('a b c');
            const onRemove = vi.fn();
            instance.on('item_remove', onRemove);

            click(instance.getItem('b')[0].querySelector('.g-remove-single-item'));
            expect(instance.items).toEqual(['a', 'c']);
            expect(onRemove).toHaveBeenCalledWith('b', expect.anything());

            instance.focus();
            await flush();
            key(instance, KEY.BACKSPACE);
            expect(instance.items).toEqual(['a']);
        });

        it('onDelete can veto removals', async () => {
            const instance = tags('a b', { onDelete: () => false });
            instance.focus();
            await flush();
            key(instance, KEY.BACKSPACE);
            expect(instance.items).toEqual(['a', 'b']);
        });

        it('selects every item with Ctrl+A and deletes the selection', async () => {
            const instance = tags('a b c');
            instance.focus();
            await flush();
            fire(document, 'keydown', { keyCode: 17, ctrlKey: true }, KeyboardEvent);
            key(instance, KEY.A, { ctrlKey: true });
            expect(instance.$activeItems).toHaveLength(3);
            expect(instance.isInputHidden).toBe(true);
            key(instance, KEY.BACKSPACE);
            expect(instance.items).toEqual([]);
            expect(instance.$control.hasClass('g-has-items')).toBe(false);
        });

        it('moves the caret between items with the arrow keys', async () => {
            const instance = tags('a b c');
            instance.focus();
            await flush();
            expect(instance.caretPos).toBe(3);
            key(instance, KEY.LEFT);
            key(instance, KEY.LEFT);
            expect(instance.caretPos).toBe(1);
            const children = Array.from(instance.$control[0].children);
            expect(children.indexOf(instance.$control_input[0])).toBe(1);

            instance.createItem('x');
            expect(instance.items).toEqual(['a', 'x', 'b', 'c']);
            key(instance, KEY.RIGHT);
            expect(instance.caretPos).toBe(3);
        });

        it('clicking an item makes it active; shift-click selects a range', () => {
            const instance = tags('a b c d');
            fire(instance.getItem('b')[0], 'mousedown', {}, MouseEvent);
            expect(instance.$activeItems.map((item) => item.getAttribute('data-value'))).toEqual(['b']);

            fire(document, 'keydown', { shiftKey: true, keyCode: 16 }, KeyboardEvent);
            fire(instance.getItem('d')[0], 'mousedown', {}, MouseEvent);
            expect(instance.$activeItems.map((item) => item.getAttribute('data-value'))).toEqual(['b', 'c', 'd']);
        });

        it('splits pasted text on the delimiter', async () => {
            const instance = tags('');
            instance.$control_input[0].value = 'one two  three';
            fire(instance.$control_input[0], 'paste');
            await flush();
            expect(instance.items).toEqual(['one', 'two', 'three']);
        });

        it('treats a bare "multiple" attribute as a multi select (regression)', () => {
            document.body.innerHTML = '<select multiple name="m"><option value="a" selected>A</option><option value="b" selected>B</option></select>';
            const instance = create(document.querySelector('select'));
            expect(instance.options.mode).toBe('multi');
            expect(instance.items).toEqual(['a', 'b']);
            expect(instance.getValue()).toEqual(['a', 'b']);
        });

        it('hides selected options from the dropdown', async () => {
            document.body.innerHTML = '<select multiple name="m"><option value="a" selected>A</option><option value="b">B</option></select>';
            const instance = create(document.querySelector('select'));
            expect(instance.options.hideSelected).toBe(true);
            instance.focus();
            await flush();
            expect(optionValues(instance)).toEqual(['b']);
            // multiple selects return arrays
            expect(instance.getValue()).toEqual(['a']);
        });
    });

    it('remembers the value before the latest change so a cancelled outline switch can revert it (regression)', () => {
        // utils/ajaxify-links.js reverts the outline selector with setValue(getPreviousValue())
        const instance = create(select());
        instance.addItem('apple'); // accepted switch from banana
        expect(instance.getPreviousValue()).toBe('banana');
        instance.addItem('cherry'); // switch that gets cancelled
        expect(instance.getPreviousValue()).toBe('apple');
        instance.setValue(instance.getPreviousValue());
        expect(instance.getValue()).toBe('apple');
        expect(instance.getPreviousValue()).toBe('cherry');

        instance.setValue('banana');
        expect(instance.getPreviousValue()).toBe('apple');
    });

    describe('option management', () => {
        it('adds, updates and clears options', () => {
            const instance = create(select());
            const onAdd = vi.fn();
            instance.on('option_add', onAdd);
            instance.addOption([{ value: 'kiwi', text: 'Kiwi' }, { value: 'apple', text: 'dup' }]);
            expect(onAdd).toHaveBeenCalledTimes(1);
            expect(instance.Options.kiwi.text).toBe('Kiwi');
            expect(instance.Options.apple.text).toBe('Apple');

            instance.updateOption('banana', { value: 'plantain', text: 'Plantain' });
            expect(instance.items).toEqual(['plantain']);
            expect(instance.Options.banana).toBeUndefined();
            expect(instance.$control[0].querySelector('.g-item').textContent).toBe('Plantain');
            expect(() => instance.updateOption('kiwi', {})).toThrow('Value must be set in option data');

            instance.clearOptions();
            expect(instance.Options).toEqual({});
            expect(instance.items).toEqual([]);
        });

        it('removes an option that is not selected (regression)', () => {
            const instance = create(select());
            const onRemove = vi.fn();
            instance.on('option_remove', onRemove);
            expect(() => instance.removeOption('apple')).not.toThrow();
            expect(instance.Options.apple).toBeUndefined();
            expect(onRemove).toHaveBeenCalledWith('apple');

            instance.removeOption('banana');
            expect(instance.items).toEqual([]);
        });

        it('manages option groups', () => {
            const instance = create(select());
            const events = [];
            instance.on('optgroup_add', (id) => events.push(['add', id]));
            instance.on('optgroup_remove', (id) => events.push(['remove', id]));
            instance.on('optgroup_clear', () => events.push(['clear']));
            instance.addOptionGroup('g1', { label: 'Group 1' });
            instance.removeOptionGroup('g1');
            instance.removeOptionGroup('missing');
            instance.clearOptionGroups();
            expect(events).toEqual([['add', 'g1'], ['remove', 'g1'], ['clear']]);
        });

        it('uses a custom score function and validates it', () => {
            const instance = create(select(), { score: () => (item) => (item.value === 'cherry' ? 1 : 0) });
            expect(instance.search('anything').items.map((item) => item.id)).toEqual(['cherry']);

            const broken = create((() => {
                document.body.insertAdjacentHTML('beforeend', '<select id="b"><option value="a">A</option></select>');
                return document.getElementById('b');
            })(), { score: () => 'nope' });
            expect(() => broken.search('a')).toThrow('Selectize "score" setting must be a function that returns a function');
        });

        it('caches rendered options and clears the cache on demand', () => {
            const instance = create(select());
            const first = instance.render('option', instance.Options.apple);
            expect(instance.render('option', instance.Options.apple)).toBe(first);
            instance.clearCache('option');
            expect(instance.render('option', instance.Options.apple)).not.toBe(first);
            instance.clearCache();
            expect(instance.renderCache).toEqual({});
        });

        it('renders subtitles when enabled', () => {
            const instance = create(select(), { Subtitles: true });
            const option = instance.render('option', instance.Options.apple);
            expect(option.querySelector('.g-option-subtitle').textContent).toBe('apple');
        });
    });

    describe('remote options', () => {
        it('searches remote options through the AJAX endpoint and shows the results', async () => {
            vi.useFakeTimers();
            const fetchMock = mockFetch((url) => {
                const params = new URL(url, 'http://localhost/').searchParams;
                if (params.get('ids')) return { data: [{ items: [{ value: '7', text: 'Seven' }] }] };
                return { items: [{ value: '42', text: 'Answer' }] };
            });
            document.body.innerHTML = `<form><select name="source"><option value="joomla" selected>Joomla</option></select>
                <input type="text" name="ids" value="7" data-selectize='{"remote":{"view":"content/search","params":{"taxonomy":"category"},"source":"source"}}'></form>`;
            const input = document.querySelector('[name="ids"]');
            Selectize.initialize(input);
            const instance = Selectize.getInstance(input);
            await vi.runAllTimersAsync();

            // the title of the already selected id was resolved
            const resolveURL = new URL(fetchMock.calls[0].url, 'http://localhost/');
            expect(resolveURL.searchParams.get('view')).toBe('content/search');
            expect(resolveURL.searchParams.get('ids')).toBe('7');
            expect(resolveURL.searchParams.get('source')).toBe('joomla');
            expect(instance.$control[0].querySelector('.g-item').textContent).toContain('Seven');

            instance.focus();
            await vi.runAllTimersAsync();
            type(instance, 'an');
            await vi.advanceTimersByTimeAsync(300);
            await vi.runAllTimersAsync();

            const searchURL = new URL(fetchMock.calls[1].url, 'http://localhost/');
            expect(searchURL.searchParams.get('q')).toBe('an');
            expect(searchURL.searchParams.get('taxonomy')).toBe('category');
            expect(fetchMock.calls[1].headers.Accept).toBe('application/json');
            expect(instance.Options['42'].text).toBe('Answer');
            expect(optionValues(instance)).toContain('42');
            expect(instance.$wrapper.hasClass('g-loading')).toBe(false);
        });

        it('keeps the field usable when the remote search fails', async () => {
            vi.useFakeTimers();
            const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
            mockFetch(() => jsonResponse({ message: 'nope' }, 500));
            document.body.innerHTML = '<input type="text" name="ids" value="" data-selectize=\'{"remote":{"view":"content/search"}}\'>';
            const instance = create(document.querySelector('input'));
            instance.focus();
            await vi.runAllTimersAsync();
            type(instance, 'abc');
            await vi.advanceTimersByTimeAsync(300);
            await vi.runAllTimersAsync();
            expect(warn).toHaveBeenCalled();
            expect(instance.loading).toBe(0);
            expect(instance.$wrapper.hasClass('g-loading')).toBe(false);
        });

        it('preloads with a custom load function', async () => {
            vi.useFakeTimers();
            const load = vi.fn((query, callback) => callback([{ value: 'p', text: 'Preloaded' }]));
            document.body.innerHTML = '<input type="text" name="x" value="">';
            const instance = create(document.querySelector('input'), { load, preload: true });
            vi.advanceTimersByTime(300); // loadThrottle
            expect(load).toHaveBeenCalledWith('', expect.any(Function));
            expect(instance.Options.p.text).toBe('Preloaded');
        });
    });

    describe('lifecycle', () => {
        it('restores a native select on destroy()', () => {
            const element = select();
            const instance = create(element);
            const onDestroy = vi.fn();
            instance.on('destroy', onDestroy);
            instance.destroy();
            expect(onDestroy).toHaveBeenCalled();
            expect(document.querySelector('.g-selectize-control')).toBeNull();
            expect(element.classList.contains('selectized')).toBe(false);
            expect(element.selectizeInstance).toBeUndefined();
            expect(element.style.display).not.toBe('none');
        });

        it('restores a text input on destroy() (regression)', () => {
            document.body.innerHTML = '<input type="text" name="tags" value="a b">';
            const element = document.querySelector('input');
            const instance = create(element, { create: true });
            expect(() => instance.destroy()).not.toThrow();
            expect(element.classList.contains('selectized')).toBe(false);
            expect(element.selectizeInstance).toBeUndefined();
        });

        it('initializes [data-selectize] controls on DOM ready', async () => {
            // the ready() handler already ran at import time on an empty page;
            // initialize() is what ajax navigation and modals call afterwards.
            document.body.innerHTML = '<select data-selectize=\'{"placeholder":"Pick"}\'><option value="a">A</option></select>';
            Selectize.initialize(document.querySelectorAll('[data-selectize]'));
            const instance = Selectize.getInstance(document.querySelector('select'));
            expect(instance.options.placeholder).toBe('Pick');
            expect(Selectize.initialize('.missing')).toBeNull();
        });

        it('marks required controls invalid until an item is chosen', () => {
            const element = select('required', '<option value="">None</option><option value="a">A</option>');
            const instance = create(element);
            element.dispatchEvent(new Event('invalid', { cancelable: true }));
            expect(instance.isInvalid).toBe(true);
            expect(instance.$control.hasClass('g-invalid')).toBe(true);
            instance.setValue('a');
            expect(instance.isInvalid).toBe(false);
        });
    });
});
