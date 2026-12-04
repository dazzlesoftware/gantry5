import type { Page } from '@playwright/test';

/**
 * Test environments (docker/testing/compose.yaml). Every URL is on 127.0.0.1 only.
 * Credentials are fixed TEST-ONLY values created by the provisioning scripts (docker/testing/provision).
 */
export const ADMIN_USER = 'e2eadmin';
export const ADMIN_PASSWORD = 'Genesis-E2E-Test-2026';
/** The theme installed on the sites (GENESIS_E2E_THEME, as scripts/run.mjs and the provisioning). */
export const E2E_THEME = process.env.GENESIS_E2E_THEME ?? 'argon';

export type PlatformName = 'joomla' | 'wordpress' | 'grav' | 'grav2' | 'phpbb';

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
  /**
   * The URL to open genesisPath with, when it needs values of the signed-in session (phpBB: the ACP accepts
   * only URLs carrying the session id).
   */
  genesisUrl?(page: Page): Promise<string>;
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
  frontendOutlineTitle?: string | RegExp;
  /**
   * Parts of the frontend pages that show the current time (masked in the visual comparison; the server's
   * clock cannot be frozen from the browser).
   */
  clockSelectors?: string[];
  /**
   * Why the theme's layout on this platform has no Genesis navigation (main menu / offcanvas), when it has none:
   * the navigation checks of the frontend are then not run (the overflow checks are).
   */
  withoutGenesisNavigation?: string;
  /**
   * Particles of the Navigation row of the theme's default layout used by the drag & drop test: `source` is
   * dragged in front of `target` (default: Social in front of Logo).
   */
  layoutDrag?: { source: string; target: string };
}

const fixtureText = 'Deterministic';

/** ACP module identifier of the Genesis module (phpBB: class name with backslashes as dashes). */
const PHPBB_GENESIS_MODULE = '-dazzlesoftware-genesis-acp-genesis_module';

/** Value of a phpBB session cookie (cookie name phpbb3_e2e, set by docker/testing/provision/phpbb.sh). */
async function phpbbCookie(page: Page, part: 'u' | 'k' | 'sid'): Promise<string> {
  const cookies = await page.context().cookies();
  return cookies.find((c) => c.name === `phpbb3_e2e_${part}`)?.value ?? '';
}

/**
 * phpBB rejects a form posted in the same second it was created ("The submitted form was invalid":
 * check_form_key() needs time() - creation_time > 0), which a person never does but a test does.
 */
async function phpbbFormAge(page: Page): Promise<void> {
  await page.waitForTimeout(1_100);
}

/**
 * Signs in to the phpBB board (not the ACP). Returns false when phpBB shows the login form again (wrong
 * credentials: the user cookie stays anonymous).
 */
export async function phpbbBoardLogin(page: Page, user = ADMIN_USER, password = ADMIN_PASSWORD): Promise<boolean> {
  await page.goto('/ucp.php?mode=login');
  const form = page.locator('form#login');
  await form.locator('input[name="username"]').fill(user);
  await form.locator('input[name="password"]').fill(password);
  await phpbbFormAge(page);
  await Promise.all([page.waitForEvent('framenavigated'), form.locator('input[name="login"]').click()]);
  await page.waitForLoadState('load');
  return (await phpbbCookie(page, 'u')) !== '1';
}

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
    themeId: `tpl_${E2E_THEME}`,
    hasContentNav: false,
    // The outline of the theme's default style ("<Theme> - Default"): outline titles leave out the theme
    // name. A RegExp: a string would also match the base outline's "(id default)" and copies made by other tests.
    frontendOutlineTitle: /^\s*Default\b(?! Copy)/,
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
  /**
   * phpBB 3.3 with the Genesis extension and the Argon style (the board's forced default style). The Genesis
   * administration is an ACP module (Board Configuration > Genesis). The ACP needs a second sign-in
   * (re-authentication) after the board sign-in and accepts only URLs that carry the session id.
   */
  phpbb: {
    name: 'phpbb',
    baseURL: process.env.E2E_PHPBB_URL ?? 'http://127.0.0.1:18085',
    loginPath: '/ucp.php?mode=login',
    async login(page, user = ADMIN_USER, password = ADMIN_PASSWORD) {
      // Wrong credentials: phpBB shows the login form again with an error (the user cookie stays anonymous).
      if (!(await phpbbBoardLogin(page, user, password))) return;
      // ACP re-authentication (its form uses random field names): the password again.
      await page.goto(`/adm/index.php?sid=${await phpbbCookie(page, 'sid')}`);
      const acp = page.locator('form#login');
      await acp.locator('input[type="password"]').fill(password);
      await phpbbFormAge(page);
      await acp.locator('input[name="login"]').click();
      await page.locator('#acp').first().waitFor({ timeout: 60_000 });
    },
    // Only the ACP (after the re-authentication) has the module menu and main area.
    loggedInSelector: '#acp #main',
    genesisPath: `/adm/index.php?i=${PHPBB_GENESIS_MODULE}&mode=main`,
    async genesisUrl(page) {
      return `/adm/index.php?sid=${await phpbbCookie(page, 'sid')}&i=${PHPBB_GENESIS_MODULE}&mode=main`;
    },
    // The Genesis admin JS appends &genesis_format=json to every AJAX URL (Genesis\Admin\Router of phpBB).
    isGenesisAjax: (url) => url.pathname.endsWith('/adm/index.php') && url.searchParams.get('genesis_format') === 'json',
    frontendPages: [
      { name: 'home', path: '/', expectText: 'Genesis Test Forum' },
      { name: 'topic', path: '/viewtopic.php?t=1', expectText: 'Deterministic content' },
    ],
    themeId: 'argon',
    hasContentNav: false,
    // "It is currently ..." on the board index (CURRENT_TIME of phpBB's index_body.html).
    clockSelectors: ['#page-body p.time'],
    // Argon's phpBB layout: Logo, Menu (the board's pages, Genesis\phpBB\MenuSource) and Tagline (custom HTML) in
    // the Navigation row, no Social particle.
    layoutDrag: { source: 'custom', target: 'logo' },
  },
};

export { fixtureText };
