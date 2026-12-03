# Known issues

Issues found by the test programme that are not fixed yet, why, and how they are kept from growing.

## Shared theme particles and content providers

Shared theme particles use the content provider system (`content/query`,
`genesis.content.legacy()` / `articles()`; docs/architecture/content-providers.md). Settings saved
with the old "Content Source: Joomla" setting are shown as "Joomla: Articles" with their categories,
limit and ordering in the admin forms (layout, menu and position dialogs, particle settings) and are
stored as a content source when saved. Particles that are never opened in a form keep their legacy
settings, which `legacy()` maps when the page is rendered; `Layout::save` does not upgrade them.
Category filter buttons and the Pelagia Category List show the categories of the displayed items.
`BlueprintFieldTypesTest` fails for any shared blueprint with a platform field type.

## Particle Styles exist in Argon only

`bin/builder/generate-particle-styles.ps1` (commit eb31e5321, 2026-08-26) gave the 51 core particles
a "Style Source" field (Inherit from Particle Styles / Override in This Particle) and wrote the
matching `styles/particle-*.yaml` sections (Styles page, "Particle Styles") into Argon only. In the
other 47 themes the field is shown but inherits nothing, so the particle's own values are always
used. Open: generate the sections for every theme or hide the field where they are missing
(decision pending).

## Test environments

- Joomla, WordPress, Grav 1.7, Grav 2.2 (with Admin2) and phpBB 3.3 run in Docker for the
  end-to-end tests (`docker/testing`, `bin/e2e`, ports 127.0.0.1:18081-18085). With
  `E2E_PLATFORMS`, `bin/e2e` starts and removes only the selected environments.
- On Grav 2 the Genesis administration is a standalone page at `{admin2 route}/genesis`, opened from
  Admin2's sidebar through a single-use handoff (Admin2 cannot host it in its own pages).
- phpBB (Argon): the layout has no Genesis menu or offcanvas (navigation is phpBB's own), so the
  responsive test checks overflow but not the navigation mode there (`withoutGenesisNavigation`).

## Server-side validation of settings

Settings are validated on the server when saved (`Genesis\Admin\Validator`, using
`BlueprintSchema::validate()`): particle defaults, page settings, styles, WordPress content
settings, the layout, menu, position, particle and atom dialogs, and whole layout and menu saves.
The HTML constraints of the blueprint fields (`required`, `pattern`, `min`, `max`, `step`,
`minlength`, `maxlength`) and the options of selects are enforced as in the browser; an invalid
value gets HTTP 400 and nothing is saved. Limits:

- Only posted values are checked; inherited values and fields an outline does not override are not.
  Keys that are not in the blueprint are accepted.
- Saving a whole layout or menu validates every item, except settings inherited from another
  outline and particles that are not installed; a menu item's own CMS type (such as Joomla's
  `component`) is not checked against the form's options, and item types other than `particle`
  are checked against the menu item blueprint only.
- Text lengths count characters; the browser counts UTF-16 units, so the server accepts a character
  such as an emoji as 1 where the browser counts 2. No blueprint uses `minlength`/`maxlength` yet.
- Guards: `tests/integration/Particles/fixtures/presets-with-invalid-settings.txt` and
  `tests/integration/Layouts/fixtures/layout-presets-rejected-on-save.txt` (both empty, may only
  shrink).

## Outline import and export

Outline export and import work on every platform. On Joomla, each imported outline becomes a new
template style of the theme; its configuration is written to the style's folder and layout and atom
inheritance follows the new style ids. The base and system outlines replace their configuration;
existing styles are kept. Joomla never imports assignments (they are menu items of the source site),
nor the menus, modules, articles or `custom.sql` of Joomla archives. Imports from another platform
bring the outlines without their assignments, menu settings or positions. On Grav, the Import page
can convert the menus and articles of a Joomla archive to pages (off by default: it deletes the
existing pages first). On WordPress, re-imported widgets are new widgets and the replaced ones
become inactive.

## Admin JavaScript

The issues found by the JavaScript tests and the coverage pass are fixed (CHANGELOG).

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
up every instance, and Kovana's menus open and close independently. Guard:
`MultipleInstanceThemeParticlesTest`, empty `SINGLE_INSTANCE_IDS`.

## Found by the end-to-end tests, not fixed yet

- Joomla's REST endpoint `POST /api/index.php/v1/menus/site/items` returns 500 even with the Genesis
  plugin disabled (Joomla issue; provisioning uses the Menu table).
- Accessibility baseline (`tests/e2e/support/a11y-baseline.ts`): no admin entries are left. The
  e2e scan of the layout manager passes on Joomla, WordPress, Grav 1.7, Grav 2 and phpBB
  (2026-12-03; the scan waits for the admin fade-in). A local axe scan of the Styles, Particle
  Defaults, Page, Assignments, Outlines, Menu and About pages finds no violations either. Not
  covered: modal contents, the dark modes (Joomla's follows Atum; Grav keeps its switch), and the
  layout-manager block icons (not keyboard focusable).
- phpBB (Argon): the prosilver navbar markup kept by Argon's phpBB templates (menubar roles, list
  items, the Quick links toggle whose text is hidden at narrow widths) fails axe rules; it is
  baselined with its exact nodes.

## Visual baselines

Baselines are kept per operating system (`tests/e2e/specs/__screenshots__/win32`, `.../linux`);
`bin/e2e-linux-baselines` makes the Linux ones (CI) on Windows/macOS. New baselines are reviewed
before they are committed: the Linux baselines and the phpBB baselines wait on the
`review/visual-baselines` and `review/phpbb-baselines` branches. Until then the 18 phpBB visual
tests fail ("snapshot doesn't exist"): a test run never writes a missing baseline
(`updateSnapshots: 'none'`; `bin/e2e --update-baselines` does). The admin colour changes of
2026-12-03 (checkboxes, badge) are not in any admin visual baseline (the visual tests cover the
frontend).

## Escaping by context in theme templates

Theme, engine and administration templates escape values for the context they are printed in:
`|e('js')` inside JS strings, `|js_value` for bare JS values (plus `|e('html_attr')` inside `on*`
attributes), `|css_value` for CSS values and `|css_url` inside `url()`.
`tests/integration/Particles/TemplateCodeContextEscapingTest.php` enforces this for all theme and
engine templates and the administration templates of every platform. Remaining exceptions
(`tests/integration/Particles/fixtures/unescaped-code-context-output.txt`, may only shrink) are code
fields printed raw by design (the Google Map styles JSON in a non-executed `application/json` block,
the Krypton Chartist labels and series) and the inline styles of admin form fields, written by
blueprint authors.

Not covered: `data-*` attributes read by scripts, which are HTML-attribute escaped. `css_value`
keeps quoted font names and drops values it does not recognise. Link fields accept `javascript:`
URLs by policy (decided 2026-12-01: escaped in the attribute, same trust as raw HTML fields:
administrators).

## Other particle findings (fixed)

The Swiper Carousel description is a div styled by every h2 rule (`div:where(.g-swipercarousel-item-desc)`
extends h2, `genesis-core/mixins/_heading-styles.scss`); Content Carousel Pro implements `fullwidth`;
theme search particles render `Platform::searchForm()` (`ThemeSearchParticleTest`,
`PlatformIsolationTest`). Layout preset select values and stored collection items must be valid for
their fields (`ThemeSettingsValidationTest`, also for the shipped particle defaults).

## Found by the coverage tests, not fixed

- PHP branch coverage is 92.12 % (`tests/coverage-branches`, 2026-12-02); 419 of the uncovered
  branches are PHP 8.4 frameless-call fallbacks (unqualified `in_array`, `implode`, ... in
  namespaced code) that no test can reach.
