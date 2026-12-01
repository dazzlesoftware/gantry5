import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import Eraser from '@admin/ui/eraser.js';
import { installAnimate } from '../../helpers.js';

describe('ui/eraser', () => {
    beforeEach(() => {
        document.body.innerHTML = '<div data-genesis-container><div data-lm-eraseblock style="top: 20px"><div class="trash-zone"></div></div></div>';
    });

    it('resolves its element from a selector and starts hidden', () => {
        const eraser = new Eraser('[data-lm-eraseblock]');
        const element = document.querySelector('[data-lm-eraseblock]');
        expect(eraser.element).toBe(element);
        expect(eraser.top).toBe(20);
        expect(element.style.display).toBe('block');
        // offsetHeight is 0 in jsdom, so it is moved to -0px.
        expect(element.style.top).toBe('0px');
    });

    it('show() moves it back to its original top and the container left', () => {
        const eraser = new Eraser('[data-lm-eraseblock]');
        eraser.show(true);
        expect(eraser.element.style.top).toBe('20px');
        expect(eraser.element.style.left).toBe('0px');
    });

    it('over/out scale the trash zone', () => {
        const eraser = new Eraser(document.querySelector('[data-lm-eraseblock]'));
        eraser.over();
        expect(eraser.element.querySelector('.trash-zone').style.transform).toBe('scale(1.2)');
        eraser.out();
        expect(eraser.element.querySelector('.trash-zone').style.transform).toBe('scale(1)');
    });

    it('accepts a dom collection and resets cached offsets on a new element', () => {
        const eraser = new Eraser([document.querySelector('[data-lm-eraseblock]')]);
        expect(eraser.top).toBe(20);
        const other = document.createElement('div');
        eraser.setElement(other);
        expect(eraser.element).toBe(other);
        expect(eraser.top).toBeUndefined();
        eraser.setElement(other);
        expect(eraser.element).toBe(other);
    });

    it('is inert without an element', () => {
        const eraser = new Eraser('#missing');
        expect(eraser.element).toBeNull();
        expect(() => { eraser.show(); eraser.hide(); eraser.over(); eraser.out(); }).not.toThrow();
    });

    it('ignores the container offset on Grav', () => {
        window.GENESIS_PLATFORM = 'grav';
        const eraser = new Eraser('[data-lm-eraseblock]');
        expect(eraser.left).toBe(0);
    });

    describe('with Web Animations', () => {
        let animate;
        beforeEach(() => { animate = installAnimate(); });
        afterEach(() => animate.uninstall());

        it('animates and commits the final styles when the animation finishes', () => {
            const eraser = new Eraser('[data-lm-eraseblock]');
            eraser.show();
            const last = animate.animations.find((a) => a.element === eraser.element && a.keyframes[1].top === '20px');
            expect(last.options).toMatchObject({ duration: 150, fill: 'forwards' });
            animate.finishAll();
            expect(eraser.element.style.top).toBe('20px');
            expect(last.cancel).toHaveBeenCalled();
        });
    });

    it('uses 0 for an automatic top and a missing admin container', () => {
        document.body.innerHTML = '<div data-lm-eraseblock><div class="trash-zone"></div></div>';
        const eraser = new Eraser('[data-lm-eraseblock]');
        expect(eraser.top).toBe(0);
        expect(eraser.left).toBe(0);
        eraser.show(true);
        expect(eraser.element.style.top).toBe('0px');
        expect(eraser.element.style.left).toBe('0px');
    });
});
