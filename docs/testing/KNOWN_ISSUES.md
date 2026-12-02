# Known issues

Issues found by the test programme that are not fixed yet, why, and how they are kept from growing.

## Shared theme particles and content providers

Shared theme particles use the content provider system (`content/query`,
`genesis.content.legacy()` / `articles()`; docs/architecture/content-providers.md). A particle saved
with the old "Content Source: Joomla" setting keeps showing Joomla articles until it is re-saved:
choose "Joomla: Articles" and its categories again before re-saving it. Category filter buttons and
the Pelagia Category List show the categories of the displayed items. `BlueprintFieldTypesTest`
fails for any shared blueprint with a platform field type.

## Markdown library deprecation on PHP 8.4+

`erusev/parsedown` 1.7 (used by `Genesis\Framework\Markdown\Parsedown`) declares an
implicitly nullable parameter, deprecated since PHP 8.4. Reported as *incomplete*
by `SharedClassesLoadTest` on PHP 8.4 and 8.5. Fix: update or replace the library.

## Test environments

- Joomla, WordPress and Grav run in Docker for the end-to-end tests (`docker/testing`,
  `bin/e2e`, ports bound to 127.0.0.1). phpBB has no test environment: its platform layer is
  compiled and checked in source (`tests/php83`, `php84`, `php85`) and exercised manually on the
  local WAMP site.
- The end-to-end tests cover Grav 1.7 and Grav 2.2 with Admin2 (`grav2`, 127.0.0.1:18084). On Grav 2
  the Genesis administration is a standalone page at `{admin2 route}/genesis`, opened from Admin2's
  sidebar through a single-use handoff (Admin2 cannot host it in its own pages).

## Server-side validation of settings

Settings are validated on the server when saved (`Genesis\Admin\Validator`, using
`BlueprintSchema::validate()`): particle defaults, page settings, styles, WordPress content
settings, and the layout, menu, position, particle and atom dialogs. The HTML constraints of the
blueprint fields (`required`, `pattern`, `min`, `max`, `step`, `minlength`, `maxlength`) and the
options of selects are enforced as in the browser; an invalid value gets HTTP 400 and nothing is
saved. Limits:

- Only posted values are checked; inherited values and fields an outline does not override are not.
  Keys that are not in the blueprint are accepted.
- Collection items are validated in their own item form, not again when the whole form posts them
  back as JSON; items of collections nested inside containers (Article Tabs' tab items) are not
  checked. Some stored preset items have values their fields reject (Swiper `ordering: asc`,
  `orderby: default`; Nuclide `buttontarget: _parent`; Pelagia `featured: 'no'`).
- Saving a whole layout or menu structure (`Layout::save`, `Menu::save`) does not re-validate the
  stored items; their settings are validated when each item's dialog is applied.
- Nectarion's `particles_2` preset has test filler text in the logo's maximum height:
  `tests/integration/Particles/fixtures/presets-with-invalid-settings.txt` (may only shrink).
- Text lengths are counted in bytes (`strlen`); no blueprint uses `minlength`/`maxlength` yet.
## Outline import and export

Outline export works on every platform; import works on WordPress, Grav and phpBB. Joomla has no
import (its outlines are template styles in the database): the Import page answers 403 there and
the Outlines page offers only Export. Imports from another platform bring the outlines without
their assignments, menu settings or positions. On Grav, the old Joomla-to-Grav page conversion
(`Importer::menus()`/`content()`) is not run by the Import page. The end-to-end tests do not cover
import and export yet.

## Admin JavaScript

The issues found by the JavaScript tests and the coverage pass are fixed (CHANGELOG). Not changed:
`main.js` and `particles/instancepicker/index.js` build the save URL from
`getAttribute('action') + suffix`, which gives "null..." for a form without an action (no current
form lacks one).

## Layout presets using particles their theme does not have (fixed)

The column presets of Calypso, Celestia and Lumina used a `horizontalmenu` particle and those of
Aetheria an `iconmenu` particle that the themes did not have ("Missing content"); Neon's
"3 Column - Right" had `pagecontent` instead of `system-content`. The particles were added with
their styles and demo defaults (horizontalmenu from Carmine, iconmenu from Elara).
**Guard:** `tests/integration/Layouts/ThemePageTest.php` with the now empty
`tests/integration/Layouts/fixtures/presets-with-missing-particles.txt`.

## Particles limited to one instance per page (fixed)

Ids are prefixed with the particle id; theme styles select a class through `:is(.class, #class)`
(same specificity as the former id selector); vertical-menu.js and Kovana's slidingmenu.init.js set
up every instance. Guard: `MultipleInstanceThemeParticlesTest`, empty `SINGLE_INSTANCE_IDS`. Kovana
menus on one page still open together (`body.show-menu`).

## Found by the end-to-end tests, not fixed yet

- Joomla's REST endpoint `POST /api/index.php/v1/menus/site/items` returns 500 even with the Genesis
  plugin disabled (Joomla issue; provisioning uses the Menu table).
- Accessibility baseline (`tests/e2e/support/a11y-baseline.ts`): the frontend entries are fixed
  (social link names, Content Tabs roles, Swiper bullet labels, Argon colour contrast;
  `ThemePageTest::testArgonTextColoursMeetContrast`). The administration keeps colour contrast and
  accessible-name/visible-text entries (baselined rule-wide); the modal tab links still combine
  `role="presentation"` and `role="tab"`.

## Platform composer.lock files are not current

`composer validate` reports "The lock file is not up to date with the latest changes in
composer.json" for every platform package (also in the committed versions). Updating the platform
dependencies is a separate decision (`composer update` per platform, then test).
- Visual baselines were made on Windows (Playwright 1.65.1); the scheduled Linux workflow
  (`.github/workflows/tests-e2e.yaml`) needs reviewed Linux baselines before its visual checks pass.

## Escaping by context in theme templates

Theme and engine particle templates escape values for the context they are printed in:
`|e('js')` inside JS strings, `|js_value` for bare JS values (plus `|e('html_attr')` inside `on*`
attributes), `|css_value` for CSS values and `|css_url` inside `url()`.
`tests/integration/Particles/TemplateCodeContextEscapingTest.php` enforces this for all theme
templates and `engines/*/genesis-core/particles`. Remaining exceptions
(`tests/integration/Particles/fixtures/unescaped-code-context-output.txt`, may only shrink) are code
fields printed raw by design: the Google Map styles JSON (a non-executed `application/json` block,
`</` escaped) and the Krypton Chartist labels and series (JS array literals).

Not covered: non-particle templates (Grav modular showcase, admin form templates) and `data-*`
attributes read by scripts, which are HTML-attribute escaped. `css_value` drops values it does not
recognise, including quoted font names (none are printed into CSS today). Link fields accept
`javascript:` URLs by policy (decided 2026-12-01: escaped in the attribute, same trust as raw HTML
fields: administrators).

## Other particle findings (fixed)

The Swiper Carousel description is a div styled by every h2 rule (`div:where(.g-swipercarousel-item-desc)`
extends h2, `genesis-core/mixins/_heading-styles.scss`); Content Carousel Pro implements `fullwidth`;
theme search particles render `Platform::searchForm()` (`ThemeSearchParticleTest`,
`PlatformIsolationTest`). Layout preset select values must be options of their fields
(`ThemeSettingsValidationTest`, guard: the empty `presets-with-invalid-settings.txt`).

## Found by the coverage tests, not fixed

- PHP branch coverage is 92.12 % (`tests/coverage-branches`, 2026-12-02); 419 of the uncovered
  branches are PHP 8.4 frameless-call fallbacks (unqualified `in_array`, `implode`, ... in
  namespaced code) that no test can reach.
- Styles `formfield()` builds a doubled route prefix (`styles.styles.…`; cosmetic).
- `getAllParticleInstances()` / `getParticleInstances()` throw when one outline's preset is missing,
  while the other `getOutlinesWith*` methods skip it.
- The markdown tests are incomplete on PHP 8.4+ when run alone (Parsedown deprecation, see above);
  in a full run `SharedClassesLoadTest` loads the library first and they run.
