# Genesis Pulse: implementation checklist

Persistent status of the Pulse base theme (branch `feature/genesis-pulse`). Update this file with the work; it is
the source of truth for what is done, verified, or blocked. Legend: `[x]` done and verified, `[~]` done, verification
pending or partial, `[ ]` not done, `[!]` blocked (reason given).

## 1. Framework review

- [x] Git history, Argon (reference theme), Genesis Core engine, Bootstrap 5.3 integration, theme streams and
      inheritance, particles, Layout Manager format 3, Styles blueprints, Particle Styles, content providers, Joomla
      platform classes, builder, PHPUnit and Playwright suites reviewed.
- [x] No Nucleus grid: Bootstrap rows/columns from Genesis Core only (architecture test).

## 2. Bootstrap foundation

- [x] Grid, utilities, CSS variables (`--bs-*` mapped from Pulse tokens), colour modes (`data-bs-theme`).
- [x] Bootstrap components Genesis Core does not compile (card, accordion, breadcrumb, pagination, badge, alert,
      progress, list group, toasts, modal, tooltip, popover, spinners, placeholders): `pulse/styles/_bootstrap-components.scss`.
- [x] Offcanvas (sidebar), dropdowns, tooltips, popovers, modals, toasts, forms, tabs, pagination, breadcrumbs,
      tables, progress, alerts: styled through Bootstrap variables (`scss/pulse/styles/_bootstrap.scss`).
- [x] Icons: Genesis' Font Awesome.

## 3. App shell

- [x] Regions: header, left sidebar, main, right sidebar, content header/footer positions, footer, overlay, toasts.
- [x] Layout presets: default, home (Joomla articles: featured, latest, most viewed), full width, left, right, both sidebars, centred, dashboard, focused, authentication,
      error, offline, body only; editable in the Layout Manager; disabled sidebars take no space (CSS `:has()` and
      `.pulse-col-*`, E2E check).
- [x] Sticky header: toggle, logo, search, actions, notifications container, appearance, account (login/register
      or avatar menu).
- [x] Left sidebar: groups, icons, active item, nested items, headings, separators, scrolling, expanded and
      icon-only modes, offcanvas below lg, persisted state.
- [x] Joomla menus and com_users only (no custom authentication).

## 4. Appearance and Styles

- [x] Dark, light, auto; persisted in `localStorage`, applied before first paint; OS changes followed in auto.
- [x] Style sections: appearance, accent, dark, light, font, typography, shape, header, sidebar, content, footer,
      offcanvas, buttons, navigation, menu, breakpoints. No hard-coded colours in components (tokens only;
      overlays on images use fixed black/white scrims by design).
- [x] Particle Styles: core particles generated from Pulse's accent; theme sections for Media Grid, Media Carousel,
      Category Cards, Profile Cards (test extended to accept theme-owned sections).

## 5. Components and particles

- [x] Cards (vertical, horizontal, overlay, compact, profile, category, stat), grids, carousels, avatars, status,
      badges, duration, action menus, search and filters, chips, tabs, buttons, breadcrumbs, pagination, forms,
      tables, progress, empty states, skeletons, alerts, toasts, modals, dropdowns, tooltips; ratios 16:9, 9:16,
      4:3, 1:1 (+3:4, 4:5).
- [x] Particles: sidebartoggle, searchbar, actionbuttons, notifications, appearance, accountmenu (com_users on Joomla),
      sidebarnav, sectionheader, mediagrid, mediacarousel, mediafeatured, categorycards, profilecards, categorynav,
      emptystate, statcards, footerlinks, componentshowcase (demo).
- [x] Manual items and Genesis content sources (Joomla articles); no video data source.
- [x] Video: Featured Media plays an item's video file (muted, controls, optional autoplay); cards preview their
      video on hover or keyboard focus; both off with reduced motion or data saving (E2E: all three engines).

## 6. Joomla

- [x] Template package: manifest (positions, folders), language, installer script, outlines, sample menu.
- [x] Articles, featured, category blog/list, login, registration, reset, profile, Smart Search, contacts,
      messages, pagination, tags, error and offline pages: CSS on Joomla 5 markup; no PHP overrides needed.
- [~] ACL and multilingual: inherited from Joomla menus/modules; not covered by a dedicated E2E test.
- [x] Joomla code isolated in `themes/pulse/joomla`; shared particles platform-neutral.

## 7. Demonstration

- [x] Demo presets (home, browse, watch, channel, dashboard, states, components), sample menu; production presets
      free of placeholders.
- [x] Demo media: original SVG avatars, banners, categories; JPEG thumbnails and silent H.264 MP4 loops (~3 MB)
      drawn procedurally and recorded in headless Chromium (`bin/builder/pulse/generate-demo-media.mjs`).

## 8. Quality

- [x] SCSS compiles (`pulse.scss`, `pulse-joomla.scss`).
- [x] PHPUnit unit suite passes.
- [~] PHPUnit integration: theme-related tests (see section 10 for the run).
- [x] Particle Styles generator `--check`, JavaScript inventory (`npm run audit-js`).
- [x] Build `php bin/build joomla-dev`.
- [x] Playwright E2E (`specs/pulse.spec.ts`), Chromium, Firefox, WebKit: see section 10.

## 9. Documentation

- [x] `docs/themes/pulse/README.md`: architecture, installation, configuration, regions, presets, style variables,
      particles, Particle Styles, components, Joomla integration, responsive, accessibility, JavaScript, testing,
      demo content, future integration, known limitations.
- [x] This checklist.
- [x] CHANGELOG entry.

## 10. Verification log

| Date | Check | Result |
| --- | --- | --- |
| 2026-12-04 | `php tests/phpunit.phar -c phpunit.xml.dist` | 162 tests OK (2 skipped). |
| 2026-12-04 | SCSS compile of `pulse.scss`, `pulse-joomla.scss` (modern scssphp) | OK. |
| 2026-12-04 | `generate-theme-particle-styles.php --check`, `npm run audit-js` | OK. |
| 2026-12-04 | PHPUnit `--group theme-particles --filter '"pulse/'` (escaping probes, preset render and save) | 81 tests OK. |
| 2026-12-04 | PHPUnit ParticleStyles, TemplateCodeContextEscaping, GenesisCoreArchitecture | 16 tests OK. |
| 2026-12-04 | E2E run 1 (Chromium, 3 viewports) | 40 passed / 119 failed: SEF-mangled URLs (`html_attr` escaping), read-only `window.bootstrap`; both fixed. |
| 2026-12-04 | E2E run 2 | 94 passed / 63 failed: offcanvas close button (no `.offcanvas` class), double-escaped logout URL, secondary badge contrast, modal `aria-hidden`, login link target size, missing screenshot baselines; fixed except baselines. |
| 2026-12-04 | E2E run 3 | 112 passed / 64 failed: media particles rendered no items (resolved in an included template whose variables never reached the particle; now resolved in each particle; the carousel test no longer skips silently), sign-out landed on the login page (now returns home), legacy Genesis Core alert colours (import removed). |
| 2026-12-04 | E2E runs 4-9 | Bootstrap components missing from Genesis Core (breadcrumb, pagination, modal ...) compiled by Pulse; modal test waits for `shown.bs.modal`; sign-in test on desktop projects only (concurrent logins of one account made Joomla reject a form token); article hit counts hidden in the home preset screenshot; `<video>` masked. |
| 2026-12-04 | E2E Chromium (desktop, tablet, mobile), baselines reviewed | **173 passed, 0 failed**, 37 skipped (viewport-specific tests). |
| 2026-12-04 | E2E Firefox + WebKit | Fixed: skip-link test focuses the link directly in WebKit (Playwright's WebKit skips links on Tab, like Safari's default); offcanvas axe scan limited to the open panel (a whole-page scan crashed Firefox's content process on the demo home); sign-in test tagged `@mutating` (serial phase). |
| 2026-12-04 | **Final: E2E Chromium, Firefox, WebKit × desktop, tablet, mobile** | **400 passed + sign-in 3/3 passed serially; 0 failed** (229 viewport/browser-specific skips; screenshots on Chromium). Video playback (H.264) verified in all three engines. |
| 2026-12-04 | Installed on a local Joomla 6.2 site (WAMP, localhost) with the CLI installer | Renders; styles compiled. |
| 2026-12-04 | WordPress, Grav, phpBB: `specs/pulse-platforms.spec.ts` run 1 (WordPress, Grav 1.7, Grav 2, phpBB × 3 browsers × 3 viewports) | 292 passed / 80 failed: the WordPress head script was added after wp_head (now `shell-head.html.twig` from `page_head`), sign-out links escaped twice (`&amp;` from `wp_logout_url()` / `append_sid()`), positive `tabindex` in prosilver and comment forms ahead of the skip link, phpBB group colours in dark mode, `.lastsubject` target size, Grav sign-in in WebKit (test). |
| 2026-12-04 | run 2 | 361 passed / 11 failed: phpBB position particles printed a PHP deprecation (empty positions file name; fixed in `Position::load()`), WordPress speculation-rules prefetch refused by WebKit over HTTP (allowed in the test), WordPress dashboard page error in Firefox after sign-in (test signs in back to the site). |
| 2026-12-04 | **Final: `pulse-platforms.spec.ts`** | **372 passed, 0 failed** (24 viewport-specific skips). Joomla `pulse.spec.ts` (Chromium) after the shared shell changes: 173 passed, 0 failed. |
| 2026-12-05 | After Grav's search without SimpleSearch, the importer check and the search bar fix: `pulse-platforms.spec.ts` | **372 passed, 0 failed**. Joomla `pulse.spec.ts` on Firefox and WebKit: 227 passed / 1 failed (a `networkidle` timeout in Firefox), then Firefox again: 114 passed, 0 failed. |

## 11. Blockers and follow-ups

- Resolved: the full integration suite exhausted 1 GB of memory in one process. Cause: without OPcache, PHP keeps the
  strings of every included file until the process ends, and the suite includes thousands of compiled configuration,
  blueprint and Twig files of every theme (10 themes of ThemeSettingsValidationTest: 114 MB without OPcache, 35 MB
  with). `bin/test` now passes `-d opcache.enable_cli=1` (tests/README.md).
- Core particles in dark mode (light surfaces): see README, *Known limitations*.
- WordPress/Grav/phpBB variants: done (see README, *Other platforms*). Grav and phpBB have no content provider, and Grav's
  header search needs the SimpleSearch plugin (not in the e2e images; without it the Search Bar is hidden).
- Resolved: "Genesis particle migration: Only Bootstrap layout format 3 is supported." in `C:/wamp64/logs/php_error.log`
  came from the PHPUnit import tests, not from the site. CLI PHP shares WAMP's `php.ini`, so the tests log there; their
  archives held `version: 2` layouts (and format 3 layouts without `layout:`), which `ParticleMigrator::migrateOutlines`
  could not load after the import. The fixtures in `JoomlaImportTest` and `Support/OutlineSite.php` are now format 3;
  the import tests write nothing to the log. Reinstalling Pulse and loading every Pulse style on the local site logs
  nothing.
- Done (engine): the importers refuse an archive whose layouts are not format 3 (`OutlineArchive::assertLayoutFormat()`).
- Local site outlines saved from an earlier demo preset keep that preset's content: refresh them from the preset
  (Layout Manager > load preset) after updating the demo media.
