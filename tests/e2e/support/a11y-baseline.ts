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
  platform: PlatformName | '*';
  area: 'frontend' | 'admin';
  rule: string;
  targets: (string | RegExp)[];
  reason: string;
}

// Initial baseline recorded on 2026-12-01 from the first full run (27 projects; scans of the home page,
// one content page and the Genesis admin layout manager). None of these comes from the test environments.
export const A11Y_BASELINE: BaselineEntry[] = [
  {
    platform: 'grav',
    area: 'admin',
    rule: 'aria-allowed-attr',
    targets: ['.g-footer-actions > .float-end > div[data-g-popover=""][role="presentation"][aria-haspopup="true"]',
      '.main-block > .float-end > div[data-g-popover=""][role="presentation"][aria-haspopup="true"]'],
    reason: "Genesis admin: aria-haspopup on a role=presentation popover trigger",
  },
  {
    platform: 'grav',
    area: 'admin',
    rule: 'aria-required-parent',
    targets: [/^#selectize-id-[a-z0-9]+-default$/],
    reason: "Genesis admin: selectize outline selector items (role=treeitem) without a tree parent",
  },
  {
    platform: 'grav',
    area: 'admin',
    rule: 'color-contrast',
    targets: [/.*/],
    reason: "Genesis admin colour scheme (navigation, buttons, hints): many nodes, baselined rule-wide for the admin",
  },
  {
    platform: 'grav',
    area: 'admin',
    rule: 'label',
    targets: ['input[type="text"]'],
    reason: "Genesis admin: selectize search input without a label",
  },
  {
    platform: 'grav',
    area: 'admin',
    rule: 'label-content-name-mismatch',
    targets: [/.*/],
    reason: "Genesis admin icon buttons whose aria-label does not contain the visible text: baselined rule-wide for the admin",
  },
  {
    platform: 'grav',
    area: 'admin',
    rule: 'list',
    targets: ['.genesis-content.clearfix > ul'],
    reason: "Genesis admin header: <ul> with non-<li> children",
  },
  {
    platform: 'grav',
    area: 'frontend',
    rule: 'link-name',
    targets: [/^#logo-\d+-particle > \.g-logo\.g-logo-argon\[href=/,
      'a[rel="noopener noreferrer"][href="#"][target="_blank"]:nth-child(1)',
      'a[rel="noopener noreferrer"][href="#"][target="_blank"]:nth-child(2)',
      'a[rel="noopener noreferrer"][href="#"][target="_blank"]:nth-child(3)'],
    reason: "Genesis social particle (Argon default config: icon-only links without title/text) and logo particle (renders title=\"\" aria-label=\"\" when the logo text is empty) - Genesis defect, see report",
  },
  {
    platform: 'joomla',
    area: 'admin',
    rule: 'aria-allowed-attr',
    targets: ['.g-footer-actions > .float-end > .button[data-g-popover=""][aria-haspopup="true"]',
      '.main-block > .float-end > .button[data-g-popover=""][aria-haspopup="true"]'],
    reason: "Genesis admin: aria-haspopup on a role=presentation popover trigger",
  },
  {
    platform: 'joomla',
    area: 'admin',
    rule: 'aria-required-parent',
    targets: [/^#selectize-id-[a-z0-9]+-default$/],
    reason: "Genesis admin: selectize outline selector items (role=treeitem) without a tree parent",
  },
  {
    platform: 'joomla',
    area: 'admin',
    rule: 'color-contrast',
    targets: [/.*/],
    reason: "Genesis admin colour scheme (navigation, buttons, hints): many nodes, baselined rule-wide for the admin",
  },
  {
    platform: 'joomla',
    area: 'admin',
    rule: 'label',
    targets: ['input[type="text"]'],
    reason: "Genesis admin: selectize search input without a label",
  },
  {
    platform: 'joomla',
    area: 'admin',
    rule: 'label-content-name-mismatch',
    targets: [/.*/],
    reason: "Genesis admin icon buttons whose aria-label does not contain the visible text: baselined rule-wide for the admin",
  },
  {
    platform: 'joomla',
    area: 'admin',
    rule: 'list',
    targets: ['.genesis-content.clearfix > ul'],
    reason: "Genesis admin header: <ul> with non-<li> children",
  },
  {
    platform: 'joomla',
    area: 'frontend',
    rule: 'color-contrast',
    targets: ['.blog-item:nth-child(2) > .item-content > dl > .category-name > a',
      '.blog-items:nth-child(3) > .blog-item:nth-child(1) > .item-content > dl > .category-name > a',
      '.category-name > a',
      '.items-leading > .blog-item > .item-content > dl > .category-name > a',
      'h2 > a[href$="article-one"]',
      'h2 > a[href$="article-three"]',
      'h2 > a[href$="article-two"]'],
    reason: "Argon theme colour palette (link/meta/label colours below 4.5:1) and CMS core markup styled by Argon",
  },
  {
    platform: 'joomla',
    area: 'frontend',
    rule: 'link-name',
    targets: [/^#logo-\d+-particle > \.g-logo\.g-logo-argon\[href=/,
      'a[rel="noopener noreferrer"][href="#"][target="_blank"]:nth-child(1)',
      'a[rel="noopener noreferrer"][href="#"][target="_blank"]:nth-child(2)',
      'a[rel="noopener noreferrer"][href="#"][target="_blank"]:nth-child(3)'],
    reason: "Genesis social particle (Argon default config: icon-only links without title/text) and logo particle (renders title=\"\" aria-label=\"\" when the logo text is empty) - Genesis defect, see report",
  },
  {
    platform: 'wordpress',
    area: 'admin',
    rule: 'aria-allowed-attr',
    targets: ['.g-footer-actions > .float-end > div[data-g-popover=""][role="presentation"][aria-haspopup="true"]',
      '.main-block > .float-end > div[data-g-popover=""][role="presentation"][aria-haspopup="true"]'],
    reason: "Genesis admin: aria-haspopup on a role=presentation popover trigger",
  },
  {
    platform: 'wordpress',
    area: 'admin',
    rule: 'aria-required-parent',
    targets: [/^#selectize-id-[a-z0-9]+-default$/],
    reason: "Genesis admin: selectize outline selector items (role=treeitem) without a tree parent",
  },
  {
    platform: 'wordpress',
    area: 'admin',
    rule: 'color-contrast',
    targets: [/.*/],
    reason: "Genesis admin colour scheme (navigation, buttons, hints): many nodes, baselined rule-wide for the admin",
  },
  {
    platform: 'wordpress',
    area: 'admin',
    rule: 'label',
    targets: ['input[type="text"]'],
    reason: "Genesis admin: selectize search input without a label",
  },
  {
    platform: 'wordpress',
    area: 'admin',
    rule: 'label-content-name-mismatch',
    targets: [/.*/],
    reason: "Genesis admin icon buttons whose aria-label does not contain the visible text: baselined rule-wide for the admin",
  },
  {
    platform: 'wordpress',
    area: 'admin',
    rule: 'list',
    targets: ['.genesis-content.clearfix > ul'],
    reason: "Genesis admin header: <ul> with non-<li> children",
  },
  {
    platform: 'wordpress',
    area: 'frontend',
    rule: 'aria-required-children',
    targets: ['.g-contenttabs-tab-wrapper-container'],
    reason: "Argon contenttabs particle: role=tablist on <ul> whose children are <li> wrappers, not tabs",
  },
  {
    platform: 'wordpress',
    area: 'frontend',
    rule: 'aria-required-parent',
    targets: ['.g-contenttabs-tab-wrapper:nth-child(2) > .g-contenttabs-tab-wrapper-head > .g-contenttabs-tab[role="tab"]',
      '.ui-tabs-active > .g-contenttabs-tab-wrapper-head > .g-contenttabs-tab[role="tab"]'],
    reason: "Argon contenttabs particle: role=tab links nested inside <li> wrappers",
  },
  {
    platform: 'wordpress',
    area: 'frontend',
    rule: 'button-name',
    targets: ['.swiper-pagination-bullet-active',
      '.swiper-pagination-bullet:nth-child(2)'],
    reason: "Swiper pagination bullets rendered without an accessible name (Argon home slideshow)",
  },
  {
    platform: 'wordpress',
    area: 'frontend',
    rule: 'color-contrast',
    targets: ['.cat-item > a',
      '.col-12.col > a',
      '.col-md-6.col-12:nth-child(1) > p > a:nth-child(2)',
      '.col-md-6.col-12:nth-child(1) > p > a:nth-child(3)',
      '.col-md-6.col-12:nth-child(2) > p > a:nth-child(2)',
      '.col-md-6.col-12:nth-child(2) > p > a:nth-child(3)',
      '.date',
      '.g-contenttabs-tab-wrapper:nth-child(2) > .g-contenttabs-tab-wrapper-head > .g-contenttabs-tab[role="tab"] > .g-contenttabs-tab-title',
      '.image-position-left > .col-md-6.col-12:nth-child(2) > .cube-content-wrapper > .item-label',
      '.single-cat',
      '.ui-tabs-active > .g-contenttabs-tab-wrapper-head > .g-contenttabs-tab[role="tab"] > .g-contenttabs-tab-title',
      '.wp-block-archives-list > li > a',
      'a[href$="dazzlesoftware.org"]',
      'li:nth-child(1) > .wp-block-latest-posts__post-title',
      'li:nth-child(2) > .wp-block-latest-posts__post-title',
      'li:nth-child(3) > .wp-block-latest-posts__post-title',
      'p > a[href$="codex.dazzlecms.org"]'],
    reason: "Argon theme colour palette (link/meta/label colours below 4.5:1) and CMS core markup styled by Argon",
  },
  {
    platform: 'wordpress',
    area: 'frontend',
    rule: 'link-name',
    // Logo particle ids are generated per install for some outlines: match any id.
    targets: [/^#logo-\d+-particle > \.g-logo\.g-logo-argon\[href=/,
      'a[rel="noopener noreferrer"][href="#"][target="_blank"]:nth-child(1)',
      'a[rel="noopener noreferrer"][href="#"][target="_blank"]:nth-child(2)',
      'a[rel="noopener noreferrer"][href="#"][target="_blank"]:nth-child(3)',
      'a[rel="noopener noreferrer"][target="_blank"][href="#"]:nth-child(1)',
      'a[rel="noopener noreferrer"][target="_blank"][href="#"]:nth-child(2)',
      'a[rel="noopener noreferrer"][target="_blank"][href="#"]:nth-child(3)'],
    reason: "Genesis social particle (Argon default config: icon-only links without title/text) and logo particle (renders title=\"\" aria-label=\"\" when the logo text is empty) - Genesis defect, see report",
  },
  {
    platform: 'wordpress',
    area: 'frontend',
    rule: 'listitem',
    targets: ['.g-contenttabs-tab-wrapper-container > .g-contenttabs-tab-wrapper:nth-child(2)',
      '.ui-tabs-active'],
    reason: "Argon contenttabs particle: <li> inside a <ul role=tablist>",
  },
];

export function applyBaseline(platform: PlatformName, area: 'frontend' | 'admin', violations: Result[]) {
  const baselined: { rule: string; target: string; reason: string }[] = [];
  const remaining: Result[] = [];
  for (const violation of violations) {
    const entries = A11Y_BASELINE.filter((e) => (e.platform === '*' || e.platform === platform) && e.area === area && e.rule === violation.id);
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
