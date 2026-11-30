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
   ┌────────┴──────────────────────────────┐
   ▼                                       ▼
genesis-core.css  (static, prebuilt)       Theme stylesheet  (compiled per outline)
  Bootstrap reset, type, images,             genesis-core/responsive:
  tables, forms, buttons, dropdown,            containers, .col-{bp}-*, .offset-{bp}-*,
  nav, navbar, offcanvas, helpers,             .row-cols-{bp}-*, .g-{bp}-*,
  base (xs) grid and utilities,                .d-{bp}-*, .flex-{bp}-*, .m/.p-{bp}-*, …
  Genesis page shell, menus, forms,          Responsive visibility classes
  layout variation classes, particles        Theme styles (media-breakpoint-* mixins)
```

`genesis-core.css` loads first and theme stylesheets load after it, so
Bootstrap's mobile-first cascade is preserved: the base `.col-6` comes before
the theme's `.col-md-4`.

### Why the responsive output is compiled per theme

Media queries cannot use CSS custom properties, so anything that depends on a
breakpoint value has to be compiled with that value. Compiling all of
Bootstrap at runtime takes about 33 seconds with scssphp, which is too slow.
The breakpoint-dependent part on its own takes about 2–4 seconds, so only
that part moved into the theme compile. It loads Bootstrap's functions and
mixins but never Bootstrap's variables, so theme variables cannot be shadowed.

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
| `nucleus.css` | `genesis-core.css` (static) plus the per-theme responsive layer |
| `genesis_nucleus` Joomla package (`media/genesis/engines/nucleus`) | `genesis_core` (`media/genesis/engines/genesis-core`) |
| `breakpoint($range)` mixin | Bootstrap `media-breakpoint-up/down/only/between` |
| `$mobile-only`, `$no-mobile`, `$tablet-range`, … string variables and `$media` | Bootstrap mixins (these variables were unused) |
| Static responsive grid tiers and responsive utilities | Compiled per theme with the outline's breakpoints |
| Static Bootstrap container caps (540–1140px) | `$container-max-widths` from the outline's breakpoints |
| Joomla `bootstrap5.scss`, 16 Cassiopeia partials, `bootstrap5.css`, `bootstrap5-rtl.css` | Nothing loaded them; Bootstrap is compiled once into Genesis Core |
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
| `genesis-core/responsive` | Compiles Bootstrap's responsive output against those inputs |
| Layout variation classes: `.center`, `.align-left/right`, `.nomargin*`, `.nopadding*`, `.g-flushed`, `.equal-height`, `.full-width` | Layout Manager vocabulary stored in saved layouts and theme variation pickers; several also reset the particle wrapper (`.genesis-content`) |
| `.hidden` | State class toggled by the menu and offcanvas scripts |
| Responsive visibility: `.hidden-{phone,tablet,desktop,large}`, `.visible-*` | Hide or show on one range without forcing a display value; Bootstrap's `.d-{bp}-*` always sets one |
| `.g-grid`, `.g-block`, `.g-container`, `.genesis-content` | Theme styling hooks; they carry no layout rules |
| `$content-margin` / `$content-padding` | The zero-gutter contract: spacing comes from the particle wrapper. Use `.g-*` / `.gx-*` / `.gy-*` for Bootstrap gutters |
| `rem()`, `textcolor-tint()`, `responsive-font()`, `import-font()`, dropdown offset mixins, `%list-reset`, `%vertical-align` | Used by themes |
| Page shell, menu, offcanvas and particle SCSS | Product styling |

## Bootstrap integration and customization

- **Version.** Bootstrap 5.0.2 SCSS is vendored at
  `engines/common/genesis-core/scss/vendor/bootstrap5`, and Bootstrap 5.0.2
  JavaScript is bundled once into `assets/common/js/main.js`.
- **Static build.** `genesis-core/_bootstrap.scss` imports Bootstrap's
  functions, variables, mixins and utilities map, then the component
  partials, then the base grid
  (`make-grid-columns($breakpoints: (xs: 0))`) and the utilities API limited
  to the `xs` tier.
- **Customizing.** Grid, gutter, spacer and container variables are declared
  in `configuration/genesis-core/_layout.scss` ahead of Bootstrap's variables.
  Change them there, not in the vendor tree, so the static build and the theme
  layer stay in sync. Other Bootstrap variables can be set before
  `_bootstrap.scss` with `!default` semantics.
- **Responsive utilities.** `genesis-core/_responsive-utilities.scss` holds
  Bootstrap's own definitions of every `responsive: true` utility, copied
  unchanged. Update it whenever Bootstrap is upgraded.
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
      configuration/genesis-core/
        _breakpoints.scss      $breakpoints-* inputs → $grid-breakpoints
        _layout.scss           Grid, gutter, spacer and container variables
        _core.scss, _typography.scss, _fontawesome.scss
      genesis-core/
        _bootstrap.scss        Static Bootstrap build
        _responsive.scss       Per-theme responsive Bootstrap output
        _responsive-utilities.scss
        _utilities.scss        Layout variation classes
        functions/ mixins/     Genesis helpers; mixins/_breakpoints.scss loads Bootstrap's
        theme/                 Theme-compiled partials (breakpoints/, mixins/, content, forms…)
        particles/             Core particle styles
      vendor/bootstrap5/       Bootstrap 5.0.2 SCSS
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
   `genesis_core`; uninstall the old `genesis_nucleus` extension afterwards to
   remove `media/genesis/engines/nucleus`.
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

A theme's main SCSS entry must import `genesis-core/theme/breakpoints/base`
(all packaged themes do). Without it the theme has no responsive grid tiers or
page containers.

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

## Testing results

See the validation report for this change; it is summarized here.

TESTING_RESULTS_PLACEHOLDER

## Outstanding issues

OUTSTANDING_PLACEHOLDER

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
