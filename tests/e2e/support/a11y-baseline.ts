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
  {
    platform: ['grav', 'grav2'],
    area: 'admin',
    rule: 'color-contrast',
    targets: [/.*/],
    reason: "Genesis admin colour scheme (navigation, buttons, hints): many nodes, baselined rule-wide for the admin",
  },
  {
    platform: ['grav', 'grav2'],
    area: 'admin',
    rule: 'label-content-name-mismatch',
    targets: [/.*/],
    reason: "Genesis admin icon buttons whose aria-label does not contain the visible text: baselined rule-wide for the admin",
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
    rule: 'label-content-name-mismatch',
    targets: [/.*/],
    reason: "Genesis admin icon buttons whose aria-label does not contain the visible text: baselined rule-wide for the admin",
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
    rule: 'label-content-name-mismatch',
    targets: [/.*/],
    reason: "Genesis admin icon buttons whose aria-label does not contain the visible text: baselined rule-wide for the admin",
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
