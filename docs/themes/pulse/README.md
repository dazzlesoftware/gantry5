# Genesis Pulse

Pulse is a Bootstrap 5 Genesis theme for Joomla, WordPress, Grav and phpBB, built as the presentation layer for a future video sharing and live
streaming platform. It is inspired by the layout conventions of large video and streaming sites but uses its own
identity: its own logo, palette, components and demonstration images.

**Scope: presentation only.** Pulse has no upload, streaming playback (it only plays plain video files with the browser's controls), transcoding, streaming servers, chat, subscriptions,
payments, recommendations or analytics, and no database tables, components or APIs. It ships the shell, the
components and the configuration that future extensions can render into (see [Future integration](#future-integration)).

- Theme source: `themes/pulse/` (`common/` shared; `joomla/`, `wordpress/`, `grav/`, `phpbb/` per platform) and
  `themes/pulse-child/wordpress` (WordPress child theme).
- Packages: `dist/joomla-tpl_pulse_<suffix>.zip` (template `tpl_pulse`, installer class `Genesis_PulseInstallerScript`),
  `dist/wordpress-tpl_pulse_<suffix>.zip`, `dist/grav-tpl_pulse_<suffix>.zip`, `dist/phpbb-style_pulse_<suffix>.zip`.
  The WordPress child theme is not packaged (like every `*-child` theme); copy `themes/pulse-child/wordpress` to
  `wp-content/themes/pulse-child`.
- Implementation checklist and status: [CHECKLIST.md](CHECKLIST.md).

## Contents

1. [Architecture](#architecture)
2. [Installation](#installation)
3. [Configuration](#configuration)
4. [Layout regions](#layout-regions)
5. [Layouts (presets)](#layouts-presets)
6. [Style variables](#style-variables)
7. [Particles](#particles)
8. [Particle Styles](#particle-styles)
9. [UI components](#ui-components)
10. [Joomla integration and overrides](#joomla-integration-and-overrides)
11. [Other platforms](#other-platforms)
12. [Responsive behaviour](#responsive-behaviour)
13. [Accessibility](#accessibility)
14. [JavaScript](#javascript)
15. [Testing](#testing)
16. [Demonstration content](#demonstration-content)
17. [Future integration](#future-integration)
18. [Known limitations](#known-limitations)

## Architecture

Pulse is a regular Genesis theme on the Genesis Core engine (Bootstrap 5.3, no Nucleus grid):

| Layer | Where | Notes |
| --- | --- | --- |
| Engine | `engines/common/genesis-core` | Page template, layout sections/blocks as Bootstrap `.row`/`.col`, `genesis-core.css` with Bootstrap, `main.js` with `window.bootstrap`. |
| Theme (shared) | `themes/pulse/common` | Style blueprints, SCSS, particles, layouts, demo images, `js/pulse.js`. CMS independent. |
| Theme (Joomla) | `themes/pulse/joomla` | `templateDetails.xml`, `index.php`/`error.php`/`offline.php`/`component.php`, `includes/theme.php` (theme class), `includes/PulseAccount.php` (the `pulse_account` service), `twig/partials/page.html.twig`, Joomla SCSS, install data. |
| Theme (WordPress) | `themes/pulse/wordpress`, `themes/pulse-child/wordpress` | `style.css`, WordPress template files, `includes/theme.php`, `includes/PulseAccount.php` (wp-login, registration when allowed, profile), `views/partials/page.html.twig`, `scss/pulse-wordpress/` (posts, blocks, comments, widgets), `layouts/home.yaml`. The child theme comes from `bin/generate-wordpress-child-themes.php`. |
| Theme (Grav) | `themes/pulse/grav` | `blueprints.yaml`, `theme.php` (`Genesis_Pulse`), `includes/PulseAccount.php` (Login plugin, when enabled), `templates/partials/page.html.twig`, `scss/pulse-grav/` (blog, pages, forms, Login plugin), `layouts/home.yaml`. |
| Theme (phpBB) | `themes/pulse/phpbb` | `style.cfg`, prosilver `template/` and `theme/` (with `colours.css` mapped to the Pulse colour tokens, so the board follows dark and light mode), `includes/PulseAccount.php` (UCP), `templates/partials/page.html.twig`, `scss/pulse-phpbb.scss`, `layouts/home.yaml`. |
| Shared shell | `common/particles/pulse/shell-head.html.twig`, `shell-top.html.twig`, `shell-bottom.html.twig` | Appearance and sidebar state before the first paint, skip link, toast region; included by the page template of every platform (WordPress renders `<head>` first and includes `shell-head` from `views/partials/page_head.html.twig`). |
| Build | `bin/build`, `bin/builder/build-<platform>.xml` | Copies `common` + the platform folder into the package and zips it. |
| Generators | `bin/builder/pulse/generate-layouts.php` | Writes `common/layouts/*.yaml` (production and `demo_*` presets) and the `home` preset of each platform (`<platform>/layouts/home.yaml`). |

Platform code is isolated in the platform folders: the shared particles use only Genesis APIs (`genesis.menu`,
`genesis.content`, `genesis.platform`) and an optional `pulse_account` Twig variable that the theme class of each
platform defines (a `PulseAccount` object with the same properties everywhere). Without it (for example Grav without
the Login plugin) the account-dependent particles fall back to their guest output.

### The application shell

The shell is made of ordinary Layout Manager sections, so every region can be edited, moved or disabled in the Layout
Manager:

```
#g-header.pulse-header            sticky header: toggle | logo | search | actions | notifications | appearance | account
#g-container-main.pulse-shell     one Bootstrap row:
    #g-navsidebar.pulse-sidebar   left sidebar (navigation groups + "navsidebar" modules)
    #g-mainbar.pulse-main         content header | messages | component | content footer
    #g-sidebar.pulse-rightbar     optional right sidebar ("sidebar" modules)
#g-footer.pulse-footer            app footer
#g-overlay.pulse-overlay-region   fixed overlays, modals ("overlay" modules)
#pulse-toasts                     toast region (page template)
```

The left sidebar is the section itself: from the desktop breakpoint (lg, 62rem/992px) it is a sticky rail beside the
content; below it (or with the *Sidebar Overlay* section variation) its CSS makes it `position: fixed` and `pulse.js`
drives it as a Bootstrap Offcanvas panel. The navigation is never duplicated, and a section that is disabled or empty
renders nothing and takes no space.

Column widths are not Layout Manager percentages: the shell CSS gives the sidebars fixed widths from the Styles
(`sidebar.width`, `sidebar.collapsed-width`, `sidebar.right-width`) and the main column the rest. The block sizes in
the Layout Manager are only used below the shell breakpoints.

## Installation

1. Build the packages: `php bin/composer-install && php bin/build joomla-dev` (outputs `dist/joomla-pkg_genesis_*.zip`
   and `dist/joomla-tpl_pulse_*.zip`).
2. Install the Genesis package, then the Pulse template, with *System > Install > Extensions*.
3. Make *Pulse - Default* the default site template style (*System > Site Templates Styles*).
4. Optional: *Extensions > Templates > Pulse > Install Sample Data* (Genesis) creates the *Pulse Demo* menu with the
   demonstration pages (one outline each). It does not change the home page and creates no articles.

The installer creates two outlines: *Default* and *Authentication* (assign the latter to the login, registration and
password reset menu items for the centred sign-in card).

Requirements: Joomla 5 with PHP 8.3+, Genesis 5.5 or later. No other extension is needed; in particular no video
or streaming component.

**WordPress**: build with `php bin/build wordpress-dev`, install the Genesis plugin, then `wordpress-tpl_pulse_*.zip`
under *Appearance > Themes > Add New*, and activate Pulse (or the child theme, copied to `wp-content/themes/pulse-child`).

**Grav**: build with `php bin/build grav-dev`, install the Genesis plugin and `grav-tpl_pulse_*.zip` (Admin plugin or
`bin/gpm direct-install`), and set `system.pages.theme: pulse`. The Login plugin enables the account menu; the
SimpleSearch plugin enables the header search (without it the Search Bar is hidden).

**phpBB**: build with `php bin/build phpbb-dev`, install the Genesis extension, copy the style to `styles/pulse` from
`phpbb-style_pulse_*.zip`, install it under *ACP > Customise > Styles* and make it the default style.

## Configuration

Everything is configured in the Genesis administration (*Components > Genesis*), per outline:

- **Styles**: appearance, colours for both modes, typography, shape, header, sidebar, content, footer, offcanvas,
  buttons, navigation, menu, breakpoints, and the Particle Styles (see [Style variables](#style-variables)).
- **Layout**: the sections and particles of the shell; choose a preset under *Load* (see [Layouts](#layouts-presets)).
- **Page Settings**: head assets, body classes (`genesis g-pulse-style` by default).
- **Particle Defaults**: default values of each particle for the outline.

The **sidebar navigation** uses the site's default menu unless a menu is chosen in the *Main Navigation* particle.
Menu item icons (Genesis menu item settings), headings, separators, nested items, access levels and the active item
are honoured. Additional groups (for example "Explore" or "Following" channels) are more *Sidebar Navigation*
particles in the navsidebar section, from a menu or with manual items.

## Layout regions

| Region | Section / position | Purpose |
| --- | --- | --- |
| Top navigation | `header` section | Sticky header particles. |
| Left sidebar | `navsidebar` section, module position `navsidebar` | Navigation groups; modules under them. |
| Main content | `mainbar` section | Rows: position `content-header`, system messages, component, position `content-footer`. |
| Right sidebar | `sidebar` section, module position `sidebar` | Widgets, chat placeholder, related content. |
| Content header / footer | positions `content-header`, `content-footer` | Breadcrumbs, filters, banners above/below the component. |
| App footer | `footer` section | Footer links particle. |
| Mobile navigation | the left sidebar as an offcanvas panel | Below 992px, or always with *Sidebar Overlay*. |
| Overlays and modals | `overlay` section, position `overlay`; `#pulse-toasts` | Fixed elements, Bootstrap modals and toasts. |
| Debug | position `debug` | Joomla debug output. |

Section variations (Layout Manager > section settings): *Sidebar Overlay* (`pulse-sidebar-overlay`), *Centred*,
*Narrow*, *Dense*, *Flush*, *Surface*. Block variations: *Panel*, *Panel Outline*, *Panel Accent*, *Grow*, *Push to
End*, *Hide on Mobile*.

## Layouts (presets)

| Preset | Description |
| --- | --- |
| `default` | Header, left sidebar, content, footer. |
| `home` | Front page. Joomla: fed by Joomla articles: featured hero with "up next" (featured articles), "Latest" grid (other articles, newest first), "Most viewed" carousel (by hits), then the component output; installed as the *Home* style, assign it to the home menu item. WordPress: the same from posts (sticky posts as featured, "Most discussed" by comment count). Grav and phpBB (no content source): the default shell with the page or board output. |
| `full_width` | No sidebar column; the navigation opens as an overlay at every width. |
| `left_sidebar` | As default, wider content area. |
| `right_sidebar` | Content with a right sidebar, navigation as overlay. |
| `both_sidebars` | Left navigation and right sidebar (the right one moves below the content between 992 and 1199px). |
| `centered` | Centred, width-limited content (`content.narrow-width`). |
| `dashboard` | Dense spacing, surface panels, wide content. |
| `focused` | Minimal header, no sidebars, for reading or watch pages. |
| `authentication` | Minimal header, centred card for com_users pages. |
| `_error`, `_offline`, `_body_only` | Error page, offline page and component-only output. |
| `demo_*` | Demonstration presets (see [Demonstration content](#demonstration-content)). |

Production presets contain no placeholder content. Edit `bin/builder/pulse/generate-layouts.php` and regenerate rather
than editing the YAML by hand.

## Style variables

Each Styles field becomes an SCSS variable `$<section>-<field>` (Genesis convention) and the SCSS maps them to CSS
custom properties (`themes/pulse/common/scss/pulse/styles/_tokens.scss`). Components only use the custom properties,
so no component has a hard-coded colour, and the dark and light modes are two sets of the same properties.

| Section | Fields | CSS custom properties |
| --- | --- | --- |
| Appearance | mode (dark/light/auto), remember, transitions | `data-bs-theme`, `data-pulse-appearance` on `<html>` |
| Accent | primary, primary-text, secondary, secondary-text, live, live-text | `--pulse-accent`, `--pulse-on-accent`, `--pulse-secondary`, `--pulse-on-secondary`, `--pulse-live`, `--pulse-on-live` |
| Dark / Light | page, header, sidebar, surface, card, hover, input backgrounds; text, muted, border, link, link hover, active navigation background/text, overlay, shadow | `--pulse-page-bg`, `--pulse-header-bg`, `--pulse-sidebar-bg`, `--pulse-surface-bg`, `--pulse-card-bg`, `--pulse-hover-bg`, `--pulse-input-bg`, `--pulse-text`, `--pulse-muted`, `--pulse-border`, `--pulse-link`, `--pulse-link-hover`, `--pulse-nav-active-bg`, `--pulse-nav-active-color`, `--pulse-overlay`, `--pulse-shadow-color` (and the matching `--bs-*` Bootstrap variables) |
| Font | default, title, monospace families | `--pulse-font-body`, `--pulse-font-title`, `--pulse-font-mono` |
| Typography | base size, line height, heading scale and weight, small size | `--pulse-font-size`, `--pulse-line-height`, `--pulse-h1`..`--pulse-h6`, `--pulse-heading-weight`, `--pulse-small` |
| Shape | radius, small radius, media radius, shadow, spacing, grid gap | `--pulse-radius`, `--pulse-radius-sm`, `--pulse-radius-media`, `--pulse-shadow*`, `--pulse-space`, `--pulse-grid-gap` |
| Header | height, sticky, border, blur | `--pulse-header-h` |
| Sidebar | width, collapsed width, default state, right sidebar width, border | `--pulse-sidebar-w`, `--pulse-sidebar-collapsed-w`, `--pulse-rightbar-w`, `data-pulse-sidebar` |
| Content | max width, narrow width, gutter | `--pulse-content-max`, `--pulse-content-narrow`, `--pulse-gutter` |
| Footer | background (page/surface/sidebar), border | |
| Offcanvas | width | `--pulse-offcanvas-w` |
| Buttons | radius, weight, transform, padding | `--pulse-btn-*` |
| Navigation | item height, radius, font size, active style (fill/bar/both) | `--pulse-nav-*` |
| Menu, Breakpoints | Genesis menu particle and container breakpoints | |

The default palettes meet WCAG AA contrast for text (4.5:1) and for UI boundaries (3:1) in both modes; keep that when
changing them.

## Particles

All Pulse particles are in the *Pulse* category of the Layout Manager (the showcase is in *Pulse Demo*).

| Particle | Purpose | Content source |
| --- | --- | --- |
| Sidebar Toggle | Expanded/icon-only on desktop, offcanvas below lg. | |
| Search Bar | Header search; `/` focuses it. Joomla: Smart Search (`index.php?option=com_finder&view=search`, field `q`). WordPress: site search (`s`). Grav: SimpleSearch (`<route>/query:<words>`). phpBB: `search.php?keywords=`. | |
| Action Buttons | Buttons for everyone, guests or signed-in users. | manual |
| Notifications | Header button and panel container (`data-pulse-notifications`). | manual |
| Appearance Switcher | Dark/light/auto, dropdown or segmented. | |
| Account Menu | Sign in / sign up, or avatar menu with profile, edit profile, a site menu, appearance and sign out. Without a platform account service: the sign-in/register links entered in the particle. | Joomla com_users, WordPress users, Grav Login plugin, phpBB UCP |
| Sidebar Navigation | Navigation groups with icons, headings, separators, nested items, live badges, "show more". | Joomla menu or manual |
| Section Header | Section titles with icon, subtitle and "view all". | |
| Media Grid | Card grid (vertical, horizontal, overlay, compact cards), loading and empty states, "show more". | manual or content source (Joomla articles, WordPress posts) |
| Media Carousel | Scrolling card row with buttons and scroll snapping. | manual or content source |
| Featured Media | Hero item with "up next"; plays the item's video in place (Video Player, optional muted Autoplay). | manual or content source |
| Category Cards | Category/topic tiles. | manual or content source |
| Profile Cards | Creator cards: card, compact or channel header. | manual |
| Category Navigation | Chip bar, optionally sticky. | menu or manual |
| Empty State | Icon, title, text, button. | |
| Stat Cards | Dashboard figures with trend. | manual |
| Footer Links | Footer link list and note (`{year}` is replaced). | manual |
| Component Showcase (Demo) | Every presentation component with static samples. | demo only |

Media particles map content source items as follows: title, link (`url`), image (`image.src`, `image.alt`), text,
channel (`author.name`), meta (`category.title`), date, views (`meta.hits`). No particle reads video data; future
integrations can provide items through a Genesis content provider.

All particle output is escaped by Twig (autoescape) and attribute values use `|e('html_attr')`; CSS values pass through
`css_value`/`css_url`. Text entered in particles is not trusted as HTML.

## Particle Styles

- **Core particles** (button, tabs, counters...): `common/blueprints/styles/particle-*.yaml` generated by
  `php bin/builder/generate-theme-particle-styles.php` from Pulse's accent (`accent.primary`) and light text colour.
  Those particles keep their own light surfaces (see [Known limitations](#known-limitations)).
- **Pulse particles** with a Style Source field (Media Grid, Media Carousel, Category Cards, Profile Cards) have
  theme-defined sections (`particle-mediagrid.yaml` etc.): gap, thumbnail radius, card background, title and metadata
  colours. Empty values follow the Styles and the dark or light mode; set a value to fix it for both modes.

## UI components

All in `themes/pulse/common/scss/pulse/` and shown by the Component Showcase:

| Component | Classes |
| --- | --- |
| Media cards | `.pulse-media-card` + `-vertical`, `-horizontal`, `-overlay`, `-compact`; `.pulse-thumb.ratio.ratio-16x9` (`-9x16`, `-4x3`, `-1x1`, `-3x4`); `.pulse-duration`, `.pulse-thumb-progress`, `.pulse-card-actions` |
| Profile, category, stat cards | `.pulse-profile-card`, `.pulse-category-card`, `.pulse-stat-card` |
| Grids and carousels | `.pulse-grid` (`--pulse-card-min`, `--pulse-grid-max`), `.pulse-carousel` |
| Avatars and status | `.pulse-avatar(-xs..-xl)`, `.pulse-avatar-stack`, `.pulse-status-dot.pulse-status-live/online/away/offline` |
| Badges | `.pulse-badge-live`, `-new`, `-premiere`, `-upcoming`, `-members`, `-replay`, `-glass`; `.pulse-live-dot`; `.pulse-count-badge` |
| Chips and filters | `.pulse-chip`, `.pulse-chipbar`, `.pulse-filterbar` |
| Panels | `.pulse-panel`, `-outline`, `-accent` |
| Empty and loading | `.pulse-empty`, `.pulse-skeleton(-text)` |
| Bootstrap (base CSS for cards, accordion, breadcrumb, pagination, badge, alert, progress, list group, toasts, modal, tooltip, popover, spinners and placeholders compiled by Pulse; Genesis Core ships the rest) | buttons (`btn-primary`, `-secondary`, `-secondary-soft`, `-ghost`, `-live`, `.btn-icon`), tabs, pills, breadcrumbs, pagination, forms, tables, progress, alerts, toasts, modals, dropdowns, tooltips, popovers: styled through Bootstrap's CSS variables. |

## Joomla integration and overrides

- Menus: the sidebar uses `genesis.menu` (Joomla menus, access levels, multilingual menus through Joomla's own
  language filter, active item).
- Authentication: only Joomla's com_users (login, logout with token, registration when allowed, reset, remind,
  profile). `PulseAccount` builds the URLs with Joomla's router; no custom authentication.
- ACL: menu items and modules follow Joomla access levels; the account particles show what the visitor may use.
- Smart Search: the header search submits to com_finder.
- Articles, featured, category blog and list, contacts, messages, pagination, tags, error and offline pages: styled
  with CSS on Joomla 5's own markup (`themes/pulse/joomla/scss/pulse-joomla/`). Pulse adds no PHP layout overrides
  besides the Genesis module chrome and the system message layout shared by all Genesis themes, so core and
  third-party component output stays upgrade-safe.
- Error page: `_error` preset (no sidebars). Offline page: `_offline` preset.

## Other platforms

- **WordPress**: posts, archives, single posts and pages, comments, block editor content, widgets, search and password
  forms are styled on WordPress's own markup (`scss/pulse-wordpress/`). Menus come from WordPress menus. Accounts use
  wp-login (`PulseAccount`): sign in with the current page as redirect, registration only when "Anyone can register"
  is on, profile (the author archive when the user has posts, otherwise the profile screen) and sign out with nonce.
- **Grav**: blog lists, items, modular pages, SimpleSearch results, forms and Login plugin pages are styled on Grav's
  markup (`scss/pulse-grav/`). The header search builds SimpleSearch URLs in `pulse.js` (`data-pulse-search-client`).
  Accounts use the Login plugin routes (login, registration when enabled, profile, logout with nonce).
- **phpBB**: the board is rendered by the style's prosilver templates inside the Pulse shell. `theme/colours.css`
  uses the Pulse colour tokens (`--pulse-*`), so the board follows the appearance switcher; `_phpbb-compat.scss`
  restores prosilver's defaults where Bootstrap or Pulse set others. In dark mode, names in a group colour use the
  text colour (group colours are chosen for a light page). Pulse's templates have no positive `tabindex` (prosilver's
  quick login and forms set them), so the skip link is the first Tab stop. Accounts use the UCP (login, registration unless
  disabled, profile, edit profile, logout with session id).

## Responsive behaviour

| Width | Behaviour |
| --- | --- |
| < 576px | One-column grids; header search collapses to a button that opens a full-width search; action button text is visually hidden (still read by screen readers); sign-up button hidden (available on the login page). |
| 576-767px | Two-column grids where cards fit. |
| < 992px | Left sidebar becomes an offcanvas panel; right sidebar below the content. |
| 992-1199px | Left sidebar rail; right sidebar below the content. |
| >= 1200px | Left rail and right sidebar beside the content. |
| >= 1920px | Content limited to `content.max-width` (120rem); grids add columns up to `--pulse-grid-max`, then grow cards. |

Tested widths: 320, 375, 576, 768, 992, 1200, 1400, 1920, 2560 and 3840px (no horizontal overflow, no overlapping
regions or header columns).

## Accessibility

Target: WCAG 2.2 AA.

- Skip link to `#g-mainbar`; landmarks: header, nav (each sidebar group is a labelled `nav`), main, aside, footer.
- Keyboard: every control is a button or link; visible focus rings (`--pulse-focus`); the offcanvas traps focus,
  closes with Escape and returns focus to the toggle; dropdowns, modals and tabs use Bootstrap's keyboard support;
  `/` focuses the search (not while typing).
- ARIA: `aria-expanded` on the sidebar toggle and disclosures, `aria-current="page"` on the current menu item,
  `aria-pressed` on the appearance choices, `role="status"` on empty states, `aria-busy` on loading grids.
- Icon-only controls have visually hidden text; decorative icons and images are `aria-hidden` / `alt=""`.
- Contrast: default palettes meet 4.5:1 text and 3:1 UI contrast in both modes.
- Motion: `prefers-reduced-motion` disables transitions, the live dot and skeleton animations and smooth scrolling.
- Targets: header controls are at least 40px (WCAG 2.2 target size minimum is 24px).

## JavaScript

`themes/pulse/common/js/pulse.js` (no dependencies besides Genesis' `window.bootstrap`, loaded in the footer):
appearance (with `localStorage`, other tabs and the OS setting), sidebar (Offcanvas below lg, collapsed rail on
desktop, tooltips), mobile search, carousel buttons, grid "show more", Bootstrap tooltips/popovers/toasts
initialisation, video hover previews and the featured player's autoplay. An inline script in `<head>` (page template) applies the stored appearance and sidebar state before
the first paint.

Public API: `window.Pulse.getAppearance()`, `setAppearance('dark'|'light'|'auto')`, `toast(text, options)` (text only,
no HTML), `sidebar.toggle()`. Events: `pulse:appearance`, `pulse:sidebar` on `document`.

## Testing

| Suite | Command | Pulse coverage |
| --- | --- | --- |
| PHPUnit unit | `php tests/phpunit.phar -c phpunit.xml.dist` | Architecture rules (no Nucleus, Bootstrap breakpoints), JavaScript rules. |
| PHPUnit integration | `php tests/phpunit.phar -c phpunit.integration.xml.dist` | Theme synchronisation, JavaScript consolidation, thumbnails, template identity, Particle Styles (including theme particle sections), theme pages and menus for every theme. |
| SCSS | `php bin/validate-joomla-scss.php` | Compiles `pulse.scss` and `pulse-joomla.scss`. |
| Particle Styles | `php bin/builder/generate-theme-particle-styles.php --check` | Generated core particle defaults are current. |
| JavaScript | `npm run audit-js` | Inventory and rules. |
| E2E (Playwright) | see below | Joomla (`specs/pulse.spec.ts`): shell, sidebar, offcanvas, appearance, persistence, search, accounts, Joomla pages, components, responsive widths, axe-core WCAG 2.2 A/AA in both modes, screenshots. WordPress, Grav and phpBB (`specs/pulse-platforms.spec.ts`): shell, search, guest links, sign in and out, appearance and persistence, offcanvas, axe-core in both modes. |

E2E on a separate local environment (ports on 127.0.0.1 only, removed afterwards):

```bash
php bin/composer-install && php bin/build joomla-dev
COMPOSE_PROJECT_NAME=genesis-e2e-pulse E2E_JOOMLA_PORT=18091 \
GENESIS_E2E_THEME=pulse GENESIS_BUILD_SUFFIX=dev-feature-genesis-pulse E2E_PLATFORMS=joomla \
  node tests/e2e/scripts/run.mjs -- specs/pulse.spec.ts

php bin/build wordpress-dev && php bin/build grav-dev && php bin/build phpbb-dev
GENESIS_E2E_THEME=pulse GENESIS_BUILD_SUFFIX=<suffix> E2E_PLATFORMS=wordpress,grav,grav2,phpbb \
  node tests/e2e/scripts/run.mjs -- specs/pulse-platforms.spec.ts
```

`docker/testing/provision/joomla-theme-pulse.sh` creates one template style per preset and the *Pulse Demo* menu
(demo pages, login, registration, reset, Smart Search, category blog and list). Screenshots are written to
`tests/e2e/artifacts/pulse-screenshots/<viewport>-<page>-<mode>.png`; visual baselines are in
`tests/e2e/specs/__screenshots__/<os>/joomla-chromium-*/pulse-*.png`.

## Demonstration content

Static fixtures only, clearly separated from production:

- Presets `demo_home`, `demo_browse`, `demo_watch`, `demo_channel`, `demo_dashboard`, `demo_states`,
  `demo_components` (manual particle items; links are `#`).
- Images and videos in `themes/pulse/common/images/demo` (made for the theme, no third-party content): SVG avatars,
  banners and categories; JPEG thumbnails and silent H.264 MP4 loops in `media/` (about 3 MB), drawn procedurally and
  recorded in headless Chromium by `node bin/builder/pulse/generate-demo-media.mjs`. `demo_home` plays a featured
  stream (muted autoplay), and its live, recommended and short cards preview their video on hover.
- Sample menu *Pulse Demo* (`joomla/install/menus.yaml`), installed only on request.

To remove the demonstration: delete the *Pulse Demo* menu and the *Pulse - Demo - ...* template styles. The
production presets never reference demo content.

## Future integration

Pulse is ready for, but does not implement, a streaming platform:

- **Content**: provide items to Media Grid / Carousel / Featured / Category Cards with a Genesis content provider
  (`docs/architecture/content-providers.md`); the mapping fields above (title, url, image, author, category, hits)
  are what the cards show. Status (`live`), viewers, duration, progress and badges are item fields of the card macro
  (`common/particles/pulse/macros.html.twig`).
- **Notifications**: fill `[data-pulse-notifications-list]` and the count badge from a future component; the panel
  markup is a stable contract.
- **Toasts**: `window.Pulse.toast('Saved')` or Bootstrap toasts in `#pulse-toasts`.
- **Watch page**: Featured Media plays a video file with the browser's controls (`demo_watch`); a future player
  component (streaming, captions, quality) can replace `.pulse-player`. The right sidebar is reserved for chat or
  "up next".
- **Video previews**: any card item with a `video` value gets `data-pulse-preview`; content providers can map a field
  to `video` the same way they map `image`.
- **Account**: extend the account menu with a Joomla menu (profile pages of future components).
- **Modules**: positions `content-header`, `content-footer`, `navsidebar`, `sidebar`, `overlay`.

## Known limitations

- Core (engine) particles such as Pricing, Testimonials or Accordion keep their own light surfaces in dark mode; their
  Particle Styles accept hex colours only (one value for both modes). Use the Pulse particles or set their colours.
- `genesis.platform.searchForm()` on Joomla builds a com_search form, which Joomla 4+ no longer has; Pulse's search
  bar uses Smart Search directly and only falls back to that form when its action is emptied.
- Grav without the Login plugin has no account service: the Account Menu shows the sign-in and register links entered
  in the particle, and Action Buttons treat every visitor as a guest. Without the SimpleSearch plugin Grav has no site
  search, and the Search Bar renders nothing (unless an action is set in the particle).
- Grav and phpBB have no Genesis content provider: media particles there use manual items, and their `home` preset
  is the default shell.
- Videos are files only (MP4/WebM URLs); there is no streaming (HLS/DASH), captions track or audio in the
  demonstration clips. Joomla articles have no video field, so the `home` preset shows thumbnails without previews.
