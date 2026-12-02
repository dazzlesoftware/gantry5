import type { Page } from '@playwright/test';

/**
 * Test environments (docker/testing/compose.yaml). Every URL is on 127.0.0.1 only.
 * Credentials are fixed TEST-ONLY values created by the provisioning scripts (docker/testing/provision).
 */
export const ADMIN_USER = 'e2eadmin';
export const ADMIN_PASSWORD = 'Genesis-E2E-Test-2026';

export type PlatformName = 'joomla' | 'wordpress' | 'grav' | 'grav2';

export interface FrontendPage {
  /** Stable name, used for screenshots. */
  name: string;
  path: string;
  /** Text the page must show (deterministic fixture content). */
  expectText: string;
}

export interface Platform {
  name: PlatformName;
  baseURL: string;
  /** Admin login page. */
  loginPath: string;
  login(page: Page, user?: string, password?: string): Promise<void>;
  /** Selector that only exists once logged into the CMS admin. */
  loggedInSelector: string;
  /** Genesis admin entry point (opens the default theme). */
  genesisPath: string;
  /** Recognises the Genesis admin AJAX requests (they must answer JSON). */
  isGenesisAjax(url: URL): boolean;
  frontendPages: FrontendPage[];
  /** Theme folder / identifier of the installed Argon theme. */
  themeId: string;
  /** Whether the admin shows the Genesis "Content" navigation item. */
  hasContentNav: boolean;
  /**
   * Title of the outline that renders the frontend pages, when it is not the Base Outline
   * (Joomla: the default template style, with its own layout).
   */
  frontendOutlineTitle?: string;
}

const fixtureText = 'Deterministic';

export const platforms: Record<PlatformName, Platform> = {
  joomla: {
    name: 'joomla',
    baseURL: process.env.E2E_JOOMLA_URL ?? 'http://127.0.0.1:18081',
    loginPath: '/administrator/index.php',
    async login(page, user = ADMIN_USER, password = ADMIN_PASSWORD) {
      await page.goto('/administrator/index.php');
      await page.locator('#mod-login-username').fill(user);
      await page.locator('#mod-login-password').fill(password);
      await page.locator('#btn-login-submit').click();
    },
    // The login page also has a header: only the logged-in admin has the sidebar menu.
    loggedInSelector: '#sidebarmenu',
    genesisPath: '/administrator/index.php?option=com_genesis',
    isGenesisAjax: (url) => url.pathname.endsWith('/administrator/index.php') && url.searchParams.get('option') === 'com_genesis' && url.searchParams.get('format') === 'json',
    frontendPages: [
      { name: 'home', path: '/', expectText: 'Genesis Test Article One' },
      { name: 'article', path: '/index.php/article-two', expectText: 'Second article' },
    ],
    themeId: 'tpl_argon',
    hasContentNav: false,
    frontendOutlineTitle: 'Argon - Default',
  },
  wordpress: {
    name: 'wordpress',
    baseURL: process.env.E2E_WORDPRESS_URL ?? 'http://127.0.0.1:18082',
    loginPath: '/wp-login.php',
    async login(page, user = ADMIN_USER, password = ADMIN_PASSWORD) {
      await page.goto('/wp-login.php');
      await page.locator('#user_login').fill(user);
      await page.locator('#user_pass').fill(password);
      await page.locator('#wp-submit').click();
    },
    loggedInSelector: '#wpadminbar',
    genesisPath: '/wp-admin/admin.php?page=layout-manager',
    isGenesisAjax: (url) => url.pathname.startsWith('/wp-admin/') && url.searchParams.get('action') === 'genesis',
    frontendPages: [
      // The static front page uses Argon's "Home - Particles" outline (demo particles, not the page body).
      { name: 'home', path: '/', expectText: 'Argon is here!' },
      { name: 'post', path: '/genesis-test-post-two/', expectText: 'Second post' },
    ],
    themeId: 'wp_argon',
    hasContentNav: true,
  },
  grav: {
    name: 'grav',
    baseURL: process.env.E2E_GRAV_URL ?? 'http://127.0.0.1:18083',
    loginPath: '/admin',
    async login(page, user = ADMIN_USER, password = ADMIN_PASSWORD) {
      await page.goto('/admin');
      await page.locator('input[name="data[username]"]').fill(user);
      await page.locator('input[name="data[password]"]').fill(password);
      await page.locator('button[name="task"][value="login"]').click();
    },
    loggedInSelector: '#admin-sidebar, #admin-main',
    genesisPath: '/admin/genesis',
    isGenesisAjax: (url) => url.pathname.startsWith('/admin/genesis') && url.pathname.endsWith('.json'),
    frontendPages: [
      { name: 'home', path: '/', expectText: 'Deterministic home page' },
      { name: 'page', path: '/genesis-test-page-two', expectText: 'Second page' },
    ],
    themeId: 'argon',
    hasContentNav: false,
  },
  /**
   * Grav 2 with Admin2 (no classic Admin). Admin2 is an application talking to the API; Genesis serves its
   * administration itself at /admin/genesis (the same address as with the classic Admin on Grav 1.7) and
   * Admin2's Genesis page (/admin/plugin/genesis) hands the signed-in user over to it.
   */
  grav2: {
    name: 'grav2',
    baseURL: process.env.E2E_GRAV2_URL ?? 'http://127.0.0.1:18084',
    loginPath: '/admin/plugin/genesis',
    async login(page, user = ADMIN_USER, password = ADMIN_PASSWORD) {
      // Signing in on Admin2's Genesis page (not the dashboard, whose security self-test requests
      // answer 403 on purpose) leads straight into the Genesis administration through the handoff.
      await page.goto('/admin/plugin/genesis');
      await page.locator('#username').fill(user);
      await page.locator('#password').fill(password);
      await page.locator('button[type="submit"]').click();
    },
    // Signed in to Admin2 and handed over to the Genesis administration (its own session).
    loggedInSelector: '#genesis-container',
    genesisPath: '/admin/genesis',
    isGenesisAjax: (url) => url.pathname.startsWith('/admin/genesis') && url.pathname.endsWith('.json'),
    frontendPages: [
      { name: 'home', path: '/', expectText: 'Deterministic home page' },
      { name: 'page', path: '/genesis-test-page-two', expectText: 'Second page' },
    ],
    themeId: 'argon',
    hasContentNav: false,
  },
};

export { fixtureText };
