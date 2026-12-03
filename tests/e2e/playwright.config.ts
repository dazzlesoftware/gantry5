import { defineConfig, devices, type Project } from '@playwright/test';

/**
 * Genesis end-to-end tests. Projects = platform x browser x viewport:
 *   <platform>-<browser>-<viewport>   e.g. joomla-chromium-desktop, grav-webkit-mobile
 * Admin specs (admin*.spec.ts) run at the desktop viewport only; frontend specs run everywhere.
 * Environments: docker/testing/compose.yaml (127.0.0.1 only), started by `npm run test:e2e`.
 */

const platforms = ['joomla', 'wordpress', 'grav', 'grav2', 'phpbb'] as const;
const browsers = {
  chromium: devices['Desktop Chrome'],
  firefox: devices['Desktop Firefox'],
  webkit: devices['Desktop Safari'],
} as const;
const viewports = {
  desktop: { viewport: { width: 1440, height: 900 }, isMobile: false, hasTouch: false },
  tablet: { viewport: { width: 768, height: 1024 }, isMobile: false, hasTouch: true },
  mobile: { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true },
} as const;

// bin/e2e runs two phases (read-only, then @mutating); each phase keeps its own reports.
const phase = process.env.E2E_PHASE ? `-${process.env.E2E_PHASE}` : '';

const only = (value: string | undefined) => (value ? value.split(',').map((v) => v.trim()).filter(Boolean) : null);
const onlyPlatforms = only(process.env.E2E_PLATFORMS);
const onlyBrowsers = only(process.env.E2E_BROWSERS);
const onlyViewports = only(process.env.E2E_VIEWPORTS);

const projects: Project[] = [];
for (const platform of platforms) {
  if (onlyPlatforms && !onlyPlatforms.includes(platform)) continue;
  for (const [browser, device] of Object.entries(browsers)) {
    if (onlyBrowsers && !onlyBrowsers.includes(browser)) continue;
    for (const [viewport, size] of Object.entries(viewports)) {
      if (onlyViewports && !onlyViewports.includes(viewport)) continue;
      // Firefox does not support isMobile; keep the size and touch support.
      const sizeForBrowser = browser === 'firefox' ? { ...size, isMobile: false } : size;
      projects.push({
        name: `${platform}-${browser}-${viewport}`,
        metadata: { platform, browser, viewport },
        testIgnore: viewport === 'desktop' ? undefined : /admin.*\.spec\.ts/,
        use: {
          ...device,
          ...sizeForBrowser,
          deviceScaleFactor: 1,
        },
      });
    }
  }
}

export default defineConfig({
  testDir: './specs',
  outputDir: `./artifacts/test-results${phase}`,
  // Rendering differs between operating systems: one set of baselines per OS (win32, linux).
  snapshotPathTemplate: '{testDir}/__screenshots__/{platform}/{projectName}/{arg}{ext}',
  // A missing baseline fails without being written (Playwright's default writes it, and the next run
  // compares against an unreviewed image). New baselines: bin/e2e --update-baselines, then review.
  updateSnapshots: 'none',
  fullyParallel: false,
  forbidOnly: !!process.env.CI,
  retries: 0,
  workers: process.env.E2E_WORKERS ? Number(process.env.E2E_WORKERS) : 4,
  timeout: 120_000,
  expect: {
    timeout: 15_000,
    toHaveScreenshot: {
      // Tolerates sub-pixel anti-aliasing only; layout or colour changes fail.
      maxDiffPixelRatio: 0.01,
      animations: 'disabled',
      caret: 'hide',
      scale: 'css',
    },
  },
  reporter: [
    ['list'],
    ['html', { outputFolder: `./artifacts/html-report${phase}`, open: 'never' }],
    ['json', { outputFile: `./artifacts/results${phase}.json` }],
    ['junit', { outputFile: `./artifacts/junit${phase}.xml` }],
  ],
  use: {
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
    video: 'off',
    locale: 'en-US',
    timezoneId: 'UTC',
    colorScheme: 'light',
    actionTimeout: 20_000,
    navigationTimeout: 60_000,
  },
  projects,
});
