import type { Page } from '@playwright/test';
import { adminTest, expect } from '../support/fixtures';
import { gotoHeader, gotoNav, openGenesis, waitForIdle, waitForStable } from '../support/genesis';
import type { Platform } from '../support/platforms';

/**
 * The Genesis administration in the light and the dark appearance of the host administration.
 *
 * Genesis follows data-bs-theme (platforms/common/scss/admin/_color-modes.scss) and has no appearance switch of
 * its own. Two administrations have a dark appearance, both following the operating system's by default, which
 * the tests emulate (colorScheme):
 *  - Joomla's administrator template (Atum, "colorScheme" parameter "os") sets data-bs-theme="light|dark" on
 *    <html> from prefers-color-scheme;
 *  - Grav 2's Admin2 ("Follow the operating system" until the user picks light or dark): the standalone Genesis
 *    page is rendered with the user's Admin2 setting, and with the operating system's appearance
 *    admin/js/admin2-color-mode.js sets data-bs-theme from prefers-color-scheme. The explicit light and dark
 *    settings are checked by the @mutating tests at the end (they change the user's Admin2 preferences).
 * The other administrations (WordPress, Grav 1.7 Admin, phpBB ACP) have no dark appearance Genesis could
 * follow: Genesis stays light there, also with a dark operating system.
 *
 * Every major screen is scanned with axe-core (WCAG 2.1 A/AA, colour contrast included) and compared with a
 * screenshot, in both modes. Screenshots are taken once fonts, stylesheets, AJAX content and the fade-ins have
 * settled (settle()).
 */

/** Administrations with a dark appearance that Genesis follows. */
const FOLLOWS_HOST = ['joomla', 'grav2'];

const MODES = ['light', 'dark'] as const;
type Mode = (typeof MODES)[number];

/** Fonts loaded, every stylesheet applied, no Genesis AJAX in flight, no running (finite) animation. */
async function settle(page: Page): Promise<void> {
  await waitForIdle(page);
  await page.waitForLoadState('networkidle');
  await page.evaluate(() => document.fonts.ready);
  await page.waitForFunction(() => Array.from(document.querySelectorAll<HTMLLinkElement>('link[rel="stylesheet"]')).every((link) => link.sheet !== null));
  await waitForStable(page);
}

interface Screen {
  name: string;
  open(page: Page, platform: Platform): Promise<void>;
}

async function openTheme(page: Page, platform: Platform): Promise<void> {
  await openGenesis(page, platform);
}

/** Opens an outline other than the base outline (only those have assignments) from the Outlines page. */
async function openOutline(page: Page, platform: Platform, title: string | RegExp): Promise<void> {
  await gotoHeader(page, platform, 'Outlines');
  const card = page.locator('#configurations .card').filter({ has: page.locator('h4', { hasText: title }) }).first();
  await card.locator('.outline-actions a.button-primary').click();
  await expect(page.locator('.lm-blocks[data-lm-root]')).toBeVisible({ timeout: 30_000 });
  await waitForIdle(page);
}

const SCREENS: Screen[] = [
  {
    name: 'themes',
    async open(page, platform) {
      await openTheme(page, platform);
      const href = await page.locator('.navbar-block a[aria-label="Genesis themes"]').first().getAttribute('href');
      await page.goto(href!);
      await expect(page.locator('.card').filter({ hasText: 'Argon' }).first()).toBeVisible();
    },
  },
  {
    name: 'layout-manager',
    async open(page, platform) {
      await openTheme(page, platform);
      await gotoNav(page, platform, 'layout');
      await expect(page.locator('.lm-blocks [data-lm-blocktype="particle"]').first()).toBeVisible();
    },
  },
  {
    name: 'particle-settings',
    async open(page, platform) {
      await openTheme(page, platform);
      await gotoNav(page, platform, 'layout');
      const particle = page.locator('.lm-blocks [data-lm-blocktype="particle"]').first();
      await particle.hover();
      await particle.locator('[data-lm-settings]').first().click();
      await expect(page.locator('.genesis-dialog .genesis-content form').first()).toBeVisible({ timeout: 30_000 });
    },
  },
  {
    name: 'styles',
    async open(page, platform) {
      await openTheme(page, platform);
      await gotoNav(page, platform, 'styles');
    },
  },
  {
    name: 'colour-picker',
    async open(page, platform) {
      await openTheme(page, platform);
      await gotoNav(page, platform, 'styles');
      await page.locator('.g-colorpicker input').first().click();
      await expect(page.locator('.cp-wrapper').first()).toBeVisible();
    },
  },
  {
    name: 'page-settings',
    async open(page, platform) {
      await openTheme(page, platform);
      await gotoNav(page, platform, 'page');
    },
  },
  {
    name: 'dropdown',
    async open(page, platform) {
      await openTheme(page, platform);
      await gotoNav(page, platform, 'page');
      await page.locator('.g-selectize-control .g-selectize-input').first().click();
      await expect(page.locator('.g-selectize-dropdown').first()).toBeVisible();
    },
  },
  {
    name: 'particle-defaults',
    async open(page, platform) {
      await openTheme(page, platform);
      await gotoNav(page, platform, 'settings');
    },
  },
  {
    name: 'assignments',
    async open(page, platform) {
      adminTest.skip(!platform.frontendOutlineTitle, 'Only outlines other than the base outline have assignments, and this site has none');
      await openTheme(page, platform);
      await openOutline(page, platform, platform.frontendOutlineTitle!);
      await gotoNav(page, platform, 'assignments');
    },
  },
  {
    name: 'outlines',
    async open(page, platform) {
      await openTheme(page, platform);
      await gotoHeader(page, platform, 'Outlines');
    },
  },
  {
    name: 'menu-editor',
    async open(page, platform) {
      await openTheme(page, platform);
      await gotoHeader(page, platform, 'Menu');
    },
  },
  {
    name: 'about',
    async open(page, platform) {
      await openTheme(page, platform);
      await gotoHeader(page, platform, 'About');
    },
  },
  {
    name: 'extras-popover',
    async open(page, platform) {
      await openTheme(page, platform);
      await page.locator('[data-g-extras] > a').first().click();
      await expect(page.locator('.genesis-popover-extras').first()).toBeVisible();
    },
  },
  {
    name: 'notification',
    async open(page, platform) {
      await openTheme(page, platform);
      await page.evaluate(() => (window as unknown as { Genesis: { ui: { toastr: { info(message: string, title: string): void } } } }).Genesis.ui.toastr.info('Colour mode check', 'Notification'));
      await expect(page.locator('#g-toast-container .g-toast, .g-notifications .g-notification, [data-g-toast], #g-notifications-container > *').first()).toBeVisible();
    },
  },
  {
    name: 'import',
    async open(page, platform) {
      await openTheme(page, platform);
      if (platform.name === 'joomla') {
        await page.goto(`${platform.genesisPath}&view=import`);
      } else {
        // The Outlines page links to the Import page.
        await gotoHeader(page, platform, 'Outlines');
        await page.locator('[data-genesis-outline-import]').first().click();
      }
      await expect(page.locator('#genesis-container input[type="file"]').first()).toBeAttached();
    },
  },
];

adminTest.describe('Genesis admin colour modes', () => {
  // A condition on the platform only: the other platforms do not even sign in.
  adminTest.skip(({ platform }) => !FOLLOWS_HOST.includes(platform.name), 'Only Joomla (Atum) and Grav 2 (Admin2) have a dark appearance for Genesis to follow');

  for (const mode of MODES) {
    adminTest.describe(`${mode} appearance`, () => {
      adminTest.use({ colorScheme: mode });

      for (const screen of SCREENS) {
        adminTest(`${screen.name}: follows the ${mode} appearance (axe-core WCAG 2.1 A/AA)`, async ({ page, platform, axe }) => {
          await screen.open(page, platform);
          await expect(page.locator('html')).toHaveAttribute('data-bs-theme', mode);
          await settle(page);
          await expectMode(page, mode);
          await axe(page, { include: '#genesis-container' });
        });

        adminTest(`${screen.name}: ${mode} screenshot`, async ({ page, platform }) => {
          await screen.open(page, platform);
          await expect(page.locator('html')).toHaveAttribute('data-bs-theme', mode);
          await settle(page);
          await page.mouse.move(0, 0);
          await expect(page).toHaveScreenshot(`admin-${screen.name}-${mode}.png`, {
            // The Joomla version and the footer's release date change with every build.
            mask: [page.locator('#footer .g-version, #footer .g-version-date, .theme-version, #status')],
          });
        });
      }
    });
  }

  adminTest('follows a change of the appearance without a reload, also in a modal opened afterwards', async ({ page, platform }) => {
    await page.emulateMedia({ colorScheme: 'light' });
    await openTheme(page, platform);
    await gotoNav(page, platform, 'layout');
    await settle(page);
    await expectMode(page, 'light');

    await page.emulateMedia({ colorScheme: 'dark' });
    await expect(page.locator('html')).toHaveAttribute('data-bs-theme', 'dark');
    await expectMode(page, 'dark');

    const particle = page.locator('.lm-blocks [data-lm-blocktype="particle"]').first();
    await particle.hover();
    await particle.locator('[data-lm-settings]').first().click();
    const dialog = page.locator('.genesis-dialog .genesis-content').first();
    await expect(dialog.locator('form').first()).toBeVisible({ timeout: 30_000 });
    expect(await luminance(dialog), 'modal background in the dark appearance').toBeLessThan(0.1);

    await page.emulateMedia({ colorScheme: 'light' });
    await expect(page.locator('html')).toHaveAttribute('data-bs-theme', 'light');
    await expect.poll(() => luminance(dialog), { message: 'modal background back in the light appearance' }).toBeGreaterThan(0.8);
  });
});

adminTest.describe('Genesis admin without a dark appearance of the host', () => {
  adminTest.skip(({ platform }) => FOLLOWS_HOST.includes(platform.name), 'The host administration has a dark appearance (tested above)');
  adminTest.use({ colorScheme: 'dark' });

  adminTest('stays light with a dark operating system', async ({ page, platform }) => {
    await openTheme(page, platform);
    await gotoNav(page, platform, 'layout');
    await settle(page);
    await expect(page.locator('html')).not.toHaveAttribute('data-bs-theme', 'dark');
    await expectMode(page, 'light');
  });
});

/**
 * Grav 2: the user's appearance setting in Admin2 (light or dark) wins over the operating system's. Admin2 keeps
 * it on the server (API: PATCH /admin-next/preferences/user, what Admin2's settings page sends), so the Genesis
 * page is rendered in that mode (data-bs-theme in the HTML, before any script). @mutating: the setting belongs to
 * the shared test user; it is put back to "follow the operating system" (no user value) at the end.
 */
adminTest.describe('@mutating Grav 2: the Admin2 appearance setting', () => {
  adminTest.skip(({ platform }) => platform.name !== 'grav2', "Only Grav 2's Admin2 has an appearance setting of the user");

  for (const [setting, system] of [
    ['dark', 'light'],
    ['light', 'dark'],
  ] as const) {
    adminTest(`${setting} in Admin2 wins over a ${system} operating system, also when it changes`, async ({ page, platform, axe }) => {
      await page.emulateMedia({ colorScheme: system });
      await openTheme(page, platform);
      try {
        await setAdmin2ColorMode(page, setting);

        // Rendered on the server in the Admin2 mode.
        const html = await (await page.request.get(page.url())).text();
        expect(html.match(/<html[^>]*>/)?.[0], 'the <html> tag of the Genesis page').toContain(`data-bs-theme="${setting}"`);

        await page.reload();
        await expect(page.locator('#navbar')).toBeAttached({ timeout: 30_000 });
        await gotoNav(page, platform, 'layout');
        await settle(page);
        await expect(page.locator('html')).toHaveAttribute('data-genesis-color-mode', setting);
        await expect(page.locator('html')).toHaveAttribute('data-bs-theme', setting);
        await expectMode(page, setting);
        await axe(page, { include: '#genesis-container' });

        // A change of the operating system's appearance does not override the setting.
        await page.emulateMedia({ colorScheme: setting });
        await page.emulateMedia({ colorScheme: system });
        await expect(page.locator('html')).toHaveAttribute('data-bs-theme', setting);
      } finally {
        await setAdmin2ColorMode(page, null);
      }

      // Back to following the operating system.
      await page.reload();
      await expect(page.locator('html')).toHaveAttribute('data-genesis-color-mode', 'system');
      await expect(page.locator('html')).toHaveAttribute('data-bs-theme', system);
    });
  }
});

/**
 * Sets (or with null removes) the Admin2 appearance of the signed-in user through the Grav API, as Admin2's
 * settings page does, with Admin2's access token (kept in the browser by the sign-in, platforms.ts).
 */
async function setAdmin2ColorMode(page: Page, mode: 'light' | 'dark' | '' | null): Promise<void> {
  const status = await page.evaluate(async (colorMode) => {
    const key = Object.keys(localStorage).find((name) => name.startsWith('grav_admin_auth::'));
    const auth = key ? (JSON.parse(localStorage.getItem(key) ?? '{}') as { serverUrl?: string; apiPrefix?: string; accessToken?: string }) : {};
    if (!auth.accessToken) return 'no Admin2 access token in the browser';
    const response = await fetch(`${auth.serverUrl ?? ''}${auth.apiPrefix ?? '/api/v1'}/admin-next/preferences/user`, {
      method: 'PATCH',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', Authorization: `Bearer ${auth.accessToken}` },
      body: JSON.stringify({ colorMode }),
    });
    return response.status;
  }, mode);
  expect(status, `Admin2 preference colorMode=${String(mode)}`).toBe(200);
}

/** Relative luminance (0 black .. 1 white) of the background an element is shown on (its own, or the first opaque one of its ancestors). */
async function luminance(locator: import('@playwright/test').Locator): Promise<number> {
  return locator.evaluate((element) => {
    let rgba = [0, 0, 0, 0];
    // Translucent backgrounds (a tint over the surface behind) are skipped.
    for (let node: Element | null = element; node && rgba[3] < 1; node = node.parentElement) {
      const parts = (getComputedStyle(node).backgroundColor.match(/[\d.]+/g) ?? []).map(Number);
      rgba = [parts[0] ?? 0, parts[1] ?? 0, parts[2] ?? 0, parts.length > 3 ? parts[3] : parts.length ? 1 : 0];
    }
    const [r, g, b] = rgba;
    const linear = (value: number) => {
      const c = value / 255;
      return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    };
    return 0.2126 * linear(r) + 0.7152 * linear(g) + 0.0722 * linear(b);
  });
}

/** The Genesis surfaces and text follow the mode: dark background with light text, or the reverse. */
async function expectMode(page: Page, mode: Mode): Promise<void> {
  // The content is shown on .main-block (or its first opaque ancestor).
  const main = page.locator('#genesis-container [data-genesis-content]').first();
  if (!(await main.count())) return;
  await expect
    .poll(() => luminance(main), { message: `Genesis main background in the ${mode} appearance` })
    [mode === 'dark' ? 'toBeLessThan' : 'toBeGreaterThan'](mode === 'dark' ? 0.1 : 0.5);
}
