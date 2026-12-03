import { test, expect } from '../support/fixtures';
import { phpbbBoardLogin } from '../support/platforms';
import type { Page } from '@playwright/test';

/**
 * phpBB board pages of the Argon style beyond the board index and the topic of frontend.spec.ts: the posting form
 * (new topic, reply with its topic review), the member list, the team page, the member search, the private message
 * form, UCP pages, and the Genesis main menu with an open submenu. Run for every browser and viewport, signed in as
 * a board user (no ACP re-authentication). Read-only: forms are opened, never submitted.
 * axe-core WCAG 2.1 A/AA; there is no phpBB entry in support/a11y-baseline.ts.
 */

async function open(page: Page, path: string, expectText: string | RegExp) {
  const response = await page.goto(path);
  expect(response, `navigation to ${path}`).not.toBeNull();
  expect(response!.status(), `HTTP status of ${path}`).toBe(200);
  await page.waitForLoadState('networkidle');
  await expect(page.locator('#phpbb')).toContainText(expectText);
}

/** Pages of the board (path, text the page must show). Forum 2 and topic 1 are the board's fixtures. */
const PAGES: { name: string; path: string; text: string | RegExp }[] = [
  { name: 'posting: new topic', path: '/posting.php?mode=post&f=2', text: 'Post a new topic' },
  { name: 'posting: reply with topic review', path: '/posting.php?mode=reply&t=1', text: 'Topic review' },
  { name: 'member list', path: '/memberlist.php', text: 'e2eadmin' },
  { name: 'team page', path: '/memberlist.php?mode=team', text: 'Administrators' },
  { name: 'member search', path: '/memberlist.php?mode=searchuser', text: 'Find a member' },
  { name: 'member profile', path: '/memberlist.php?mode=viewprofile&u=2', text: 'e2eadmin' },
  { name: 'private message form', path: '/ucp.php?i=pm&mode=compose', text: 'Compose message' },
  { name: 'private message settings', path: '/ucp.php?i=pm&mode=options', text: 'Rules, folders' },
  { name: 'UCP signature', path: '/ucp.php?i=ucp_profile&mode=signature', text: 'Edit signature' },
  { name: 'UCP avatar', path: '/ucp.php?i=ucp_profile&mode=avatar', text: 'Avatar' },
  { name: 'UCP global preferences', path: '/ucp.php?i=ucp_prefs&mode=personal', text: 'My date format' },
  { name: 'UCP display options', path: '/ucp.php?i=ucp_prefs&mode=view', text: 'Display topics' },
  { name: 'UCP notification options', path: '/ucp.php?i=ucp_notifications&mode=notification_options', text: 'Notification type' },
  { name: 'UCP subscriptions', path: '/ucp.php?i=ucp_main&mode=subscribed', text: 'Watched forums' },
];

test.describe('phpBB board pages', () => {
  test.beforeEach(async ({ page, platform }) => {
    test.skip(platform.name !== 'phpbb', 'phpBB board pages');
    expect(await phpbbBoardLogin(page), 'signed in to the board').toBe(true);
  });

  for (const target of PAGES) {
    test(`accessibility (axe-core WCAG 2.1 A/AA): ${target.name}`, async ({ page, axe }) => {
      await open(page, target.path, target.text);
      await axe(page);
    });
  }

  test('posting form: the option panels are tabs, the topic icons and the message have names', async ({ page }) => {
    await open(page, '/posting.php?mode=reply&t=1', 'Topic review');

    // forum_fn.js makes the sub-panel links tabs (without the script they are links to panels that are all shown).
    const tablist = page.locator('#tabs [role="tablist"]');
    await expect(tablist).toHaveCount(1);
    const options = tablist.getByRole('tab', { name: 'Options' });
    const attachments = tablist.getByRole('tab', { name: /Attachments/ });
    await expect(options).toHaveAttribute('aria-selected', 'true');
    await expect(attachments).toHaveAttribute('aria-selected', 'false');
    await expect(page.locator('#options-panel')).toHaveAttribute('role', 'tabpanel');
    await expect(page.locator('#options-panel')).toBeVisible();

    // Space activates a tab (a link acting as a tab), like Enter.
    await attachments.focus();
    await page.keyboard.press('Space');
    await expect(attachments).toHaveAttribute('aria-selected', 'true');
    await expect(options).toHaveAttribute('aria-selected', 'false');
    await expect(page.locator('#attach-panel')).toBeVisible();
    await expect(page.locator('#options-panel')).toBeHidden();

    // Topic icons: named after the icon (phpBB's default icons have no alternative text); the message field.
    await expect(page.getByRole('radio', { name: 'fire' })).toHaveCount(1);
    await expect(page.getByRole('textbox', { name: 'Message body' })).toBeVisible();
    // The topic review's post links have a name.
    await expect(page.locator('#topicreview .author a').first()).toHaveAccessibleName('Post');
  });

  test('Genesis main menu (desktop) with an open submenu: axe, and the submenu indicator in the link colour', async ({ page, axe }, testInfo) => {
    await open(page, '/index.php', 'Genesis Test Forum');
    const nav = page.locator('#g-navigation .g-main-nav');
    // The board index item has the categories and forums as its submenu (Genesis\phpBB\MenuSource).
    const parent = page.locator('.g-toplevel > li.g-parent').first();

    // Below the mobile menu breakpoint the menu is in the offcanvas, not a dropdown. Not scanned there: Argon's
    // offcanvas colours (outline style settings: white text on the accent colour, 2.5:1) fail AA on every platform,
    // a design decision outside this test (docs/testing/KNOWN_ISSUES.md).
    test.skip(!(await nav.isVisible()), 'the desktop menu is hidden below the mobile menu breakpoint');

    await parent.hover();
    const dropdown = parent.locator(':scope > .g-dropdown');
    await expect(dropdown).toBeVisible();
    await expect(parent.locator(':scope > .g-menu-parent-indicator')).toHaveAttribute('aria-expanded', 'true');

    // The toggle of a parent item inside the dropdown (a category with its forums): its indicator has the colour
    // of the item's link and at least 3:1 against the dropdown (WCAG 1.4.11). axe does not measure it (no text).
    const indicator = dropdown.locator('.g-sublevel > li.g-parent > .g-menu-parent-indicator').first();
    await expect(indicator).toBeVisible();
    const colours = await indicator.evaluate((button) => {
      const parse = (c: string) => {
        const m = (c.match(/[\d.]+/g) ?? []).map(Number);
        return { r: m[0], g: m[1], b: m[2], a: m[3] ?? 1 };
      };
      type Rgba = ReturnType<typeof parse>;
      const over = (top: Rgba, base: Rgba): Rgba => ({ r: top.r * top.a + base.r * (1 - top.a), g: top.g * top.a + base.g * (1 - top.a), b: top.b * top.a + base.b * (1 - top.a), a: 1 });
      const luminance = (c: Rgba) =>
        [c.r, c.g, c.b].map((v) => (v / 255 <= 0.03928 ? v / 255 / 12.92 : ((v / 255 + 0.055) / 1.055) ** 2.4)).reduce((sum, v, i) => sum + v * [0.2126, 0.7152, 0.0722][i], 0);
      const layers: Rgba[] = [];
      for (let node: Element | null = button; node; node = node.parentElement) layers.unshift(parse(getComputedStyle(node).backgroundColor));
      const background = layers.reduce((acc, layer) => over(layer, acc), { r: 255, g: 255, b: 255, a: 1 });
      const after = getComputedStyle(button, '::after');
      // A Font Awesome character (its colour) or a chevron drawn with borders (their colour).
      const textGlyph = after.content !== 'none' && after.content !== '""';
      const border = ['Top', 'Right', 'Bottom', 'Left']
        .filter((side) => parseFloat(after.getPropertyValue(`border-${side.toLowerCase()}-width`)) > 0)
        .map((side) => after.getPropertyValue(`border-${side.toLowerCase()}-color`))
        .find((c) => parse(c).a > 0);
      const glyph = textGlyph || !border ? after.color : border;
      const [light, dark] = [luminance(over(parse(glyph), background)), luminance(background)].sort((a, b) => b - a);
      const link = button.previousElementSibling as HTMLElement;
      return { glyph, link: getComputedStyle(link).color, contrast: (light + 0.05) / (dark + 0.05) };
    });
    testInfo.annotations.push({ type: 'submenu indicator', description: JSON.stringify(colours) });
    expect(colours.glyph, 'submenu indicator colour = its link colour').toBe(colours.link);
    expect(colours.contrast, 'submenu indicator contrast against the dropdown').toBeGreaterThanOrEqual(3);
    await axe(page);
  });
});
