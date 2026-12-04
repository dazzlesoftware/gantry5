import { test, expect } from '../support/fixtures';
import { E2E_THEME, ADMIN_USER, ADMIN_PASSWORD } from '../support/platforms';
import AxeBuilder from '@axe-core/playwright';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import type { Page, TestInfo } from '@playwright/test';

/**
 * Genesis Pulse (themes/pulse): the application shell, its particles and the Joomla pages under the
 * Pulse layouts. Runs only on Joomla with GENESIS_E2E_THEME=pulse; the pages come from
 * docker/testing/provision/joomla-theme-pulse.sh (one template style per layout preset, "Pulse Demo" menu).
 *
 *   GENESIS_E2E_THEME=pulse GENESIS_BUILD_SUFFIX=dev-<branch> E2E_PLATFORMS=joomla \
 *     node tests/e2e/scripts/run.mjs -- specs/pulse.spec.ts
 *
 * Every test also fails on console errors, page errors, failed requests and HTTP >= 400 (fixtures.ts).
 * The site is plain Joomla 5 with Genesis and Pulse: no video or streaming component is installed.
 */

const here = path.dirname(fileURLToPath(import.meta.url));
const SHOTS = path.resolve(here, '..', 'artifacts', 'pulse-screenshots');

const PAGES = {
  home: '/',
  demoHome: '/index.php/pulse-demo-home',
  homePreset: '/index.php/pulse-home',
  browse: '/index.php/pulse-demo-browse',
  watch: '/index.php/pulse-demo-watch',
  channel: '/index.php/pulse-demo-channel',
  dashboard: '/index.php/pulse-demo-dashboard',
  states: '/index.php/pulse-demo-states',
  components: '/index.php/pulse-demo-components',
  leftSidebar: '/index.php/pulse-left-sidebar',
  rightSidebar: '/index.php/pulse-right-sidebar',
  bothSidebars: '/index.php/pulse-both-sidebars',
  centered: '/index.php/pulse-centered',
  fullWidth: '/index.php/pulse-full-width',
  dashboardLayout: '/index.php/pulse-dashboard',
  focused: '/index.php/pulse-focused',
  login: '/index.php/pulse-login',
  register: '/index.php/pulse-register',
  reset: '/index.php/pulse-reset',
  search: '/index.php/pulse-search',
  blog: '/index.php/pulse-blog',
  list: '/index.php/pulse-list',
} as const;
type PageKey = keyof typeof PAGES;

const WIDTHS = [320, 375, 576, 768, 992, 1200, 1400, 1920, 2560, 3840];
const SIDEBAR_W = 240; // styles sidebar.width 15rem
const SIDEBAR_COLLAPSED_W = 72; // styles sidebar.collapsed-width 4.5rem
const HEADER_H = 60; // styles header.height 3.75rem

test.beforeEach(async ({ platform }) => {
  test.skip(E2E_THEME !== 'pulse' || platform.name !== 'joomla', 'Pulse tests: Joomla with GENESIS_E2E_THEME=pulse');
});

async function open(page: Page, key: PageKey, options: { status?: number } = {}) {
  const response = await page.goto(PAGES[key]);
  expect(response, `navigation to ${PAGES[key]}`).not.toBeNull();
  expect(response!.status(), `HTTP status of ${PAGES[key]}`).toBe(options.status ?? 200);
  await page.waitForLoadState('networkidle');
  await page.evaluate(() => document.fonts.ready.then(() => undefined));
}

/** Sets the stored appearance before any page script runs (as a returning visitor). */
async function presetAppearance(page: Page, mode: 'dark' | 'light' | 'auto' | null, sidebar: 'expanded' | 'collapsed' | null = null) {
  await page.addInitScript(([m, s]) => {
    try {
      // Once per test (a returning visitor), not on every navigation: later reloads keep the stored choice.
      if (window.sessionStorage.getItem('pulse-e2e-preset')) return;
      window.sessionStorage.setItem('pulse-e2e-preset', '1');
      if (m) window.localStorage.setItem('pulse-appearance', m); else window.localStorage.removeItem('pulse-appearance');
      if (s) window.localStorage.setItem('pulse-sidebar', s); else window.localStorage.removeItem('pulse-sidebar');
    } catch { /* storage disabled */ }
  }, [mode, sidebar] as const);
}

const desktopOnly = (testInfo: TestInfo) => test.skip(!/-desktop$/.test(testInfo.project.name), 'desktop viewport project only');
const chromiumDesktopOnly = (testInfo: TestInfo) => test.skip(testInfo.project.name !== 'joomla-chromium-desktop', 'joomla-chromium-desktop only');

interface LayoutReport { overflow: number; clipped: string[]; overlaps: string[]; headerHeight: number }

/** Horizontal overflow, elements clipped at the edges and overlapping shell regions / header columns. */
async function layoutReport(page: Page): Promise<LayoutReport> {
  return page.evaluate(() => {
    const doc = document.documentElement;
    const visible = (el: Element) => {
      const r = el.getBoundingClientRect();
      const cs = getComputedStyle(el);
      return r.width > 0.5 && r.height > 0.5 && cs.visibility !== 'hidden' && cs.display !== 'none';
    };
    const name = (el: Element) => `${el.tagName.toLowerCase()}${el.id ? '#' + el.id : ''}.${String(el.className).trim().split(/\s+/).slice(0, 3).join('.')}`;
    const clipped = [...document.querySelectorAll('#g-page-surround section, #g-page-surround .row, #g-page-surround .g-particle, #g-page-surround .pulse-grid, #g-page-surround .pulse-featured, #g-page-surround img')]
      .filter((el) => visible(el) && getComputedStyle(el).position !== 'fixed' && !el.closest('.pulse-carousel-track, .pulse-offcanvas-panel:not(.show), .table-responsive'))
      .filter((el) => { const r = el.getBoundingClientRect(); return r.left < -1 || r.right > doc.clientWidth + 1; })
      .slice(0, 5)
      .map((el) => { const r = el.getBoundingClientRect(); return `${name(el)} [${Math.round(r.left)}, ${Math.round(r.right)}]`; });

    const overlaps: string[] = [];
    const overlap = (a: DOMRect, b: DOMRect) => Math.min(a.right, b.right) - Math.max(a.left, b.left) > 1 && Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top) > 1;
    // Header columns side by side.
    const cols = [...document.querySelectorAll('.pulse-header > .row > .col')].filter(visible);
    for (let i = 0; i < cols.length; i++) {
      for (let j = i + 1; j < cols.length; j++) {
        if (overlap(cols[i].getBoundingClientRect(), cols[j].getBoundingClientRect())) overlaps.push(`${name(cols[i])} / ${name(cols[j])}`);
      }
    }
    // Shell regions in the flow (an offcanvas sidebar is fixed and excluded).
    const regions = ['#g-navsidebar', '#g-mainbar', '#g-sidebar']
      .map((s) => document.querySelector(s))
      .filter((el): el is Element => !!el && visible(el) && getComputedStyle(el).position !== 'fixed');
    for (let i = 0; i < regions.length; i++) {
      for (let j = i + 1; j < regions.length; j++) {
        if (overlap(regions[i].getBoundingClientRect(), regions[j].getBoundingClientRect())) overlaps.push(`${name(regions[i])} / ${name(regions[j])}`);
      }
    }
    const header = document.querySelector('.pulse-header');
    return {
      overflow: doc.scrollWidth - doc.clientWidth,
      clipped,
      overlaps,
      headerHeight: header ? Math.round(header.getBoundingClientRect().height) : 0,
    };
  });
}

test.describe('Pulse shell', () => {
  test('renders the app shell with Pulse CSS, Bootstrap and a skip link', async ({ page, browserName }) => {
    await open(page, 'home');
    const styles = await page.evaluate(() => [...document.querySelectorAll<HTMLLinkElement>('link[rel="stylesheet"]')].map((l) => l.href));
    expect(styles.some((href) => /genesis-core\.css/.test(href)), 'genesis-core.css').toBe(true);
    expect(styles.some((href) => /\/pulse[^/]*\.css/.test(href)), `pulse*.css in ${styles.join(', ')}`).toBe(true);

    await expect(page.locator('header#g-header.pulse-header, section#g-header.pulse-header, #g-header.pulse-header')).toBeVisible();
    await expect(page.locator('#g-mainbar')).toBeVisible();
    await expect(page.locator('html')).toHaveAttribute('data-bs-theme', /^(dark|light)$/);
    await expect(page.locator('html')).toHaveAttribute('data-pulse-appearance', /^(dark|light|auto)$/);
    expect(await page.evaluate(() => (window as unknown as { Pulse?: object }).Pulse !== undefined), 'window.Pulse API').toBe(true);

    // The first Tab stop is the skip link, which moves focus to the main region. Playwright's WebKit
    // follows Safari's default keyboard setting, where Tab (and here Alt+Tab) skips links: focus it directly.
    const skip = page.locator('.pulse-skip-link');
    if (browserName === 'webkit') {
      await skip.focus();
    } else {
      await page.keyboard.press('Tab');
    }
    await expect(skip).toBeFocused();
    await expect(skip).toBeVisible();
    await skip.press('Enter');
    await expect(page).toHaveURL(/#g-mainbar$/);
  });

  test('header: sticky, configured height, logo, search, account links for guests', async ({ page }, testInfo) => {
    await open(page, 'home');
    const report = await layoutReport(page);
    expect(report.headerHeight, 'header height (styles header.height)').toBe(HEADER_H);
    await expect(page.locator('.pulse-header .pulse-logo').first()).toBeVisible();
    // The form posts to index.php with option=com_finder (works with and without SEF URLs).
    await expect(page.locator('.pulse-header [role="search"] input[name="option"]')).toHaveValue('com_finder');

    const login = page.locator('.pulse-account-login');
    await expect(login).toBeVisible();
    await expect(login).toHaveAttribute('href', /com_users|login/);
    if ((page.viewportSize()?.width ?? 0) >= 576) {
      await expect(page.locator('.pulse-account-register')).toHaveAttribute('href', /registration|register/);
    }

    await page.evaluate(() => window.scrollTo(0, 800));
    const top = await page.locator('.pulse-header').evaluate((el) => Math.round(el.getBoundingClientRect().top));
    expect(top, 'sticky header stays at the top').toBe(0);
    testInfo.annotations.push({ type: 'viewport', description: String(page.viewportSize()?.width) });
  });

  test('search: submits to Smart Search (com_finder) and lists results', async ({ page }) => {
    await open(page, 'home');
    const width = page.viewportSize()!.width;
    const input = page.locator('.pulse-header input[type="search"]');
    if (width < 768) {
      await expect(input).toBeHidden();
      await page.locator('.pulse-search-open').click();
      await expect(input).toBeFocused();
    }
    await input.fill('Genesis');
    await input.press('Enter');
    await page.waitForLoadState('networkidle');
    await expect(page).toHaveURL(/q=Genesis/);
    await expect(page.locator('#g-mainbar')).toContainText(/Genesis Test Article/);
  });
});

test.describe('Pulse sidebar', () => {
  test('desktop: expanded rail, icon-only mode, persisted, tooltips', async ({ page }, testInfo) => {
    desktopOnly(testInfo);
    await presetAppearance(page, null, null);
    await open(page, 'demoHome');
    const sidebar = page.locator('#g-navsidebar');
    const toggle = page.locator('[data-pulse-sidebar-toggle]').first();
    await expect(sidebar).toBeVisible();
    expect(Math.round((await sidebar.boundingBox())!.width)).toBe(SIDEBAR_W);
    await expect(toggle).toHaveAttribute('aria-expanded', 'true');
    await expect(sidebar.locator('.pulse-nav-label').first()).toBeVisible();

    await toggle.click();
    await expect(page.locator('html')).toHaveAttribute('data-pulse-sidebar', 'collapsed');
    await expect(toggle).toHaveAttribute('aria-expanded', 'false');
    await expect.poll(async () => Math.round((await sidebar.boundingBox())!.width)).toBe(SIDEBAR_COLLAPSED_W);
    // Labels are visually hidden (still read by screen readers): 1px boxes.
    await expect.poll(async () => Math.round((await sidebar.locator('.pulse-nav-label').first().boundingBox())?.width ?? 0)).toBeLessThanOrEqual(1);
    // The main region takes the freed space.
    const main = await page.locator('#g-mainbar').boundingBox();
    expect(Math.round(main!.x)).toBe(SIDEBAR_COLLAPSED_W);

    // Item names as tooltips in icon-only mode (keyboard focus).
    await sidebar.locator('.pulse-nav-link').first().focus();
    await expect(page.locator('.tooltip')).toBeVisible();

    // Persisted for the next page view.
    await page.reload();
    await expect(page.locator('html')).toHaveAttribute('data-pulse-sidebar', 'collapsed');
    await page.locator('[data-pulse-sidebar-toggle]').first().click();
    await expect(page.locator('html')).toHaveAttribute('data-pulse-sidebar', 'expanded');
    expect(await page.evaluate(() => localStorage.getItem('pulse-sidebar'))).toBe('expanded');
  });

  test('below 992px: the sidebar is an offcanvas panel with focus management', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await open(page, 'demoHome');
    const sidebar = page.locator('#g-navsidebar');
    const toggle = page.locator('[data-pulse-sidebar-toggle]').first();
    await expect(sidebar).toBeHidden();
    expect(Math.round((await page.locator('#g-mainbar').boundingBox())!.x), 'main starts at the left edge').toBe(0);

    await toggle.click();
    await expect(sidebar).toHaveClass(/\bshow\b/);
    await expect(sidebar).toBeVisible();
    await expect(toggle).toHaveAttribute('aria-expanded', 'true');
    await expect(sidebar).toHaveAttribute('aria-modal', 'true');
    await expect(sidebar.locator('.pulse-nav-link').first()).toBeVisible();
    // Focus is inside the panel; Escape closes it and returns focus to the toggle.
    expect(await page.evaluate(() => !!document.activeElement?.closest('#g-navsidebar'))).toBe(true);
    await page.keyboard.press('Escape');
    await expect(sidebar).not.toHaveClass(/\bshow\b/);
    await expect(toggle).toHaveAttribute('aria-expanded', 'false');
    await expect(toggle).toBeFocused();

    // The close button inside the panel.
    await toggle.click();
    await sidebar.locator('.pulse-sidebar-close .btn-close').click();
    await expect(sidebar).not.toHaveClass(/\bshow\b/);
  });

  test('nested items open with a disclosure button', async ({ page }, testInfo) => {
    desktopOnly(testInfo);
    await open(page, 'demoHome');
    const toggle = page.locator('#g-navsidebar .pulse-nav-toggle').first();
    test.skip((await toggle.count()) === 0, 'no nested item in the demo navigation');
    const target = await toggle.getAttribute('aria-controls');
    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-expanded', 'true');
    await expect(page.locator(`#${target}`)).toBeVisible();
  });

  test('layouts: disabled sidebars take no space, right sidebar from 1200px', async ({ page }, testInfo) => {
    chromiumDesktopOnly(testInfo);
    await page.setViewportSize({ width: 1440, height: 900 });

    await open(page, 'fullWidth');
    expect(Math.round((await page.locator('#g-mainbar').boundingBox())!.x), 'full width: overlay navigation, main at 0').toBe(0);
    await expect(page.locator('#g-navsidebar')).toBeHidden();

    await open(page, 'rightSidebar');
    const right = await page.locator('#g-sidebar').boundingBox();
    const main = await page.locator('#g-mainbar').boundingBox();
    expect(right, 'right sidebar shown').not.toBeNull();
    expect(Math.round(main!.x + main!.width)).toBeLessThanOrEqual(Math.round(right!.x) + 1);

    await open(page, 'bothSidebars');
    expect(Math.round((await page.locator('#g-mainbar').boundingBox())!.x)).toBe(SIDEBAR_W);
    await expect(page.locator('#g-sidebar')).toBeVisible();

    await page.setViewportSize({ width: 1024, height: 900 });
    await open(page, 'bothSidebars');
    // Between lg and xl the right sidebar moves below the main column (no squeezed content).
    const below = await page.locator('#g-sidebar').boundingBox();
    const mainNarrow = await page.locator('#g-mainbar').boundingBox();
    expect(below!.y).toBeGreaterThanOrEqual(mainNarrow!.y + mainNarrow!.height - 1);

    await open(page, 'login');
    await expect(page.locator('#g-navsidebar')).toHaveCount(0);
    await expect(page.locator('.com-users-login form, form.com-users-login__form, #g-mainbar form').first()).toBeVisible();
  });
});

test.describe('Pulse appearance', () => {
  test('dark, light and auto modes; persisted; no flash of the wrong mode', async ({ page }) => {
    await presetAppearance(page, null);
    await open(page, 'home');
    await expect(page.locator('html')).toHaveAttribute('data-bs-theme', 'dark'); // styles appearance.mode default

    const darkBg = await page.evaluate(() => getComputedStyle(document.body).backgroundColor);
    await page.locator('.pulse-header .pulse-appearance [data-bs-toggle="dropdown"]').first().click();
    await page.locator('.pulse-header .pulse-appearance [data-pulse-appearance-value="light"]').first().click();
    await expect(page.locator('html')).toHaveAttribute('data-bs-theme', 'light');
    await expect(page.locator('.pulse-header .pulse-appearance [data-pulse-appearance-value="light"]').first()).toHaveAttribute('aria-pressed', 'true');
    const lightBg = await page.evaluate(() => getComputedStyle(document.body).backgroundColor);
    expect(lightBg).not.toBe(darkBg);
    expect(await page.evaluate(() => localStorage.getItem('pulse-appearance'))).toBe('light');

    // The stored mode is applied by the inline head script, before the first paint.
    const headMode = await page.evaluate(async () => {
      const html = await (await fetch(location.href)).text();
      return /pulse-appearance/.test(html.slice(0, html.indexOf('</head>')));
    });
    expect(headMode, 'appearance script in <head>').toBe(true);
    await page.reload();
    await expect(page.locator('html')).toHaveAttribute('data-bs-theme', 'light');

    // Auto follows the operating system.
    await page.emulateMedia({ colorScheme: 'light' });
    await page.evaluate(() => (window as unknown as { Pulse: { setAppearance(m: string): void } }).Pulse.setAppearance('auto'));
    await expect(page.locator('html')).toHaveAttribute('data-bs-theme', 'light');
    await page.emulateMedia({ colorScheme: 'dark' });
    await expect(page.locator('html')).toHaveAttribute('data-bs-theme', 'dark');
    await expect(page.locator('html')).toHaveAttribute('data-pulse-appearance', 'auto');
  });

  test('reduced motion turns transitions and the live animation off', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await open(page, 'demoHome');
    const durations = await page.evaluate(() => {
      const pick = (sel: string, prop: 'transitionDuration' | 'animationDuration') => {
        const el = document.querySelector(sel);
        return el ? getComputedStyle(el)[prop] : null;
      };
      return { sidebar: pick('#g-navsidebar', 'transitionDuration'), liveDot: pick('.pulse-live-dot', 'animationDuration'), skeleton: pick('.pulse-skeleton', 'animationDuration') };
    });
    for (const [key, value] of Object.entries(durations)) {
      if (value === null) continue;
      expect(parseFloat(value), `${key} duration with reduced motion`).toBeLessThanOrEqual(0.01);
    }
  });
});

test.describe('Pulse home and video', () => {
  test('home preset: Joomla articles in the featured, latest and most viewed sections', async ({ page }) => {
    await open(page, 'homePreset');
    const cards = page.locator('#g-mainbar .pulse-featured, #g-mainbar .pulse-media-card');
    expect(await cards.count(), 'article cards from the joomla.articles source').toBeGreaterThan(0);
    await expect(page.locator('#g-mainbar').getByText('Genesis Test Article').first()).toBeVisible();
    // Articles have no video: no player, no preview hooks.
    await expect(page.locator('#g-mainbar video, #g-mainbar [data-pulse-preview]')).toHaveCount(0);
  });

  test('demo home: the featured stream plays muted with controls; cards preview their video on hover', async ({ page }, testInfo) => {
    await open(page, 'demoHome');
    const player = page.locator('.pulse-featured video.pulse-player-video');
    await expect(player).toHaveCount(1);
    expect(await player.evaluate((v: HTMLVideoElement) => ({ muted: v.muted, controls: v.controls, poster: !!v.poster }))).toEqual({ muted: true, controls: true, poster: true });
    await expect.poll(() => player.evaluate((v: HTMLVideoElement) => v.currentTime), { message: 'muted autoplay' }).toBeGreaterThan(0);

    test.skip(!/-desktop$/.test(testInfo.project.name), 'hover previews need a fine pointer');
    const card = page.locator('.pulse-media-card:has([data-pulse-preview])').first();
    await card.scrollIntoViewIfNeeded();
    await card.locator('.pulse-thumb').hover();
    const preview = card.locator('video.pulse-thumb-preview');
    await expect(preview).toHaveCount(1);
    await expect(preview).toHaveAttribute('aria-hidden', 'true');
    await expect(card.locator('.pulse-thumb')).toHaveClass(/is-previewing/);
    await page.mouse.move(2, 2);
    await expect(preview).toHaveCount(0);
  });

  test('reduced motion: no autoplay and no hover previews', async ({ page }, testInfo) => {
    desktopOnly(testInfo);
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await open(page, 'demoHome');
    const player = page.locator('.pulse-featured video.pulse-player-video');
    expect(await player.evaluate((v: HTMLVideoElement) => v.paused)).toBe(true);
    const card = page.locator('.pulse-media-card:has([data-pulse-preview])').first();
    await card.scrollIntoViewIfNeeded();
    await card.locator('.pulse-thumb').hover();
    await page.waitForTimeout(600);
    await expect(card.locator('video')).toHaveCount(0);
  });
});

test.describe('Pulse components', () => {
  test('carousel buttons scroll, grid "show more" reveals items', async ({ page }, testInfo) => {
    desktopOnly(testInfo);
    await open(page, 'demoHome');
    const carousel = page.locator('[data-pulse-carousel].is-scrollable').first();
    await expect(carousel).toBeVisible();
    const track = carousel.locator('.pulse-carousel-track');
    const prev = carousel.locator('.pulse-carousel-prev');
    await expect(prev).toBeDisabled();
    await carousel.locator('.pulse-carousel-next').click();
    await expect.poll(() => track.evaluate((el) => el.scrollLeft)).toBeGreaterThan(0);
    await expect(prev).toBeEnabled();

    // "Recommended for you": 12 items, 2 rows of 4 (demo fixture), so a "show more" button.
    const more = page.locator('[data-pulse-grid-more]').first();
    await expect(more).toHaveCount(1);
    const grid = page.locator(`#${await more.getAttribute('aria-controls')}`);
    const before = await grid.locator('> .pulse-grid-item:visible').count();
    expect(before).toBeGreaterThan(0);
    await more.click();
    await expect(more).toHaveAttribute('aria-expanded', 'true');
    expect(await grid.locator('> .pulse-grid-item:visible').count()).toBeGreaterThan(before);
  });

  test('component library: modal, dropdown, tooltip, toast, tabs', async ({ page }, testInfo) => {
    desktopOnly(testInfo);
    await open(page, 'components');
    await expect(page.locator('.pulse-showcase')).toBeVisible();

    const modalButton = page.locator('.pulse-showcase [data-bs-toggle="modal"]').first();
    // Bootstrap ignores Escape while the modal is still fading in: wait for shown.bs.modal.
    const shown = page.evaluate(() => new Promise<void>((resolve) => document.addEventListener('shown.bs.modal', () => resolve(), { once: true })));
    await modalButton.click();
    await shown;
    const modal = page.locator('.modal.show');
    await expect(modal).toBeVisible();
    await expect(modal).toHaveAttribute('aria-modal', 'true');
    await page.keyboard.press('Escape');
    await expect(modal).toHaveCount(0);
    await expect(modalButton).toBeFocused();

    const toastButton = page.locator('.pulse-showcase [data-pulse-toast]').first();
    await toastButton.click();
    await expect(page.locator((await toastButton.getAttribute('data-pulse-toast'))!)).toHaveClass(/\bshow\b/);

    const tab = page.locator('.pulse-showcase [role="tab"]').nth(1);
    await tab.click();
    await expect(tab).toHaveAttribute('aria-selected', 'true');
  });

  test('empty and loading states render with status semantics', async ({ page }) => {
    await open(page, 'states');
    await expect(page.locator('.pulse-empty[role="status"]').first()).toBeVisible();
    await expect(page.locator('[aria-busy="true"]').first()).toBeAttached();
  });
});

test.describe('Pulse with Joomla', () => {
  test('authentication pages: login, registration and reset in the centred layout', async ({ page }) => {
    for (const key of ['login', 'register', 'reset'] as const) {
      await open(page, key);
      await expect(page.locator('#g-mainbar form').first(), key).toBeVisible();
      const report = await layoutReport(page);
      expect(report.overflow, `${key}: horizontal overflow`).toBeLessThanOrEqual(1);
    }
  });

  // @mutating: runs in the serial phase. Signing the same account in from parallel workers made Joomla
  // reject a form token ("session expired"). Desktop projects only: the menu does not depend on the viewport.
  test('signing in and out on the frontend switches the account menu @mutating', async ({ page }, testInfo) => {
    desktopOnly(testInfo);
    await open(page, 'login');
    await page.locator('#g-mainbar input[name="username"]').fill(ADMIN_USER);
    await page.locator('#g-mainbar input[name="password"]').fill(ADMIN_PASSWORD);
    await page.locator('#g-mainbar form button[type="submit"]').first().click();
    await page.waitForLoadState('networkidle');

    const button = page.locator('.pulse-account-button');
    await expect(button).toBeVisible();
    await button.click();
    const menu = page.locator('.pulse-account-menu');
    await expect(menu).toBeVisible();
    await expect(menu).toContainText(/E2E Admin/);
    await menu.locator('a', { hasText: /Sign out/ }).click();
    await page.waitForLoadState('networkidle');
    await expect(page.locator('.pulse-account-login')).toBeVisible();
  });

  test('category blog and list, Smart Search page, article', async ({ page }) => {
    await open(page, 'blog');
    expect(await page.locator('.blog-item, .com-content-category-blog__item').count()).toBeGreaterThanOrEqual(1);
    await open(page, 'list');
    await expect(page.locator('#g-mainbar table').first()).toBeVisible();
    await open(page, 'search');
    await expect(page.locator('#g-mainbar form').first()).toBeVisible();
    await page.goto('/index.php/article-two');
    await expect(page.locator('#g-mainbar')).toContainText('Second article');
  });

  test('the error page uses the Pulse error layout', async ({ page, diagnostics }) => {
    diagnostics.expectProblem(/pulse-missing-page/, 'the 404 page is requested on purpose');
    const response = await page.goto('/index.php/pulse-missing-page');
    expect(response!.status()).toBe(404);
    await expect(page.locator('body')).toContainText(/404|not found/i);
    const report = await layoutReport(page);
    expect(report.overflow).toBeLessThanOrEqual(1);
  });
});

test.describe('Pulse responsive', () => {
  for (const width of WIDTHS) {
    test(`no overflow or overlaps at ${width}px`, async ({ page }, testInfo) => {
      chromiumDesktopOnly(testInfo);
      test.setTimeout(240_000);
      await page.setViewportSize({ width, height: 900 });
      const problems: string[] = [];
      for (const key of Object.keys(PAGES) as PageKey[]) {
        await open(page, key);
        const report = await layoutReport(page);
        if (report.overflow > 1) problems.push(`${key}: page ${report.overflow}px wider than the viewport`);
        if (report.clipped.length) problems.push(`${key}: clipped ${report.clipped.join(', ')}`);
        if (report.overlaps.length) problems.push(`${key}: overlapping ${report.overlaps.join(', ')}`);
        if (report.headerHeight !== HEADER_H && key !== 'login' && key !== 'register' && key !== 'reset') problems.push(`${key}: header ${report.headerHeight}px`);
      }
      expect(problems, `layout problems at ${width}px`).toEqual([]);
    });
  }
});

test.describe('Pulse accessibility', () => {
  for (const mode of ['dark', 'light'] as const) {
    for (const key of ['home', 'homePreset', 'demoHome', 'watch', 'channel', 'dashboard', 'states', 'components', 'login', 'register', 'search', 'blog'] as const) {
      test(`axe-core WCAG 2.2 A/AA: ${key} (${mode})`, async ({ page, axe }) => {
        await presetAppearance(page, mode);
        await open(page, key);
        await expect(page.locator('html')).toHaveAttribute('data-bs-theme', mode);
        // The shared fixture (WCAG 2.0/2.1 A+AA with the documented baseline) ...
        await axe(page);
        // ... and the WCAG 2.2 rules on top.
        const results = await new AxeBuilder({ page }).withTags(['wcag22a', 'wcag22aa']).analyze();
        expect(results.violations.map((v) => `${v.id}: ${v.nodes.slice(0, 3).map((n) => n.target.join(' ')).join(' | ')}`), 'WCAG 2.2 violations').toEqual([]);
      });
    }
  }

  test('open offcanvas navigation passes axe-core', async ({ page, axe }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await open(page, 'demoHome');
    await page.locator('[data-pulse-sidebar-toggle]').first().click();
    await expect(page.locator('#g-navsidebar.show')).toBeVisible();
    // The open panel only (the page itself is covered by the page scans above). Scanning the whole
    // demo page with the panel open crashed Firefox's content process (Playwright Firefox, 2026-12).
    await axe(page, { include: '#g-navsidebar' });
  });
});

test.describe('Pulse screenshots', () => {
  for (const mode of ['dark', 'light'] as const) {
    for (const key of ['home', 'homePreset', 'demoHome', 'watch', 'channel', 'dashboard', 'components', 'login'] as const) {
      test(`visual regression: ${key} (${mode})`, async ({ page }, testInfo) => {
        test.skip(!/-chromium-/.test(testInfo.project.name), 'screenshots: Chromium projects');
        await presetAppearance(page, mode);
        await open(page, key);
        await page.evaluate(() => document.querySelectorAll('img[loading="lazy"]').forEach((img) => img.setAttribute('loading', 'eager')));
        await page.waitForLoadState('networkidle');
        fs.mkdirSync(SHOTS, { recursive: true });
        const viewport = testInfo.project.name.replace(/^joomla-chromium-/, '');
        await page.screenshot({ path: path.join(SHOTS, `${viewport}-${key}-${mode}.png`), fullPage: true });
        // Joomla article hit counts grow as other tests open the articles: hide the metadata lines there.
        if (key === 'homePreset') {
          await page.addStyleTag({ content: '.pulse-media-card-meta, .pulse-featured-meta { display: none !important; }' });
        }
        await expect(page).toHaveScreenshot(`pulse-${key}-${mode}.png`, { fullPage: true, mask: [page.locator('.pulse-footer-note'), page.locator('video')] });
      });
    }
  }
});
