# Genesis Core architecture

Genesis Core is the rendering engine shared by every Genesis platform
(WordPress, Joomla, Grav and phpBB). It replaces Nucleus, the engine Genesis
inherited from Gantry 5. Bootstrap 5 is the frontend foundation: it owns the
reset, grid, components and utilities. Genesis Core adds a thin layer only
where Bootstrap has no equivalent: layout rendering for the Layout Manager,
outline-configurable breakpoints, layout variation classes and particle
styling.

This document records the previous and current architecture, what was
removed and kept, how Bootstrap is integrated, and what existing sites and
custom code must change.

## Contents

- [Previous architecture](#previous-architecture)
- [Current architecture](#current-architecture)
- [Removed and retained functionality](#removed-and-retained-functionality)
- [Bootstrap integration and customization](#bootstrap-integration-and-customization)
- [Directory and namespace structure](#directory-and-namespace-structure)
- [Migration and compatibility requirements](#migration-and-compatibility-requirements)
- [Testing results](#testing-results)
- [Outstanding issues](#outstanding-issues)
- [History](#history)

## Previous architecture

### Gantry 5 Nucleus (inherited)

| Concern | Nucleus implementation |
| --- | --- |
| Grid | `.g-grid` / `.g-block` flex rows with `.size-5` … `.size-95` percentage classes (not breakpoint-aware) |
| Breakpoints | Five rem values plus a custom `breakpoint($range)` mixin with nine named ranges |
| Reset, forms, nav, utilities | Nucleus's own normalize, form styling, menu state engine and utility classes |
| Layout data | Float percentages per block (layout format 0–2) |
| Stylesheet | `engines/common/nucleus/css-compiled/nucleus.css`, prebuilt and loaded on every page |

### Genesis before this change

Earlier Genesis work (milestones M1–M6, see [History](#history)) had already
moved the grid and components onto Bootstrap 5: `.size-*` was removed, layouts
were migrated to format 3 integer column spans, the Layout Manager authored
Bootstrap spans per breakpoint, and Bootstrap replaced the Nucleus reset,
forms, navigation and offcanvas.

Three Nucleus-era structures were still in place:

1. **The Nucleus identity.** `engines/*/nucleus`, the `@nucleus` Twig
   namespace, `nucleus/…` SCSS paths, `engine: nucleus` in every
   `theme.yaml`, `nucleus.css`, and the `genesis_nucleus` Joomla package.
2. **Two breakpoint systems.** About 9,200 calls to the Nucleus
   `breakpoint()` mixin ran alongside Bootstrap's `$grid-breakpoints`. The
   Bootstrap grid and responsive utilities were compiled once into the static
   `nucleus.css` at 30/48/60/75rem, while themes ship other breakpoints (14
   themes use 30/51/76/88rem) and outlines can change them in
   Styles → Breakpoints. So `.col-md-*` and `.d-md-*` switched at 48rem while
   that theme's own CSS switched at 51rem.
3. **Bootstrap container caps.** Bootstrap's default `$container-max-widths`
   (540/720/960/1140px) capped `.container`, so the theme's configured
   container widths (for example 75rem = 1200px or 88rem = 1408px) never
   applied.

## Current architecture

```text
Outline Styles → Breakpoints        ($breakpoints-* SCSS variables, injected per compile)
            │
            ▼
configuration/genesis-core          $grid-breakpoints, $container-max-widths,
                                    grid, gutter and spacer variables (one definition)
            │
   ┌────────┴─────────────────────┬──────────────────────────────────┐
   ▼                              ▼                                  ▼
1. genesis-core.css           2. genesis-core-responsive.css     3. Theme stylesheets
   static, prebuilt              compiled and cached per outline     compiled per outline
   Bootstrap reset, type,        containers, .col-{bp}-*,            theme styles written with
   images, tables, forms,        .offset-{bp}-*, .row-cols-{bp}-*,   media-breakpoint-* mixins
   buttons, dropdown, nav,       .g-{bp}-*, .d-{bp}-*,
   navbar, offcanvas, helpers,   .flex-{bp}-*, .m/.p-{bp}-*, …,
   base (xs) grid and            responsive visibility classes
   utilities, Genesis shell,
   menus, layout variation
   classes, particles
```

The three stylesheets load in that order (`page_head.html.twig`), so
Bootstrap's mobile-first cascade is preserved: the base `.col-6` comes before
`.col-md-4`, and theme styles come last.

### Why the responsive output is compiled per theme

Media queries cannot use CSS custom properties, so anything that depends on a
breakpoint value has to be compiled with that value. Compiling all of
Bootstrap at runtime takes about 33 seconds with scssphp, which is too slow.
The breakpoint-dependent part on its own compiles in about 6–7 seconds, so
only that part is compiled per outline.

It is a separate stylesheet (`genesis-core-responsive.scss`, linked from
`page_head.html.twig`) rather than part of each theme's stylesheet. Compiled
inside a theme it roughly doubled the theme compile (for example Nectarion
went from 10 s to 19 s) because the theme's `@extend` rules had to be
resolved against the extra selectors. As its own file, theme compile times
are unchanged. Genesis compiles any `.scss` link through the theme compiler
with the outline's variables and recompiles it when those variables change.
The layer loads Bootstrap's functions and mixins but never Bootstrap's
variables, so theme variables cannot be shadowed.

### Breakpoints

`$grid-breakpoints` is derived from the outline's settings:

| Tier | Source setting | Default |
| --- | --- | --- |
| `xs` | — | `0` |
| `sm` | `large-mobile-container` | `30rem` |
| `md` | `tablet-container` | `48rem` |
| `lg` | `desktop-container` | `60rem` |
| `xl` | `large-desktop-container` | `75rem` |

`$container-max-widths` uses the same values, so a container is exactly the
configured width at each tier and 100% below `sm`, which is what the Styles
panel describes. `mobile-menu-breakpoint` is a navigation setting and is not a
grid tier.

## Removed and retained functionality

### Removed

| Item | Replacement |
| --- | --- |
| `nucleus` engine, `@nucleus` Twig namespace, `nucleus/…` SCSS paths | `genesis-core`, `@genesis-core`, `genesis-core/…` |
| `nucleus.css` | `genesis-core.css` (static) plus `genesis-core-responsive.css` (per outline) |
| `nucleus/theme/breakpoints/base` theme import | Removed; the responsive stylesheet is linked by `page_head.html.twig` |
| `genesis_nucleus` Joomla package (`media/genesis/engines/nucleus`) | `genesis_core` (`media/genesis/engines/genesis-core`) |
| `breakpoint($range)` mixin | Bootstrap `media-breakpoint-up/down/only/between` |
| `$mobile-only`, `$no-mobile`, `$tablet-range`, … string variables and `$media` | Bootstrap mixins (these variables were unused) |
| Static responsive grid tiers and responsive utilities | Compiled per theme with the outline's breakpoints |
| Static Bootstrap container caps (540–1140px) | `$container-max-widths` from the outline's breakpoints |
| Joomla `bootstrap5.scss`, 16 Cassiopeia partials, `bootstrap5.css`, `bootstrap5-rtl.css` | Nothing loaded them; Bootstrap is compiled once into Genesis Core |
| Joomla's Bootstrap 5.3 JavaScript (11 modules) loaded alongside the Genesis bundle | The Genesis frontend bundle is the only Bootstrap JavaScript; `registerBootstrap5()` is a no-op on every platform |
| `.float-left`, `.float-right` aliases | Bootstrap `.float-start`, `.float-end` (all templates and SCSS migrated) |
| `.hide` alias | Bootstrap `.d-none` (WordPress pagination and offcanvas migrated) |
| `.full-height`, `.visible-print`, `.hidden-print` aliases | Unused; use `.min-vh-100`, `.d-print-block`, `.d-print-none` |
| `lower-bound()`, `upper-bound()`, `opposite-direction()`, `named-direction()` functions | Unused |
| `columns()`, `float()`, `header()`, `dropdown-left/center/right()` mixins | Unused |
| Fixed-width `.container` rules and `.col > .container` override | Bootstrap containers |
| Seven `breakpoint()` blocks with unknown range names (`tablet`, `tablet-only`, `mobile-range`, `small-mobile-only`, `very-large-desktop-range`) | Deleted; they never produced CSS (see [migration](#dead-breakpoint-blocks)) |

### Retained (the Genesis layer)

| Item | Why Bootstrap alone is not enough |
| --- | --- |
| Layout templates (`templates/layout/*.html.twig`) | Render Layout Manager sections, containers, rows (`.row`), blocks (`.col-*`) and particles |
| `$breakpoints-*` inputs | Outline-configurable breakpoints; Bootstrap's are compile-time constants |
| `genesis-core-responsive.scss` / `genesis-core/responsive` | Compiles Bootstrap's responsive output against those inputs |
| Layout variation classes: `.center`, `.align-left/right`, `.nomargin*`, `.nopadding*`, `.g-flushed`, `.equal-height`, `.full-width` | Layout Manager vocabulary stored in saved layouts and theme variation pickers; several also reset the particle wrapper (`.genesis-content`) |
| `.hidden` | State class toggled by the menu and offcanvas scripts |
| Responsive visibility: `.hidden-{phone,tablet,desktop,large}`, `.visible-*` | Hide or show on one range without forcing a display value; Bootstrap's `.d-{bp}-*` always sets one |
| `.g-grid`, `.g-block`, `.g-container`, `.genesis-content` | Theme styling hooks; they carry no layout rules |
| `$content-margin` / `$content-padding` | The zero-gutter contract: spacing comes from the particle wrapper. Use `.g-*` / `.gx-*` / `.gy-*` for Bootstrap gutters |
| `rem()`, `textcolor-tint()`, `responsive-font()`, `import-font()`, dropdown offset mixins, `%list-reset`, `%vertical-align` | Used by themes |
| Page shell, menu, offcanvas and particle SCSS | Product styling |

## Bootstrap integration and customization

- **Version.** Bootstrap 5.3.9. The SCSS is vendored, unmodified, at
  `engines/common/genesis-core/scss/vendor/bootstrap5`, and the JavaScript
  (from the `bootstrap` npm package in `assets/common`) is bundled once into
  `assets/common/js/main.js`.
- **Unmodified vendor tree.** Genesis customizations live outside the vendor
  tree, so an upgrade is a straight copy of Bootstrap's `scss` folder:
  - `genesis-core/_bootstrap.scss` sets the table variables to `inherit` and
    overrides table cells to a single light border.
  - `genesis-core/bootstrap/_buttons.scss` is Bootstrap's `_buttons.scss`
    without the theme-colour variant loops. Themes style their own button
    colours, so `.btn-primary`, `.btn-outline-*` and the other variants are
    not generated.
- **Static build.** `genesis-core/_bootstrap.scss` imports Bootstrap's
  functions, variables, dark-mode variables, maps, mixins and utilities map,
  then the component partials, then the base grid
  (`make-grid-columns($breakpoints: (xs: 0))`) and the utilities API limited
  to the `xs` tier.
- **Customizing.** Grid, gutter, spacer, container and `$prefix` variables are
  declared in `configuration/genesis-core/_layout.scss` ahead of Bootstrap's
  variables. Change them there, not in the vendor tree, so the static build
  and the responsive layer stay in sync. Other Bootstrap variables can be set
  in `_bootstrap.scss` before the vendor imports, with `!default` semantics.
- **Responsive utilities.** `genesis-core/_responsive-utilities.scss` holds
  Bootstrap's own definitions of every `responsive: true` utility (38 in
  5.3.9), copied unchanged.
- **Upgrading Bootstrap.**
  1. Replace `vendor/bootstrap5` with the new release's `scss` folder, and
     update `bootstrap` in `assets/common/package.json`.
  2. Regenerate `genesis-core/_responsive-utilities.scss` from the new
     `_utilities.scss` (every entry with `responsive: true`).
  3. Recreate `genesis-core/bootstrap/_buttons.scss` from the new
     `_buttons.scss`, removing the block between `scss-docs-start
     btn-variant-loops` and `scss-docs-end btn-variant-loops`.
  4. Run the asset build and the strict SCSS validators.
- **Theme SCSS.** Use Bootstrap's mixins:

  | Former range | Bootstrap mixin |
  | --- | --- |
  | `small-mobile-range` | `media-breakpoint-down(sm)` |
  | `large-mobile-range` | `media-breakpoint-only(sm)` |
  | `mobile-only` | `media-breakpoint-down(md)` |
  | `no-mobile` | `media-breakpoint-up(md)` |
  | `tablet-range` | `media-breakpoint-only(md)` |
  | `no-desktop` | `media-breakpoint-down(lg)` |
  | `desktop-only` | `media-breakpoint-up(lg)` |
  | `desktop-range` | `media-breakpoint-only(lg)` |
  | `large-desktop-range` | `media-breakpoint-up(xl)` |

  The boundaries now follow Bootstrap's convention: a range's upper limit is
  the next breakpoint minus 0.02 (for example `47.98rem` instead of
  `47.99rem`), and the `only` media keyword is no longer emitted. At exactly
  the `sm` value (30rem) the "large mobile" rules now apply instead of the
  "small mobile" rules, which removes the old one-pixel overlap.
- **Markup.** Use Bootstrap classes directly in new templates (`.row`,
  `.col-md-6`, `.d-flex`, `.text-center`, `.float-end`, `.d-none`).

## Directory and namespace structure

```text
engines/
  common/genesis-core/
    admin/blueprints/          Layout Manager block, container and div settings
    blueprints/                Page and particle blueprints
    css-compiled/genesis-core.css
    particles/                 Core particles (extend @genesis-core/partials/particle.html.twig)
    scss/
      genesis-core.scss        Static stylesheet entry point
      genesis-core-responsive.scss
                               Per-outline responsive stylesheet entry point
      configuration/genesis-core/
        _breakpoints.scss      $breakpoints-* inputs → $grid-breakpoints
        _layout.scss           Grid, gutter, spacer and container variables
        _core.scss, _typography.scss, _fontawesome.scss
      genesis-core/
        _bootstrap.scss        Static Bootstrap build
        _responsive.scss       Per-theme responsive Bootstrap output
        _responsive-utilities.scss
        bootstrap/_buttons.scss  Bootstrap buttons without colour variants
        _utilities.scss        Layout variation classes
        functions/ mixins/     Genesis helpers; mixins/_breakpoints.scss loads Bootstrap's
        theme/                 Theme-compiled partials (mixins/, content, forms…) and
                               breakpoints/ (containers, visibility; used by the responsive entry)
        particles/             Core particle styles
      vendor/bootstrap5/       Bootstrap 5.3.9 SCSS (unmodified)
    templates/                 @genesis-core Twig namespace (page, layout, content, partials)
  grav|joomla|phpbb|wordpress/genesis-core/
                               Platform templates, particles and platform SCSS
platforms/joomla/genesis_core/ Joomla file package installing media/genesis/engines/genesis-core
```

| Surface | Name |
| --- | --- |
| Engine name / `theme.yaml` `configuration.genesis.engine` | `genesis-core` |
| Engine stream | `genesis-engines://genesis-core`, `genesis-engine://` |
| Twig namespace | `@genesis-core` |
| SCSS imports | `configuration/genesis-core/base`, `genesis-core/functions/base`, `genesis-core/mixins/base`, `genesis-core/theme/…` |
| Static stylesheet | `genesis-engine://css-compiled/genesis-core.css` |
| Engine translations | `genesis-admin://translations/<lang>/genesis-core.yaml` |
| WordPress engine text domain | `genesis-core` (`engines/wordpress/genesis-core/languages/genesis-core-en_US.mo`) |
| Joomla package | `genesis_core` (`files_genesis_core` language files) |

## Migration and compatibility requirements

Genesis follows a clean-break policy for this major release: no aliases,
fallbacks or upgrade shims are kept for the old Nucleus names.

### Existing installations

1. Install the new packages. On Joomla, `pkg_genesis` now installs
   `genesis_core`. The old `genesis_nucleus` file extension stays recorded as a
   child of `pkg_genesis`, so Joomla refuses to uninstall it on its own
   ("Extension not removed"). Detach it from the package, then uninstall it to
   remove `media/genesis/engines/nucleus`:

   ```sql
   UPDATE `#__extensions` SET `package_id` = 0
   WHERE `element` = 'genesis_nucleus' AND `type` = 'file';
   ```

   ```text
   php cli/joomla.php extension:list            # note the genesis_nucleus ID
   php cli/joomla.php extension:remove <ID>
   ```
2. Reinstall or update every theme so each `theme.yaml` declares
   `engine: genesis-core`.
3. Clear the Genesis cache (compiled theme CSS, Twig and YAML caches) so theme
   stylesheets are recompiled with the responsive layer. The first request per
   outline recompiles the theme CSS.
4. Review page widths. Containers now use the outline's configured widths
   (for example 75rem or 88rem) instead of being capped at 1140px.

### Custom themes, child themes and overrides

| Old | New |
| --- | --- |
| `{% extends '@nucleus/…' %}`, `{% include '@nucleus/…' %}` | `@genesis-core/…` |
| `@import "configuration/nucleus/base";` | `@import "configuration/genesis-core/base";` |
| `@import "nucleus/functions/base";`, `"nucleus/mixins/base"`, `"nucleus/theme/…"` | `"genesis-core/…"` |
| `@include breakpoint(mobile-only)` (and other ranges) | See the mixin table above |
| `engine: nucleus` in `theme.yaml` | `engine: genesis-core` |
| `genesis-engine://css-compiled/nucleus.css` | `genesis-engine://css-compiled/genesis-core.css` |
| `class="float-left"`, `"float-right"`, `"hide"` | `float-start`, `float-end`, `d-none` |
| Selectors that relied on `.container` max-width 1140px | Containers follow `$container-max-widths` |

Remove any `@import "nucleus/theme/breakpoints/base";` (or the renamed
`genesis-core/theme/breakpoints/base`) from theme entries; the file no longer
exists. Templates that override the `head_stylesheets` block of
`@genesis-core/page_head.html.twig` must keep both the `genesis-core.css` link
and the `genesis-core-responsive.scss` link, in that order, before the theme
stylesheets. Without the second link a page has no responsive grid tiers,
responsive utilities or page containers.

Theme SCSS must not `@extend` responsive Bootstrap classes such as
`.col-md-6`; they are no longer part of the theme compile.

### Layouts and custom particles

- Saved layouts need no migration. They already store format 3 integer column
  spans, and variation names (`nopaddingbottom`, `equal-height`, `center`, …)
  are unchanged.
- Custom particles must extend `@genesis-core/partials/particle.html.twig`.
- Particle SCSS must use Bootstrap breakpoint mixins.

### Dead breakpoint blocks

These blocks used range names the old mixin did not recognise, so they never
produced CSS. They were deleted to keep rendering identical. Restore them
deliberately with a Bootstrap mixin if the original intent is wanted:

| File | Former call | Declaration |
| --- | --- | --- |
| `themes/alchemy/common/scss/alchemy/particles/_quickmenu.scss` | `breakpoint(tablet)` | `width: 100%` |
| `themes/firecrest/common/scss/firecrest/particles/_quickmenu.scss` | `breakpoint(tablet)` | `width: 100%` |
| `themes/argon/common/scss/argon/particles/_swipercarousel.scss` | `breakpoint(very-large-desktop-range)` | `width: $breakpoints-very-large-desktop-container` |
| `themes/morphos/common/scss/morphos/sections/_navigation.scss` | `breakpoint(tablet-only)` | `padding-top: 1.8rem` |
| `themes/mythara/common/scss/mythara/particles/_strips.scss` | `breakpoint(mobile-range)` | `height: auto` |
| `themes/akari/common/scss/akari/particles/_mediaquotes.scss` (2) | `breakpoint (small-mobile-only)` | quote and description font sizes |

## Bootstrap 5.3 upgrade

Bootstrap moved from 5.0.2 to 5.3.9, in both the SCSS and the bundled
JavaScript. The 5.0.2 vendor tree carried Genesis edits; they were replaced as
follows:

| 5.0.2 vendor edit | 5.3.9 |
| --- | --- |
| Button colour variant loops deleted | Kept out, via `genesis-core/bootstrap/_buttons.scss` |
| Table colour variables set to `inherit`; cell border fixed at `1px solid rgb(223, 227, 231)` without the state shadow | Same, set in `genesis-core/_bootstrap.scss` |
| `@include transition()` replaced with a plain `transition` | Upstream mixin: same transitions, now disabled under `prefers-reduced-motion: reduce` |
| `appearance: none` removed from `.form-check-input` (a 2021 compatibility edit) | Upstream: Bootstrap-styled checkboxes, radios and switches instead of native controls |

Other visible differences come from Bootstrap 5.3 itself: components read CSS
custom properties (`--bs-*`), `:root` defines the colour and typography
variables, and `[data-bs-theme="dark"]` rules are present but inactive unless
a page sets that attribute. Genesis's front-end scripts only use
`getInstance()`, `getOrCreateInstance()`, `show()`, `hide()` and `dispose()`,
which are unchanged.

## Related fixes

Found while validating this change and fixed with it:

| Problem | Fix |
| --- | --- |
| 278 Sass `mixed-decls` deprecation warnings (138 of 288 entry points failed strict validation) | 132 declarations in 59 theme files moved above the nested rule they followed. That is where Sass already emitted them, so compiled CSS is byte-identical |
| Theme CSS recompiled on every page request in development mode (about 30 s per page) | scssphp 2 reports imports as `file://` URLs. `ScssCompiler::getIncludedFiles()` now stores filesystem paths and `tryImport()` accepts both |
| Every Joomla page with a Genesis template failed with a fatal error | `GenesisRouter::build()`/`parse()` declared `array` parameters, which PHP 8.5 rejects against Joomla's untyped `RouterInterface` |
| `TypeError` from the assets atom when a CSS or JS entry has no priority | `assets.html.twig` passes `priority\|default(0)` |
| `TypeError: is_dir(): Argument #1 must be of type string, false given` in Joomla template-style assignments | `AssignmentsStyle` checks the located path before calling `is_dir()` |
| Joomla argon template rejected by the installer | Its manifest listed a `js` folder that does not exist |
| `bin/build` reported success when it aborted on a malformed `CHANGELOG.md` first line | It now exits with status 1 |
| Deploy `.bat` launchers passed no target to PowerShell | A trailing backslash escaped the closing quote; the repository root is now passed as `…\.` |

## Testing results

All results below are from the working tree on 2026-11-30, compared against
the code before this change (commit `d467331af`).

| Check | Before | After |
| --- | --- | --- |
| Strict SCSS validation (`bin/validate-{joomla,wordpress,grav}-scss.php --strict-warnings`), 288 entry points | 150 pass, 138 with warnings (278 `mixed-decls`), 0 fail | **288 pass, 0 warnings, 0 fail** (Bootstrap 5.0.2 and again on 5.3.9) |
| `genesis-core-responsive.scss` compiled with scssphp, default and custom breakpoints | — | 0 warnings; 88rem containers and 51rem tiers appear only when configured |
| Compiled theme CSS after the `mixed-decls` fix (96 Joomla entry points) | — | Byte-identical, except Lilium's springboard colours, which use Sass `random()` and differ on every compile |
| PHPUnit (`tests/php83`) | 80 tests: 8 errors, 4 failures | 88 tests: same 8 errors and 4 failures, no new ones; `GenesisCoreArchitectureTest` (7 tests) and `JoomlaTemplateIdentityTest` pass |
| PHP lint of every changed PHP file | — | Pass |
| Asset build (`assets-build.bat`, dev and `--prod`) | Pass | Pass |
| Dev package build (`package-build.bat dev`) | Pass | Pass: 49 Joomla, 49 WordPress and 49 Grav archives plus phpBB |
| WordPress deploy (`Genesis-Wordpress`, Nectarion) | — | Plugin and 48 themes install; home and search pages HTTP 200 with no PHP errors |
| Joomla deploy (`Genesis-Joomla`) | Final check failed on Argon (`tmpl_` name) | Deploy script passes: package and 48 templates; Apex, Argon, Nectarion and Neon styles HTTP 200 with no errors on Bootstrap 5.3.9; Cassiopeia unaffected |
| Stylesheet order on both platforms | — | `genesis-core.css` → `genesis-core-responsive.css` → theme files |
| Bootstrap JavaScript copies on a Joomla Genesis page | 2 (Joomla 5.3.8 modules + Genesis bundle) | 1 (Genesis bundle) |
| Repeat page load in development mode | 30–45 s (CSS recompiled every request) | 0.4 s (Joomla), 1–1.8 s (WordPress) |
| Fresh theme compile time (scssphp) | Nectarion 10.2 s, Apex 11.1 s, Argon 2.5 s | Nectarion 10.0 s, Apex 10.7 s, Argon 2.4 s; the responsive stylesheet adds one ~6 s compile per outline |
| Visual check, headless Chrome | — | WordPress at 1440px and 390px, Joomla Apex and Argon at 1440px, on Bootstrap 5.3.9: layouts render, containers use the configured width, mobile menu and stacked sidebar at 390px |

### CSS size

| Stylesheet | Nucleus, Bootstrap 5.0.2 (minified / gzip) | Genesis Core, Bootstrap 5.0.2 | Genesis Core, Bootstrap 5.3.9 |
| --- | --- | --- | --- |
| Shared core (`nucleus.css` → `genesis-core.css`) | 244 KB / 37.3 KB | 201 KB / 32.2 KB | 253 KB / 38.4 KB |
| Responsive layer (`genesis-core-responsive.css`, per outline) | — | 44.5 KB / 5.4 KB | 47.6 KB / 5.7 KB |
| Total downloaded per page | 37.3 KB gzip | 37.6 KB gzip | 44.1 KB gzip |
| Joomla `bootstrap5.css` (built, never loaded) | 153 KB / 23.5 KB | Removed | Removed |

The Nucleus removal itself left page weight unchanged; the gain is
correctness (one breakpoint system, theme-correct container widths and a
single Bootstrap JavaScript). Bootstrap 5.3 adds about 6.5 KB gzip, mostly its
CSS custom properties; its dark-mode rules are about 4 KB of that and can be
dropped with `$enable-dark-mode: false`.
Possible savings: drop rarely used responsive utilities (negative margins,
`order`, `align-content`) from `_responsive-utilities.scss`, or purge unused
utilities per theme.

## Outstanding issues

- **Argon and Neon on existing Joomla sites.** They now install as
  `tpl_argon` and `tpl_neon`. Sites that installed the old `tmpl_Argon` /
  `tmpl_neon` templates keep those as separate templates with their own
  styles; uninstall them after moving any styles to the new templates.
- **Breakpoint-suffixed component classes** (`navbar-expand-{bp}`,
  `offcanvas-{bp}`, `dropdown-menu-{bp}-*`, `table-responsive-{bp}`) remain in
  the static stylesheet at the default breakpoints. No template uses them
  today.
- **Joomla 3 / Bootstrap 2 compatibility rules** in
  `engines/joomla/genesis-core/scss/joomla/theme/breakpoints/_bootstrap.scss`
  (`.row-fluid`, `[class*="span"]`, mobile `.row` and `.container-fluid`
  resets) are not part of Genesis Core and were left unchanged; they look
  obsolete for Joomla 5 and 6.
- **Joomla upgrades** leave `genesis_nucleus` installed as a child of
  `pkg_genesis`; see the manual removal step above.
- **Pre-existing test failures.** 12 PHPUnit tests in the JavaScript and
  documentation-register suites fail before and after this change: they
  expect documents that were moved out of the repository and
  `assets/common/js/accordion.js`.
- **Not covered here.** Interactive browser testing of the administrator and
  Layout Manager (it needs a signed-in session), Grav and phpBB runtime
  rendering, and a per-theme visual comparison of all 48 themes. Mobile
  stacking of fixed column spans (for example a `col-4`/`col-8` footer) is
  determined by each layout's responsive column settings and did not change
  here.

## History

The Bootstrap migration ran in milestones before the Nucleus removal. Code
comments refer to them.

- **M1** — Vendored Bootstrap 5 moved to the shared engine. The Bootstrap grid
  was introduced under the Nucleus classes with a zero gutter, and Nucleus's
  five breakpoints were mapped onto `$grid-breakpoints`.
- **M2a** — Blocks rendered Bootstrap `col-N` classes from the stored
  percentage, snapped to twelfths.
- **M2b** — Optional per-breakpoint `attributes.columns` overrides were added
  to the layout data and rendered as `col-{bp}-N`. `Layout::calcColumns()`
  rebalances overrides at each breakpoint to sum to 12.
- **M3** — The Layout Manager replaced drag-resize with a row-layout picker
  (`12`, `6+6`, `4+4+4`, custom splits) and per-breakpoint column authoring,
  with nested rows and Div blocks.
- **M4** — The shared Layout Manager and grid were verified across all four
  platforms.
- **M5** — All packaged layouts were migrated to format 3 integer spans, and
  theme selectors and particle markup moved from `.size-*` to `.col-*`.
- **M6** — `_sizes.scss`, `_flex.scss`, `toGrid()` and percentage-era admin
  APIs were removed. Bootstrap took over reset, forms, navigation, offcanvas
  and utilities.
- **Genesis Core (this change)** — Nucleus was renamed to Genesis Core, the
  `breakpoint()` mixin was replaced by Bootstrap's, responsive Bootstrap
  output moved into per-theme compiles, container widths were fixed, and the
  dead Joomla Bootstrap build and redundant aliases were removed.
