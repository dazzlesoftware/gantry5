# Known issues

Issues found by the test programme that are not fixed yet, why, and how they are kept from growing.

## Shared theme particles use Joomla-only fields

**137 theme particle blueprints** in `themes/<theme>/common/particles` use the
`joomla.categories` field (Joomla article categories). `common` ships to every
platform, so on WordPress and Grav these settings show as an unknown field, and
their templates have Joomla-only content branches.

- **Fix:** move these particles to the content provider system (`content/source`,
  see `docs/architecture/content-providers.md`), as done for the shared engine
  particles. This changes dozens of particles in many themes, so it is a separate task.
- **Guard:** `tests/integration/Blueprints/BlueprintFieldTypesTest.php` fails for any
  *new* shared blueprint with a platform field type, and when one of the listed
  blueprints is fixed (remove it from
  `tests/integration/Blueprints/fixtures/shared-blueprints-with-joomla-fields.txt`).

## Markdown library deprecation on PHP 8.4+

`erusev/parsedown` 1.7 (used by `Genesis\Framework\Markdown\Parsedown`) declares an
implicitly nullable parameter, deprecated since PHP 8.4. Reported as *incomplete*
by `SharedClassesLoadTest` on PHP 8.4 and 8.5. Fix: update or replace the library.

## Page settings without an admin form

The administration loads the Lucide, Tabler and Font Awesome icon fonts according to
`page.lucide.enable`, `page.tabler.enable` and `page.fontawesome.version`, but no
blueprint defines these settings, so they can only be changed by editing the outline
YAML. (Reading them no longer fails on pages without an outline.)

## Test environments

- **Docker Desktop is not running** on the development workstation, so the isolated
  Joomla, WordPress and Grav containers (spec §22) cannot be started yet.
- Platform layers (`src/platforms/<platform>`) need their CMS to run. Until the
  containers exist they are compiled and checked in source (`tests/php83`, `php84`,
  `php85`) and exercised manually on the local WAMP sites.

## Settings are validated in the browser only

The administration saves particle, style and page settings without server-side validation
(`// TODO: validate` in the `Layout`, `Settings` and `Page` controllers). Required fields,
patterns and number ranges are enforced by the browser (HTML attributes, checked by the save
script). `Genesis\Component\Config\Validation` and `BlueprintSchema::validate()` work and are
tested (`tests/integration/Fields/ValidationTest.php`) but are not called on save.

## Legacy field type `checkboxes.checkboxes`

Several checkboxes share one name (`name[]`); the admin save script keeps one value per name
and posts checkboxes as 0/1, so this field cannot be saved. No blueprint uses it
(`FieldDiscoveryTest` fails if one does); use `input.multicheckbox`.

## Outline import and export

The Import page cannot work today: the WordPress `Importer` has no `all()` or folder
constructor and Joomla has no `Importer`. Upstream's WordPress outline export/import feature
(Gantry 5 `acf718a85`, `OutlineArchive`) was not ported; only its security hardening was.

## Remaining remote resources

`HtmlDocument` still offers MooTools from cdnjs (framework atom), and `Changelog.php` reads the
changelog from raw.githubusercontent.com.

## Admin JavaScript found by the JavaScript tests, not fixed yet

Low impact, documented in the Vitest report: wrapper comparisons in `ui/drag.drop.js`,
`main.js` popovers and `menu/menumanager.js` (`dom()` returns a new wrapper per call);
`utils/draggable-group.js` default selector `':scope > *'`; assignment labels of disabled
items; offcanvas togglers with an empty mobile menu; cookie domain including the port; the
fonts picker dropping "local-fonts" on category change; a Div serialised with `subtype: false`;
`ui/togglers.js` not reverting `aria-checked` after a refused request; the colour picker using
`.style()`/`.position()` without importing them.

## Layout presets using particles their theme does not have (fixed)

The column presets of Calypso, Celestia and Lumina used a `horizontalmenu` particle and those of
Aetheria an `iconmenu` particle that the themes did not have ("Missing content"); Neon's
"3 Column - Right" had `pagecontent` instead of `system-content`. The particles were added with
their styles and demo defaults (horizontalmenu from Carmine, iconmenu from Elara).
**Guard:** `tests/integration/Layouts/ThemePageTest.php` with the now empty
`tests/integration/Layouts/fixtures/presets-with-missing-particles.txt`.

## Admin JavaScript: latent issues seen by the coverage pass

`utils/request.js` fetches "undefined" for a form without `action`; `ajaxify-links` writes
"[object Object]" for a success response without `html`; `dropdown-edit` would send an empty
rename for an edit-end event without detail; duplicating a collection item without data throws
(`JSON.parse(undefined)`); `layoutmanager.clear()` tests `obj.hasInheritance` without calling it.
Not reachable from the current UI flows; recorded for follow-up.

## Particles limited to one instance per page

Some theme particles keep fixed ids because their theme SCSS or script selects them by id
(`SINGLE_INSTANCE_IDS` in `tests/integration/Particles/ThemeParticleMarkupTest.php`, with the
reason for each): `#lists` (6 themes), Carmine `#feature-block`, Mosaic `#testimonials`,
`#strips`/`#strips-scroll`, `#slideshow`/`#slideshow2`, `ml-menu` (vertical-menu.js), Kovana
`open-button`/`close-button`. Two of these particles on one page share ids.

## Found by the end-to-end tests, not fixed yet

- A newly created outline card has no Duplicate button until the page is reloaded (`outlines` is a
  container factory).
- Joomla's REST endpoint `POST /api/index.php/v1/menus/site/items` returns 500 even with the Genesis
  plugin disabled (Joomla issue; provisioning uses the Menu table).
- Accessibility baseline (`tests/e2e/support/a11y-baseline.ts`): Argon's icon-only social links have
  no accessible name, the content tabs markup and Swiper bullets have ARIA issues, some theme colours
  fail contrast, and the administration has ARIA, contrast and label/name issues. The logo entries
  are fixed (logo link name) and can be removed after the next end-to-end run.
- An intermittent WordPress/Firefox timeout on the particle defaults page (one run of three).

## Platform composer.lock files are not current

`composer validate` reports "The lock file is not up to date with the latest changes in
composer.json" for every platform package (also in the committed versions). Updating the platform
dependencies is a separate decision (`composer update` per platform, then test).
- Visual baselines were made on Windows (Playwright 1.65.1); the scheduled Linux workflow
  (`.github/workflows/tests-e2e.yaml`) needs reviewed Linux baselines before its visual checks pass.

## Escaping by context in theme templates

490 uses of theme particle fields inside `<script>` or `<style>` are HTML-escaped instead of
escaped for JavaScript/CSS (`|e('js')`, `|e('css')` or number casts). No breakout was found
(`tests/integration/Particles/ThemeParticleOutputTest.php`), but the context is wrong; fixing it is
template by template. Link fields accept `javascript:` URLs by policy (decided 2026-12-01:
escaped in the attribute, same trust as raw HTML fields: administrators), and CSS values may add declarations inside `style`.

## Other particle findings not fixed

Swiper Carousel puts the description inside an `<h2>` (theme styles target it); the Content
Carousel Pro `fullwidth` option is unused; theme `search` particles branch on
`genesis.platform.name`.

## Code that writes configuration through the theme stream

`Framework\Atoms::save()` and the atom paths of outline rename/delete write through
`genesis-theme://config`, not `genesis-config://`. On a CMS the theme's custom folder comes first,
so this works; it is inconsistent with the rest of the configuration code. Static state that
survives `Genesis::restart()`: `Admin\ThemeList::$items` and the `HtmlDocument` document object.

## Installation outlines of WordPress themes

`themes/*/wordpress/install/outlines.yaml` use the key `Default`, while the installer adds
`default` itself.
