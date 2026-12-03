import { adminTest, expect } from '../support/fixtures';
import { gotoHeader, gotoNav, openGenesis, waitForIdle, type NavItem } from '../support/genesis';
import type { Page } from '@playwright/test';

/**
 * Accessibility of the Genesis administration beyond the layout manager scan of admin.spec.ts:
 * every page, the dynamically created parts (settings dialog, its dropdowns, tooltips) and the
 * keyboard (block actions, focus in and out of the dialog). axe-core WCAG 2.1 A/AA; violations
 * outside support/a11y-baseline.ts fail. Read-only: nothing is saved.
 */

const PAGES: NavItem[] = ['layout', 'styles', 'page', 'settings'];

/** The open Genesis dialog box (role="dialog"), once its remote content has loaded. */
async function openDialog(page: Page) {
  const dialog = page.locator('.genesis-dialog:not(.genesis-closing) > [role="dialog"]').last();
  await expect(dialog).toBeVisible();
  await page.waitForFunction(() => !document.querySelector('.genesis-dialog .g-loading, .genesis-dialog .spinner'), undefined, { timeout: 30_000 }).catch(() => undefined);
  await expect(dialog.locator('form, .g-modal-actions, .card').first()).toBeVisible({ timeout: 30_000 });
  return dialog;
}

adminTest.describe('Genesis admin accessibility', () => {
  for (const item of PAGES) {
    adminTest(`axe: ${item} page`, async ({ page, platform, axe }) => {
      await openGenesis(page, platform);
      await gotoNav(page, platform, item);
      await axe(page, { include: '#genesis-container' });
    });
  }

  for (const label of ['Outlines', 'Menu', 'About'] as const) {
    adminTest(`axe: ${label} page`, async ({ page, platform, axe }) => {
      await openGenesis(page, platform);
      await gotoHeader(page, platform, label);
      await axe(page, { include: '#genesis-container' });
    });
  }

  adminTest('keyboard: block settings open a named dialog, focus moves in, Tab stays in, Escape returns focus', async ({ page, platform, axe }) => {
    await openGenesis(page, platform);
    await gotoNav(page, platform, 'layout');

    const cog = page.locator('.lm-blocks [data-lm-blocktype="particle"] [data-lm-settings]').first();
    await expect(cog).toHaveAttribute('role', 'button');
    await expect(cog).toHaveAttribute('tabindex', '0');
    await expect(cog).toHaveAccessibleName(/.+/);
    await cog.focus();
    await page.keyboard.press('Enter');

    const dialog = await openDialog(page);
    await expect(dialog).toHaveAttribute('aria-modal', 'true');
    await expect(dialog).toHaveAccessibleName(/.+/);
    await expect.poll(() => dialog.evaluate((node) => node.contains(document.activeElement))).toBe(true);

    // The focus cycles inside the dialog.
    for (let i = 0; i < 40; i++) {
      await page.keyboard.press('Tab');
      expect(await dialog.evaluate((node) => node.contains(document.activeElement)), `Tab ${i + 1} left the dialog`).toBe(true);
    }
    await page.keyboard.press('Shift+Tab');
    expect(await dialog.evaluate((node) => node.contains(document.activeElement))).toBe(true);

    // Dialog contents, including an open dropdown when the form has one.
    await axe(page, { include: '.genesis-dialog' });
    const selectize = dialog.locator('.selectize-control .selectize-input').first();
    if (await selectize.count()) {
      await selectize.click();
      await expect(dialog.locator('.selectize-dropdown').first()).toBeVisible();
      await axe(page, { include: '.genesis-dialog' });
      await page.keyboard.press('Escape'); // closes the dropdown first
    }

    await page.keyboard.press('Escape');
    await expect(page.locator('.genesis-dialog:not(.genesis-closing)')).toHaveCount(0);
    await expect.poll(() => cog.evaluate((node) => node === document.activeElement)).toBe(true);
  });

  adminTest('keyboard: every layout block action is reachable and named', async ({ page, platform }) => {
    await openGenesis(page, platform);
    await gotoNav(page, platform, 'layout');
    const actions = page.locator('[data-lm-root] i[data-lm-settings], [data-lm-root] i[data-lm-particle-remove], [data-lm-root] .section-addrow > i');
    expect(await actions.count()).toBeGreaterThan(3);
    const problems = await actions.evaluateAll((nodes) => nodes
      .filter((node) => node.getAttribute('role') !== 'button' || node.getAttribute('tabindex') !== '0' || !node.getAttribute('aria-label') || node.getAttribute('aria-hidden') === 'true')
      .map((node) => node.outerHTML.slice(0, 120)));
    expect(problems).toEqual([]);
  });

  adminTest('tooltips are exposed as tooltips and pass axe', async ({ page, platform, axe }) => {
    await openGenesis(page, platform);
    await gotoNav(page, platform, 'layout');
    const tipped = page.locator('[data-lm-root] [data-tip]').first();
    await expect(tipped).toBeVisible();
    await tipped.hover();
    const tooltip = page.locator('[role="tooltip"]').filter({ visible: true }).first();
    await expect(tooltip).toBeVisible();
    await expect(tooltip).not.toBeEmpty();
    await axe(page, { include: '#genesis-container' });
    await page.mouse.move(0, 0);
    await waitForIdle(page);
  });

  adminTest('form validation: an invalid value is announced and the field is marked invalid', async ({ page, platform }) => {
    await openGenesis(page, platform);
    await gotoNav(page, platform, 'styles');
    // Any constrained text field of the Styles page (pattern/min/max/required from its blueprint).
    const field = page.locator('#genesis-container input[pattern]:visible, #genesis-container input[type="number"][min]:visible').first();
    expect(await field.count(), 'a constrained field on the Styles page').toBe(1);
    const original = await field.inputValue();
    await field.fill((await field.getAttribute('type')) === 'number' ? '-999999' : '%%invalid%%');
    expect(await field.evaluate((node: HTMLInputElement) => node.checkValidity())).toBe(false);
    expect(await field.evaluate((node: HTMLInputElement) => node.validationMessage)).not.toBe('');
    await field.fill(original);
    expect(await field.evaluate((node: HTMLInputElement) => node.checkValidity())).toBe(true);
  });
});
