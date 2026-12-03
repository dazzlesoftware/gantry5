import { test as base, expect, type Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { Diagnostics } from './diagnostics';
import { platforms, type Platform, type PlatformName } from './platforms';
import { applyBaseline } from './a11y-baseline';

const here = path.dirname(fileURLToPath(import.meta.url));
export const ARTIFACTS = path.resolve(here, '..', 'artifacts');

interface WorkerFixtures {
  platform: Platform;
  adminStorageState: string;
}

interface TestFixtures {
  diagnostics: Diagnostics;
  /** Runs axe-core (WCAG 2.1 A/AA) on the page; violations outside the documented baseline fail. */
  axe: (page: Page, options?: { include?: string; exclude?: string[] }) => Promise<void>;
}

export const test = base.extend<TestFixtures, WorkerFixtures>({
  platform: [
    async ({}, use, workerInfo) => {
      const name = workerInfo.project.metadata.platform as PlatformName | undefined;
      if (!name || !platforms[name]) {
        throw new Error(`Project ${workerInfo.project.name} has no metadata.platform`);
      }
      await use(platforms[name]);
    },
    { scope: 'worker' },
  ],

  /** Logs into the CMS admin once per worker and shares the session with the admin tests. */
  adminStorageState: [
    async ({ browser, platform }, use, workerInfo) => {
      const dir = path.join(ARTIFACTS, '.auth');
      fs.mkdirSync(dir, { recursive: true });
      const file = path.join(dir, `${workerInfo.project.name}-${workerInfo.workerIndex}.json`);
      // Same user agent as the tests: phpBB binds a session to the browser it was created with.
      const context = await browser.newContext({ baseURL: platform.baseURL, viewport: { width: 1440, height: 900 }, userAgent: workerInfo.project.use.userAgent });
      const page = await context.newPage();
      await platform.login(page);
      await page.locator(platform.loggedInSelector).first().waitFor({ timeout: 60_000 });
      await context.storageState({ path: file });
      await context.close();
      await use(file);
    },
    { scope: 'worker' },
  ],

  baseURL: async ({ platform }, use) => {
    await use(platform.baseURL);
  },

  diagnostics: [
    async ({ page, platform }, use, testInfo) => {
      const diagnostics = new Diagnostics(platform);
      diagnostics.attach(page);
      await use(diagnostics);
      await diagnostics.report(testInfo);
      const problems = diagnostics.problems.map((p) => `[${p.kind}] ${p.message}`);
      expect(problems, 'console errors, page errors, failed requests, HTTP >= 400 or invalid Genesis AJAX answers').toEqual([]);
      for (const entry of diagnostics.expected.filter((expected) => expected.required)) {
        expect(entry.seen, `expected problem did not occur: ${entry.reason} (${entry.pattern})`).toBeGreaterThan(0);
      }
    },
    { auto: true },
  ],

  axe: async ({ platform }, use, testInfo) => {
    await use(async (page, options = {}) => {
      const area = options.include ? 'admin' : 'frontend';
      let builder = new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']);
      if (options.include) builder = builder.include(options.include);
      for (const selector of options.exclude ?? []) builder = builder.exclude(selector);
      // Scan the page as it is shown: the Genesis admin content fades in (fadeIn, about 450ms), and
      // axe measures the colours of a running fade blended with what is behind them.
      await page.waitForFunction(
        () => document.getAnimations().every((animation) => animation.playState !== 'running' || animation.effect?.getComputedTiming().iterations === Infinity),
        undefined,
        { timeout: 10_000 },
      );
      const results = await builder.analyze();
      const { remaining, baselined } = applyBaseline(platform.name, area, results.violations);
      await testInfo.attach(`axe-${area}.json`, {
        body: JSON.stringify({ url: page.url(), baselined, violations: results.violations }, null, 2),
        contentType: 'application/json',
      });
      const summary = remaining.map(
        (v) => `${v.id} (${v.impact}): ${v.help} -> ${v.nodes.slice(0, 5).map((n) => n.target.join(' ')).join(' | ')}${v.nodes.length > 5 ? ` (+${v.nodes.length - 5} more)` : ''}`,
      );
      expect(summary, `axe-core WCAG 2.1 A/AA violations on ${page.url()} not in the baseline (support/a11y-baseline.ts)`).toEqual([]);
    });
  },
});

/** Tests that run inside the CMS admin, with the worker's logged-in session. */
export const adminTest = test.extend({
  storageState: async ({ adminStorageState }, use) => {
    await use(adminStorageState);
  },
});

export { expect };
