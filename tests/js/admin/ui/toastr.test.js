import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import toastr from '@admin/ui/toastr.js';
import { adminContainer, click, installAnimate } from '../../helpers.js';

const container = () => document.getElementById('g-notifications-container');

describe('ui/toastr', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        adminContainer();
        toastr.map.clear();
        toastr.previousNotice = null;
    });

    it('creates the container in the Genesis container and renders a themed notification', () => {
        const element = toastr.success('Saved <b>layout</b>', 'Done');

        expect(container().parentElement.matches('[data-genesis-container]')).toBe(true);
        expect(container().className).toBe('bottom-right');
        expect(container().getAttribute('role')).toBe('alert');
        expect(element.classList.contains('g-notifications-theme-success')).toBe(true);
        expect(element.querySelector('.g-notifications-title').textContent).toBe('Done');
        expect(element.querySelector('.g-notifications-title i').classList.contains('fa-check-circle')).toBe(true);
        expect(element.querySelector('.g-notifications-message b').textContent).toBe('layout');
        expect(element.querySelector('a.fa-close')).not.toBeNull();
        expect(element.querySelector('.g-notifications-progress')).not.toBeNull();
        // no Web Animations in jsdom: opacity transitions through CSS
        expect(element.style.opacity).toBe('1');
    });

    it('uses default titles per type', () => {
        expect(toastr.error('e').querySelector('.g-notifications-title').textContent).toBe('Error!');
        expect(toastr.info('i').querySelector('.g-notifications-title').textContent).toBe('Info');
        expect(toastr.warning('w').querySelector('.g-notifications-title').textContent).toBe('Warning!');
        expect(toastr.success('s').querySelector('.g-notifications-title').textContent).toBe('Success!');
    });

    it('puts the newest notification on top', () => {
        const first = toastr.info('first');
        const second = toastr.info('second');
        expect(container().firstElementChild).toBe(second);
        expect(container().lastElementChild).toBe(first);
    });

    it('hides after timeOut, removes the element and the empty container', () => {
        const onHidden = vi.fn();
        const element = toastr.info('bye', 'Info', { onHidden });
        vi.advanceTimersByTime(2500); // timeOut
        vi.advanceTimersByTime(500); // hide fade
        expect(element.isConnected).toBe(false);
        expect(container()).toBeNull();
        expect(onHidden).toHaveBeenCalledTimes(1);
        expect(toastr.map.has(element)).toBe(false);
    });

    it('updates the progress bar while counting down', () => {
        const element = toastr.info('progress');
        vi.advanceTimersByTime(1250);
        const width = parseFloat(element.querySelector('.g-notifications-progress').style.width);
        expect(width).toBeGreaterThan(40);
        expect(width).toBeLessThan(60);
    });

    it('stays while hovered and hides after extendedTimeout once the pointer leaves', () => {
        const element = toastr.info('hover');
        element.dispatchEvent(new MouseEvent('mouseover'));
        vi.advanceTimersByTime(10000);
        expect(element.isConnected).toBe(true);

        element.dispatchEvent(new MouseEvent('mouseout'));
        vi.advanceTimersByTime(2500 + 500);
        expect(element.isConnected).toBe(false);
    });

    it('dismisses on click and through the close button', () => {
        const first = toastr.info('tap');
        click(first);
        vi.advanceTimersByTime(500);
        expect(first.isConnected).toBe(false);

        const second = toastr.info('close');
        click(second.querySelector('a.fa-close'));
        vi.advanceTimersByTime(500);
        expect(second.isConnected).toBe(false);
    });

    it('does not hide a notification that holds focus unless forced', () => {
        const element = toastr.info('<input id="focus-me">');
        element.querySelector('input').focus();
        expect(toastr.hide(element)).toBe(false);
        expect(toastr.hide(element, true)).not.toBe(false);
        expect(toastr.hide(document.createElement('div'))).toBe(false);
    });

    it('calls a custom onClick instead of dismissing', () => {
        const onClick = vi.fn();
        const element = toastr.info('custom', 'Info', { onClick, timeOut: 0 });
        click(element);
        vi.advanceTimersByTime(5000);
        expect(onClick).toHaveBeenCalledTimes(1);
        expect(element.isConnected).toBe(true);
    });

    it('prevents duplicates when asked', () => {
        expect(toastr.info('same', 'Info', { preventDuplicates: true })).not.toBeNull();
        expect(toastr.info('same', 'Info', { preventDuplicates: true })).toBeNull();
        expect(container().children).toHaveLength(1);
    });

    it('returns null when there is no target to attach to', () => {
        document.body.innerHTML = '';
        expect(toastr.info('nowhere')).toBeNull();
    });

    it('does not leak per-call options into later notifications (regression)', () => {
        toastr.error('sticky', 'Oops', { timeOut: 0, closeButton: false, progressBar: false });
        expect(toastr.options.timeOut).toBe(2500);
        expect(toastr.options.closeButton).toBe(true);

        const later = toastr.base('plain message');
        // the base type has no icon/theme and is not styled like the previous error
        expect(later.classList.contains('g-notifications-theme-error')).toBe(false);
        expect(later.querySelector('a.fa-close')).not.toBeNull();
        expect(later.querySelector('.g-notifications-progress')).not.toBeNull();
        vi.advanceTimersByTime(2500 + 500);
        expect(later.isConnected).toBe(false);
    });

    describe('options', () => {
        it('appends below older notifications when newestOnTop is off', () => {
            const first = toastr.info('first', 'Info', { newestOnTop: false });
            const second = toastr.info('second', 'Info', { newestOnTop: false });
            expect(container().firstElementChild).toBe(first);
            expect(container().lastElementChild).toBe(second);
        });

        it('creates the container at the top of the target when asked', () => {
            document.querySelector('[data-genesis-container]').innerHTML = '<p id="existing"></p>';
            toastr.info('top', 'Info', { targetLocation: 'top' });
            expect(document.querySelector('[data-genesis-container]').firstElementChild).toBe(container());
        });

        it('getContainer only creates the container on request', () => {
            expect(toastr.getContainer({})).toBeNull();
            const created = toastr.getContainer({}, true);
            expect(created).toBe(container());
            expect(toastr.getContainer({})).toBe(created);
        });

        it('still times out without a progress bar', () => {
            const element = toastr.info('no bar', 'Info', { progressBar: false });
            expect(element.querySelector('.g-notifications-progress')).toBeNull();
            vi.advanceTimersByTime(2500 + 500);
            expect(element.isConnected).toBe(false);
        });

        it('is not dismissed by a click when tapToDismiss is off', () => {
            const element = toastr.info('stay', 'Info', { tapToDismiss: false, timeOut: 0 });
            click(element);
            vi.advanceTimersByTime(5000);
            expect(element.isConnected).toBe(true);
        });

        it('a sticky notification (no timeouts) does not start hiding when the pointer leaves', () => {
            const element = toastr.info('sticky', 'Info', { timeOut: 0, extendedTimeout: 0 });
            element.dispatchEvent(new MouseEvent('mouseover'));
            element.dispatchEvent(new MouseEvent('mouseout'));
            vi.advanceTimersByTime(60000);
            expect(element.isConnected).toBe(true);
            expect(toastr.map.get(element).interval).toBeNull();
        });

        it('falls back to an instant "ease" transition without duration or easing', () => {
            const element = toastr.info('instant', 'Info', { showDuration: 0, showEquation: '' });
            // "ease" is the CSS default and serialises away
            expect(element.style.transition).toBe('opacity 0ms');
            expect(element.style.opacity).toBe('1');
        });
    });

    describe('after removal', () => {
        it('hovering or leaving a notification that is already gone does nothing', () => {
            const element = toastr.info('gone');
            vi.advanceTimersByTime(2500 + 500);
            expect(element.isConnected).toBe(false);

            element.dispatchEvent(new MouseEvent('mouseover'));
            element.dispatchEvent(new MouseEvent('mouseout'));
            vi.advanceTimersByTime(10000);
            expect(element.style.opacity).toBe('0');
            expect(toastr.map.has(element)).toBe(false);
        });

        it('progress updates and removal of unknown elements are ignored', () => {
            const progress = document.createElement('div');
            progress.style.width = '42%';
            toastr.updateProgress(document.createElement('div'), progress);
            expect(progress.style.width).toBe('42%');

            const element = toastr.info('kept');
            expect(() => toastr.remove(null)).not.toThrow();
            toastr.remove(document.createElement('div'));
            expect(element.isConnected).toBe(true);
        });

        it('removing the last notification also finds a container it lost track of', () => {
            const element = toastr.info('orphan');
            toastr.map.get(element).container = null;
            toastr.remove(element);
            expect(element.isConnected).toBe(false);
            expect(container()).toBeNull();
            expect(toastr.previousNotice).toBeNull();
        });
    });

    describe('with the Web Animations API', () => {
        let animate;
        beforeEach(() => { animate = installAnimate(); });
        afterEach(() => animate.uninstall());

        it('fades in through element.animate and calls onShow when finished', () => {
            const onShow = vi.fn();
            const element = toastr.info('animated', 'Info', { onShow });
            expect(animate.animations).toHaveLength(1);
            expect(animate.animations[0].keyframes[1]).toEqual({ opacity: 1 });
            expect(animate.animations[0].options).toEqual({ duration: 300, easing: 'cubic-bezier(0.02, 0.01, 0.47, 1)' });
            expect(element.style.opacity).toBe('0');
            expect(onShow).not.toHaveBeenCalled();

            animate.finishAll();
            expect(element.style.opacity).toBe('1');
            expect(onShow).toHaveBeenCalledTimes(1);
        });

        it('defaults duration and easing for the animation', () => {
            toastr.info('animated', 'Info', { showDuration: 'x', showEquation: null });
            expect(animate.animations[0].options).toEqual({ duration: 0, easing: 'ease' });
        });

        it('hovering during the fade-out cancels it and fades back in', () => {
            const element = toastr.info('animated');
            animate.finishAll();
            vi.advanceTimersByTime(2500);
            const fadeOut = animate.animations[0];
            expect(fadeOut.keyframes[1]).toEqual({ opacity: 0 });

            element.dispatchEvent(new MouseEvent('mouseover'));
            expect(fadeOut.cancel).toHaveBeenCalledTimes(1);
            expect(animate.animations[1].keyframes[1]).toEqual({ opacity: 1 });
            // a cancelled animation never fires "finish"; only the fade-in completes
            animate.animations[1].finish();
            expect(element.isConnected).toBe(true);
            expect(element.style.opacity).toBe('1');
        });
    });
});
