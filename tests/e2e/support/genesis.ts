import { expect, type Locator, type Page, type Response } from '@playwright/test';
import type { Platform } from './platforms';

/** Root of the Genesis admin application (every platform renders it with the same templates). */
export const GENESIS_ROOT = '#g5-container, [data-genesis-content-wrapper], #genesis';

export type NavItem = 'layout' | 'styles' | 'page' | 'settings' | 'assignments' | 'content';

/** Waits for the next Genesis admin AJAX answer whose URL matches `match`. */
export function waitForGenesisAjax(page: Page, platform: Platform, match: RegExp | string, method = 'GET'): Promise<Response> {
  return page.waitForResponse(
    (response) => {
      const url = new URL(response.url());
      if (!platform.isGenesisAjax(url) || response.request().method() !== method) return false;
      const target = decodeURIComponent(url.href);
      return typeof match === 'string' ? target.includes(match) : match.test(target);
    },
    { timeout: 60_000 },
  );
}

export async function openGenesis(page: Page, platform: Platform): Promise<void> {
  await page.goto(platform.genesisUrl ? await platform.genesisUrl(page) : platform.genesisPath);
  await expect(page.locator('#navbar')).toBeAttached({ timeout: 30_000 });
  await waitForIdle(page);
}

/** Genesis shows a progress bar / spinner while ajaxifying, wait for it to go away. */
export async function waitForIdle(page: Page): Promise<void> {
  await page.waitForLoadState('domcontentloaded');
  await page.waitForFunction(() => !document.querySelector('.g-ajax-progress, body.g-loading, #genesis .spinner:not([hidden])'), undefined, { timeout: 30_000 }).catch(() => undefined);
}

/** Navigates the Genesis outline navigation (Layout / Styles / Page Settings / ...), through AJAX. */
export async function gotoNav(page: Page, platform: Platform, item: NavItem): Promise<void> {
  const link = page.locator(`#navbar a[data-genesis-nav="${item}"]`);
  await expect(link).toBeVisible();
  const ajax = waitForGenesisAjax(page, platform, `/${item}`);
  await link.click();
  const response = await ajax;
  expect(response.status(), `AJAX ${item}`).toBe(200);
  await expect(page.locator(`#navbar li.active a[data-genesis-nav="${item}"]`)).toBeVisible({ timeout: 30_000 });
  await waitForIdle(page);
}

/** Header links of the Genesis admin: Outlines, Menu, About. */
export function headerLink(page: Page, label: 'Outlines' | 'Menu' | 'About'): Locator {
  return page.locator('.genesis-content ul.float-end > li > a', { hasText: label }).first();
}

export async function gotoHeader(page: Page, platform: Platform, label: 'Outlines' | 'Menu' | 'About'): Promise<void> {
  const route = { Outlines: 'configurations', Menu: 'menu', About: 'about' }[label];
  const ajax = waitForGenesisAjax(page, platform, new RegExp(`(view=|/genesis/|genesis_path=)${route}(?![/\\w])`));
  await headerLink(page, label).click();
  expect((await ajax).status()).toBe(200);
  await waitForIdle(page);
}

/** Toast/notification shown by Genesis after a save. */
export function toast(page: Page): Locator {
  return page.locator('#g-toast-container .g-toast, .g-notifications .g-notification, [data-g-toast]').first();
}

/** Clicks a Genesis "save" button and waits for the POST answer (validated as JSON by the diagnostics). */
export async function saveAndWait(page: Page, platform: Platform, button: Locator, match: RegExp | string): Promise<Response> {
  const response = waitForGenesisAjax(page, platform, match, 'POST');
  await button.click();
  const answer = await response;
  expect(answer.status(), `save answer of ${answer.url()}`).toBe(200);
  const json = await answer.json();
  expect(json.success, `save answer: ${JSON.stringify(json).slice(0, 300)}`).not.toBe(false);
  return answer;
}

/** Drag with real mouse events (the Genesis layout manager uses its own mouse/pointer drag & drop). */
export async function mouseDrag(page: Page, source: Locator, target: Locator, offset: { x?: number; y?: number } = {}): Promise<void> {
  await source.scrollIntoViewIfNeeded();
  const from = await source.boundingBox();
  if (!from) throw new Error('drag source is not visible');
  await page.mouse.move(from.x + from.width / 2, from.y + from.height / 2);
  await page.mouse.down();
  // Move a little first so the drag starts, then travel to the target.
  await page.mouse.move(from.x + from.width / 2 + 10, from.y + from.height / 2 + 10, { steps: 5 });
  await target.scrollIntoViewIfNeeded();
  const to = await target.boundingBox();
  if (!to) throw new Error('drop target is not visible');
  const x = to.x + (offset.x ?? to.width / 2);
  const y = to.y + (offset.y ?? to.height / 2);
  await page.mouse.move(x, y, { steps: 25 });
  await page.mouse.move(x + 2, y + 2, { steps: 5 });
  await page.mouse.up();
}

/**
 * Waits until the page is visually stable: no finite animation runs and the Genesis content (and its
 * ancestors) is opaque, twice in a row 300ms apart. Genesis fades in the content it loads (fadeIn of
 * .genesis-content, about 450ms) once the AJAX answer is inserted, which can be just after the
 * navigation helpers return; axe measures the colours of a fade blended with what is behind it.
 */
export async function waitForStable(page: Page): Promise<void> {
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
