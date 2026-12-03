import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import modal from '@admin/ui/modal.js';
import '@admin/ui/selectize.js';
import { adminContainer, click, finishModalAnimations, flush, formBody, jsonResponse, mockFetch } from '../../helpers.js';

const dialogs = () => document.querySelectorAll('.genesis-dialog');
const openDialogs = () => document.querySelectorAll('.genesis-dialog:not(.genesis-closing)');

const closeEverything = () => {
    modal.closeAll();
    finishModalAnimations();
};

describe('ui/modal', () => {
    beforeEach(() => {
        closeEverything();
        adminContainer();
    });

    it('opens a dialog inside the Genesis container with accessible markup and content', async () => {
        const afterOpen = vi.fn();
        const content = modal.open({ content: '<p class="hello">Hello</p>', afterOpen });

        const dialog = document.querySelector('[data-genesis-container] > .genesis-dialog');
        expect(dialog).not.toBeNull();
        expect(dialog.classList.contains('genesis-dialog-theme-default')).toBe(true);
        // The dialog is the content box (it receives the focus); the container wraps it and the overlay.
        expect(dialog.hasAttribute('role')).toBe(false);
        expect(content[0].getAttribute('role')).toBe('dialog');
        expect(content[0].getAttribute('aria-modal')).toBe('true');
        expect(content[0].getAttribute('aria-label')).toBe('Dialog');
        expect(content[0].querySelector('.genesis-dialog-close').tagName).toBe('BUTTON');
        expect(dialog.getAttribute('aria-hidden')).toBe('false');
        expect(dialog.querySelector('.genesis-overlay')).not.toBeNull();
        expect(content[0].querySelector('p.hello').textContent).toBe('Hello');
        expect(content[0].querySelector('.genesis-close.genesis-dialog-close').getAttribute('aria-label')).toBe('Close');
        expect(afterOpen).toHaveBeenCalledWith(content, expect.objectContaining({ content: '<p class="hello">Hello</p>' }));

        await flush();
        expect(document.body.classList.contains('genesis-dialog-open')).toBe(true);
        expect(document.documentElement.classList.contains('genesis-dialog-open')).toBe(true);
    });

    it('assigns incremental ids and closes the last opened dialog first', () => {
        const first = modal.open({ content: 'one' });
        const second = modal.open({ content: 'two' });
        const firstId = modal.storage().get(first).dialog.id;
        const secondId = modal.storage().get(second).dialog.id;

        expect(secondId).toBe(firstId + 1);
        expect(modal.getLast()).toBe(secondId);
        expect(modal.getByID(firstId)[0]).toBe(first[0]);

        expect(modal.close()).toBe(true);
        // waits for the closing animation, but no longer counts as open
        expect(dialogs()).toHaveLength(2);
        expect(openDialogs()).toHaveLength(1);
        expect(openDialogs()[0].textContent).toContain('one');

        finishModalAnimations();
        expect(dialogs()).toHaveLength(1);
    });

    it('runs beforeClose/afterClose, removes the open class when the last dialog closes', async () => {
        const beforeClose = vi.fn();
        const afterClose = vi.fn();
        modal.open({ content: 'x', beforeClose, afterClose });
        await flush();

        modal.close();
        expect(beforeClose).toHaveBeenCalledTimes(1);
        expect(afterClose).not.toHaveBeenCalled();
        finishModalAnimations();
        expect(afterClose).toHaveBeenCalledTimes(1);
        expect(document.body.classList.contains('genesis-dialog-open')).toBe(false);
    });

    it('returns false when there is nothing to close', () => {
        expect(modal.close()).toBe(false);
        expect(modal.closeAll()).toBe(false);
        expect(modal.closeByEscape()).toBe(false);
        expect(modal.closeByID(999)).toBe(false);
        expect(modal.enableCloseByOverlay()).toBe(false);
        expect(modal.getLast()).toBe(false);
        expect(modal.getByID(1)).toEqual([]);
    });

    it('closeAll closes every dialog', () => {
        modal.open({ content: 'a' });
        modal.open({ content: 'b' });
        expect(modal.closeAll()).toBe(true);
        finishModalAnimations();
        expect(dialogs()).toHaveLength(0);
    });

    it('closes the last dialog on Escape unless escapeToClose is disabled', () => {
        modal.open({ content: 'locked', escapeToClose: false });
        window.dispatchEvent(new KeyboardEvent('keydown', { keyCode: 27 }));
        finishModalAnimations();
        expect(openDialogs()).toHaveLength(1);

        modal.open({ content: 'free' });
        window.dispatchEvent(new KeyboardEvent('keydown', { keyCode: 27 }));
        finishModalAnimations();
        expect(openDialogs()).toHaveLength(1);
        expect(openDialogs()[0].textContent).toContain('locked');
    });

    it('closes on overlay click and close button, but not on content click', () => {
        modal.open({ content: '<span class="inside">inside</span>' });
        click(document.querySelector('.inside'));
        expect(openDialogs()).toHaveLength(1);

        click(document.querySelector('.genesis-overlay'));
        finishModalAnimations();
        expect(dialogs()).toHaveLength(0);

        modal.open({ content: 'again' });
        click(document.querySelector('.genesis-dialog-close'));
        finishModalAnimations();
        expect(dialogs()).toHaveLength(0);
    });

    it('ignores overlay clicks when overlayClickToClose is false until enableCloseByOverlay()', () => {
        modal.open({ content: 'sticky', overlayClickToClose: false });
        click(document.querySelector('.genesis-overlay'));
        expect(openDialogs()).toHaveLength(1);

        modal.enableCloseByOverlay();
        click(document.querySelector('.genesis-overlay'));
        finishModalAnimations();
        expect(dialogs()).toHaveLength(0);
    });

    it('hides the close button when showCloseButton is false and applies css options', () => {
        const content = modal.open({ content: 'x', showCloseButton: false, css: { width: 300 }, contentClassName: 'extra' });
        expect(content[0].querySelector('.genesis-close')).toBeNull();
        expect(content[0].classList.contains('extra')).toBe(true);
        expect(document.querySelector('.genesis-dialog').style.width).toBe('300px');
    });

    it('loads remote content with the given method and data, then calls remoteLoaded', async () => {
        const fetchMock = mockFetch(() => ({ success: true, html: '<form class="loaded"></form>' }));
        const remoteLoaded = vi.fn();
        const content = modal.open({
            content: 'Loading',
            remote: '/admin/particle?nonce=1',
            method: 'post',
            data: { id: 'logo-1', options: { enabled: 1 } },
            remoteLoaded
        });

        expect(document.querySelector('.genesis-dialog-loading-spinner')).not.toBeNull();
        expect(document.querySelector('.genesis-dialog').getAttribute('aria-hidden')).toBe('true');
        await flush();

        expect(fetchMock).toHaveBeenCalledTimes(1);
        const call = fetchMock.calls[0];
        expect(call.url).toBe('/admin/particle?nonce=1');
        expect(call.method).toBe('POST');
        expect(formBody(call.body)).toEqual({ id: 'logo-1', 'options[enabled]': '1' });
        expect(content[0].querySelector('form.loaded')).not.toBeNull();
        expect(document.querySelector('.genesis-dialog-loading-spinner')).toBeNull();
        expect(document.querySelector('.genesis-dialog').getAttribute('aria-hidden')).toBe('false');
        expect(remoteLoaded).toHaveBeenCalledWith(expect.objectContaining({ status: 200 }), expect.objectContaining({ id: expect.any(Number) }));
    });

    it('uses GET by default for remote content', async () => {
        const fetchMock = mockFetch(() => ({ success: true, html: 'ok' }));
        modal.open({ remote: '/admin/icons' });
        await flush();
        expect(fetchMock.calls[0].method).toBe('GET');
        expect(fetchMock.calls[0].body).toBeUndefined();
    });

    it('renders the server message when a remote request fails with a JSON error body', async () => {
        mockFetch(() => jsonResponse({ success: false, message: 'Permission denied' }, 403));
        const content = modal.open({ remote: '/admin/forbidden' });
        await flush();
        expect(content[0].textContent).toContain('Permission denied');
        expect(content[0].textContent).not.toContain('[object Object]');
    });

    it('renders the network error message instead of "[object Object]" (regression)', async () => {
        mockFetch(() => { throw new TypeError('Failed to fetch'); });
        const content = modal.open({ remote: '/admin/offline' });
        await flush();
        expect(content[0].textContent).toContain('Failed to fetch');
        expect(content[0].textContent).not.toContain('[object Object]');
    });

    it('stretches the content when an error has neither html nor message', async () => {
        mockFetch(() => jsonResponse({ success: false }, 500));
        const content = modal.open({ remote: '/admin/broken' });
        await flush();
        expect(content[0].style.width).toBe('90%');
    });

    it('does not render a remote response once the dialog is closing', async () => {
        let resolve;
        mockFetch(() => new Promise((done) => { resolve = done; }));
        const remoteLoaded = vi.fn();
        const content = modal.open({ content: 'Loading', remote: '/admin/slow', remoteLoaded });
        modal.close();
        resolve(jsonResponse({ success: true, html: 'late' }));
        await flush();
        expect(content[0].textContent).not.toContain('late');
        expect(remoteLoaded).not.toHaveBeenCalled();
        expect(document.querySelector('.genesis-dialog-loading-spinner')).toBeNull();
    });

    it('element() unwraps collections and nodes', () => {
        const node = document.createElement('div');
        expect(modal.element(node)).toBe(node);
        expect(modal.element([node])).toBe(node);
        expect(modal.element(null)).toBeNull();
    });

    it('moves WordPress dialogs out of the widgets editor scope', () => {
        window.GENESIS_PLATFORM = 'wordpress';
        document.body.innerHTML = '<div id="wpwrap"></div><div id="widgets-editor"></div>';
        modal.open({ content: 'wp', appendNode: '#genesis' });
        const outOfScope = document.querySelector('.g5wp-out-of-scope#genesis');
        expect(outOfScope).not.toBeNull();
        expect(document.getElementById('wpwrap').nextElementSibling).toBe(outOfScope);
        expect(outOfScope.querySelector('.genesis-dialog')).not.toBeNull();
    });

    it('opens an empty dialog without options', () => {
        const content = modal.open();
        expect(content[0].classList.contains('genesis-content')).toBe(true);
        expect(content[0].textContent).toBe('');
        expect(openDialogs()).toHaveLength(1);
    });

    it('bound() caches one bound function per method', () => {
        const close = modal.bound('close');
        expect(modal.bound('close')).toBe(close);
        modal.open({ content: 'x' });
        expect(close()).toBe(true);
        expect(openDialogs()).toHaveLength(0);
    });

    it('emitting an event without listeners is a no-op', () => {
        expect(modal.emit('nothing-registered', {})).toBe(modal);
    });

    it('the shared storage accepts nodes and collections interchangeably', () => {
        const node = document.createElement('div');
        const storage = modal.storage();
        storage.set(node, { dialog: { id: 42 } });
        expect(storage.get([node]).dialog.id).toBe(42);
        expect(storage.delete([node])).toBe(true);
        expect(storage.get(node)).toBeUndefined();
        storage.set([node], { dialog: { id: 7 } });
        expect(storage.get(node).dialog.id).toBe(7);
        expect(storage.delete(node)).toBe(true);
        expect(storage.delete(null)).toBe(false);
    });

    it('turns selects of remote content into selectize controls', async () => {
        mockFetch(() => ({ success: true, html: '<select data-selectize name="pick"><option value="1">One</option></select>' }));
        const content = modal.open({ remote: '/remote/select' });
        await flush();
        const select = content[0].querySelector('select[name="pick"]');
        expect(select.getAttribute('aria-hidden')).toBe('true');
        expect(content[0].querySelector('.g-selectize-control')).not.toBeNull();
    });

    describe('WordPress containers', () => {
        beforeEach(() => { window.GENESIS_PLATFORM = 'wordpress'; });

        const openIn = (markup) => {
            document.body.innerHTML = markup;
            return modal.open({ content: 'wp', appendNode: '#genesis-modals' })[0].closest('.genesis-dialog');
        };

        it('reuses an existing container next to #wpwrap for the customizer preview', () => {
            const dialog = openIn('<div id="wpwrap"><div id="customize-preview"></div></div><div id="genesis-modals"></div>');
            expect(dialog.parentElement.id).toBe('genesis-modals');
            expect(document.querySelectorAll('.g5wp-out-of-scope')).toHaveLength(0);
        });

        it('creates the container at the top of the customizer when it is missing', () => {
            const dialog = openIn('<div class="wp-customizer"><div id="widgets-right"></div></div>');
            const created = document.querySelector('.wp-customizer > .g5wp-out-of-scope#genesis-modals');
            expect(created).not.toBeNull();
            expect(document.querySelector('.wp-customizer').firstElementChild).toBe(created);
            expect(dialog.parentElement).toBe(created);
        });

        it('reuses a container that is already a child of the customizer', () => {
            const dialog = openIn('<div class="wp-customizer"><div id="genesis-modals"></div><div id="widgets-right"></div></div>');
            expect(dialog.parentElement.id).toBe('genesis-modals');
            expect(document.querySelectorAll('.g5wp-out-of-scope')).toHaveLength(0);
        });

        it('uses the configured container directly on other WordPress screens', () => {
            const dialog = openIn('<div id="genesis-modals"></div>');
            expect(dialog.parentElement.id).toBe('genesis-modals');
        });
    });
});

describe('ui/modal without CSS animations', () => {
    const animationProperties = ['animation', 'WebkitAnimation', 'MozAnimation', 'MsAnimation', 'OAnimation', 'webkitAnimation'];
    let saved = [];
    let freshModal;

    beforeEach(async () => {
        saved = [];
        // the style property accessors live on the prototype of the element style object
        const proto = Object.getPrototypeOf(document.documentElement.style);
        animationProperties.forEach((name) => {
            const descriptor = Object.getOwnPropertyDescriptor(proto, name);
            if (descriptor) {
                saved.push([proto, name, descriptor]);
                delete proto[name];
            }
        });
        vi.resetModules();
        freshModal = (await import('@admin/ui/modal.js')).default;
        adminContainer();
    });

    afterEach(() => {
        saved.forEach(([proto, name, descriptor]) => Object.defineProperty(proto, name, descriptor));
    });

    it('removes a closed dialog immediately and runs the close callbacks', () => {
        const beforeClose = vi.fn(), afterClose = vi.fn();
        expect(freshModal.animationEndEvent).toBe(false);
        freshModal.open({ content: 'plain', beforeClose, afterClose });
        expect(freshModal.close()).toBe(true);
        expect(dialogs()).toHaveLength(0);
        expect(beforeClose).toHaveBeenCalledTimes(1);
        expect(afterClose).toHaveBeenCalledTimes(1);
    });
});

describe('ui/modal: dialog semantics and focus', () => {
    beforeEach(() => {
        modal.closeAll();
        finishModalAnimations();
        adminContainer();
    });

    it('is named after its first heading and described by #g-modal-describedby', () => {
        const content = modal.open({ content: '<h4 id="g-modal-labelledby">Delete outline</h4><p id="g-modal-describedby">Sure?</p>' });
        expect(content[0].getAttribute('aria-labelledby')).toBe('g-modal-labelledby');
        expect(content[0].getAttribute('aria-describedby')).toBe('g-modal-describedby');
        expect(content[0].hasAttribute('aria-label')).toBe(false);
    });

    it('gives a heading without an id a unique id; the label option names dialogs without a heading', () => {
        const first = modal.open({ content: '<h3>Particle settings</h3>' });
        const heading = first[0].querySelector('h3');
        expect(heading.id).toMatch(/^genesis-dialog-title-\d+$/);
        expect(first[0].getAttribute('aria-labelledby')).toBe(heading.id);
        const second = modal.open({ content: '<p>Loading</p>', label: 'Settings' });
        expect(second[0].getAttribute('aria-label')).toBe('Settings');
    });

    it('keeps Tab and Shift+Tab inside the topmost dialog', () => {
        const outside = document.createElement('button');
        document.body.appendChild(outside);
        const content = modal.open({ content: '<h4>Title</h4><input id="first-field"><button id="apply">Apply</button>' });
        // jsdom has no layout: make the controls count as visible.
        for (const element of content[0].querySelectorAll('input, button')) {
            Object.defineProperty(element, 'offsetWidth', { configurable: true, value: 10 });
        }
        const tab = (shiftKey = false) => {
            const event = new KeyboardEvent('keydown', { key: 'Tab', shiftKey, bubbles: true, cancelable: true });
            document.activeElement.dispatchEvent(event);
            return event;
        };
        const close = content[0].querySelector('.genesis-dialog-close');

        outside.focus();
        expect(tab().defaultPrevented).toBe(true);
        expect(document.activeElement.id).toBe('first-field');

        close.focus(); // the close button is the last control
        expect(tab().defaultPrevented).toBe(true);
        expect(document.activeElement.id).toBe('first-field');

        expect(tab(true).defaultPrevented).toBe(true);
        expect(document.activeElement).toBe(close);

        content[0].querySelector('#apply').focus();
        expect(tab().defaultPrevented).toBe(false); // the browser moves to the next control
        outside.remove();
    });

    it('returns the focus to the element that opened it', () => {
        const opener = document.createElement('button');
        document.body.appendChild(opener);
        opener.focus();
        modal.open({ content: '<h4>Title</h4>' });
        modal.close();
        finishModalAnimations();
        expect(document.activeElement).toBe(opener);
        opener.remove();
    });
});
