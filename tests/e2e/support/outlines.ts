import type { Page, TestInfo } from '@playwright/test';
import { expect } from './fixtures';
import { gotoHeader, gotoNav, openGenesis, waitForGenesisAjax, waitForIdle } from './genesis';
import type { Platform } from './platforms';

/** Outlines for the @mutating admin tests: created per test, deleted afterwards. */

/** Genesis title-cases outline titles ("E2E abc" -> "E2e Abc"). */
export const titleMatch = (title: string) => new RegExp(title.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'i');

export const uniq = (testInfo: TestInfo) => `${testInfo.project.metadata.browser}${Date.now().toString(36).slice(-5)}`;

export async function openOutlines(page: Page, platform: Platform) {
  await openGenesis(page, platform);
  await gotoHeader(page, platform, 'Outlines');
  await expect(page.locator('[data-genesis-outline-create]').first()).toBeVisible();
}

/** Creates an outline from the default preset and returns its id. */
export async function createOutline(page: Page, platform: Platform, title: string): Promise<string> {
  await openOutlines(page, platform);
  const form = waitForGenesisAjax(page, platform, 'configurations/create', 'POST');
  await page.locator('[data-genesis-outline-create]').first().click();
  await form;
  const dialog = page.locator('.genesis-dialog');
  await expect(dialog.locator('input[name="title"]')).toBeVisible();
  await dialog.locator('input[name="title"]').fill(title);
  const created = waitForGenesisAjax(page, platform, 'create/new', 'POST');
  await dialog.locator('[data-g-outline-create-confirm]').click();
  const json = await (await created).json();
  expect(json.success, JSON.stringify(json).slice(0, 300)).not.toBe(false);
  const id = String(json.id ?? '').replace(/^outline-/, '');
  expect(id, 'id of the created outline').not.toBe('');
  await expect(page.locator(`#outline-${id}`)).toBeVisible();
  await expect(page.locator(`#outline-${id}`)).toContainText(titleMatch(title));
  // Persisted: listed after a full reload. (The card inserted right after creation lacks the Duplicate
  // button until the page is reloaded: OutlineCollection is a container factory, see tests/e2e/README.md.)
  await openOutlines(page, platform);
  await expect(page.locator(`#outline-${id}`)).toContainText(titleMatch(title));
  return id;
}

export async function deleteOutline(page: Page, platform: Platform, id: string) {
  await openOutlines(page, platform);
  const card = page.locator(`#outline-${id}`);
  await expect(card).toBeVisible();
  const confirm = waitForGenesisAjax(page, platform, new RegExp(`${id}/delete(?!/)`), 'GET');
  await card.locator('[data-g-config="delete"]').click();
  await confirm;
  const deleted = waitForGenesisAjax(page, platform, `${id}/delete/confirm`, 'POST');
  await page.locator('.genesis-dialog [data-g-delete-confirm]').click();
  const json = await (await deleted).json();
  expect(json.success, JSON.stringify(json).slice(0, 300)).not.toBe(false);
  await expect(card).toHaveCount(0);
  // Persisted: still gone after a full reload.
  await openOutlines(page, platform);
  await expect(page.locator(`#outline-${id}`)).toHaveCount(0);
}

export async function openOutlineLayout(page: Page, platform: Platform, id: string) {
  await openOutlines(page, platform);
  const ajax = waitForGenesisAjax(page, platform, `configurations/${id}/layout`);
  await page.locator(`#outline-${id} .outline-actions a.button-primary`).click();
  expect((await ajax).status()).toBe(200);
  await expect(page.locator('.lm-blocks[data-lm-root]')).toBeVisible();
  await waitForIdle(page);
}

/** Opens the layout of the outline that renders the frontend pages. */
export async function openFrontendLayout(page: Page, platform: Platform) {
  if (!platform.frontendOutlineTitle) {
    await openGenesis(page, platform);
    await gotoNav(page, platform, 'layout');
    await expect(page.locator('.lm-blocks[data-lm-root]')).toBeVisible();
    await waitForIdle(page);
    return;
  }
  await openOutlines(page, platform);
  const card = page.locator('[id^="outline-"]').filter({ has: page.locator('h4', { hasText: platform.frontendOutlineTitle }) }).first();
  const id = (await card.getAttribute('id'))!.replace(/^outline-/, '');
  await openOutlineLayout(page, platform, id);
}
