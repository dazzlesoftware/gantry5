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

- Joomla, WordPress and Grav run in Docker for the end-to-end tests (`docker/testing`,
  `bin/e2e`, ports bound to 127.0.0.1). phpBB has no test environment: its platform layer is
  compiled and checked in source (`tests/php83`, `php84`, `php85`) and exercised manually on the
  local WAMP site.
- The end-to-end tests cover Grav 1.7 only; Grav 2 (with the `admin2` plugin) is untested, and the
  Genesis Grav plugin declares the Grav 1.7 `admin` plugin as a dependency.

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

## Particles limited to one instance per page

Some theme particles keep fixed ids because their theme SCSS or script selects them by id
(`SINGLE_INSTANCE_IDS` in `tests/integration/Particles/ThemeParticleMarkupTest.php`, with the
reason for each): `#lists` (6 themes), Carmine `#feature-block`, Mosaic `#testimonials`,
`#strips`/`#strips-scroll`, `#slideshow`/`#slideshow2`, `ml-menu` (vertical-menu.js), Kovana
`open-button`/`close-button`. Two of these particles on one page share ids.

## Found by the end-to-end tests, not fixed yet

- Joomla's REST endpoint `POST /api/index.php/v1/menus/site/items` returns 500 even with the Genesis
  plugin disabled (Joomla issue; provisioning uses the Menu table).
- Accessibility baseline (`tests/e2e/support/a11y-baseline.ts`): Argon's icon-only social links have
  no accessible name, the content tabs markup and Swiper bullets have ARIA issues, some theme colours
  fail contrast, and the administration has ARIA, contrast and label/name issues.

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

## Other particle findings not fixed

Swiper Carousel puts the description inside an `<h2>` (theme styles target it); the Content
Carousel Pro `fullwidth` option is unused; theme `search` particles branch on
`genesis.platform.name`.

## Found by the coverage tests, not fixed

- `Format3::storeColumns()` (layout save) has no effect: `store()` calls it on the structure list
  instead of its sections, and the recursion works on a copy of the children. A block with `xs` 0
  or empty is saved as span 1, and `xs` over 12 as "12". Fixing it adds `columns: {xs: 12}` to
  admin-saved blocks, which changes the saved layout format (`LayoutControllerTest` expects
  `['size' => 100]`): needs a decision on the format.
- `HtmlDocument::ord()` fallback without mbstring always returns 0 (`unpack('C*')` starts at 1);
  untestable while mbstring is loaded.
- PHP branch coverage is not measured for the whole suite: Xdebug `--path-coverage` ran 12 of 2351
  tests in 2.5 hours. Line coverage is 98.63 % (`TESTING_PROGRESS.md`).
- The markdown tests are incomplete on PHP 8.4+ when run alone (Parsedown deprecation, see above);
  in a full run `SharedClassesLoadTest` loads the library first and they run.
