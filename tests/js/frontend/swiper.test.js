import { afterAll, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { flush, html } from '../helpers.js';

// assets/common/application/swiper.js runs the real Swiper 14 runtime from
// assets/common/node_modules. jsdom has no layout, so slide sizes are 0, but
// Swiper still initialises and exposes its resolved params and slide state.
const load = async () => {
    vi.resetModules();
    await import('@frontend/swiper.js');
    return window.GenesisSwiper;
};

// jsdom has no layout: give carousels a size so Swiper does not lock itself
// (watchOverflow) and can actually move between slides.
const sizeProperties = { clientWidth: 300, clientHeight: 200 };
beforeAll(() => {
    Object.entries(sizeProperties).forEach(([name, value]) => {
        Object.defineProperty(HTMLElement.prototype, name, {
            configurable: true,
            get() { return this.hasAttribute('data-g-swiper') ? value : 0; }
        });
    });
});
afterAll(() => {
    Object.keys(sizeProperties).forEach((name) => { delete HTMLElement.prototype[name]; });
});

// Swiper.slideToLoop() moves on the next animation frame.
const nextFrame = () => new Promise((resolve) => requestAnimationFrame(() => setTimeout(resolve, 0)));

const slides = (count, extra = '') => Array.from({ length: count }, (_, index) => `<div class="item"${extra}>Slide ${index + 1}</div>`).join('');

beforeEach(() => {
    html('');
    delete window.GenesisSwiper;
});

describe('GenesisSwiper markup preparation', () => {
    it('wraps loose children into slides and adds navigation buttons', async () => {
        html(`<div id="c" data-g-swiper data-previous-label="Back" data-next-label="Forward">${slides(3)}</div>`);
        await load();
        const element = document.querySelector('#c');

        const wrapper = element.querySelector(':scope > .swiper-wrapper');
        expect(wrapper).not.toBeNull();
        expect(wrapper.querySelectorAll(':scope > .item.swiper-slide')).toHaveLength(3);
        const navigation = element.querySelector(':scope > .swiper-navigation');
        expect(navigation.querySelector('.swiper-button-prev').getAttribute('aria-label')).toBe('Back');
        expect(navigation.querySelector('.swiper-button-next').getAttribute('aria-label')).toBe('Forward');
        expect(element.dataset.gSwiperReady).toBe('true');
        expect(element.genesisSwiper.instance.initialized).toBe(true);
        // No pagination unless requested.
        expect(element.querySelector('.swiper-pagination')).toBeNull();
    });

    it('keeps an existing wrapper, marks its slides and creates pagination on request', async () => {
        html(`<div id="c" data-g-swiper data-navigation="false" data-pagination="true"><div class="swiper-wrapper">${slides(2)}</div></div>`);
        await load();
        const element = document.querySelector('#c');

        expect(element.querySelectorAll('.swiper-wrapper')).toHaveLength(1);
        expect(element.querySelectorAll('.swiper-slide')).toHaveLength(2);
        expect(element.querySelector('.swiper-navigation')).toBeNull();
        expect(element.querySelector(':scope > .swiper-pagination')).not.toBeNull();
        const params = element.genesisSwiper.instance.params;
        expect(params.navigation.enabled === false || params.navigation === false).toBe(true);
        expect(params.pagination.el).toBe(element.querySelector(':scope > .swiper-pagination'));
        expect(params.pagination.clickable).toBe(true);
        // Swiper's A11y module does not label rendered bullets: the bullet carries its accessible name (axe: button-name).
        expect(params.pagination.renderBullet(2, 'bullet')).toBe('<button class="bullet" type="button" aria-label="Go to slide 3"><span></span></button>');
        element.querySelectorAll('.swiper-pagination-bullet').forEach((bullet, index) => {
            expect(bullet.tagName).toBe('BUTTON');
            expect(bullet.getAttribute('aria-label')).toBe(`Go to slide ${index + 1}`);
        });
        expect(element.querySelectorAll('.swiper-pagination-bullet')).toHaveLength(2);
    });

    it('completes partial navigation markup and gives non-button controls a role', async () => {
        html(`<div id="c" data-g-swiper>${slides(2)}<div class="swiper-navigation"><span class="swiper-button-prev"></span></div></div>`);
        await load();
        const navigation = document.querySelector('#c .swiper-navigation');
        const previous = navigation.querySelector('.swiper-button-prev');
        expect(previous.getAttribute('role')).toBe('button');
        expect(previous.getAttribute('tabindex')).toBe('0');
        const next = navigation.querySelector('.swiper-button-next');
        expect(next.tagName).toBe('BUTTON');
        expect(next.getAttribute('aria-label')).toBe('Next slide');
    });

    it('uses navigation provided by the particle container', async () => {
        html(`<div data-carousel-id="x"><div class="custom-swiper-navigation"><div class="swiper-button-prev"></div><div class="swiper-button-next"></div></div>
            <div id="c" data-g-swiper>${slides(2)}</div></div>`);
        await load();
        const element = document.querySelector('#c');
        expect(element.querySelector('.swiper-navigation')).toBeNull();
        expect(element.genesisSwiper.navigationElement).toBe(document.querySelector('.custom-swiper-navigation'));
        expect(element.genesisSwiper.instance.params.navigation.nextEl).toBe(document.querySelector('.custom-swiper-navigation .swiper-button-next'));
    });
});

describe('GenesisSwiper options', () => {
    it('reads legacy particle data attributes from ancestors', async () => {
        html(`<div data-carousel-items="4" data-carousel-autoplay="1" data-carousel-autoplay-interval="200" data-carousel-loop="true" data-items-mobile="2">
            <div id="c" data-g-swiper data-space-between="12" data-speed="300" data-pause-on-hover="0">${slides(6)}</div></div>`);
        await load();
        const params = document.querySelector('#c').genesisSwiper.instance.params;

        expect(params.slidesPerView).toBe(4);
        expect(params.spaceBetween).toBe(12);
        expect(params.speed).toBe(300);
        // Autoplay delays below one second are raised to the minimum.
        expect(params.autoplay.enabled).toBe(true);
        expect(params.autoplay.delay).toBe(1000);
        expect(params.autoplay.pauseOnMouseEnter).toBe(false);
        expect(params.loop).toBe(true);
        expect(params.breakpoints).toEqual({
            0: { slidesPerView: 1 },
            480: { slidesPerView: 2 },
            768: { slidesPerView: 2 },
            960: { slidesPerView: 4 }
        });
        expect(params.effect).toBe('slide');
    });

    it('disables loop when there are not more slides than visible, and fades single slides', async () => {
        html(`<div id="c" data-g-swiper data-slides-per-view="1" data-effect="fade" data-loop="true">${slides(1)}</div>
              <div id="d" data-g-swiper data-slides-per-view="2" data-effect="fade">${slides(2)}</div>`);
        await load();
        const first = document.querySelector('#c').genesisSwiper.instance.params;
        const second = document.querySelector('#d').genesisSwiper.instance.params;
        expect(first.loop).toBe(false);
        expect(first.effect).toBe('fade');
        expect(first.breakpoints).toBeUndefined();
        expect(second.effect).toBe('slide');
    });

    it('turns off navigation for main slides and autoplay for navigation carousels', async () => {
        html(`<div id="main" data-g-swiper data-g-swiper-role="main" data-autoplay="1">${slides(2)}</div>
              <div id="nav" data-g-swiper data-g-swiper-role="navigation" data-autoplay="1">${slides(2)}</div>`);
        await load();
        const main = document.querySelector('#main').genesisSwiper.instance.params;
        const nav = document.querySelector('#nav').genesisSwiper.instance.params;
        expect(main.navigation.enabled === false || main.navigation === false).toBe(true);
        expect(main.autoplay.enabled).toBe(true);
        expect(nav.autoplay.enabled).toBe(false);
    });

    it('starts at the explicitly requested or selected slide', async () => {
        html(`<div id="a" data-g-swiper data-initial-slide="2">${slides(4)}</div>
              <div data-eventlist-id="e"><ul><li class="g-eventlist-item">1</li><li class="g-eventlist-item selected">2</li></ul>
                <div id="b" data-g-swiper>${slides(4)}</div></div>`);
        await load();
        expect(document.querySelector('#a').genesisSwiper.instance.params.initialSlide).toBe(2);
        expect(document.querySelector('#b').genesisSwiper.instance.params.initialSlide).toBe(1);
    });

    it('converts one-based slider presets', async () => {
        html(`<div class="g-slider" data-slider-id="s" data-slider-preset="3"><div data-slider-slides-id="s1"></div>
                <div id="a" data-g-swiper>${slides(4)}</div></div>
              <div data-carousel-id="c" data-carousel-preset="false"><div id="b" data-g-swiper>${slides(4)}</div></div>`);
        await load();
        expect(document.querySelector('#a').genesisSwiper.instance.params.initialSlide).toBe(2);
        expect(document.querySelector('#b').genesisSwiper.instance.params.initialSlide).toBe(0);
    });

    it('ignores an invalid pagination selector', async () => {
        html(`<div id="c" data-g-swiper data-pagination="true" data-pagination-selector="[[bad">${slides(2)}</div>`);
        const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
        await load();
        expect(warn).toHaveBeenCalledWith('Invalid Swiper pagination selector: [[bad', expect.anything());
        expect(document.querySelector('#c > .swiper-pagination')).not.toBeNull();
    });
});

describe('GenesisSwiper behaviours', () => {
    it('emits genesis:swiper:change and syncs thumbnails', async () => {
        html(`<div class="g-swipercarousel-slider">
            <div id="c" data-g-swiper data-pagination="thumbs" data-loop="false">${slides(3)}</div>
            <div class="swiper-thumbs"><span class="swiper-thumb">1</span><span class="swiper-thumb">2</span><span class="swiper-thumb">3</span></div></div>`);
        await load();
        const element = document.querySelector('#c');
        const thumbs = document.querySelectorAll('.swiper-thumb');
        const changes = [];
        element.addEventListener('genesis:swiper:change', (event) => changes.push(event.detail.activeIndex));

        expect(thumbs[0].getAttribute('aria-current')).toBe('true');
        expect(thumbs[1].getAttribute('role')).toBe('button');
        expect(thumbs[2].getAttribute('aria-label')).toBe('Go to slide 3');

        thumbs[2].click();
        expect(element.genesisSwiper.instance.realIndex).toBe(2);
        expect(thumbs[2].classList.contains('active')).toBe(true);
        expect(thumbs[0].getAttribute('aria-current')).toBe('false');
        expect(changes).toContain(2);

        thumbs[1].dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        expect(element.genesisSwiper.instance.realIndex).toBe(1);
    });

    it('opens one accordion item at a time', async () => {
        html(`<div class="g-swipercarousel-lists" data-g-accordion="true">
            <div class="g-swipercarousel-item"><h3 class="g-swipercarousel-item-title">A<span class="indicator"><span>+</span></span></h3><div class="g-swipercarousel-content">a</div></div>
            <div class="g-swipercarousel-item"><h3 class="g-swipercarousel-item-title">B<span class="indicator"><span>+</span></span></h3><div class="g-swipercarousel-content">b</div></div>
        </div>`);
        await load();
        const titles = document.querySelectorAll('.g-swipercarousel-item-title');
        const contents = document.querySelectorAll('.g-swipercarousel-content');

        expect(contents[0].hidden).toBe(false);
        expect(contents[1].hidden).toBe(true);
        expect(titles[0].getAttribute('aria-expanded')).toBe('true');
        expect(titles[0].querySelector('.indicator span').textContent).toBe('−');

        titles[1].click();
        expect(contents[0].hidden).toBe(true);
        expect(contents[1].hidden).toBe(false);
        expect(titles[1].getAttribute('role')).toBe('button');

        titles[1].dispatchEvent(new KeyboardEvent('keydown', { key: ' ', bubbles: true, cancelable: true }));
        expect(contents[1].hidden).toBe(true);
        expect(titles[1].querySelector('.indicator span').textContent).toBe('+');
    });

    it('highlights the static navigation item of news sliders', async () => {
        html(`<div data-newsslider-id="n">
            <div class="g-newsslider-carousel-item-container">1</div><div class="g-newsslider-carousel-item-container">2</div>
            <div data-g-swiper data-loop="false">${slides(2)}</div></div>`);
        await load();
        const items = document.querySelectorAll('.g-newsslider-carousel-item-container');
        expect(items[0].classList.contains('current')).toBe(true);
        items[1].click();
        await nextFrame();
        expect(items[1].classList.contains('current')).toBe(true);
        expect(items[0].classList.contains('current')).toBe(false);
    });

    it('applies the active slide image as the background of the target element', async () => {
        html(`<div id="bg"></div><div data-bgslideshow-id="b" data-vegas-element="#bg" data-bgslideshow-cover="contain" data-bgslideshow-align="left">
            <div data-bgslideshow-slides-id="s" data-g-swiper>${slides(2)}</div>
            <div data-bgslideshow-carousel-id="c"><img src="https://example.test/one.jpg"><img src="https://example.test/two.jpg"></div></div>`);
        await load();
        const target = document.querySelector('#bg');
        expect(target.style.backgroundImage).toBe('url("https://example.test/one.jpg")');
        expect(target.style.backgroundSize).toBe('contain');
        expect(target.style.backgroundPosition).toBe('left center');
    });

    it('synchronises a main slider with its navigation carousel', async () => {
        html(`<div data-slider-id="s">
            <div id="main" class="g-slider-slides" data-g-swiper data-loop="false">${slides(3)}</div>
            <div id="nav" class="g-slider-carousel" data-g-swiper data-loop="false">${slides(3)}</div></div>`);
        await load();
        const main = document.querySelector('#main').genesisSwiper.instance;
        const navSlides = document.querySelectorAll('#nav .swiper-slide');
        expect(navSlides[0].classList.contains('swiper-current')).toBe(true);
        expect(document.querySelector('[data-slider-id]').dataset.gSwiperSyncReady).toBe('true');

        navSlides[2].dispatchEvent(new MouseEvent('click', { bubbles: true }));
        await nextFrame();
        await nextFrame();
        expect(main.realIndex).toBe(2);
        expect(navSlides[2].classList.contains('swiper-current')).toBe(true);
    });

    it('initialises carousels added to the page later, once', async () => {
        const api = await load();
        const element = document.createElement('div');
        element.setAttribute('data-g-swiper', '');
        element.innerHTML = slides(2);
        document.body.append(element);
        await flush();
        const first = element.genesisSwiper;
        expect(first).toBeDefined();

        api.initialize(element);
        expect(element.genesisSwiper).toBe(first);
        expect(window.Swiper).toBeTypeOf('function');
    });
});

describe('GenesisSwiper additional behaviours', () => {
    it('marks the active showcase set and resets finished slides on transitions', async () => {
        html(`<div data-showcase-id="s" data-showcase-items="2">
            <div class="g-showcase-slides desktop">
                <div class="g-showcase-slides-set"><div class="g-showcase-slides-slide">1</div><div class="g-showcase-slides-slide">2</div></div>
                <div class="g-showcase-slides-set"><div class="g-showcase-slides-slide">3</div><div class="g-showcase-slides-slide">4</div></div>
            </div>
            <div data-showcase-slides-id="x" data-g-swiper data-loop="false">${slides(4)}</div></div>`);
        await load();
        const swiper = document.querySelector('[data-showcase-slides-id]').genesisSwiper.instance;
        const sets = document.querySelectorAll('.g-showcase-slides-set');
        expect(sets[0].classList.contains('active')).toBe(true);
        expect(sets[0].querySelectorAll('.finished')).toHaveLength(2);

        swiper.emit('slideChangeTransitionStart');
        expect(document.querySelectorAll('.g-showcase-slides-slide.finished')).toHaveLength(0);

        swiper.slideTo(3, 0);
        swiper.emit('slideChangeTransitionEnd');
        expect(sets[1].classList.contains('active')).toBe(true);
        expect(sets[0].classList.contains('active')).toBe(false);
        expect(sets[1].querySelectorAll('.finished')).toHaveLength(2);
        expect(document.querySelector('[data-showcase-id]').dataset.gSwiperShowcaseReady).toBe('true');
    });

    it('skips showcase, news and background containers that are incomplete', async () => {
        html(`<div id="showcase" data-showcase-id="s"><div data-showcase-slides-id="x" data-g-swiper>${slides(2)}</div></div>
            <div id="news" data-newsslider-id="n"><div data-g-swiper>${slides(2)}</div></div>
            <div id="bg-invalid" data-bgslideshow-id="b" data-vegas-element="[[invalid">
                <div data-bgslideshow-slides-id="s" data-g-swiper>${slides(2)}</div>
                <div data-bgslideshow-carousel-id="c"><img src="https://example.test/one.jpg"></div></div>`);
        await load();
        expect(document.querySelector('#showcase').dataset.gSwiperShowcaseReady).toBeUndefined();
        expect(document.querySelector('#news').dataset.gSwiperStaticReady).toBeUndefined();
        expect(document.querySelector('#bg-invalid').dataset.gSwiperBackgroundReady).toBeUndefined();
    });

    it('animates the background target and leaves it alone for slides without image', async () => {
        html(`<div id="bg"></div><div data-bgslideshow-id="b" data-vegas-element="#bg" data-bgslideshow-transition-duration="50">
            <div data-bgslideshow-slides-id="s" data-g-swiper data-loop="false">${slides(2)}</div>
            <div data-bgslideshow-carousel-id="c"><img src="https://example.test/o&quot;ne.jpg"></div></div>`);
        const target = document.querySelector('#bg');
        const animate = vi.fn();
        target.animate = animate;
        await load();
        expect(animate).toHaveBeenCalledWith([{ opacity: 0.85 }, { opacity: 1 }], { duration: 150, easing: 'ease-out' });
        expect(target.style.backgroundSize).toBe('cover');
        expect(target.style.backgroundPosition).toBe('center center');
        const first = target.style.backgroundImage;
        expect(first).toBe('url("https://example.test/o%22ne.jpg")');

        // The second slide has no image: the background stays.
        const swiper = document.querySelector('[data-bgslideshow-slides-id]').genesisSwiper.instance;
        swiper.slideTo(1, 0);
        expect(target.style.backgroundImage).toBe(first);
        expect(animate).toHaveBeenCalledTimes(1);
    });

    it('slides to the loop index from a thumbnail of a looping carousel', async () => {
        html(`<div class="g-swipercarousel-slider">
            <div id="c" data-g-swiper data-pagination="thumbs" data-loop="true" data-slides-per-view="1">${slides(4)}</div>
            <div class="swiper-thumbs"><span class="swiper-thumb">1</span><span class="swiper-thumb">2</span><span class="swiper-thumb">3</span><span class="swiper-thumb">4</span></div></div>`);
        await load();
        const swiper = document.querySelector('#c').genesisSwiper.instance;
        const slideToLoop = vi.spyOn(swiper, 'slideToLoop');
        const slideTo = vi.spyOn(swiper, 'slideTo');
        document.querySelectorAll('.swiper-thumb')[2].dispatchEvent(new KeyboardEvent('keydown', { key: ' ', bubbles: true, cancelable: true }));
        expect(swiper.params.loop).toBe(true);
        expect(slideToLoop).toHaveBeenCalledWith(2);
        // Other keys do nothing.
        slideToLoop.mockClear();
        slideTo.mockClear();
        document.querySelectorAll('.swiper-thumb')[1].dispatchEvent(new KeyboardEvent('keydown', { key: 'a', bubbles: true }));
        expect(slideToLoop).not.toHaveBeenCalled();
        expect(slideTo).not.toHaveBeenCalled();
    });

    it('ignores clicks between the slides of a navigation carousel', async () => {
        html(`<div data-slider-id="s">
            <div id="main" class="g-slider-slides" data-g-swiper data-loop="false">${slides(3)}</div>
            <div id="nav" class="g-slider-carousel" data-g-swiper data-loop="false">${slides(3)}</div></div>`);
        await load();
        const main = document.querySelector('#main').genesisSwiper.instance;
        const slideToLoop = vi.spyOn(main, 'slideToLoop');
        document.querySelector('#nav .swiper-wrapper').dispatchEvent(new MouseEvent('click', { bubbles: true }));
        expect(slideToLoop).not.toHaveBeenCalled();
    });

    it('refreshes the carousel height after an accordion item inside it toggles, and skips incomplete items', async () => {
        const frames = [];
        vi.stubGlobal('requestAnimationFrame', (callback) => { frames.push(callback); return frames.length; });
        html(`<div class="g-swipercarousel-accordionslider">
            <div class="g-swipercarousel-item"><h3 class="g-swipercarousel-item-title">A</h3><div class="g-swipercarousel-content">a</div></div>
            <div class="g-swipercarousel-item" id="no-content"><h3 class="g-swipercarousel-item-title">B</h3></div>
            <div data-g-swiper data-loop="false">${slides(2)}</div></div>`);
        await load();
        const swiper = document.querySelector('[data-g-swiper]').genesisSwiper.instance;
        const update = vi.spyOn(swiper, 'update');
        const autoHeight = vi.spyOn(swiper, 'updateAutoHeight');

        expect(document.querySelector('#no-content h3').hasAttribute('role')).toBe(false);
        frames.length = 0;
        document.querySelector('.g-swipercarousel-item-title').click();
        expect(document.querySelector('.g-swipercarousel-content').hidden).toBe(true);
        expect(update).not.toHaveBeenCalled();
        frames.shift()();
        expect(update).toHaveBeenCalledTimes(1);
        expect(autoHeight).toHaveBeenLastCalledWith(0);
        const calls = autoHeight.mock.calls.length;
        // A second frame measures the finished DOM update once more.
        frames.shift()();
        expect(autoHeight).toHaveBeenCalledTimes(calls + 1);
    });
});
