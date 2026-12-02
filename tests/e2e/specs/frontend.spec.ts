import { test, expect } from '../support/fixtures';
import type { Page } from '@playwright/test';

/**
 * Frontend checks, run for every platform x browser x viewport (read-only: no data is changed).
 * Each check also fails on console errors, page errors, failed requests and HTTP >= 400 (fixtures.ts).
 */

async function open(page: Page, path: string) {
  const response = await page.goto(path);
  expect(response, `navigation to ${path}`).not.toBeNull();
  expect(response!.status(), `HTTP status of ${path}`).toBe(200);
  await page.waitForLoadState('networkidle');
  // Fonts influence layout and screenshots.
  await page.evaluate(() => document.fonts.ready.then(() => undefined));
}

for (const pageName of ['home', 'content'] as const) {
  test.describe(`frontend ${pageName}`, () => {
    test('renders the Genesis theme with Bootstrap CSS and JS', async ({ page, platform }) => {
      const target = platform.frontendPages[pageName === 'home' ? 0 : 1];
      await open(page, target.path);

      await expect(page.locator('body')).toContainText(target.expectText);
      // Genesis layout sections rendered by the Argon theme.
      await expect(page.locator('#g-page-surround')).toBeVisible();
      await expect(page.locator('#g-navigation')).toBeAttached();

      // Genesis Core CSS (Bootstrap 5 is compiled into it) and the theme CSS are loaded.
      const styles = await page.evaluate(() => [...document.querySelectorAll<HTMLLinkElement>('link[rel="stylesheet"]')].map((l) => l.href));
      expect(styles.some((href) => /genesis-core\.css/.test(href)), `genesis-core.css in ${styles.join(', ')}`).toBe(true);
      expect(styles.some((href) => /argon[^/]*\.css/.test(href)), 'theme CSS (argon*.css)').toBe(true);
      const cssLoaded = await page.evaluate(() => [...document.styleSheets].filter((s) => s.href && /genesis-core\.css/.test(s.href)).every((s) => s.cssRules.length > 0));
      expect(cssLoaded, 'genesis-core.css parsed with rules').toBe(true);

      // Bootstrap CSS custom properties and component styles are active.
      const bootstrapCss = await page.evaluate(() => {
        const root = getComputedStyle(document.documentElement);
        const probe = document.createElement('div');
        probe.className = 'd-none';
        document.body.appendChild(probe);
        const display = getComputedStyle(probe).display;
        probe.remove();
        return { blue: root.getPropertyValue('--bs-blue').trim(), dNone: display };
      });
      expect(bootstrapCss.blue).toBe('#0d6efd');
      expect(bootstrapCss.dNone).toBe('none');

      // Bootstrap JS (bundled into the Genesis frontend main.js) is available and is 5.3.x.
      const scripts = await page.evaluate(() => [...document.scripts].map((s) => s.src).filter(Boolean));
      expect(scripts.some((src) => /genesis\/assets\/js\/main\.js|plugins\/genesis\/assets\/js\/main\.js/.test(src)), `Genesis main.js in ${scripts.join(', ')}`).toBe(true);
      const bootstrapJs = await page.evaluate(() => {
        const bs = (window as unknown as { bootstrap?: Record<string, { VERSION?: string }> }).bootstrap;
        return { version: bs?.Offcanvas?.VERSION ?? null, components: bs ? Object.keys(bs).sort() : [] };
      });
      expect(bootstrapJs.version, 'window.bootstrap.Offcanvas.VERSION').toMatch(/^5\.3\./);
      expect(bootstrapJs.components).toEqual(expect.arrayContaining(['Collapse', 'Dropdown', 'Modal', 'Offcanvas', 'Tooltip']));
    });

    test('responsive layout: no horizontal overflow, one working navigation', async ({ page, platform }, testInfo) => {
      const target = platform.frontendPages[pageName === 'home' ? 0 : 1];
      await open(page, target.path);
      const width = page.viewportSize()!.width;

      const overflow = await page.evaluate(() => ({ scroll: document.documentElement.scrollWidth, client: document.documentElement.clientWidth }));
      expect(overflow.scroll, `document scrollWidth at ${width}px`).toBeLessThanOrEqual(overflow.client + 1);
      // Nothing of the layout may start left of the viewport either (that is clipped, not scrollable).
      const clippedLeft = await page.evaluate(() =>
        [...document.querySelectorAll('#g-page-surround section, #g-page-surround .container, #g-page-surround .row, #g-page-surround .g-content, #g-page-surround .g-particle')]
          .filter((el) => getComputedStyle(el).visibility !== 'hidden' && el.getBoundingClientRect().width > 0 && el.getBoundingClientRect().left < -1)
          .slice(0, 5)
          .map((el) => `${el.tagName.toLowerCase()}${el.id ? '#' + el.id : ''}.${String(el.className).trim().replace(/\s+/g, '.')} left=${Math.round(el.getBoundingClientRect().left)}px`),
      );
      expect(clippedLeft, `layout elements clipped on the left at ${width}px`).toEqual([]);

      if (platform.withoutGenesisNavigation) {
        testInfo.annotations.push({ type: 'navigation', description: `not checked: ${platform.withoutGenesisNavigation}` });
        return;
      }

      const nav = page.locator('#g-navigation .g-main-nav').first();
      const toggle = page.locator('.g-offcanvas-toggle').first();
      const navVisible = await nav.isVisible();
      const toggleVisible = await toggle.isVisible();
      testInfo.annotations.push({ type: 'navigation', description: `viewport ${width}px: main menu ${navVisible ? 'visible' : 'hidden'}, offcanvas toggle ${toggleVisible ? 'visible' : 'hidden'}` });

      // Exactly one of the two navigation modes must be offered.
      expect({ navVisible, toggleVisible }, `navigation mode at ${width}px`).toEqual(
        toggleVisible ? { navVisible: false, toggleVisible: true } : { navVisible: true, toggleVisible: false },
      );

      if (width >= 1024) {
        expect(navVisible, 'desktop shows the main menu').toBe(true);
      }
      if (width < 768) {
        expect(toggleVisible, 'phones show the offcanvas toggle').toBe(true);
      }

      if (navVisible) {
        await expect(nav.locator('a').first()).toBeVisible();
      } else {
        // The offcanvas (Bootstrap Offcanvas) opens and contains the site menu.
        await toggle.click();
        const offcanvas = page.locator('#g-offcanvas');
        await expect(offcanvas).toHaveClass(/\bshow\b/);
        const links = offcanvas.locator('a:visible');
        await expect(links.first()).toBeVisible();
        expect(await links.count(), 'menu links inside the offcanvas').toBeGreaterThanOrEqual(2);
      }
    });

    test('accessibility (axe-core WCAG 2.1 A/AA)', async ({ page, platform, axe }) => {
      const target = platform.frontendPages[pageName === 'home' ? 0 : 1];
      await open(page, target.path);
      await axe(page);
    });

    test('visual regression', async ({ page, platform }) => {
      const target = platform.frontendPages[pageName === 'home' ? 0 : 1];
      await open(page, target.path);
      // Autoplaying carousels (Swiper) move independently of CSS animations, and a server-rendered clock
      // (platform.clockSelectors) changes on every request: their areas are masked.
      const mask = [page.locator('.swiper'), ...(platform.clockSelectors ?? []).map((selector) => page.locator(selector))];
      await expect(page).toHaveScreenshot(`${target.name}.png`, { fullPage: true, mask });
    });
  });
}
