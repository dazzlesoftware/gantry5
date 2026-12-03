import type { Page } from '@playwright/test';
import { adminTest, expect } from '../support/fixtures';
import { gotoHeader, gotoNav, openGenesis, waitForIdle } from '../support/genesis';
import type { Platform } from '../support/platforms';

/**
 * The Genesis administration in the light and the dark appearance of the host administration.
 *
 * Joomla's administrator template (Atum) follows the operating system's appearance by default (its
 * "colorScheme" parameter is "os"): it sets data-bs-theme="light|dark" on <html> from prefers-color-scheme,
 * which the tests emulate (colorScheme). Genesis follows data-bs-theme (platforms/common/scss/admin/_color-modes.scss)
 * and has no appearance switch of its own. The other administrations (WordPress, Grav 1.7 Admin, Grav 2 Admin2,
 * phpBB ACP) have no dark appearance Genesis could follow: Genesis is light there (admin.spec.ts).
 *
 * Every major screen is scanned with axe-core (WCAG 2.1 A/AA, colour contrast included) and compared with a
 * screenshot, in both modes. Screenshots are taken once fonts, stylesheets, AJAX content and the fade-ins have
 * settled (settle()).
 */

const MODES = ['light', 'dark'] as const;
type Mode = (typeof MODES)[number];

/** Fonts loaded, every stylesheet applied, no Genesis AJAX in flight, no running (finite) animation. */
async function settle(page: Page): Promise<void> {
  await waitForIdle(page);
  await page.waitForLoadState('networkidle');
  await page.evaluate(() => document.fonts.ready);
  await page.waitForFunction(() => Array.from(document.querySelectorAll<HTMLLinkElement>('link[rel="stylesheet"]')).every((link) => link.sheet !== null));
  // Genesis fades the content it loads in (a fadeIn animation of .genesis-content, about 450ms) once the AJAX
  // answer is inserted, which can be just after the navigation helpers return: the page is settled when no
  // finite animation runs and the content is opaque, twice in a row 300ms apart.
  const still = () =>
    page.evaluate(() => {
      const running = document.getAnimations().some((animation) => animation.playState === 'running' && animation.effect?.getComputedTiming().iterations !== Infinity);
      const content = document.querySelector('[data-genesis-content]') ?? document.querySelector('#genesis-container');
      for (let node: Element | null = content; node; node = node.parentElement) {
        if (getComputedStyle(node).opacity !== '1') return false;
      }
      return !running;
    });
  await expect
    .poll(async () => (await still()) && (await page.waitForTimeout(300), await still()), { message: 'animations and fade-ins finished', timeout: 15_000 })
    .toBe(true);
}

interface Screen {
  name: string;
  open(page: Page, platform: Platform): Promise<void>;
}

async function openTheme(page: Page, platform: Platform): Promise<void> {
  await openGenesis(page, platform);
}

/** Opens an outline other than the base outline (only those have assignments) from the Outlines page. */
async function openOutline(page: Page, platform: Platform, title: string): Promise<void> {
  await gotoHeader(page, platform, 'Outlines');
  const card = page.locator('#configurations .card').filter({ hasText: title }).first();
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
      await page.goto(`${platform.genesisPath}&view=import`);
      await expect(page.locator('#genesis-container input[type="file"]').first()).toBeAttached();
    },
  },
];

adminTest.describe('Genesis admin colour modes', () => {
  // A condition on the platform only: the other platforms do not even sign in.
  adminTest.skip(({ platform }) => platform.name !== 'joomla', "Only Joomla's administration (Atum) has a dark appearance for Genesis to follow");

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
