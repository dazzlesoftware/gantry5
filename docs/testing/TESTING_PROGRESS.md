# Testing programme – progress log

Persistent state of the test coverage programme (`GenesisFramework.txt`, continued by
`GenesisTests.txt`). Reload this file and `CHECKLIST.md` after a context break and continue
from **Next task**.

Related: `CHECKLIST.md` (stage checklist), `KNOWN_ISSUES.md`, `FEATURE_INVENTORY.md`,
`FEATURE_COVERAGE_MATRIX.md`, `GANTRY5_COMPARISON.md`, `HISTORICAL_REGRESSIONS.md`.

## Work streams

| Stream | State | Where |
| --- | --- | --- |
| Admin field tests | done (see below) | `tests/integration/Fields` |
| Particle output tests (engine + theme) | done: 69 engine particles (498 cases), 931 theme particles (output, markup, ids) | `tests/integration/Particles/Output` |
| Vitest (admin + frontend JS) | done: 1391 tests, 99.1 % lines / 94.1 % branches, 64 defects fixed | `tests/js`, `vitest.config.mjs`, CI `tests-js.yaml` |
| Docker CMS environments + Playwright | done: 369/369 (3 CMS x 3 browsers x 3 viewports), 54 visual baselines, 10 defects (9 fixed) | `docker/testing`, `tests/e2e`, `bin/e2e` |
| Admin controller integration tests (coverage gap) | done: ~230 tests, most admin classes 0 % → 90 %+ lines, ~30 defects fixed | `tests/integration/Admin`, `tests/integration/Component` |
| Upstream security fixes not ported since the fork | done: 5 upstream commits ported, 106 security tests | `tests/integration/Security`, `tests/php83/SecurityHardeningSourceTest.php` |
| Full pages of every theme preset (SCSS compiled) | done; all-theme run in progress | `tests/integration/Layouts` |
| Outlines, assignments, menus, compiled files | done | `tests/integration/Component/{Outline,Assignments,Menu,File}` |
| Static analysis | PHPStan level 1 clean (CI); level 2: 63 findings, mostly PHPDoc | `phpstan.neon.dist` |
| Asset references | done | `tests/php83/AssetReferencesTest.php` |
| Feature inventory, coverage matrix, Gantry 5 comparison, historical regressions | done (first pass) | `docs/testing/*.md` |

## Admin field tests (done)

`tests/integration/Fields` (integration suite):

- `FieldCatalogue` – every field type (68 templates) and its expected behaviour; 5 templates
  are listed as not being field types, with the reason (upstream stubs that never compiled,
  the input group base template, legacy `checkboxes.checkboxes`).
- `FieldDiscoveryTest` – fails for a field template without tests, for blueprints using a
  non-field template, and for shared or platform field templates (Joomla, WordPress, Grav,
  phpBB) that do not compile; platform templates may not call other platforms' code.
- `AdminFieldTest` – per field type (data provider over the catalogue): saved value round trip
  through what the admin save script posts (`Support/FormSubmission`, mirrors `main.js`), default
  values, escaping of markup in values and labels with the value kept intact, label and tooltip,
  translation of labels (also in `aria-label`), required fields (`required: true` and
  `validate.required`), `show_when`, outline override toggles (inherited values are not saved),
  accessible names and unique ids, rendering without value or default.
- `ValidationTest` – every `type_*`, `filter_*` and `validate_*` rule of
  `Genesis\Component\Config\Validation` (reflection guard), `BlueprintSchema` validate/filter,
  time-zone independence.
- `FieldPersistenceTest` – real Copyright particle: settings form → edit → post →
  `Settings::saveItem()` → YAML → reload in the form → frontend output; outline override saves
  only overridden fields and inherits the rest; empty save removes the file.

Results (PHP 8.3, `--filter "Fields"`): 725 tests pass, 12 skipped (field types without a blueprint
default of their own; the skip message says so).

### Defects found and fixed by the field tests

- `Validation::filter()` never used the type-specific filters (`filter_Input.number` method name):
  numbers stayed strings, arrays became "Array".
- `Validation`: `step` checks inverted (values on the step were invalid) for numbers, text length
  and array counts; dates/times compared with `gmdate()` (every time invalid outside UTC);
  `#rgb` colours rejected (`{3}?` is a lazy quantifier, not optional); `validate.json` rejected
  `0`, `[]`, `false`; `ctype_*()` called with ints (deprecated, checked character codes);
  `validate.pattern` and the week type failing with non-strings.
- Colour picker: an invalid saved colour crashed the settings page; the class printed "1".
- Required fields: the `*` marker read `validate.required`, the `required` attribute
  `field.required`; blueprints use `required: true`, so the marker never showed and toggles,
  radios, checkboxes and keys ignored `required: true`.
- Tooltip (`data-tip`) printed descriptions raw inside an attribute: a `"` broke the attribute.
- Unknown field types with child fields included a template that does not exist.
- Video picker icon class (`far far file-video`).
- `checkboxes.checkboxes` produced `name[f[]]` names and duplicate ids.
- Key and key/value inputs had no accessible name; settings tabs used `role="presentation"` on
  the tab links (now `tablist` > `tab` with `aria-selected`).
- Content item/term pickers: `aria-label` used the untranslated label.
- `TwigExtension::transFilter()` cached the translator in a static variable across
  `Genesis::restart()`.
- phpBB administration: `admin/templates` (loaded before the shared templates) held stale copies
  of the shared field templates, file picker, atoms page and base partial; synced, and
  `PhpbbAdminMirrorTest` now checks these copies and missing mirror files.
- Integration test sites moved from `tests/integration/.sites` to `tests/.sites`: concurrent runs
  crashed PHPUnit's test discovery while a site was being deleted.

## Defects found by the layout, outline, menu and static analysis tests

- Layouts and atoms were cached across `Genesis::restart()` (every outline after the first in a
  process used the first outline's layout); style presets likewise (`ThemeTrait::presets()`,
  which also failed for themes without `genesis/presets.yaml`).
- Offcanvas rows printed the offcanvas' own id and classes (duplicate `g-offcanvas` id).
- Pages failed without page settings; page attribute values were unescaped.
- The CSS compiler compiled into nothing when the target folder could not be created.
- Compiled YAML cache served stale data for files saved twice within a second (renamed outlines).
- Outline rename: empty title crash, wrong name in the error, collection kept the old id.
- 28 themes loaded `genesis-assets://css/animate.css` (404; the file is in the theme), two error
  outlines a nonexistent `demo.css`; dead Joomla 3 branches referenced a removed stylesheet.
- Shared `Framework\Assignments` called WordPress `apply_filters()`; `CssCompiler` called an
  undeclared `tryImport()`; `Collection::__set_state()` failed for subclasses with constructor
  arguments; menus listed items without a path under a null key (PHP 8.5).

## Coverage (PHP 8.4, Xdebug, integration suite without the per-theme group)

- `src/classes`: 16.8 % of statements (4071/24237). The generated icon tables
  (`Admin/Controller/Json/Icons/*`, 15 580 statements of data) are 64 % of all statements;
  without them 47.0 % (4071/8657). Main gaps: admin controllers (agent in progress), theme
  installer, positions, menu model. Well covered: `Validation` 94.9 %, `PathGuard` 93.1 %,
  `Layout` 80.4 % (lines).
- JavaScript (Vitest): 99.1 % lines, 94.1 % branches.

## Final baseline (2026-12-01)

| Run | Result |
| --- | --- |
| `php bin/test` (php83, php84, php85, integration, themes x PHP 8.3/8.4/8.5) | 15/15 PASS; themes 3696 tests in 49 themes per version; integration 1828-1833 tests (tests were added during the run) |
| `npm run test:js:coverage` | 1393 tests pass; 99.1 % lines, 94.1 % branches |
| `vendor/bin/phpstan analyse` (level 1) | no errors |
| `composer build-dev` + `PackageContentsTest` | packages built (8 min 44 s), 12/12 |
| `bin/e2e` (fresh Docker environments from the rebuilt packages) | 369/369 (Joomla, WordPress, Grav x Chromium, Firefox, WebKit x desktop, tablet, mobile) |

Reconciliation run after the last fixes (php83 + integration): 127 and 1833 tests on each of PHP 8.3, 8.4 and 8.5, all PASS (2 skipped: maintainer notes / CMS-only checks; 14 skipped with stated reasons; 2 incomplete on 8.4/8.5: Parsedown library deprecation).

## Second round (2026-12-01)

Fixed and tested: server-side validation of every admin save; JS/CSS context escaping of theme and
engine particle output (about 2,200 outputs, new `css_value`/`css_url`/`js_value` filters, guard
test); the admin JavaScript issues; missing particles in 21 presets; position keys with `_`;
restart state; the configuration stream; a Joomla 500 on every page (found by e2e: a platform
class without a method of the shared class it replaces, guarded by `PlatformClassReplacementTest`);
the WordPress Install/Export pages; the particle defaults page taking two minutes in Firefox
(found by e2e); compiled YAML cache files left open; and 16 bugs found by the coverage tests (Twig
`switch`/`markdown`, SCSS functions, Gettext, redirects sent as 500, download progress, menus,
outlines, folders, styles warnings, export temporary files).

| Run | Result |
| --- | --- |
| `php bin/test` (PHP 8.3/8.4/8.5) | 15/15 PASS per version: php83 128, php84 5, php85 7, integration 2351 (15 skipped; 2 incomplete on 8.4/8.5: Parsedown), themes 3805 tests in 49 themes. PHP 8.3 php83 was rerun after a scan raced with the e2e run (fixed: the scan skips `tests/e2e/artifacts`). |
| `npm run test:js:coverage` | 1409 tests; 99.1 % lines, 94.17 % branches |
| `vendor/bin/phpstan analyse` | no errors |
| `bin/e2e` (packages rebuilt) | 369/369 |
| PHP coverage (`src/classes`, PHP 8.4 + Xdebug, integration without the per-theme group) | **98.63 % lines** (24209/24545), 88.2 % methods; was 92.23 % at the start of the round |

PHP branch coverage: a whole-suite `--path-coverage` run is impractical with Xdebug on this machine
(12 of 2351 tests in 2.5 hours); it was stopped. Measured per class on their own tests:
ConfigFileFinder 88.1 %, ContentBlock 98.5 %, HtmlBlock 96.3 %, Folder 88.0 %, ThemeDetails 88.6 %.
The project-wide 90 % branch target is therefore not verified for PHP (JavaScript: 94.17 %).

## Third round (2026-12-02)

Done: branch coverage measured and raised; layout block widths (Format3); outline import/export
ported from Gantry 5; 137 shared theme particles moved to content providers; theme particles safe
with several instances; invalid preset values; frontend accessibility (baseline frontend entries
removed) and admin ARIA; Grav 2 / Admin2 support with a Grav 2 e2e environment; Parsedown 1.8,
updated lock files, PHPStan level 2; Firefox particle defaults page; pages unstyled while another
request compiles the stylesheet; inline Twig in markdown; WordPress deploy maintenance mode;
visual baselines per operating system.

| Run | Result |
| --- | --- |
| `php bin/test` (PHP 8.3/8.4/8.5) | 15/15 PASS per version: php83 133 (2 skipped), php84 5, php85 7, integration 2762 (16 skipped, no incomplete), themes 4288 tests in 49 themes |
| `npm run test:js:coverage` | 1443 tests; 99.1 % lines, 94.2 % branches |
| `vendor/bin/phpstan analyse` (level 2) | no errors |
| `bin/e2e` (Joomla, WordPress, Grav 1.7, Grav 2 x Chromium/Firefox/WebKit x 3 viewports: 492 tests) | 473 passed; 18 failures are the Grav 2 visual tests whose new baselines await review (branch `review/visual-baselines`); 1 test race fixed and re-verified (50/50) |
| PHP coverage (`tests/coverage-branches`) | branches 92.12 %, lines 98.80 % |

New visual baselines (72 Linux, 18 Windows Grav 2) are on `review/visual-baselines` for review;
they are not on develop.

## Fourth round (2026-12-02/03)

Done: the open items of `KNOWN_ISSUES.md`: admin accessibility (ARIA tabs, named links, contrast
on every admin page and WordPress colour scheme), legacy "Content Source: Joomla" particles shown
as content sources, Kovana menus per instance, server-side validation of whole layout and menu
saves, Joomla outline import and Grav Joomla-to-pages conversion, phpBB e2e environment
(127.0.0.1:18085), context escaping of admin templates. Found and fixed on the way: Joomla outline
export (HTTP 500 on Joomla 6), phpBB uploads (`$_FILES` disabled), PHP 8.5 `import@` blueprints,
Joomla override checkboxes and dark mode, the WordPress deploy script deleting `custom`, Grav
title contrast; the e2e accessibility scan ran during the admin fade-in; Playwright wrote missing
visual baselines.

| Run | Result |
| --- | --- |
| `php bin/test` (PHP 8.3/8.4/8.5), started before the 2026-12-03 fixes | 15/15 PASS: php83 138 (2 skipped), php84 5, php85 7, integration 2849 (16 skipped), themes 4473 tests in 49 themes |
| After the fixes (PHP 8.5, filtered) | Joomla 18, admin/header/platform 1214, import/upload/request 259, WordPress/phpBB 47: all pass; `RequestOverridesTest` added |
| `vendor/bin/phpstan analyse` (level 2) | no errors (2026-12-03) |
| `npx vitest run` (before the 2026-12-03 changes; admin JS unchanged since) | 98 files, 1448 tests |
| `bin/e2e`, all 5 platforms x 3 browsers x 3 viewports, run 1 | 605 passed, 25 failed: phpBB import (fixed), Joomla admin a11y (scan timing, fixed), 18 phpBB visual (no reviewed baselines), 1 Grav 2 WebKit flake |
| `bin/e2e`, run 2 (rebuilt packages) | 627 passed, 3 failed: Grav 1.7 admin title contrast (fixed; grav + grav2 admin a11y 12/12 after the fix). The phpBB visual tests compared against images run 1 had written: not a valid result (moved out, `updateSnapshots: 'none'`) |

## Fifth round (2026-12-03/04)

Done (`G:\GenesisTask.txt`): Particle Styles for all 48 themes (shared engine sections, theme
values, hidden Style Source), admin colour modes with semantic tokens following Joomla's Atum and
Grav 2's Admin2 (Grav's own dark mode switch removed), WCAG contrast of colour fields (translucent,
named, `hsl()`), WordPress colour schemes, phpBB (Argon) navigation, posting, member list and UCP
accessibility, Joomla import of menus, assignments and validated SQL, the Joomla REST 500, WordPress
widget duplication, legacy particle migrations, the PHP branch coverage audit (97.09 %), layout
blocks stacking on phones, menu dropdown, offcanvas and top-level menu contrast of every theme, and
the visual baselines. Found and fixed on the way: Joomla style titles ("tpl_argon - ..."), the
offcanvas close button on dark panels, "Override" labels without a Style Source, Argon's header
social icons (2.5:1, from the phone screenshots), e2e tests that depended on the browser order on
a shared site, and a source scan that read the build's ignored copy of `src`.

| Run | Result |
| --- | --- |
| `vendor/bin/phpstan analyse` | no errors (2026-12-04) |
| `php bin/test --php=8.5` after the Particle Styles merge | 5/5 PASS: php83 149 (2 skipped), php84 6, php85 7, integration 3266 (16 skipped), themes 4569 tests in 49 themes |
| `php bin/test --php=8.5` after the theme contrast merge | php83, php84, php85, themes (4698 tests, 50 themes) PASS; integration 1 failure while files were edited and a second PHPUnit run shared `tests/.sites/.cache`; rerun alone: 3266 PASS (16 skipped) |
| `npx vitest run tests/js` (clean worktree of `develop`) | 101 files, 1520 tests |
| `bin/e2e`, 5 platforms x 3 browsers x 3 viewports, packages from 9a81f8e3d | 984 + 94 passed; 186 missing baselines, 24 phone screenshots changed (blocks stack), 18 real failures: Joomla outline title in the tests (15), Joomla import per browser (2), WordPress login timeout in Firefox (1); fixed in 0fb476fe1, reruns pass |
| `bin/e2e -- --update-snapshots=changed`, packages from 303ee2e93 | 1206 read-only and 99 mutating passed, 0 failed; 192 new and 24 changed Windows baselines, reviewed (12271724f) |
| Social icons of 13 more themes (`ThemeSocialIconContrastTest`, fixture now empty), then `phpstan` and `php bin/test --php=8.5` on `develop` | phpstan no errors; 5/5 PASS: php83 149 (2 skipped with `GENESIS_NOTES_DIR`, 6 without the maintainer notes), php84 6, php85 7, integration 3266 (16 skipped), themes 4665 tests in 49 themes |
| `bin/e2e-linux-baselines` | 264 Linux baselines, the reviewed Windows set (ff1c88c6a) |
| Local sites (WAMP, packages from 9a81f8e3d) | Joomla 48 templates, WordPress 48 themes, Grav 48 themes, phpBB extension and Argon style deployed; all four return 200, no new errors in the CMS logs |

## Next task

The remaining items are in `KNOWN_ISSUES.md`.
