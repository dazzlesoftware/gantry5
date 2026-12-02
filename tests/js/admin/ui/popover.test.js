import { beforeEach, describe, expect, it, vi } from 'vitest';
import dom from '@admin/ui/popover.js';
import '@admin/ui/selectize.js';
import { adminContainer, click, fire, flush, mockFetch } from '../../helpers.js';

const rect = (left, top, width, height) => ({ left, top, width, height, right: left + width, bottom: top + height, x: left, y: top });
const visiblePopovers = () => document.querySelectorAll('[data-genesis-container] > .genesis-popover.in');

const setup = (attributes = '') => {
    adminContainer(`<button id="anchor" ${attributes}>Open</button><button id="other">Other</button>`);
    const anchor = document.getElementById('anchor');
    anchor.getBoundingClientRect = () => rect(10, 10, 40, 20);
    return anchor;
};

describe('ui/popover', () => {
    beforeEach(() => {
        // close what the previous test left open
        document.dispatchEvent(new Event('genesis:content-replacing'));
        Object.defineProperty(document.documentElement, 'clientWidth', { configurable: true, value: 900 });
        Object.defineProperty(document.documentElement, 'clientHeight', { configurable: true, value: 900 });
    });

    it('creates one instance per element and toggles on click', () => {
        const anchor = setup('title="My title" data-genesis-popover-content="<b>Body</b>"');
        const popover = dom(anchor).getPopover({ width: 250 });
        expect(dom(anchor).getPopover()).toBe(popover);
        expect(anchor.PopoverDefined).toBe(true);

        click(anchor);
        const target = visiblePopovers()[0];
        expect(target).toBeDefined();
        expect(target.querySelector('.genesis-popover-title').textContent).toBe('My title');
        expect(target.querySelector('.genesis-popover-content b').textContent).toBe('Body');
        expect(target.querySelector('.close')).toBeNull(); // not closeable
        expect(target.style.width).toBe('250px');
        // anchor in the top-left third: auto placement is bottom-right
        expect(target.classList.contains('bottom-right')).toBe(true);

        click(anchor);
        expect(visiblePopovers()).toHaveLength(0);
    });

    it('emits lifecycle events through the dom wrapper', () => {
        const anchor = setup('data-genesis-popover-content="x"');
        const events = [];
        ['beforeshow.popover', 'show.popover', 'shown.popover', 'hide.popover', 'hidden.popover'].forEach((name) => {
            dom(anchor).on(name, () => events.push(name));
        });
        const popover = dom(anchor).getPopover();
        popover.show();
        popover.hide();
        // show() first closes every other open popover (hideAll includes this one)
        expect(events).toEqual(['hide.popover', 'hidden.popover', 'beforeshow.popover', 'show.popover', 'shown.popover', 'hide.popover', 'hidden.popover']);
    });

    it('evaluates function content once when cached and removes the title when empty', () => {
        const anchor = setup();
        const content = vi.fn(() => 'generated');
        const popover = dom(anchor).getPopover({ content });
        popover.show();
        popover.hide();
        popover.show();
        expect(content).toHaveBeenCalledTimes(1);
        expect(popover.$target.find('.genesis-popover-title')).toBeNull();
        expect(popover.$target.find('.genesis-popover-content').text()).toBe('generated');
    });

    it('only keeps one popover open unless multi is enabled', () => {
        const anchor = setup('data-genesis-popover-content="a"');
        const other = document.getElementById('other');
        other.setAttribute('data-genesis-popover-content', 'b');
        dom(anchor).getPopover().show();
        dom(other).getPopover().show();
        expect(visiblePopovers()).toHaveLength(1);
        expect(visiblePopovers()[0].textContent).toContain('b');
    });

    it('closes all popovers on Escape and on outside clicks', () => {
        const anchor = setup('data-genesis-popover-content="a"');
        dom(anchor).getPopover().show();
        fire(document.body, 'keyup', { keyCode: 27 }, KeyboardEvent);
        expect(visiblePopovers()).toHaveLength(0);

        dom(anchor).getPopover().show();
        click(document.getElementById('other'));
        expect(visiblePopovers()).toHaveLength(0);
    });

    it('stops clicks inside the popover from closing it, except for followed links', () => {
        const anchor = setup('data-genesis-popover-content="<a class=\'tab\' href=\'#\'>tab</a><a class=\'go\' data-g-popover-follow href=\'#\'>go</a>"');
        dom(anchor).getPopover({ allowElementsClick: '.tab' }).show();

        const tabClick = click(visiblePopovers()[0].querySelector('.tab'));
        expect(tabClick.defaultPrevented).toBe(true);
        expect(visiblePopovers()).toHaveLength(1);

        click(visiblePopovers()[0].querySelector('.go'));
        expect(visiblePopovers()).toHaveLength(0);
    });

    it('closeable popovers hide through their close link', () => {
        const anchor = setup('data-genesis-popover-content="c"');
        dom(anchor).getPopover({ closeable: true }).show();
        click(visiblePopovers()[0].querySelector('.close'));
        expect(visiblePopovers()).toHaveLength(0);
    });

    it('hides when focus moves outside of the popover and its anchor', () => {
        const anchor = setup('data-genesis-popover-content="f"');
        const popover = dom(anchor).getPopover();
        popover.show();
        popover.focus({ target: anchor });
        expect(visiblePopovers()).toHaveLength(1);
        popover.focus({ target: document.getElementById('other') });
        expect(visiblePopovers()).toHaveLength(0);
    });

    it('restores focus to the anchor, or the first focusable child of a non-focusable anchor', async () => {
        const anchor = setup('data-genesis-popover-content="r"');
        const popover = dom(anchor).getPopover();
        popover.show();
        await flush();
        expect(document.activeElement).toBe(popover.$target[0]);
        popover.hide();
        await flush();
        expect(document.activeElement).toBe(anchor);

        // focusing something else closes the popover without stealing focus back
        popover.show();
        await flush();
        document.getElementById('other').focus();
        expect(visiblePopovers()).toHaveLength(0);
        await flush();
        expect(document.activeElement.id).toBe('other');

        const wrapper = document.createElement('div');
        wrapper.innerHTML = '<span>label</span><a href="#" id="inner">link</a>';
        document.body.appendChild(wrapper);
        popover.restoreFocus(wrapper);
        await flush();
        expect(document.activeElement.id).toBe('inner');

        // a trigger with role="button" is focusable itself (its links are the hidden popover content)
        wrapper.setAttribute('role', 'button');
        wrapper.setAttribute('tabindex', '0');
        popover.restoreFocus(wrapper);
        await flush();
        expect(document.activeElement).toBe(wrapper);
    });

    it('opens on hover and closes after the delay for mouse triggers', () => {
        vi.useFakeTimers();
        const anchor = setup('data-genesis-popover-content="hover"');
        dom(anchor).popover({ trigger: 'mouse', delay: 50 });
        anchor.dispatchEvent(new MouseEvent('mouseenter'));
        expect(visiblePopovers()).toHaveLength(1);

        anchor.dispatchEvent(new MouseEvent('mouseleave'));
        vi.advanceTimersByTime(40);
        // moving onto the popover keeps it open
        visiblePopovers()[0].dispatchEvent(new MouseEvent('mouseenter'));
        vi.advanceTimersByTime(100);
        expect(visiblePopovers()).toHaveLength(1);

        visiblePopovers()[0].dispatchEvent(new MouseEvent('mouseleave'));
        vi.advanceTimersByTime(50);
        expect(visiblePopovers()).toHaveLength(0);
    });

    it('loads async content with a GET request', async () => {
        const fetchMock = mockFetch(() => ({ success: true, html: '<p class="remote">Remote</p>' }));
        const anchor = setup();
        dom(anchor).getPopover({ type: 'async', url: '/admin/layouts?nonce=1' }).show();
        await flush();
        expect(fetchMock.calls[0].url).toBe('/admin/layouts?nonce=1');
        expect(fetchMock.calls[0].method).toBe('GET');
        expect(visiblePopovers()[0].querySelector('.remote').textContent).toBe('Remote');
    });

    it('lets async content be transformed by a content callback', async () => {
        mockFetch(() => ({ success: true, items: ['a', 'b'] }));
        const anchor = setup();
        dom(anchor).getPopover({ type: 'async', url: '/x', content: (response) => response.body.items.join('|') }).show();
        await flush();
        expect(visiblePopovers()[0].querySelector('.genesis-popover-content').textContent).toBe('a|b');
    });

    it('applies style modifiers, arrow removal and explicit placements', () => {
        const anchor = setup('data-genesis-popover-content="s" data-genesis-popover-placement="top"');
        const popover = dom(anchor).getPopover({ style: 'fonts, above-modal', arrow: false });
        popover.show();
        const target = popover.$target[0];
        expect(target.classList.contains('genesis-popover-fonts')).toBe(true);
        expect(target.classList.contains('genesis-popover-above-modal')).toBe(true);
        expect(target.querySelector('.g-arrow')).toBeNull();
        expect(target.classList.contains('top')).toBe(true);
        expect(target.style.margin).toBe('0px');
    });

    it('computes auto placement from the anchor position on screen', () => {
        const anchor = setup();
        const popover = dom(anchor).getPopover();
        const at = (left, top) => {
            anchor.getBoundingClientRect = () => rect(left, top, 10, 10);
            return popover.getPlacement({}, 50);
        };
        expect(at(10, 10)).toBe('bottom-right');
        expect(at(10, 400)).toBe('right');
        expect(at(10, 800)).toBe('top-right');
        expect(at(400, 10)).toBe('bottom');
        expect(at(400, 400)).toBe('bottom');
        expect(at(400, 800)).toBe('top');
        expect(at(800, 10)).toBe('bottom-left');
        expect(at(800, 400)).toBe('left');
        expect(at(800, 800)).toBe('top-left');

        const custom = dom(document.getElementById('other')).getPopover({ placement: () => 'left-top' });
        expect(custom.getPlacement({}, 10)).toBe('left-top');
    });

    it('positions the popover and its arrow for every placement', () => {
        const anchor = setup();
        Object.defineProperty(anchor, 'offsetWidth', { configurable: true, value: 100 });
        Object.defineProperty(anchor, 'offsetHeight', { configurable: true, value: 20 });
        const popover = dom(anchor).getPopover();
        const pos = { top: 100, left: 200, width: 100, height: 20 };
        const place = (placement) => popover.getTargetPosition(pos, placement, 60, 40);

        expect(place('bottom')).toEqual({ position: { top: 120, left: 220 }, arrowOffset: null });
        expect(place('top')).toEqual({ position: { top: 60, left: 220 }, arrowOffset: null });
        expect(place('left')).toEqual({ position: { top: 90, left: 140 }, arrowOffset: null });
        expect(place('right')).toEqual({ position: { top: 90, left: 300 }, arrowOffset: null });
        expect(place('top-right')).toEqual({ position: { top: 60, left: 200 }, arrowOffset: { left: 50 } });
        expect(place('top-left')).toEqual({ position: { top: 60, left: 240 }, arrowOffset: { left: 10 } });
        expect(place('bottom-right')).toEqual({ position: { top: 120, left: 200 }, arrowOffset: { left: 50 } });
        expect(place('bottom-left')).toEqual({ position: { top: 120, left: 240 }, arrowOffset: { left: 10 } });
        // a 20px high anchor is smaller than the arrow: compensate by the arrow size (28)
        expect(place('right-top')).toEqual({ position: { top: 108, left: 300 }, arrowOffset: { top: 2 } });
        expect(place('right-bottom')).toEqual({ position: { top: 72, left: 300 }, arrowOffset: { top: 38 } });
        expect(place('left-top')).toEqual({ position: { top: 108, left: 140 }, arrowOffset: { top: 2 } });
        expect(place('left-bottom')).toEqual({ position: { top: 100, left: 140 }, arrowOffset: { top: 10 } });
    });

    it('destroy() detaches listeners and the popover element', () => {
        const anchor = setup('data-genesis-popover-content="d"');
        const popover = dom(anchor).getPopover();
        popover.show();
        popover.destroy();
        expect(visiblePopovers()).toHaveLength(0);
        click(anchor);
        expect(visiblePopovers()).toHaveLength(0);
        // a new instance is created afterwards
        expect(dom(anchor).getPopover()).not.toBe(popover);
        expect(dom(anchor).getPopover('destroy')).toBeDefined();
    });

    it('getPopover("destroy") does not create an instance', () => {
        setup();
        expect(dom(document.getElementById('other')).getPopover('destroy')).toBeUndefined();
    });

    it('dom.create reuses the instance stored for the element', () => {
        const anchor = setup('data-genesis-popover-content="c"');
        const created = dom.create(anchor, { trigger: 'mouse' });
        expect(dom.create(anchor)).toBe(created);
        expect(dom(anchor).getPopover()).toBe(created);
        expect(created.options.trigger).toBe('mouse');
    });

    it('hides every popover before the admin content is replaced', () => {
        const anchor = setup('data-genesis-popover-content="r"');
        dom(anchor).getPopover().show();
        document.dispatchEvent(new Event('genesis:content-replacing'));
        expect(visiblePopovers()).toHaveLength(0);
    });

    it('position() is relative to the Genesis container', () => {
        const anchor = setup();
        document.querySelector('[data-genesis-container]').getBoundingClientRect = () => rect(5, 6, 1000, 1000);
        expect(dom(anchor).position()).toMatchObject({ x: 5, left: 5, y: 4, top: 4, width: 40, height: 20 });
    });

    it('moves WordPress popovers out of the widgets editor scope', () => {
        window.GENESIS_PLATFORM = 'wordpress';
        document.body.innerHTML = '<div id="wpwrap"></div><div id="widgets-editor"><button id="wp" data-genesis-popover-content="wp">x</button></div>';
        const popover = dom(document.getElementById('wp')).getPopover({ where: '#genesis-popovers' });
        popover.show();
        expect(document.querySelector('.g5wp-out-of-scope#genesis-popovers .genesis-popover')).not.toBeNull();
    });

    describe('options and edge cases', () => {
        it('dom.create and popover() work without options', () => {
            const anchor = setup('data-genesis-popover-content="plain"');
            const created = dom.create(document.getElementById('other'));
            expect(created.options.trigger).toBe('click');
            expect(created.options.placement).toBe('auto');

            dom(anchor).popover();
            click(anchor);
            expect(visiblePopovers()).toHaveLength(1);
            expect(visiblePopovers()[0].textContent).toContain('plain');
        });

        it('destroying a popover that was never shown only unbinds it', () => {
            const anchor = setup('data-genesis-popover-content="never"');
            const popover = dom(anchor).getPopover();
            popover.destroy();
            expect(popover.$target).toBeUndefined();
            click(anchor);
            expect(visiblePopovers()).toHaveLength(0);
        });

        it('toggle() works without an event', () => {
            const anchor = setup('data-genesis-popover-content="t"');
            const popover = dom(anchor).getPopover();
            popover.toggle();
            expect(visiblePopovers()).toHaveLength(1);
            popover.toggle();
            expect(visiblePopovers()).toHaveLength(0);
        });

        it('focus changes are ignored while the popover is closed, and accept a bare node', () => {
            const anchor = setup('data-genesis-popover-content="f"');
            const popover = dom(anchor).getPopover();
            const hidden = vi.fn();
            dom(anchor).on('hide.popover', hidden);
            popover.focus({ target: document.getElementById('other') });
            expect(hidden).not.toHaveBeenCalled();

            popover.show();
            popover.focus(popover.$target.find('.genesis-popover-content')[0]);
            expect(visiblePopovers()).toHaveLength(1);
            popover.focus(document.getElementById('other'));
            expect(visiblePopovers()).toHaveLength(0);
        });

        it('restoring focus to an element without focusable children leaves focus alone', async () => {
            const anchor = setup();
            const popover = dom(anchor).getPopover();
            document.getElementById('other').focus();
            const wrapper = document.createElement('div');
            wrapper.innerHTML = '<span>nothing to focus</span>';
            document.body.appendChild(wrapper);
            popover.restoreFocus(wrapper);
            await flush();
            expect(document.activeElement.id).toBe('other');
        });

        it('showing a multi popover does not close the open ones first', () => {
            const anchor = setup('data-genesis-popover-content="a"');
            const popover = dom(anchor).getPopover({ multi: true });
            const hidden = vi.fn();
            dom(anchor).on('hide.popover', hidden);
            popover.show();
            popover.show();
            expect(hidden).not.toHaveBeenCalled();
            expect(visiblePopovers()).toHaveLength(1);
            expect(popover._focusAttached).toBe(true);
        });

        it('applies an explicit content height and keeps the arrow unshifted for centred placements', () => {
            const anchor = setup('data-genesis-popover-content="h" data-genesis-popover-placement="bottom"');
            const popover = dom(anchor).getPopover({ height: 120 });
            popover.show();
            const target = popover.$target[0];
            expect(target.querySelector('.genesis-popover-content').style.height).toBe('120px');
            expect(target.classList.contains('bottom')).toBe(true);
            expect(target.querySelector('.g-arrow').hasAttribute('style')).toBe(false);
        });

        it('an uncached popover without title can be shown again (regression: removed elements were reused)', () => {
            const anchor = setup('data-genesis-popover-content="again"');
            const popover = dom(anchor).getPopover({ cache: false });
            popover.show();
            popover.hide();
            expect(() => popover.show()).not.toThrow();
            expect(visiblePopovers()).toHaveLength(1);
            expect(popover.$target.find('.genesis-popover-title')).toBeNull();
            expect(popover.$target.find('.close')).toBeNull();
        });

        it('re-applies style modifiers and the title when the content is not cached', () => {
            const anchor = setup('data-genesis-popover-content="s"');
            const popover = dom(anchor).getPopover({ style: 'fonts', cache: false, title: 'T' });
            popover.show();
            popover.hide();
            popover.show();
            expect(popover.options.style).toEqual(['fonts']);
            expect(popover.$target[0].classList.contains('genesis-popover-fonts')).toBe(true);
            expect(popover.$target.find('.genesis-popover-title').text()).toBe('T');
            expect(popover.$target.find('.genesis-popover-content').text()).toBe('s');
        });

        it('a popover without padding fixes the content height (regression: called a missing css() method)', () => {
            const anchor = setup('data-genesis-popover-content="np"');
            const popover = dom(anchor).getPopover({ padding: false });
            popover.getTarget().find('.genesis-popover-content')[0].getBoundingClientRect = () => rect(0, 0, 100, 64);
            expect(() => popover.show()).not.toThrow();
            expect(popover.$target[0].classList.contains('genesis-popover-no-padding')).toBe(true);
            expect(popover.$target.find('.genesis-popover-content')[0].style.height).toBe('64px');
        });

        it('without target events, clicks inside the popover reach the page and close it', () => {
            const anchor = setup('data-genesis-popover-content="<span class=&quot;inside&quot;>in</span>"');
            dom(anchor).getPopover({ targetEvents: false }).show();
            click(visiblePopovers()[0].querySelector('.inside'));
            expect(visiblePopovers()).toHaveLength(0);
        });

        it('iframe popovers load their url in an iframe', () => {
            const anchor = setup();
            const popover = dom(anchor).getPopover({ type: 'iframe', url: 'https://example.test/help' });
            popover.show();
            // regression: the iframe wrapper was assigned through innerHTML ("[object Object]")
            const iframe = popover.$target[0].querySelector('.genesis-popover-content iframe');
            expect(iframe.getAttribute('src')).toBe('https://example.test/help');
            expect(iframe.getAttribute('frameborder')).toBe('0');
        });

        it('a url with the html type has no content of its own', () => {
            const anchor = setup('data-genesis-popover-content="ignored"');
            const popover = dom(anchor).getPopover({ url: '/x' });
            expect(popover.getContent()).toBeUndefined();
            popover.show();
            // the loading placeholder of the template stays
            expect(popover.$target.find('.genesis-popover-content .icon-refresh')).not.toBeNull();
            expect(popover.$target.find('.genesis-popover-content').text()).not.toContain('ignored');
        });

        it('async content with selects turns them into selectize controls', async () => {
            mockFetch(() => ({ success: true, html: '<select data-selectize name="s"><option value="a">A</option></select>' }));
            const anchor = setup();
            dom(anchor).getPopover({ type: 'async', url: '/select' }).show();
            await flush();
            const select = visiblePopovers()[0].querySelector('select[name="s"]');
            expect(select.parentElement.querySelector('.g-selectize-control')).not.toBeNull();
            expect(select.getAttribute('aria-hidden')).toBe('true');
        });

        it('hovering an open mouse popover does not show it again', () => {
            const anchor = setup('data-genesis-popover-content="hover"');
            const popover = dom(anchor).getPopover({ trigger: 'mouse' });
            const beforeshow = vi.fn();
            dom(anchor).on('beforeshow.popover', beforeshow);
            anchor.dispatchEvent(new MouseEvent('mouseenter'));
            Object.defineProperty(popover.$target[0], 'offsetWidth', { configurable: true, value: 200 });
            anchor.dispatchEvent(new MouseEvent('mouseenter'));
            expect(beforeshow).toHaveBeenCalledTimes(1);
        });

        it('other keys than Escape do not close popovers', () => {
            const anchor = setup('data-genesis-popover-content="k"');
            dom(anchor).getPopover().show();
            fire(document.body, 'keyup', { keyCode: 13 }, KeyboardEvent);
            expect(visiblePopovers()).toHaveLength(1);
        });

        it('tall anchors do not need the arrow compensation', () => {
            const anchor = setup();
            Object.defineProperty(anchor, 'offsetWidth', { configurable: true, value: 100 });
            Object.defineProperty(anchor, 'offsetHeight', { configurable: true, value: 60 });
            const popover = dom(anchor).getPopover();
            expect(popover.getTargetPosition({ top: 100, left: 200, width: 100, height: 60 }, 'right-top', 60, 40))
                .toEqual({ position: { top: 120, left: 300 }, arrowOffset: { top: 10 } });
        });

        it('position() of a node without a bounding box is the container offset', () => {
            setup();
            document.querySelector('[data-genesis-container]').getBoundingClientRect = () => rect(5, 6, 100, 100);
            expect(dom(window).position()).toMatchObject({ left: -5, top: -6, width: 0, height: 0 });
        });
    });

    describe('WordPress containers', () => {
        beforeEach(() => { window.GENESIS_PLATFORM = 'wordpress'; });

        const open = (markup, where = '#genesis-popovers') => {
            document.body.innerHTML = markup;
            const popover = dom(document.getElementById('wp')).getPopover({ where });
            popover.show();
            return popover.$target[0];
        };

        it('reuses an existing out-of-scope container next to #wpwrap', () => {
            const target = open('<div id="wpwrap"><div id="widgets-right"><button id="wp" data-genesis-popover-content="x">x</button></div></div><div id="genesis-popovers"></div>');
            expect(target.parentElement.id).toBe('genesis-popovers');
            expect(document.querySelectorAll('.g5wp-out-of-scope')).toHaveLength(0);
        });

        it('creates the container at the top of the customizer', () => {
            const target = open('<div class="wp-customizer"><div id="customize-preview"><button id="wp" data-genesis-popover-content="x">x</button></div></div>');
            const created = document.querySelector('.wp-customizer > .g5wp-out-of-scope#genesis-popovers');
            expect(created).not.toBeNull();
            expect(document.querySelector('.wp-customizer').firstElementChild).toBe(created);
            expect(target.parentElement).toBe(created);
        });

        it('reuses a container that is already a child of the customizer', () => {
            const target = open('<div class="wp-customizer"><div id="genesis-popovers"></div><div id="customize-preview"><button id="wp" data-genesis-popover-content="x">x</button></div></div>');
            expect(target.parentElement.id).toBe('genesis-popovers');
            expect(document.querySelectorAll('.g5wp-out-of-scope')).toHaveLength(0);
        });

        it('uses the configured container directly outside of the widgets screens', () => {
            const target = open('<div id="genesis-popovers"><button id="wp" data-genesis-popover-content="x">x</button></div>');
            expect(target.parentElement.id).toBe('genesis-popovers');
        });
    });
});
