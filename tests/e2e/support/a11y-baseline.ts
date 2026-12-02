import type { Result } from 'axe-core';
import type { PlatformName } from './platforms';

/**
 * Accessibility baseline for the axe-core scans (WCAG 2.0/2.1 level A and AA rules).
 *
 * Only violations that match an entry below are tolerated; anything else fails the test. An entry
 * matches one rule on one platform/area, and only the listed nodes (CSS selectors exactly as axe reports
 * them, or a RegExp). Each entry must say where the problem comes from. Remove an entry when it is fixed.
 */
export interface BaselineEntry {
  /** One platform, several (Grav 1.7 and Grav 2 render the same Genesis frontend and admin), or '*'. */
  platform: PlatformName | PlatformName[] | '*';
  area: 'frontend' | 'admin';
  rule: string;
  targets: (string | RegExp)[];
  reason: string;
}

// Initial baseline recorded on 2026-12-01 from the first full run (27 projects; scans of the home page,
// one content page and the Genesis admin layout manager). None of these comes from the test environments.
export const A11Y_BASELINE: BaselineEntry[] = [
  // The Genesis admin colours were darkened to 4.5:1 (every node of the last Joomla scan is fixed); these
  // two stay until a run confirms that the Grav and WordPress administration styles around the layout
  // manager do not lower the contrast again.
  {
    platform: ['grav', 'grav2'],
    area: 'admin',
    rule: 'color-contrast',
    targets: [/.*/],
    reason: "Genesis admin colour scheme (navigation, buttons, hints): many nodes, baselined rule-wide for the admin until verified on Grav",
  },
  {
    platform: 'wordpress',
    area: 'admin',
    rule: 'color-contrast',
    targets: [/.*/],
    reason: "Genesis admin colour scheme (navigation, buttons, hints): many nodes, baselined rule-wide for the admin until verified on WordPress",
  },
  {
    platform: 'phpbb',
    area: 'admin',
    rule: 'color-contrast',
    targets: [/.*/],
    reason: "Genesis admin colour scheme (navigation, buttons, hints): many nodes, baselined rule-wide for the admin",
  },
  // phpBB 3.3 (recorded 2026-12-02): the navigation bars of phpBB's prosilver templates, which Argon's phpBB
  // style keeps unchanged (themes/argon/phpbb/template/navbar_header.html and navbar_footer.html are
  // prosilver 3.3's): <ul role="menubar"> whose <li> are neither menu items nor list items.
  {
    platform: 'phpbb',
    area: 'frontend',
    rule: 'aria-required-children',
    targets: ['#nav-main', '#nav-breadcrumbs', '#nav-footer'],
    reason: "phpBB prosilver markup: navbar_header/navbar_footer <ul role=\"menubar\"> contain <li> items, not menuitems",
  },
  {
    platform: 'phpbb',
    area: 'frontend',
    rule: 'aria-required-parent',
    targets: [
      'a[title="Login"]',
      'a[rel="help"]',
      'a[data-ajax="true"]',
      'a[href="./ucp.php?mode=register"]',
      'a[href$="faq"]',
      'a[href$="delete_cookies"]',
      /^\.rightside\[data-skip-responsive="true"\]:nth-child\(\d\) > a\[role="menuitem"\]$/,
      /^\.responsive-search > a(\[[^\]]+\])*$/,
    ],
    reason: 'phpBB prosilver markup: <a role="menuitem"> inside <li> of the navbar menubars (navbar_header.html, navbar_footer.html)',
  },
  {
    platform: 'phpbb',
    area: 'frontend',
    rule: 'listitem',
    targets: [
      '#quick-links',
      /^li\[data-skip-responsive="true"\]:nth-child\(\d\)$/,
      /^\.rightside\[data-skip-responsive="true"\]:nth-child\(\d\)$/,
      /^\.breadcrumbs(\.wrapped)?\[itemscope=""\]$/,
      /^#nav-footer > \.(rightside:nth-child\(\d\)|breadcrumbs)$/,
      '.responsive-search',
    ],
    reason: 'phpBB prosilver markup: <li> inside the <ul role="menubar"> navbars (navbar_header.html, navbar_footer.html)',
  },
  {
    platform: 'phpbb',
    area: 'frontend',
    rule: 'link-name',
    targets: ['.dropdown-trigger', '.dropdown-trigger.dropdown-toggle[href="#"]'],
    reason: "phpBB prosilver markup and CSS: the Quick links / responsive menu toggle's only text is hidden at narrow widths (prosilver responsive.css)",
  },
];

export function applyBaseline(platform: PlatformName, area: 'frontend' | 'admin', violations: Result[]) {
  const baselined: { rule: string; target: string; reason: string }[] = [];
  const remaining: Result[] = [];
  for (const violation of violations) {
    const entries = A11Y_BASELINE.filter((e) => (e.platform === '*' || e.platform === platform || (Array.isArray(e.platform) && e.platform.includes(platform))) && e.area === area && e.rule === violation.id);
    const nodes = violation.nodes.filter((node) => {
      const target = node.target.join(' ');
      const entry = entries.find((e) => e.targets.some((t) => (typeof t === 'string' ? t === target : t.test(target))));
      if (entry) {
        baselined.push({ rule: violation.id, target, reason: entry.reason });
        return false;
      }
      return true;
    });
    if (nodes.length) remaining.push({ ...violation, nodes });
  }
  return { remaining, baselined };
}
