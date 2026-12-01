// Behaviour of ui/selectize.js beyond the basics covered by selectize.test.js:
// keyboard and mouse handling in every state, option/item management edge
// cases, initialization variants and the auto-growing text input.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import Selectize from '@admin/ui/selectize.js';
import { click, fire, flush } from '../../helpers.js';

const KEY = { A: 65, BACKSPACE: 8, TAB: 9, RETURN: 13, SHIFT: 16, CTRL: 17, ESC: 27, LEFT: 37, UP: 38, RIGHT: 39, DOWN: 40, DELETE: 46, N: 78, P: 80, CMD: 91 };

const select = (attributes = '', inner = `
    <option value="">Choose…</option>
    <option value="apple">Apple</option>
    <option value="banana" selected>Banana</option>
    <option value="cherry">Cherry</option>`) => {
    document.body.innerHTML = `<form><select name="fruit" ${attributes}>${inner}</select></form>`;
    return document.querySelector('select');
};

const tagsInput = (value = 'red green') => {
    document.body.innerHTML = `<input type="text" name="tags" value="${value}">`;
    return document.querySelector('input');
};

const create = (element, options) => {
    Selectize.initialize(element, options);
    return Selectize.getInstance(element);
};

const tags = (value, options = {}) => create(tagsInput(value), { create: true, ...options });

const type = (instance, value) => {
    const input = instance.$control_input[0];
    input.value = value;
    fire(input, 'keyup', { keyCode: value.charCodeAt(value.length - 1) || 0 }, KeyboardEvent);
};

const key = (instance, keyCode, init = {}) => fire(instance.$control_input[0], 'keydown', { keyCode, ...init }, KeyboardEvent);
const documentKey = (type, keyCode, init = {}) => fire(document, type, { keyCode, ...init }, KeyboardEvent);
const mousedown = (element, init = {}) => fire(element, 'mousedown', { button: 0, ...init }, MouseEvent);

const optionValues = (instance) => Array.from(instance.$dropdown_content[0].querySelectorAll('[data-selectable]'))
    .map((option) => option.getAttribute('data-value'));

const itemValues = (instance) => Array.from(instance.$control[0].querySelectorAll('.g-item'))
    .map((item) => item.getAttribute('data-value'));

const activeItems = (instance) => instance.$activeItems.map((item) => item.getAttribute('data-value'));

const focused = async (instance) => {
    instance.focus();
    await flush();
    return instance;
};

describe('ui/selectize behaviour', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
        // reset modifier state the document listeners of previous tests may have left
        [KEY.CTRL, KEY.SHIFT, KEY.CMD].forEach((code) => documentKey('keyup', code));
    });

    describe('keyboard', () => {
        it('a locked control swallows every key but Tab', async () => {
            const instance = await focused(tags('a b'));
            instance.lock();
            expect(key(instance, KEY.DOWN).defaultPrevented).toBe(true);
            expect(key(instance, KEY.BACKSPACE).defaultPrevented).toBe(true);
            expect(instance.items).toEqual(['a', 'b']);
            expect(key(instance, KEY.TAB).defaultPrevented).toBe(false);

            const press = fire(instance.$control_input[0], 'keypress', { keyCode: 32 }, KeyboardEvent);
            expect(press.defaultPrevented).toBe(true);
            instance.$control_input[0].value = 'typed';
            const up = fire(instance.$control_input[0], 'keyup', { keyCode: 68 }, KeyboardEvent);
            expect(up.defaultPrevented).toBe(true);
            expect(instance.lastValue).toBe('');
        });

        it('A without a modifier is regular typing, Escape on a closed list is not consumed', async () => {
            const instance = await focused(tags('a b'));
            expect(key(instance, KEY.A).defaultPrevented).toBe(false);
            expect(instance.$activeItems).toHaveLength(0);

            instance.close();
            expect(key(instance, KEY.ESC).defaultPrevented).toBe(false);
        });

        it('N and P only navigate together with Ctrl (and without Alt)', async () => {
            const instance = await focused(create(select()));
            key(instance, KEY.N);
            expect(instance.$activeOption.attribute('data-value')).toBe('banana');
            key(instance, KEY.N, { ctrlKey: true, altKey: true });
            expect(instance.$activeOption.attribute('data-value')).toBe('banana');
            key(instance, KEY.P);
            expect(instance.$activeOption.attribute('data-value')).toBe('banana');
            key(instance, KEY.P, { ctrlKey: true, altKey: true });
            expect(instance.$activeOption.attribute('data-value')).toBe('banana');
        });

        it('Up stays on the first option and arrows are no-ops without an active option', async () => {
            const instance = await focused(create(select()));
            key(instance, KEY.UP);
            key(instance, KEY.UP);
            expect(instance.$activeOption.attribute('data-value')).toBe('apple');
            expect(instance.ignoreHover).toBe(true);

            instance.setActiveOption(null);
            expect(key(instance, KEY.UP).defaultPrevented).toBe(true);
            expect(key(instance, KEY.DOWN).defaultPrevented).toBe(true);
            expect(instance.$activeOption).toBeNull();
        });

        it('Down does not open a list without options', async () => {
            const instance = await focused(create(select()));
            type(instance, 'zzz');
            expect(instance.hasOptions).toBe(false);
            key(instance, KEY.DOWN);
            expect(instance.isOpen).toBe(false);
        });

        it('Enter on a closed list does nothing', async () => {
            const instance = await focused(create(select()));
            instance.close();
            const enter = key(instance, KEY.RETURN);
            expect(enter.defaultPrevented).toBe(false);
            expect(instance.getValue()).toBe('banana');
        });

        it('Tab selects the active option and stays in a multi select that can take more', async () => {
            document.body.innerHTML = '<select multiple name="m"><option value="a">A</option><option value="b">B</option></select>';
            const instance = await focused(create(document.querySelector('select'), { selectOnTab: true }));
            expect(instance.$activeOption.attribute('data-value')).toBe('a');
            const tab = key(instance, KEY.TAB);
            expect(instance.getValue()).toEqual(['a']);
            expect(tab.defaultPrevented).toBe(true);
        });

        it('Tab creates the typed tag when creation is enabled', async () => {
            const instance = await focused(tags(''));
            type(instance, 'fresh');
            const tab = key(instance, KEY.TAB);
            expect(instance.items).toEqual(['fresh']);
            expect(tab.defaultPrevented).toBe(true);

            const empty = key(instance, KEY.TAB);
            expect(empty.defaultPrevented).toBe(false);
        });

        it('a full control blocks typing unless a modifier is held', async () => {
            const instance = await focused(tags('a', { maxItems: 1 }));
            expect(instance.isFull()).toBe(true);
            expect(key(instance, 68).defaultPrevented).toBe(true);
            expect(key(instance, 67, { ctrlKey: true }).defaultPrevented).toBe(false);
            expect(key(instance, 67, { metaKey: true }).defaultPrevented).toBe(false);
        });

        it('typing while items are selected (input hidden) is blocked', async () => {
            const instance = await focused(tags('a b'));
            documentKey('keydown', KEY.CTRL, { ctrlKey: true });
            key(instance, KEY.A, { ctrlKey: true });
            documentKey('keyup', KEY.CTRL);
            expect(instance.isInputHidden).toBe(true);
            expect(key(instance, 68).defaultPrevented).toBe(true);
        });

        it('releasing modifier keys resets their state', () => {
            const instance = tags('a');
            documentKey('keydown', KEY.CTRL, { ctrlKey: true, metaKey: true, shiftKey: true });
            expect([instance.isCtrlDown, instance.isCmdDown, instance.isShiftDown]).toEqual([true, true, true]);
            documentKey('keyup', KEY.CTRL);
            expect(instance.isCtrlDown).toBe(false);
            documentKey('keyup', KEY.SHIFT);
            expect(instance.isShiftDown).toBe(false);
            documentKey('keyup', KEY.CMD);
            expect(instance.isCmdDown).toBe(false);
        });

        it('keyup without a change does not search again', async () => {
            const load = vi.fn((query, callback) => callback([]));
            const instance = await focused(tags('', { load, loadThrottle: null }));
            type(instance, 'ab');
            type(instance, 'ab');
            expect(load).toHaveBeenCalledTimes(1);
            // a query that was already loaded is not requested twice
            type(instance, 'a');
            type(instance, 'ab');
            expect(load.mock.calls.map((call) => call[0])).toEqual(['ab', 'a']);
        });

        it('emits "type" through the onType option', async () => {
            const onType = vi.fn();
            const instance = await focused(tags('', { onType }));
            type(instance, 'x');
            expect(onType).toHaveBeenCalledWith('x');
        });

        it('keypress uses `which` when keyCode is 0 and ignores other characters', async () => {
            const instance = await focused(tags(''));
            instance.$control_input[0].value = 'word';
            fire(instance.$control_input[0], 'keypress', { keyCode: 0, which: 32 }, KeyboardEvent);
            expect(instance.items).toEqual(['word']);

            instance.$control_input[0].value = 'more';
            const press = fire(instance.$control_input[0], 'keypress', { keyCode: 66 }, KeyboardEvent);
            expect(press.defaultPrevented).toBe(false);
            expect(instance.items).toEqual(['word']);
        });
    });

    describe('caret and item selection with the keyboard', () => {
        it('Delete removes the item after the caret, Backspace in text does not remove items', async () => {
            const instance = await focused(tags('a b c'));
            key(instance, KEY.LEFT);
            key(instance, KEY.LEFT);
            expect(instance.caretPos).toBe(1);
            key(instance, KEY.DELETE);
            expect(instance.items).toEqual(['a', 'c']);

            const input = instance.$control_input[0];
            input.value = 'xy';
            input.setSelectionRange(2, 2);
            key(instance, KEY.BACKSPACE);
            expect(instance.items).toEqual(['a', 'c']);
        });

        it('arrow keys do not move the caret while there is text in the input', async () => {
            const instance = await focused(tags('a b'));
            const input = instance.$control_input[0];
            input.value = 'ab';
            input.setSelectionRange(0, 0);
            key(instance, KEY.LEFT);
            expect(instance.caretPos).toBe(2);
        });

        it('Shift+arrow selects the item next to the caret', async () => {
            const instance = await focused(tags('a b c'));
            documentKey('keydown', KEY.SHIFT, { shiftKey: true });
            const left = key(instance, KEY.LEFT);
            expect(activeItems(instance)).toEqual(['c']);
            expect(left.defaultPrevented).toBe(true);
            expect(instance.isInputHidden).toBe(true);
        });

        it('Shift+Right at the end selects nothing', async () => {
            const instance = await focused(tags('a b'));
            documentKey('keydown', KEY.SHIFT, { shiftKey: true });
            const right = key(instance, KEY.RIGHT);
            expect(instance.$activeItems).toHaveLength(0);
            expect(right.defaultPrevented).toBe(false);
        });

        it('arrows with selected items put the caret before or after the selection (regression: CSS :last-child and wrapper indexOf)', async () => {
            const instance = await focused(tags('a b c d'));
            mousedown(instance.getItem('b')[0]);
            documentKey('keydown', KEY.SHIFT, { shiftKey: true });
            mousedown(instance.getItem('c')[0]);
            documentKey('keyup', KEY.SHIFT);
            expect(activeItems(instance)).toEqual(['b', 'c']);

            key(instance, KEY.RIGHT);
            expect(instance.$activeItems).toHaveLength(0);
            expect(instance.caretPos).toBe(3);

            mousedown(instance.getItem('b')[0]);
            key(instance, KEY.LEFT);
            expect(instance.caretPos).toBe(1);
        });

        it('deleting a selection with Delete puts the caret after it', async () => {
            const instance = await focused(tags('a b c'));
            mousedown(instance.getItem('b')[0]);
            key(instance, KEY.DELETE);
            expect(instance.items).toEqual(['a', 'c']);
            expect(instance.caretPos).toBe(1);
        });

        it('after deleting an item the option before the active one becomes active', async () => {
            document.body.innerHTML = '<select multiple name="m"><option value="a" selected>A</option><option value="b">B</option><option value="c" selected>C</option></select>';
            const instance = await focused(create(document.querySelector('select'), { hideSelected: false }));
            instance.setActiveOption(instance.getOption('c'));
            key(instance, KEY.BACKSPACE);
            expect(instance.items).toEqual(['a']);
            expect(instance.$activeOption.attribute('data-value')).toBe('b');
        });

        it('a single select deletes its value with Backspace even before focus', () => {
            const instance = create(select('', '<option value="a" selected>A</option><option value="b">B</option>'));
            expect(instance.deleteSelection({ keyCode: KEY.BACKSPACE, preventDefault() {}, stopPropagation() {} })).toBe(true);
            expect(instance.getValue()).toBe('');
        });

        it('Ctrl+A does nothing in a single select or a control without items', async () => {
            const single = await focused(create(select()));
            documentKey('keydown', KEY.CTRL, { ctrlKey: true });
            key(single, KEY.A, { ctrlKey: true });
            expect(single.$activeItems).toHaveLength(0);
            expect(single.isInputHidden).toBe(false);

            const empty = await focused(tags(''));
            documentKey('keydown', KEY.CTRL, { ctrlKey: true });
            key(empty, KEY.A, { ctrlKey: true });
            expect(empty.$activeItems).toHaveLength(0);
            expect(empty.isInputHidden).toBe(false);
        });

        it('direction 0 does not move anything', async () => {
            const instance = await focused(tags('a b'));
            instance.advanceSelection(0);
            instance.advanceCaret(0);
            expect(instance.caretPos).toBe(2);
        });
    });

    describe('mouse', () => {
        it('a mousedown on the empty control area focuses it', async () => {
            const instance = tags('a');
            mousedown(instance.$control[0]);
            expect(instance.isFocused).toBe(false);
            await flush();
            expect(instance.isFocused).toBe(true);
        });

        it('a prevented mousedown does not focus the control', async () => {
            const instance = tags('a');
            instance.$control[0].addEventListener('mousedown', (event) => event.preventDefault(), { capture: true });
            mousedown(instance.$control[0]);
            await flush();
            expect(instance.isFocused).toBe(false);
        });

        it('a mousedown on a focused single select toggles the list, but not on its text input', async () => {
            const instance = await focused(create(select()));
            expect(instance.isOpen).toBe(true);
            mousedown(instance.$control[0]);
            expect(instance.isOpen).toBe(false);
            mousedown(instance.$control[0]);
            expect(instance.isOpen).toBe(true);
            instance.onMouseDown({ target: instance.$control_input[0], defaultPrevented: false });
            expect(instance.isOpen).toBe(true);
        });

        it('a mousedown on the empty area of a focused multi select clears the item selection', async () => {
            const instance = await focused(tags('a b'));
            mousedown(instance.getItem('a')[0]);
            expect(activeItems(instance)).toEqual(['a']);
            mousedown(instance.$control[0]);
            expect(instance.$activeItems).toHaveLength(0);
            expect(instance.getItem('a').hasClass('g-active')).toBe(false);
        });

        it('a click on a focused control is left alone', async () => {
            const instance = await focused(tags('a'));
            expect(click(instance.$control[0]).defaultPrevented).toBe(false);
        });

        it('mousedowns inside the dropdown or the control keep the focus', async () => {
            const instance = await focused(create(select()));
            const onDropdown = mousedown(instance.$dropdown[0]);
            expect(onDropdown.defaultPrevented).toBe(true);
            expect(instance.isFocused).toBe(true);
            mousedown(instance.$dropdown_content[0]);
            expect(instance.isFocused).toBe(true);

            fire(document, 'mousedown', {}, MouseEvent);
            expect(instance.isFocused).toBe(false);
        });

        it('a mousedown elsewhere while unfocused is ignored', () => {
            const instance = tags('a');
            const onBlur = vi.fn();
            instance.on('blur', onBlur);
            fire(document.body, 'mousedown', {}, MouseEvent);
            expect(onBlur).not.toHaveBeenCalled();
        });

        it('ctrl-click toggles items in the selection', async () => {
            const instance = await focused(tags('a b c'));
            mousedown(instance.getItem('a')[0]);
            documentKey('keydown', KEY.CTRL, { ctrlKey: true });
            mousedown(instance.getItem('c')[0]);
            expect(activeItems(instance)).toEqual(['a', 'c']);
            mousedown(instance.getItem('a')[0]);
            expect(activeItems(instance)).toEqual(['c']);
            expect(instance.getItem('a').hasClass('g-active')).toBe(false);
        });

        it('a plain click on another item replaces the selection', async () => {
            const instance = await focused(tags('a b'));
            mousedown(instance.getItem('a')[0]);
            mousedown(instance.getItem('b')[0]);
            expect(activeItems(instance)).toEqual(['b']);
            expect(instance.getItem('a').hasClass('g-active')).toBe(false);
            expect(instance.$wrapper.attribute('aria-activedescendant')).toContain('-b');
        });

        it('shift-click selects a range backwards as well', async () => {
            const instance = await focused(tags('a b c d'));
            mousedown(instance.getItem('d')[0]);
            documentKey('keydown', KEY.SHIFT, { shiftKey: true });
            mousedown(instance.getItem('b')[0]);
            expect(activeItems(instance).sort()).toEqual(['b', 'c', 'd']);
        });

        it('shift-click with a stale selection only selects the clicked item', async () => {
            const instance = await focused(tags('a b c'));
            mousedown(instance.getItem('a')[0]);
            // the item list was re-rendered: the tracked node is no longer marked active
            instance.getItem('a').removeClass('g-active');
            documentKey('keydown', KEY.SHIFT, { shiftKey: true });
            mousedown(instance.getItem('c')[0]);
            expect(activeItems(instance)).toEqual(['c']);
        });

        it('items cannot be selected or removed while locked, nor selected in a single select', async () => {
            const instance = await focused(tags('a b'));
            instance.lock();
            mousedown(instance.getItem('a')[0]);
            expect(instance.$activeItems).toHaveLength(0);
            click(instance.getItem('a')[0].querySelector('.g-remove-single-item'));
            expect(instance.items).toEqual(['a', 'b']);

            const single = create(select());
            const item = single.$control[0].querySelector('.g-item');
            const event = mousedown(item);
            expect(single.$activeItems).toHaveLength(0);
            expect(event.defaultPrevented).toBe(false);
        });

        it('onDelete can veto a removal through the × button', () => {
            const instance = tags('a b', { onDelete: () => false });
            click(instance.getItem('a')[0].querySelector('.g-remove-single-item'));
            expect(instance.items).toEqual(['a', 'b']);
        });

        it('hovering options right after keyboard navigation does not steal the active option', async () => {
            const instance = await focused(create(select()));
            key(instance, KEY.DOWN);
            fire(instance.getOption('apple')[0], 'mouseover', {}, MouseEvent);
            expect(instance.$activeOption.attribute('data-value')).toBe('cherry');
            fire(window, 'mousemove', {}, MouseEvent);
            fire(instance.getOption('apple')[0], 'mouseover', {}, MouseEvent);
            expect(instance.$activeOption.attribute('data-value')).toBe('apple');
        });

        it('choosing the selected option of a single select again just closes the list', async () => {
            const instance = await focused(create(select()));
            const onChange = vi.fn();
            instance.on('change', onChange);
            mousedown(instance.getOption('banana')[0]);
            expect(instance.isOpen).toBe(false);
            expect(onChange).not.toHaveBeenCalled();
        });

        it('keeps the clicked option active when selected options stay visible', async () => {
            document.body.innerHTML = '<select multiple name="m"><option value="a">A</option><option value="b">B</option></select>';
            const instance = await focused(create(document.querySelector('select'), { hideSelected: false }));
            mousedown(instance.getOption('b')[0]);
            expect(instance.getValue()).toEqual(['b']);
            expect(instance.$activeOption.attribute('data-value')).toBe('b');
            expect(instance.getOption('b').hasClass('g-selected')).toBe(true);
        });

        it('closeAfterSelect closes the list after choosing or creating', async () => {
            document.body.innerHTML = '<select multiple name="m"><option value="a">A</option><option value="b">B</option></select>';
            const instance = await focused(create(document.querySelector('select'), { closeAfterSelect: true }));
            mousedown(instance.getOption('a')[0]);
            expect(instance.getValue()).toEqual(['a']);
            expect(instance.isOpen).toBe(false);

            const tagsControl = await focused(tags('', { closeAfterSelect: true }));
            type(tagsControl, 'new');
            expect(tagsControl.isOpen).toBe(true);
            mousedown(tagsControl.$dropdown_content[0].querySelector('.g-create'));
            expect(tagsControl.items).toEqual(['new']);
            expect(tagsControl.isOpen).toBe(false);
        });
    });

    describe('focus and blur', () => {
        it('focusing a disabled control blurs it again', () => {
            const instance = create(select('disabled'));
            const event = fire(instance.$control_input[0], 'focus', {}, FocusEvent);
            expect(event.defaultPrevented).toBe(true);
            expect(instance.isFocused).toBe(false);
        });

        it('preload "focus" loads options on the first focus', async () => {
            const load = vi.fn((query, callback) => callback([{ value: 'x', text: 'X' }]));
            const instance = await focused(tags('', { load, preload: 'focus', loadThrottle: null }));
            expect(load).toHaveBeenCalledWith('', expect.any(Function));
            expect(instance.Options.x.text).toBe('X');
        });

        it('a blur while not focused does nothing, a blur during programmatic focus is ignored', async () => {
            const instance = tags('a');
            const onBlur = vi.fn();
            instance.on('blur', onBlur);
            instance.onBlur();
            expect(onBlur).not.toHaveBeenCalled();

            await focused(instance);
            instance.ignoreFocus = true;
            instance.onBlur();
            expect(instance.isFocused).toBe(false);
            expect(onBlur).not.toHaveBeenCalled();
        });

        it('blur() closes the list and clears the typed text', async () => {
            const instance = await focused(create(select()));
            type(instance, 'ch');
            await flush();
            instance.blur();
            expect(instance.isFocused).toBe(false);
            expect(instance.isOpen).toBe(false);
            expect(instance.$control_input.value()).toBe('');
            expect(instance.getValue()).toBe('banana');
        });

        it('creates the typed tag on blur unless createOnBlur is off', async () => {
            const instance = await focused(tags(''));
            type(instance, 'typed');
            await flush();
            instance.blur();
            expect(instance.items).toEqual(['typed']);

            const other = await focused(tags('', { createOnBlur: false }));
            type(other, 'lost');
            await flush();
            other.blur();
            expect(other.items).toEqual([]);
            expect(other.$control_input.value()).toBe('');
        });

        it('runs the focus, blur, dropdown and item callbacks given as options', async () => {
            const callbacks = {
                onFocus: vi.fn(), onBlur: vi.fn(), onDropdownOpen: vi.fn(), onDropdownClose: vi.fn(), onItemAdd: vi.fn(), onChange: vi.fn()
            };
            const instance = create(select(), callbacks);
            await focused(instance);
            expect(callbacks.onFocus).toHaveBeenCalledTimes(1);
            expect(callbacks.onDropdownOpen).toHaveBeenCalledWith(instance.$dropdown);
            mousedown(instance.getOption('apple')[0]);
            expect(callbacks.onItemAdd).toHaveBeenCalledWith('apple', expect.anything());
            expect(callbacks.onChange).toHaveBeenCalledWith('apple');
            expect(callbacks.onDropdownClose).toHaveBeenCalled();
            await flush();
            instance.blur();
            expect(callbacks.onBlur).toHaveBeenCalledTimes(1);
        });
    });

    describe('pasting', () => {
        it('a full, locked or selecting control refuses pasted text', () => {
            const full = tags('a', { maxItems: 1 });
            expect(fire(full.$control_input[0], 'paste').defaultPrevented).toBe(true);

            const locked = tags('a');
            locked.lock();
            expect(fire(locked.$control_input[0], 'paste').defaultPrevented).toBe(true);
        });

        it('splits pasted text with a custom splitOn pattern', async () => {
            const instance = tags('', { splitOn: /\s*,\s*/ });
            instance.$control_input[0].value = 'one, two three';
            fire(instance.$control_input[0], 'paste');
            await flush();
            expect(instance.items).toEqual(['one', 'two three']);
        });

        it('does not split pasted text without delimiter or splitOn', async () => {
            const instance = tags('', { delimiter: '' });
            expect(instance.options.splitOn).toBeNull();
            instance.$control_input[0].value = 'one two';
            fire(instance.$control_input[0], 'paste');
            await flush();
            expect(instance.items).toEqual([]);
        });
    });

    describe('creating items', () => {
        it('activates the first match instead of the create option unless addPrecedence is set', async () => {
            const instance = await focused(tags('', { Options: undefined }));
            instance.addOption([{ value: 'red', text: 'red' }, { value: 'rose', text: 'rose' }]);
            type(instance, 're');
            expect(instance.$dropdown_content[0].firstElementChild.classList.contains('g-create')).toBe(true);
            expect(instance.$activeOption.attribute('data-value')).toBe('red');

            const precedence = await focused(tags('', { addPrecedence: true }));
            precedence.addOption([{ value: 'red', text: 'red' }]);
            type(precedence, 're');
            expect(precedence.$activeOption.hasClass('g-create')).toBe(true);
        });

        it('an async create callback is only honoured once and ignores invalid data', () => {
            let done;
            const instance = tags('', { create: (input, callback) => { done = callback; } });
            instance.createItem('first');
            done({ value: 'one', text: 'One' });
            done({ value: 'two', text: 'Two' });
            expect(instance.items).toEqual(['one']);

            const callback = vi.fn();
            instance.createItem('bad', callback);
            done(null);
            expect(callback).toHaveBeenCalledWith();
            expect(instance.isLocked).toBe(false);

            const second = vi.fn();
            instance.createItem('bad-value', second);
            done({ value: undefined, text: 'No value' });
            expect(second).toHaveBeenCalledWith();
            expect(instance.items).toEqual(['one']);
        });

        it('created options are forgotten with their item when persist is off', () => {
            const instance = tags('', { persist: false });
            instance.createItem('temp');
            expect(instance.Options.temp).toBeDefined();
            instance.removeItem('temp');
            expect(instance.Options.temp).toBeUndefined();
        });
    });

    describe('options and items', () => {
        it('keeps an empty option when allowEmptyOption is set', () => {
            const instance = create(select('', '<option value="">None</option><option value="a">A</option>'), { allowEmptyOption: true });
            expect(Object.keys(instance.Options)).toEqual(['', 'a']);
            expect(instance.options.placeholder).toBeNull();
            instance.addItem('');
            expect(instance.getValue()).toBe('');
            expect(instance.render('option', instance.Options['']).getAttribute('data-value')).toBe('');
        });

        it('uses "1"/"0" as keys for boolean values', () => {
            const instance = tags('');
            instance.addOption({ value: true, text: 'Yes' });
            instance.addOption({ value: false, text: 'No' });
            expect(instance.Options['1'].text).toBe('Yes');
            expect(instance.Options['0'].text).toBe('No');
            instance.addItem(true);
            expect(instance.items).toEqual(['1']);
        });

        it('renders options and items without a label', () => {
            const element = select('multiple', '');
            const instance = create(element);
            instance.addOption({ value: 'nolabel' });
            instance.addItem('nolabel');
            const option = instance.render('option', instance.Options.nolabel);
            expect(option.textContent).toBe('');
            expect(option.getAttribute('aria-label')).toBe('');
            expect(element.innerHTML).toBe('<option value="nolabel" selected="selected"></option>');
        });

        it('ignores updates of unknown options and keeps the order of updated ones', () => {
            const instance = create(select());
            const before = JSON.stringify(instance.Options);
            instance.updateOption(null, { value: 'x' });
            instance.updateOption('durian', { value: 'x' });
            expect(JSON.stringify(instance.Options)).toBe(before);

            const order = instance.Options.apple.$order;
            instance.updateOption('apple', { value: 'apple', text: 'Green apple' });
            expect(instance.Options.apple).toEqual({ value: 'apple', text: 'Green apple', $order: order });
            expect(instance.items).toEqual(['banana']);
        });

        it('re-renders updated options in an open list and keeps a selected item active', async () => {
            const instance = await focused(tags('a b'));
            instance.addOption({ value: 'c', text: 'C' });
            instance.refreshOptions();
            expect(instance.getOption('c')[0].textContent).toBe('C');

            mousedown(instance.getItem('a')[0]);
            instance.open();
            instance.updateOption('a', { value: 'a', text: 'Alpha' });
            expect(instance.getItem('a').hasClass('g-active')).toBe(true);
            expect(instance.getItem('a')[0].textContent).toContain('Alpha');

            instance.updateOption('c', { value: 'c', text: 'Charlie' });
            expect(instance.render('option', instance.Options.c).textContent).toBe('Charlie');
        });

        it('renaming an option that is not selected leaves the items alone', () => {
            const instance = create(select());
            instance.updateOption('apple', { value: 'pear', text: 'Pear' });
            expect(instance.Options.pear.text).toBe('Pear');
            expect(instance.Options.apple).toBeUndefined();
            expect(instance.items).toEqual(['banana']);
        });

        it('removeOption works before anything was rendered', () => {
            const instance = tags('');
            instance.addOption({ value: 'q', text: 'Q' });
            expect(instance.renderCache.item).toBeUndefined();
            instance.removeOption('q');
            expect(instance.Options.q).toBeUndefined();
        });

        it('removeOption drops cached renderings', () => {
            const instance = create(select());
            const cached = instance.render('option', instance.Options.apple);
            instance.render('item', instance.Options.apple);
            instance.removeOption('apple');
            expect(instance.renderCache.option.apple).toBeUndefined();
            expect(instance.renderCache.item.apple).toBeUndefined();
            instance.addOption({ value: 'apple', text: 'Apple again' });
            expect(instance.render('option', instance.Options.apple)).not.toBe(cached);
        });

        it('getOption/getItem return null for missing values', () => {
            const instance = create(select());
            expect(instance.getOption(null)).toBeNull();
            expect(instance.getItem(undefined)).toBeNull();
        });

        it('removeItem accepts the item element', () => {
            const instance = tags('a b');
            instance.removeItem(instance.getItem('a'));
            expect(instance.items).toEqual(['b']);
        });

        it('adding several items at once refreshes the state once at the end', () => {
            const instance = tags('');
            instance.addOption([{ value: 'x', text: 'x' }, { value: 'y', text: 'y' }]);
            const onAdd = vi.fn();
            instance.on('item_add', onAdd);
            instance.addItems(['x', 'y']);
            expect(instance.items).toEqual(['x', 'y']);
            expect(onAdd.mock.calls.map((call) => call[0])).toEqual(['x', 'y']);
            expect(instance.isPending).toBe(false);
        });

        it('does not register option groups without an id', () => {
            const instance = create(select());
            const onAdd = vi.fn();
            instance.on('optgroup_add', onAdd);
            instance.addOptionGroup('', { label: 'Nothing' });
            expect(onAdd).not.toHaveBeenCalled();
            expect(instance.Optgroups).toEqual({});
        });

        it('renders every option without a maxOptions limit, and respects a numeric one', async () => {
            const instance = await focused(create(select(), { maxOptions: null }));
            expect(optionValues(instance)).toEqual(['apple', 'banana', 'cherry']);
            const limited = await focused(create(select(), { maxOptions: 2 }));
            expect(optionValues(limited)).toEqual(['apple', 'banana']);
        });

        it('sorts with a sort field list', async () => {
            const instance = await focused(create(select(), { sortField: [{ field: 'text', direction: 'desc' }] }));
            expect(optionValues(instance)).toEqual(['cherry', 'banana', 'apple']);
        });

        it('locks the order of option groups to their registration (regression: `this` was undefined in the sort)', async () => {
            const element = select('', `
                <optgroup label="Veg"><option value="leek">Leek</option></optgroup>
                <option value="loose">Loose</option>
                <optgroup label="Fruit"><option value="apple">Apple</option></optgroup>`);
            const instance = create(element, { lockOptgroupOrder: true, sortField: 'text' });
            await focused(instance);
            const groups = Array.from(instance.$dropdown_content[0].querySelectorAll('.g-optgroup')).map((group) => group.getAttribute('data-group'));
            expect(groups).toEqual(['Veg', 'Fruit']);
            // ungrouped options come first (order 0)
            expect(instance.$dropdown_content[0].firstElementChild.getAttribute('data-value')).toBe('loose');
        });

        it('highlights matches but skips comments in custom option markup', async () => {
            const instance = await focused(create(select(), {
                render: { option: (data, escape) => `<div class="g-option"><!-- ${escape(data.value)} -->${escape(data.text)}</div>` }
            }));
            type(instance, 'app');
            const option = instance.getOption('apple')[0];
            expect(option.querySelector('.g-highlight').textContent).toBe('App');
            expect(option.innerHTML).toContain('<!-- apple -->');
        });

        it('keeps the loading class until every pending load has finished', () => {
            const callbacks = [];
            const instance = tags('');
            instance.load((callback) => callbacks.push(callback));
            instance.load((callback) => callbacks.push(callback));
            callbacks[0]([]);
            expect(instance.$wrapper.hasClass('g-loading')).toBe(true);
            callbacks[1]([{ value: 'z', text: 'Z' }]);
            expect(instance.$wrapper.hasClass('g-loading')).toBe(false);
            expect(instance.Options.z).toBeDefined();
        });

        it('scrolls the active option into view', async () => {
            const instance = await focused(create(select()));
            const content = instance.$dropdown_content[0];
            Object.defineProperty(content, 'offsetHeight', { configurable: true, value: 100 });
            Object.defineProperty(content, 'scrollTop', { configurable: true, writable: true, value: 0 });
            content.getBoundingClientRect = () => ({ top: 0 });
            const cherry = instance.getOption('cherry')[0];
            Object.defineProperty(cherry, 'offsetHeight', { configurable: true, value: 30 });
            cherry.getBoundingClientRect = () => ({ top: 120 });
            instance.setActiveOption(cherry, true);
            expect(content.scrollTop).toBe(50);

            const apple = instance.getOption('apple')[0];
            content.scrollTop = 80;
            apple.getBoundingClientRect = () => ({ top: -50 });
            instance.setActiveOption(apple);
            expect(content.scrollTop).toBe(30);

            // no scrolling when asked not to
            content.scrollTop = 5;
            instance.setActiveOption(cherry, false);
            expect(content.scrollTop).toBe(5);
        });

        it('repositions an open dropdown on scroll and resize only', async () => {
            const instance = await focused(create(select()));
            Object.defineProperty(instance.$control[0], 'offsetHeight', { configurable: true, value: 30 });
            fire(window, 'scroll');
            expect(instance.$dropdown[0].style.top).toBe('30px');

            instance.close();
            Object.defineProperty(instance.$control[0], 'offsetHeight', { configurable: true, value: 50 });
            fire(window, 'resize');
            fire(window, 'scroll');
            expect(instance.$dropdown[0].style.top).toBe('30px');
            instance.open();
            fire(window, 'resize');
            expect(instance.$dropdown[0].style.top).toBe('50px');
        });
    });

    describe('initialization', () => {
        it('can be constructed directly without options', () => {
            const element = tagsInput('');
            const instance = new Selectize(element);
            expect(instance.options.mode).toBe('multi');
            expect(instance.Options).toEqual({});
            expect(element.classList.contains('selectized')).toBe(true);
        });

        it('applies items given as an option and keeps an explicit hideSelected', () => {
            const element = tagsInput('');
            const instance = new Selectize(element, {
                Options: [{ value: 'a', text: 'A' }, { value: 'b', text: 'B' }],
                Optgroups: [{ value: 'g', label: 'G' }],
                items: ['b'],
                hideSelected: false
            });
            expect(instance.items).toEqual(['b']);
            expect(instance.options.hideSelected).toBe(false);
            expect(instance.Optgroups.g.label).toBe('G');
            expect(instance.options.items).toBeUndefined();
        });

        it('copies classes and text attributes but can keep the dropdown unclassed', () => {
            const element = select('class="wide" autocorrect="off" autocapitalize="none"');
            const instance = create(element);
            expect(instance.$dropdown.hasClass('wide')).toBe(true);
            expect(instance.$control_input.attribute('autocorrect')).toBe('off');
            expect(instance.$control_input.attribute('autocapitalize')).toBe('none');

            const plain = create(select('class="wide"'), { copyClassesToDropdown: false });
            expect(plain.$wrapper.hasClass('wide')).toBe(true);
            expect(plain.$dropdown.hasClass('wide')).toBe(false);
        });

        it('deep-copies options, keeping dates, regular expressions and shared or cyclic objects', () => {
            const when = new Date(2020, 0, 1);
            const shared = { level: 1 };
            const list = ['x'];
            list.push(list);
            const extra = { when, pattern: /ab/gi, first: shared, second: shared, list };
            extra.self = extra;
            const instance = create(select(), { extra });

            const copy = instance.options.extra;
            expect(copy).not.toBe(extra);
            expect(copy.when).not.toBe(when);
            expect(copy.when.getTime()).toBe(when.getTime());
            expect(copy.pattern).not.toBe(extra.pattern);
            expect(copy.pattern.source).toBe('ab');
            expect(copy.pattern.flags).toBe('gi');
            expect(copy.first).toEqual({ level: 1 });
            expect(copy.second).toBe(copy.first);
            expect(copy.self).toBe(copy);
            expect(copy.list[1]).toBe(copy.list);
        });

        it('reads JSON option data from data-data on options, optgroups and text inputs', () => {
            const element = select('', `
                <optgroup label="Group" data-data='{"$order":5}'>
                    <option value="a" data-data='{"text":"From data","extra":1}'>A</option>
                </optgroup>
                <option value="b" data-data="">B</option>`);
            const instance = create(element);
            expect(instance.Options.a).toMatchObject({ text: 'From data', extra: 1, optgroup: 'Group' });
            expect(instance.Options.b.text).toBe('B');
            expect(instance.Optgroups.Group.$order).toBe(5);

            document.body.innerHTML = `<input type="text" name="t" data-data='[{"value":"x","text":"X"},{"value":"y","text":"Y"}]'>`;
            const textbox = create(document.querySelector('input'));
            expect(textbox.items).toEqual(['x', 'y']);
            expect(textbox.Options.y.text).toBe('Y');
        });

        it('collects an option listed in several groups, ignoring unlabeled groups and other children', () => {
            const element = select('', `
                <optgroup label="One"><option value="a">A</option></optgroup>
                <optgroup label="Two"><option value="a">A</option></optgroup>
                <optgroup label="Three"><option value="a">A</option></optgroup>
                <optgroup><option value="b">B</option><option value="a">A</option></optgroup>
                <optgroup label="Empty"></optgroup>
                <option value="b">B again</option>
                <hr>`);
            const instance = create(element);
            expect(instance.Options.a.optgroup).toEqual(['One', 'Two', 'Three']);
            expect(instance.Options.b.optgroup).toBeNull();
            expect(Object.keys(instance.Optgroups)).toEqual(['One', 'Two', 'Three', 'Empty']);
        });

        it('an ungrouped option repeated inside a group joins that group', () => {
            const instance = create(select('', '<option value="a">A</option><optgroup label="G"><option value="a">A</option></optgroup>'));
            expect(instance.Options.a.optgroup).toBe('G');
        });

        it('a select without children starts empty', () => {
            const instance = create(select('', ''));
            expect(instance.Options).toEqual({});
            expect(instance.getValue()).toBe('');
        });

        it('keeps the placeholder attribute instead of the empty option', () => {
            const instance = create(select('data-placeholder="Pick a fruit"'));
            expect(instance.options.placeholder).toBe('Pick a fruit');
            const textbox = create(tagsInput(''), {});
            expect(textbox.options.placeholder).toBe('');
        });

        it('an empty text input without allowEmptyOption has no items', () => {
            const instance = create(tagsInput(''));
            expect(instance.items).toEqual([]);
            const allowed = create((() => {
                document.body.insertAdjacentHTML('beforeend', '<input type="text" id="allowed" value="">');
                return document.getElementById('allowed');
            })(), { allowEmptyOption: true });
            expect(allowed.items).toEqual(['']);
        });

        it('getInstance accepts collections and returns null for plain elements', () => {
            const element = select();
            const instance = create(element);
            expect(Selectize.getInstance([element])).toBe(instance);
            const plain = document.createElement('div');
            document.body.appendChild(plain);
            expect(Selectize.getInstance(plain)).toBeUndefined();
            expect(Selectize.getInstance([plain])).toBeUndefined();
        });

        it('loads synchronously when loadThrottle is null', () => {
            const load = vi.fn((query, callback) => callback([]));
            const instance = tags('', { load, loadThrottle: null, preload: true });
            expect(load).toHaveBeenCalledTimes(1);
            expect(instance.loading).toBe(0);
        });

        describe('right-to-left', () => {
            let restore;
            const withDirection = (direction) => {
                const original = window.getComputedStyle;
                const spy = vi.spyOn(window, 'getComputedStyle').mockImplementation((element, pseudo) => {
                    const style = original.call(window, element, pseudo);
                    return new Proxy(style, {
                        get(target, property) {
                            if (property === 'getPropertyValue') {
                                return (name) => (name === 'direction' ? direction : target.getPropertyValue(name));
                            }
                            const value = target[property];
                            return typeof value === 'function' ? value.bind(target) : value;
                        }
                    });
                });
                restore = () => spy.mockRestore();
            };
            afterEach(() => { if (restore) restore(); restore = null; });

            it('detects rtl from the computed direction', async () => {
                withDirection('rtl');
                const instance = await focused(tags('a b c'));
                expect(instance.rtl).toBe(true);
                expect(instance.$wrapper.hasClass('g-rtl')).toBe(true);
                // arrows are mirrored
                key(instance, KEY.RIGHT);
                expect(instance.caretPos).toBe(2);
                mousedown(instance.getItem('a')[0]);
                expect(instance.$control_input[0].style.left).toBe('10000px');
            });

            it('falls back to the dir attribute of an ancestor (regression: called a missing attr())', () => {
                withDirection('');
                document.body.innerHTML = '<div dir="rtl"><input type="text" name="t" value="a"></div><input type="text" id="ltr" value="b">';
                const instance = create(document.querySelector('[name="t"]'));
                expect(instance.rtl).toBe(true);
                const ltr = create(document.getElementById('ltr'));
                expect(ltr.rtl).toBe(false);
            });
        });

        it('initializes [data-selectize] controls present when the module loads', async () => {
            vi.resetModules();
            document.body.innerHTML = '<select data-selectize name="boot"><option value="a" selected>A</option></select>';
            const Fresh = (await import('@admin/ui/selectize.js')).default;
            await flush();
            const instance = Fresh.getInstance(document.querySelector('[name="boot"]'));
            expect(instance).toBeInstanceOf(Fresh);
            expect(instance.getValue()).toBe('a');
        });
    });

    describe('auto-growing input', () => {
        // jsdom has no layout: give the measuring element a fake font where a
        // lowercase character is 10px wide and an uppercase one 20px.
        let restore;
        beforeEach(() => {
            const descriptor = Object.getOwnPropertyDescriptor(HTMLElement.prototype, 'offsetWidth');
            Object.defineProperty(HTMLElement.prototype, 'offsetWidth', {
                configurable: true,
                get() {
                    if (this.tagName !== 'TEST') return 0;
                    return Array.from(this.textContent).reduce((width, character) => width + (/[A-Z]/.test(character) ? 20 : 10), 0);
                }
            });
            restore = () => Object.defineProperty(HTMLElement.prototype, 'offsetWidth', descriptor);
        });
        afterEach(() => restore());

        const width = (instance) => instance.$control_input[0].style.width;
        const grow = (instance, keyCode, init = {}) => fire(instance.$control_input[0], 'keydown', { keyCode, ...init }, KeyboardEvent);

        it('anticipates the typed character, in upper case with Shift', async () => {
            const instance = await focused(tags(''));
            instance.$control_input[0].value = 'ab';
            grow(instance, 67); // c
            expect(width(instance)).toBe('34px');
            grow(instance, 67, { shiftKey: true });
            expect(width(instance)).toBe('44px');
            grow(instance, 50); // a digit
            expect(width(instance)).toBe('34px');
            grow(instance, 32); // space
            expect(width(instance)).toBe('34px');
        });

        it('anticipates deletions (regression: Backspace removed two characters)', async () => {
            const instance = await focused(tags(''));
            const input = instance.$control_input[0];
            input.value = 'abcd';
            input.setSelectionRange(2, 2);
            grow(instance, KEY.BACKSPACE);
            expect(width(instance)).toBe('34px'); // "acd"

            input.setSelectionRange(1, 1);
            grow(instance, KEY.DELETE);
            expect(width(instance)).toBe('34px'); // "acd"

            input.setSelectionRange(1, 3);
            grow(instance, KEY.BACKSPACE);
            expect(width(instance)).toBe('24px'); // "ad"

            input.setSelectionRange(0, 0);
            grow(instance, KEY.BACKSPACE);
            expect(width(instance)).toBe('44px'); // nothing to delete before the caret
        });

        it('ignores keys with Meta or Alt and does not grow a full control', async () => {
            const instance = await focused(tags(''));
            instance.$control_input[0].value = 'ab';
            grow(instance, 67);
            expect(width(instance)).toBe('34px');
            grow(instance, 67, { metaKey: true, shiftKey: true });
            grow(instance, 67, { altKey: true, shiftKey: true });
            expect(width(instance)).toBe('34px');

            const full = await focused(tags('a', { maxItems: 1 }));
            full.$control_input[0].value = 'abcdef';
            fire(full.$control_input[0], 'keyup', { keyCode: 70 }, KeyboardEvent);
            expect(width(full)).not.toBe('64px');
        });

        it('measures the placeholder while the input is empty', () => {
            const instance = create(select('data-placeholder="Pick"', '<option value="">-</option><option value="a">A</option>'));
            instance.$control_input.emit('update', { force: true });
            expect(width(instance)).toBe('54px');
        });
    });
});
