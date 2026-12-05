import { test, expect } from '../support/fixtures';
import { E2E_THEME, ADMIN_USER, ADMIN_PASSWORD, phpbbBoardLogin, type PlatformName } from '../support/platforms';
import AxeBuilder from '@axe-core/playwright';
import type { Page, TestInfo } from '@playwright/test';

/**
 * Genesis Pulse (themes/pulse) on WordPress, Grav (1.7 and 2) and phpBB: the application shell under the
 * default outline, the platform's search, accounts (themes/pulse/<platform>/includes/PulseAccount.php),
 * the dark and light appearance and accessibility. The Joomla pages are covered by pulse.spec.ts.
 *
 *   GENESIS_E2E_THEME=pulse GENESIS_BUILD_SUFFIX=<suffix> E2E_PLATFORMS=wordpress,grav,grav2,phpbb \
 *     node tests/e2e/scripts/run.mjs -- specs/pulse-platforms.spec.ts
 *
 * Every test also fails on console errors, page errors, failed requests and HTTP >= 400 (fixtures.ts).
 */

type Other = Exclude<PlatformName, 'joomla'>;

interface Expected {
  /** The stylesheet of the platform (pulse-<css>.css). */
  css: string;
  /** Sign-in link of a guest. */
  login: RegExp;
  /** Registration link of a guest, or null when the site does not allow registration (the default). */
  register: RegExp | null;
  /** The site search: the field name, and the URL a search for "Genesis" opens; null: none (no search form). */
  search: { field: string; url: RegExp } | null;
}

const EXPECTED: Record<Other, Expected> = {
  // WordPress: Settings > General > Membership is off by default.
  wordpress: { css: 'wordpress', login: /\/wp-login\.php\?redirect_to=/, register: null, search: { field: 's', url: /[?&]s=Genesis/ } },
  // Grav: the Login plugin (registration off by default). No search form: the test images have no SimpleSearch
  // plugin, so Platform::searchForm() is null (with SimpleSearch, pulse.js opens <route>/query:<words>).
  grav: { css: 'grav', login: /\/login$/, register: null, search: null },
  grav2: { css: 'grav', login: /\/login$/, register: null, search: null },
  // phpBB: registration is open by default; the board search.
  phpbb: { css: 'phpbb', login: /ucp\.php\?mode=login/, register: /ucp\.php\?mode=register/, search: { field: 'keywords', url: /search\.php\?keywords=Genesis/ } },
};

test.beforeEach(async ({ platform }) => {
  test.skip(E2E_THEME !== 'pulse' || platform.name === 'joomla', 'Pulse tests of WordPress, Grav and phpBB (GENESIS_E2E_THEME=pulse)');
});

const expected = (name: PlatformName): Expected => EXPECTED[name as Other];
const desktopOnly = (testInfo: TestInfo) => test.skip(!/-desktop$/.test(testInfo.project.name), 'desktop viewport project only');

async function open(page: Page, path: string) {
  const response = await page.goto(path);
  expect(response, `navigation to ${path}`).not.toBeNull();
  expect(response!.status(), `HTTP status of ${path}`).toBe(200);
  await page.waitForLoadState('networkidle');
  await page.evaluate(() => document.fonts.ready.then(() => undefined));
}

/** Sets the stored appearance once per test, before any page script runs (as a returning visitor). */
async function presetAppearance(page: Page, mode: 'dark' | 'light' | null) {
  await page.addInitScript((m) => {
    try {
      if (window.sessionStorage.getItem('pulse-e2e-preset')) return;
      window.sessionStorage.setItem('pulse-e2e-preset', '1');
      if (m) window.localStorage.setItem('pulse-appearance', m); else window.localStorage.removeItem('pulse-appearance');
    } catch { /* storage disabled */ }
  }, mode);
}

/** Signs in on the site itself (not the administration), with the platform's own sign-in form. */
async function signIn(page: Page, name: PlatformName, baseURL: string) {
  if (name === 'phpbb') {
    expect(await phpbbBoardLogin(page), 'phpBB board sign-in').toBe(true);
    return;
  }
  if (name === 'wordpress') {
    // Back to the site, not the dashboard (whose scripts Firefox reports as page errors when the test moves on).
    const home = new URL('/', baseURL).href;
    await page.goto(`/wp-login.php?redirect_to=${encodeURIComponent(home)}`);
    await page.locator('#user_login').fill(ADMIN_USER);
    await page.locator('#user_pass').fill(ADMIN_PASSWORD);
    await Promise.all([page.waitForURL((url) => !/wp-login\.php/.test(url.pathname)), page.locator('#wp-submit').click()]);
    return;
  }
  // Grav: the Login plugin's page.
  await open(page, '/login');
  const form = page.locator('#g-mainbar form').filter({ has: page.locator('input[name="password"]') }).first();
  await form.locator('input[name="username"]').fill(ADMIN_USER);
  await form.locator('input[name="password"]').fill(ADMIN_PASSWORD);
  // Wait for the POST itself: the page is already "loaded", and WebKit could otherwise leave it before it is sent.
  await Promise.all([
    page.waitForResponse((r) => r.request().method() === 'POST' && /\/login/.test(r.url())),
    form.locator('button[type="submit"], input[type="submit"]').first().click(),
  ]);
  await page.waitForLoadState('load');
}

for (const pageName of ['home', 'content'] as const) {
  test.describe(`Pulse ${pageName} page`, () => {
    test('renders the Pulse shell with the platform stylesheet, a skip link and no overflow', async ({ page, platform, browserName, diagnostics }) => {
      if (platform.name === 'wordpress' && browserName === 'webkit') {
        // WordPress core's speculation rules (prefetch on link focus); WebKit refuses them over the plain HTTP of the
        // test environment. Not Genesis output.
        diagnostics.expectProblem(/Prefetch request denied: URL must be secure \(HTTPS\)/, 'WordPress speculation rules over HTTP in WebKit', false);
      }
      const target = platform.frontendPages[pageName === 'home' ? 0 : 1];
      await open(page, target.path);
      if (pageName === 'content') {
        await expect(page.locator('#g-mainbar')).toContainText(target.expectText);
      }

      const styles = await page.evaluate(() => [...document.querySelectorAll<HTMLLinkElement>('link[rel="stylesheet"]')].map((l) => l.href));
      expect(styles.some((href) => /genesis-core\.css/.test(href)), `genesis-core.css in ${styles.join(', ')}`).toBe(true);
      expect(styles.some((href) => /\/pulse(_[^/]*)?\.css/.test(href)), `pulse.css in ${styles.join(', ')}`).toBe(true);
      const css = expected(platform.name).css;
      expect(styles.some((href) => new RegExp(`/pulse-${css}[^/]*\\.css`).test(href)), `pulse-${css}.css in ${styles.join(', ')}`).toBe(true);

      await expect(page.locator('#g-header.pulse-header')).toBeVisible();
      await expect(page.locator('#g-mainbar')).toBeVisible();
      await expect(page.locator('html')).toHaveAttribute('data-bs-theme', /^(dark|light)$/);
      await expect(page.locator('html')).toHaveAttribute('data-pulse-appearance', /^(dark|light|auto)$/);
      expect(await page.evaluate(() => (window as unknown as { Pulse?: object }).Pulse !== undefined), 'window.Pulse API').toBe(true);
      await expect(page.locator('#pulse-toasts')).toBeAttached();

      const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
      expect(overflow, 'horizontal overflow').toBeLessThanOrEqual(1);

      // The first Tab stop is the skip link (WebKit: Tab skips links, see pulse.spec.ts).
      const skip = page.locator('.pulse-skip-link');
      if (browserName === 'webkit') {
        await skip.focus();
      } else {
        await page.keyboard.press('Tab');
      }
      await expect(skip).toBeFocused();
      await skip.press('Enter');
      await expect(page).toHaveURL(/#g-mainbar$/);
    });
  });
}

test.describe('Pulse search and accounts', () => {
  test('the header search uses the platform search', async ({ page, platform }) => {
    const search = expected(platform.name).search;
    await open(page, '/');
    if (!search) {
      await expect(page.locator('.pulse-header .pulse-search')).toHaveCount(0);
      return;
    }
    const input = page.locator('.pulse-header input[type="search"]');
    await expect(input).toHaveAttribute('name', search.field);
    if (page.viewportSize()!.width < 768) {
      await page.locator('.pulse-search-open').click();
      await expect(input).toBeFocused();
    }
    await input.fill('Genesis');
    await Promise.all([page.waitForURL(search.url), input.press('Enter')]);
    await page.waitForLoadState('networkidle');
    await expect(page.locator('#g-mainbar')).toBeVisible();
  });

  test('guests get the sign-in link of the platform', async ({ page, platform }) => {
    const account = expected(platform.name);
    await open(page, '/');
    const login = page.locator('.pulse-account-login');
    await expect(login).toBeVisible();
    await expect(login).toHaveAttribute('href', account.login);
    const register = page.locator('.pulse-account-register');
    if (account.register) {
      await expect(register).toHaveAttribute('href', account.register);
    } else {
      await expect(register).toHaveCount(0);
    }
  });

  test('signing in and out on the site switches the account menu @mutating', async ({ page, platform }, testInfo) => {
    desktopOnly(testInfo);
    await signIn(page, platform.name, platform.baseURL);
    await open(page, '/');

    const button = page.locator('.pulse-account-button');
    await expect(button).toBeVisible();
    await button.click();
    const menu = page.locator('.pulse-account-menu');
    await expect(menu).toBeVisible();
    await expect(menu.locator('.pulse-account-username')).toHaveText(new RegExp(ADMIN_USER, 'i'));
    await expect(menu.locator('a', { hasText: 'Your profile' })).toHaveAttribute('href', /.+/);

    await menu.locator('a', { hasText: /Sign out/ }).click();
    await page.waitForLoadState('networkidle');
    await open(page, '/');
    await expect(page.locator('.pulse-account-login')).toBeVisible();
  });
});

test.describe('Pulse appearance and sidebar', () => {
  test('dark and light modes apply to the page and to the platform content, and persist', async ({ page, platform }) => {
    await presetAppearance(page, null);
    await open(page, platform.frontendPages[1].path);
    await expect(page.locator('html')).toHaveAttribute('data-bs-theme', 'dark');
    // The content of the platform (phpBB: the board) takes its colours from the Pulse tokens as well.
    const probe = platform.name === 'phpbb' ? '#phpbb' : '#g-mainbar';
    const read = () => page.evaluate((selector) => ({
      body: getComputedStyle(document.body).backgroundColor,
      text: getComputedStyle(document.querySelector(selector)!).color,
    }), probe);
    const dark = await read();

    await page.locator('.pulse-header .pulse-appearance [data-bs-toggle="dropdown"]').first().click();
    await page.locator('.pulse-header .pulse-appearance [data-pulse-appearance-value="light"]').first().click();
    await expect(page.locator('html')).toHaveAttribute('data-bs-theme', 'light');
    const light = await read();
    expect(light.body, 'page background').not.toBe(dark.body);
    expect(light.text, `text colour of ${probe}`).not.toBe(dark.text);

    await page.reload();
    await expect(page.locator('html')).toHaveAttribute('data-bs-theme', 'light');
  });

  test('below 992px the sidebar is an offcanvas panel', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await open(page, '/');
    const toggle = page.locator('[data-pulse-sidebar-toggle]').first();
    await expect(toggle).toBeVisible();
    await toggle.click();
    const panel = page.locator('#g-navsidebar');
    await expect(panel).toHaveClass(/\bshow\b/);
    await page.keyboard.press('Escape');
    await expect(panel).not.toHaveClass(/\bshow\b/);
    await expect(toggle).toBeFocused();
  });
});

test.describe('Pulse accessibility', () => {
  for (const mode of ['dark', 'light'] as const) {
    for (const pageName of ['home', 'content'] as const) {
      test(`axe-core WCAG 2.2 A/AA: ${pageName} (${mode})`, async ({ page, platform, axe }) => {
        await presetAppearance(page, mode);
        await open(page, platform.frontendPages[pageName === 'home' ? 0 : 1].path);
        await expect(page.locator('html')).toHaveAttribute('data-bs-theme', mode);
        await axe(page);
        const results = await new AxeBuilder({ page }).withTags(['wcag22a', 'wcag22aa']).analyze();
        expect(results.violations.map((v) => `${v.id}: ${v.nodes.slice(0, 3).map((n) => n.target.join(' ')).join(' | ')}`), 'WCAG 2.2 violations').toEqual([]);
      });
    }
  }
});
