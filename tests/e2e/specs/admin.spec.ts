import { test, adminTest, expect } from '../support/fixtures';
import { gotoHeader, gotoNav, openGenesis } from '../support/genesis';

/**
 * Read-only admin checks (desktop viewport only). Every Genesis AJAX answer seen during a test is
 * validated as JSON with success != false, and console/page/network errors fail the test (fixtures.ts).
 */

test.describe('admin login', () => {
  test('admin test user can log into the CMS admin', async ({ page, platform }) => {
    await platform.login(page);
    await expect(page.locator(platform.loggedInSelector).first()).toBeVisible({ timeout: 60_000 });
  });

  test('wrong password is rejected', async ({ page, platform }) => {
    await platform.login(page, undefined, 'wrong-password-test-only');
    await expect(page.locator(platform.loggedInSelector).first()).toBeHidden();
    await expect(page.locator('input[type="password"]').first()).toBeVisible();
  });
});

adminTest.describe('Genesis admin', () => {
  adminTest('opens the default theme with its outline navigation', async ({ page, platform }) => {
    await openGenesis(page, platform);
    await expect(page.locator('#genesis-container')).toBeVisible();
    await expect(page.locator('.theme-title')).toContainText('Argon');
    await expect(page.locator('#configuration-selector')).toBeAttached();
    for (const item of ['layout', 'styles', 'page', 'settings']) {
      await expect(page.locator(`#navbar a[data-genesis-nav="${item}"]`)).toBeVisible();
    }
  });

  adminTest('themes list shows the installed Argon theme', async ({ page, platform }) => {
    await openGenesis(page, platform);
    // The logo link of the (collapsed) navbar leads to the themes list.
    const href = await page.locator('.navbar-block a[aria-label="Genesis themes"]').first().getAttribute('href');
    expect(href).toBeTruthy();
    const response = await page.goto(href!);
    expect(response!.status()).toBe(200);
    await page.waitForLoadState('networkidle');
    const card = page.locator('.g-content .card, .themes .card, [data-genesis-themes] .card, .card').filter({ hasText: 'Argon' }).first();
    await expect(card).toBeVisible();
  });

  adminTest('layout manager renders the layout and the particle picker', async ({ page, platform }) => {
    await openGenesis(page, platform);
    await gotoNav(page, platform, 'layout');
    await expect(page.locator('.lm-blocks[data-lm-root]')).toBeVisible();
    await expect(page.locator('.lm-blocks [data-lm-blocktype="section"]').first()).toBeVisible();
    await expect.poll(() => page.locator('.lm-blocks [data-lm-blocktype="particle"]').count()).toBeGreaterThan(2);
    await expect(page.locator('.particles-container [data-lm-subtype="custom"]')).toBeAttached();
    await expect(page.locator('[data-save="Layout"]').first()).toBeVisible();
  });

  adminTest('layout manager: a narrow block truncates its title instead of putting the actions over it', async ({ page, platform }) => {
    await openGenesis(page, platform);
    await gotoNav(page, platform, 'layout');
    const block = page.locator('.lm-blocks [data-lm-blocktype="particle"]').first();
    await expect(block).toBeVisible();
    // Read-only: the block is narrowed in the page only, nothing is saved.
    for (const dir of ['ltr', 'rtl']) {
      const result = await block.evaluate((node: HTMLElement, direction) => {
        document.documentElement.setAttribute('dir', direction);
        node.style.width = '140px';
        node.style.maxWidth = '140px';
        const title = node.querySelector<HTMLElement>('.title')!;
        title.textContent = 'A particle title far too long for its column';
        const t = title.getBoundingClientRect();
        const a = node.querySelector('.float-end')!.getBoundingClientRect();
        return {
          overlap: Math.min(t.right, a.right) > Math.max(t.left, a.left) && Math.min(t.bottom, a.bottom) > Math.max(t.top, a.top),
          truncated: title.scrollWidth > title.clientWidth,
          ellipsis: getComputedStyle(title).textOverflow,
          actionsInside: a.left >= node.getBoundingClientRect().left - 1 && a.right <= node.getBoundingClientRect().right + 1,
        };
      }, dir);
      expect(result, `${dir}: title and actions of a 140px block`).toEqual({ overlap: false, truncated: true, ellipsis: 'ellipsis', actionsInside: true });
    }
  });

  adminTest('styles page renders the style panels', async ({ page, platform }) => {
    await openGenesis(page, platform);
    await gotoNav(page, platform, 'styles');
    await expect(page.locator('[data-save="Styles"]').first()).toBeVisible();
    await expect.poll(() => page.locator('#styles input[name^="styles["], form input[name^="styles["]').count()).toBeGreaterThan(5);
  });

  adminTest('page settings renders', async ({ page, platform }) => {
    await openGenesis(page, platform);
    await gotoNav(page, platform, 'page');
    await expect.poll(() => page.locator('input[name^="page["], select[name^="page["], textarea[name^="page["]').count()).toBeGreaterThan(0);
  });

  adminTest('particle defaults renders', async ({ page, platform }) => {
    await openGenesis(page, platform);
    await gotoNav(page, platform, 'settings');
    await expect(page.locator('#navbar li.active a[data-genesis-nav="settings"]')).toBeVisible();
    await expect.poll(() => page.locator('[data-g-collapse], .settings-block, .card.settings-block').count()).toBeGreaterThan(0);
  });

  adminTest('outlines page lists the base outline and theme outlines', async ({ page, platform }) => {
    await openGenesis(page, platform);
    await gotoHeader(page, platform, 'Outlines');
    await expect(page.locator('[data-genesis-outline-create]').first()).toBeVisible();
    await expect.poll(() => page.locator('.outline-actions, .card .page').count()).toBeGreaterThan(1);
  });

  adminTest('menu editor renders the site menu', async ({ page, platform }) => {
    await openGenesis(page, platform);
    await gotoHeader(page, platform, 'Menu');
    await expect(page.locator('.page-title', { hasText: /menu editor/i })).toBeVisible();
    await expect(page.locator('.alert-danger')).toHaveCount(0);
    expect(await page.locator('[data-mm-id], .menu-editor-root li, #menu-editor [data-mm-id]').count(), 'menu items in the menu editor').toBeGreaterThan(1);
  });

  adminTest('about page renders', async ({ page, platform }) => {
    await openGenesis(page, platform);
    await gotoHeader(page, platform, 'About');
    await expect(page.locator('#genesis-container')).toContainText(/Genesis/);
  });

  adminTest('accessibility of the Genesis admin (axe-core WCAG 2.1 A/AA)', async ({ page, platform, axe }) => {
    await openGenesis(page, platform);
    await gotoNav(page, platform, 'layout');
    await axe(page, { include: '#genesis-container' });
  });
});
