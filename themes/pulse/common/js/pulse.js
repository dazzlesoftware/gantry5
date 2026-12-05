/**
 * Pulse theme behaviour (no dependencies besides the Bootstrap 5 bundle Genesis loads as
 * window.bootstrap). Progressive enhancement only: every particle renders usable HTML without it.
 *
 * - Appearance: dark / light / automatic (Bootstrap colour modes, data-bs-theme on <html>).
 * - Sidebar: icon-only collapse on desktop; Bootstrap Offcanvas below the desktop breakpoint
 *   (and at every width for sidebars with the pulse-sidebar-overlay variation).
 * - Preferences are kept in localStorage when Styles > Appearance > Remember is on.
 * - Search on phones, carousels and chip bars, "show more" grids, tooltips, popovers, toasts,
 *   video hover previews on cards and the featured player (muted; never with reduced motion or data saving).
 *
 * Public API for future components: window.Pulse.{setAppearance, getAppearance, toast, sidebar}.
 *
 * @package   Genesis
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */
(function (window, document) {
    'use strict';

    if (window.Pulse && window.Pulse.initialized) {
        return;
    }

    const root = document.documentElement;
    const APPEARANCE_KEY = 'pulse-appearance';
    const SIDEBAR_KEY = 'pulse-sidebar';
    const MODES = ['dark', 'light', 'auto'];
    const lightQuery = window.matchMedia ? window.matchMedia('(prefers-color-scheme: light)') : null;

    const remember = () => root.getAttribute('data-pulse-remember') !== '0';

    const store = (key, value) => {
        if (!remember()) {
            return;
        }
        try {
            window.localStorage.setItem(key, value);
        } catch (e) {
            // Storage can be unavailable (private mode, blocked cookies): the choice lasts for this page.
        }
    };

    const bs = () => window.bootstrap || null;

    // ------------------------------------------------------------------ Appearance

    const getAppearance = () => {
        const mode = root.getAttribute('data-pulse-appearance');
        return MODES.indexOf(mode) !== -1 ? mode : 'dark';
    };

    const resolve = (mode) => (mode === 'auto' ? (lightQuery && lightQuery.matches ? 'light' : 'dark') : mode);

    const syncAppearanceControls = () => {
        const mode = getAppearance();
        document.querySelectorAll('[data-pulse-appearance-value]').forEach((button) => {
            const selected = button.getAttribute('data-pulse-appearance-value') === mode;
            button.setAttribute('aria-pressed', selected ? 'true' : 'false');
            button.classList.toggle('active', selected);
        });
    };

    const setAppearance = (mode, persist) => {
        if (MODES.indexOf(mode) === -1) {
            return;
        }
        root.setAttribute('data-pulse-appearance', mode);
        root.setAttribute('data-bs-theme', resolve(mode));
        if (persist !== false) {
            store(APPEARANCE_KEY, mode);
        }
        syncAppearanceControls();
        document.dispatchEvent(new CustomEvent('pulse:appearance', { detail: { mode: mode, theme: resolve(mode) } }));
    };

    const initAppearance = () => {
        document.addEventListener('click', (event) => {
            const button = event.target.closest('[data-pulse-appearance-value]');
            if (button) {
                setAppearance(button.getAttribute('data-pulse-appearance-value'));
            }
        });
        if (lightQuery) {
            const onChange = () => {
                if (getAppearance() === 'auto') {
                    root.setAttribute('data-bs-theme', resolve('auto'));
                }
            };
            if (lightQuery.addEventListener) {
                lightQuery.addEventListener('change', onChange);
            } else if (lightQuery.addListener) {
                lightQuery.addListener(onChange);
            }
        }
        // Another tab changed the appearance.
        window.addEventListener('storage', (event) => {
            if (event.key === APPEARANCE_KEY && MODES.indexOf(event.newValue) !== -1) {
                setAppearance(event.newValue, false);
            }
        });
        syncAppearanceControls();
    };

    // ------------------------------------------------------------------ Sidebar

    const sidebar = {
        toggles: [],
        panel: null,

        isOffcanvas() {
            return !!this.panel && window.getComputedStyle(this.panel).position === 'fixed';
        },

        isCollapsed() {
            return root.getAttribute('data-pulse-sidebar') === 'collapsed';
        },

        offcanvas() {
            const lib = bs();
            return lib && lib.Offcanvas && this.panel ? lib.Offcanvas.getOrCreateInstance(this.panel) : null;
        },

        sync() {
            const expanded = this.isOffcanvas() ? this.panel.classList.contains('show') : !this.isCollapsed();
            this.toggles.forEach((toggle) => toggle.setAttribute('aria-expanded', expanded ? 'true' : 'false'));
            if (this.panel) {
                // In icon-only mode the labels are visually hidden; show them as tooltips.
                this.panel.classList.toggle('is-collapsed', !this.isOffcanvas() && this.isCollapsed());
            }
        },

        setCollapsed(collapsed) {
            root.setAttribute('data-pulse-sidebar', collapsed ? 'collapsed' : 'expanded');
            store(SIDEBAR_KEY, collapsed ? 'collapsed' : 'expanded');
            this.sync();
            document.dispatchEvent(new CustomEvent('pulse:sidebar', { detail: { collapsed: collapsed } }));
        },

        toggle() {
            if (!this.panel) {
                return;
            }
            if (this.isOffcanvas()) {
                const instance = this.offcanvas();
                if (instance) {
                    instance.toggle();
                }
            } else {
                this.setCollapsed(!this.isCollapsed());
            }
        },

        init() {
            this.toggles = Array.prototype.slice.call(document.querySelectorAll('[data-pulse-sidebar-toggle]'));
            const id = this.toggles.length ? this.toggles[0].getAttribute('data-pulse-sidebar-toggle') : 'g-navsidebar';
            this.panel = document.getElementById(id || 'g-navsidebar');

            if (!this.panel) {
                // No sidebar in this layout: the toggle has nothing to control.
                this.toggles.forEach((toggle) => { toggle.hidden = true; });
                root.classList.add('pulse-no-sidebar');
                return;
            }

            // The section becomes a Bootstrap Offcanvas panel when its CSS makes it fixed.
            this.panel.classList.add('pulse-offcanvas-panel');
            this.panel.setAttribute('tabindex', '-1');
            if (!this.panel.hasAttribute('aria-label')) {
                const label = this.toggles.length ? this.toggles[0].textContent.trim() : '';
                this.panel.setAttribute('aria-label', label || 'Navigation');
            }
            if (!this.panel.querySelector('.pulse-sidebar-close')) {
                const header = document.createElement('div');
                header.className = 'pulse-sidebar-close';
                const close = document.createElement('button');
                close.type = 'button';
                close.className = 'btn-close';
                close.setAttribute('aria-label', 'Close navigation');
                // Bootstrap's dismiss trigger finds its panel through data-bs-target, or else
                // .closest('.offcanvas'), a class this section does not have.
                close.setAttribute('data-bs-dismiss', 'offcanvas');
                close.setAttribute('data-bs-target', '#' + (window.CSS && CSS.escape ? CSS.escape(this.panel.id) : this.panel.id));
                header.appendChild(close);
                this.panel.insertBefore(header, this.panel.firstChild);
            }

            this.toggles.forEach((toggle) => {
                toggle.addEventListener('click', (event) => {
                    event.preventDefault();
                    // Bootstrap returns focus only to a data-bs-toggle opener; remember ours.
                    this.opener = toggle;
                    this.toggle();
                });
            });

            ['shown.bs.offcanvas', 'hidden.bs.offcanvas'].forEach((name) => this.panel.addEventListener(name, () => this.sync()));
            this.panel.addEventListener('hidden.bs.offcanvas', () => {
                const opener = this.opener;
                this.opener = null;
                if (opener && opener.isConnected && opener.offsetParent !== null) {
                    opener.focus();
                }
            });
            window.addEventListener('resize', () => this.sync(), { passive: true });

            // Collapsed sidebar: tooltips with the item names (created on demand).
            this.panel.addEventListener('mouseover', (event) => this.tooltip(event), { passive: true });
            this.panel.addEventListener('focusin', (event) => this.tooltip(event));

            this.sync();
        },

        tooltip(event) {
            const lib = bs();
            const link = event.target.closest('[data-pulse-tooltip]');
            if (!lib || !lib.Tooltip || !link) {
                return;
            }
            const instance = lib.Tooltip.getInstance(link);
            if (!this.panel.classList.contains('is-collapsed')) {
                if (instance) {
                    instance.dispose();
                }
                return;
            }
            if (!instance) {
                lib.Tooltip.getOrCreateInstance(link, { title: link.getAttribute('data-pulse-tooltip'), placement: 'right', trigger: 'hover focus' }).show();
            }
        }
    };

    // ------------------------------------------------------------------ Search (phones)

    const initSearch = () => {
        document.querySelectorAll('[data-pulse-search]').forEach((search) => {
            const open = search.querySelector('.pulse-search-open');
            const close = search.querySelector('.pulse-search-close');
            const input = search.querySelector('input[type="search"]');
            const header = search.closest('header, section') || document.body;

            const setOpen = (value) => {
                search.classList.toggle('is-open', value);
                header.classList.toggle('pulse-search-active', value);
                if (open) {
                    open.setAttribute('aria-expanded', value ? 'true' : 'false');
                }
                if (value && input) {
                    input.focus();
                } else if (!value && open) {
                    open.focus();
                }
            };

            if (open) {
                open.addEventListener('click', () => setOpen(true));
            }
            if (close) {
                close.addEventListener('click', () => setOpen(false));
            }
            search.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && search.classList.contains('is-open')) {
                    setOpen(false);
                }
            });

            // Grav's SimpleSearch takes the keywords in the path (<route>/query<separator><keywords>), not in
            // a query string: the platform's search form (data-pulse-search-client) is opened by script.
            const form = search.querySelector('form');
            if (form && input && form.getAttribute('data-pulse-search-client') === 'simplesearch') {
                form.addEventListener('submit', (event) => {
                    event.preventDefault();
                    const value = input.value.trim();
                    const min = parseInt(form.getAttribute('data-pulse-search-min') || '3', 10) || 0;
                    if (value.length < min) {
                        input.focus();
                        return;
                    }
                    window.location.href = form.getAttribute('action') + (form.getAttribute('data-pulse-search-separator') || ':') + encodeURIComponent(value);
                });
            }

            if (search.hasAttribute('data-pulse-search-shortcut') && input) {
                document.addEventListener('keydown', (event) => {
                    const target = event.target;
                    const editing = target && (target.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(target.tagName));
                    if (event.key === '/' && !editing && !event.ctrlKey && !event.metaKey && !event.altKey) {
                        if (input.offsetParent !== null) {
                            event.preventDefault();
                            input.focus();
                        } else if (open) {
                            event.preventDefault();
                            setOpen(true);
                        }
                    }
                });
            }
        });
    };

    // ------------------------------------------------------------------ Carousels and chip bars

    const initCarousels = () => {
        document.querySelectorAll('[data-pulse-carousel]').forEach((carousel) => {
            const track = carousel.querySelector('.pulse-carousel-track');
            const prev = carousel.querySelector('[data-pulse-carousel-prev]');
            const next = carousel.querySelector('[data-pulse-carousel-next]');
            if (!track) {
                return;
            }
            const rtl = () => window.getComputedStyle(track).direction === 'rtl';
            const update = () => {
                const max = track.scrollWidth - track.clientWidth;
                const position = Math.abs(track.scrollLeft);
                const scrollable = max > 2;
                carousel.classList.toggle('is-scrollable', scrollable);
                if (prev) {
                    prev.disabled = !scrollable || position <= 2;
                }
                if (next) {
                    next.disabled = !scrollable || position >= max - 2;
                }
                carousel.classList.toggle('at-start', position <= 2);
                carousel.classList.toggle('at-end', position >= max - 2);
            };
            const scroll = (direction) => {
                const distance = Math.max(track.clientWidth * 0.85, 120) * direction * (rtl() ? -1 : 1);
                const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                track.scrollBy({ left: distance, behavior: reduce ? 'auto' : 'smooth' });
            };
            if (prev) {
                prev.addEventListener('click', () => scroll(-1));
            }
            if (next) {
                next.addEventListener('click', () => scroll(1));
            }
            track.addEventListener('scroll', update, { passive: true });
            window.addEventListener('resize', update, { passive: true });
            update();

            // Keep the current chip visible.
            const current = track.querySelector('[aria-current="page"]');
            if (current && current.scrollIntoView && track.scrollWidth > track.clientWidth) {
                track.scrollLeft = Math.max(0, current.offsetLeft - track.clientWidth / 2);
            }
        });
    };

    // ------------------------------------------------------------------ "Show more" grids

    const initMore = () => {
        document.addEventListener('click', (event) => {
            const button = event.target.closest('[data-pulse-grid-more]');
            if (!button) {
                return;
            }
            const grid = document.getElementById(button.getAttribute('data-pulse-grid-more'));
            if (!grid) {
                return;
            }
            const expanded = !grid.classList.contains('is-expanded');
            grid.classList.toggle('is-expanded', expanded);
            button.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        });
    };

    // ------------------------------------------------------------------ Bootstrap helpers

    const initBootstrap = () => {
        const lib = bs();
        if (!lib) {
            return;
        }
        if (lib.Tooltip) {
            document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => lib.Tooltip.getOrCreateInstance(el));
        }
        if (lib.Popover) {
            document.querySelectorAll('[data-bs-toggle="popover"]').forEach((el) => lib.Popover.getOrCreateInstance(el));
        }
        document.addEventListener('click', (event) => {
            const trigger = event.target.closest('[data-pulse-toast]');
            if (trigger && lib.Toast) {
                const toast = document.querySelector(trigger.getAttribute('data-pulse-toast'));
                if (toast) {
                    lib.Toast.getOrCreateInstance(toast).show();
                }
            }
        });
        // Demonstration forms are never sent.
        document.querySelectorAll('form[data-pulse-demo-form]').forEach((form) => {
            form.addEventListener('submit', (event) => event.preventDefault());
        });
    };

    /**
     * Shows a Bootstrap toast in the page's toast region (#pulse-toasts).
     * Text is inserted as text, never as HTML.
     */
    const toast = (options) => {
        const lib = bs();
        let region = document.getElementById('pulse-toasts');
        if (!region) {
            region = document.createElement('div');
            region.id = 'pulse-toasts';
            region.className = 'toast-container pulse-toast-region position-fixed bottom-0 end-0 p-3';
            document.body.appendChild(region);
        }
        const settings = Object.assign({ title: '', body: '', delay: 5000 }, options || {});
        const element = document.createElement('div');
        element.className = 'toast';
        element.setAttribute('role', 'status');
        element.setAttribute('aria-live', 'polite');
        element.setAttribute('aria-atomic', 'true');
        element.innerHTML = '<div class="toast-header"><strong class="me-auto"></strong><button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Close"></button></div><div class="toast-body"></div>';
        element.querySelector('strong').textContent = settings.title;
        element.querySelector('.toast-body').textContent = settings.body;
        region.appendChild(element);
        element.addEventListener('hidden.bs.toast', () => element.remove());
        if (lib && lib.Toast) {
            lib.Toast.getOrCreateInstance(element, { delay: settings.delay }).show();
        }
        return element;
    };

    // ------------------------------------------------------------------ Video

    /** True when moving pictures should not start by themselves (reduced motion, data saving). */
    const quietMedia = () => {
        const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const save = navigator.connection && navigator.connection.saveData;
        return !!(reduce || save);
    };

    /**
     * Hover previews: a card thumbnail with data-pulse-preview plays its silent video while a fine
     * pointer rests on the card (or the card's link has keyboard focus). Decorative: the video is
     * hidden from assistive technology and removed again when the pointer leaves.
     */
    const initPreviews = () => {
        const hover = window.matchMedia ? window.matchMedia('(hover: hover) and (pointer: fine)') : null;
        const start = (card) => {
            const thumb = card.querySelector('[data-pulse-preview]');
            if (!thumb || quietMedia() || (hover && !hover.matches && !card.contains(document.activeElement)) || thumb.querySelector('video')) {
                return;
            }
            const video = document.createElement('video');
            video.className = 'pulse-thumb-preview';
            video.muted = true;
            video.loop = true;
            video.playsInline = true;
            video.setAttribute('aria-hidden', 'true');
            video.setAttribute('tabindex', '-1');
            video.preload = 'auto';
            video.src = thumb.getAttribute('data-pulse-preview');
            video.addEventListener('playing', () => thumb.classList.add('is-previewing'), { once: true });
            thumb.appendChild(video);
            const playing = video.play();
            if (playing && playing.catch) {
                playing.catch(() => stop(card));
            }
        };
        const stop = (card) => {
            const thumb = card.querySelector('[data-pulse-preview]');
            const video = thumb ? thumb.querySelector('video.pulse-thumb-preview') : null;
            if (video) {
                thumb.classList.remove('is-previewing');
                video.pause();
                video.removeAttribute('src');
                video.load();
                video.remove();
            }
        };
        const cardOf = (target) => (target instanceof Element ? target.closest('.pulse-media-card') : null);
        let timer = null;
        document.addEventListener('pointerover', (event) => {
            const card = cardOf(event.target);
            if (card && event.pointerType === 'mouse' && !card.contains(event.relatedTarget)) {
                clearTimeout(timer);
                // A short delay: passing over a card on the way elsewhere does not load its video.
                timer = setTimeout(() => start(card), 350);
            }
        });
        document.addEventListener('pointerout', (event) => {
            const card = cardOf(event.target);
            if (card && !card.contains(event.relatedTarget)) {
                clearTimeout(timer);
                stop(card);
            }
        });
        document.addEventListener('focusin', (event) => {
            const card = cardOf(event.target);
            if (card) {
                start(card);
            }
        });
        document.addEventListener('focusout', (event) => {
            const card = cardOf(event.target);
            if (card && !card.contains(event.relatedTarget)) {
                stop(card);
            }
        });
    };

    /** Featured players with data-pulse-autoplay start muted, unless motion or data should be spared. */
    const initPlayers = () => {
        document.querySelectorAll('video[data-pulse-autoplay]').forEach((video) => {
            if (quietMedia()) {
                return;
            }
            video.muted = true;
            const playing = video.play();
            if (playing && playing.catch) {
                playing.catch(() => { /* blocked by the browser: the controls stay available */ });
            }
        });
    };

    const init = () => {
        initAppearance();
        sidebar.init();
        initSearch();
        initCarousels();
        initMore();
        initBootstrap();
        initPreviews();
        initPlayers();
        root.classList.add('pulse-ready');
    };

    window.Pulse = {
        initialized: true,
        getAppearance: getAppearance,
        setAppearance: setAppearance,
        toast: toast,
        sidebar: sidebar
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
}(window, document));
