# Administration colour modes

The Genesis administration has a light and a dark colour mode. It has no appearance switch of its own: the
host administration decides, through Bootstrap's colour-mode attribute `data-bs-theme` on an ancestor
(normally `<html>`).

## Tokens

`platforms/common/scss/admin/_color-modes.scss` defines every surface, text, border and state colour of the
administration as a CSS custom property, `--g-admin-<name>`, from one Sass map (`name: (light, dark)`):

```scss
:root, [data-bs-theme="light"] { --g-admin-surface: #fff; ... }   // the historical colours
[data-bs-theme="dark"]          { --g-admin-surface: #1f272f; ... }
```

The shared stylesheets (`platforms/common/scss/admin/*`, compiled to `g-admin.css`) use the tokens
(`background: var(--g-admin-surface)`) instead of literal colours, so a mode is only a set of values: no
per-component overrides, no `!important`. Platform stylesheets set the platform values of a few tokens with the
same two selectors (Joomla: `joomla-admin/_color-modes.scss`, `body-bg` and `brand-text`), and add tokens for the colours
only their stylesheet uses (Grav: `grav-admin/_color-modes.scss`, `grav-*`, `brand-text` and the `alert-*` colours of the
genesis-core alerts; light values are Grav's historical colours).

Groups: page and surfaces (`body-bg`, `main-bg`, `surface`, `surface-muted`, `surface-subtle`, `surface-sunken`,
`surface-strong`, `surface-hover`, `surface-raised`), text (`text`, `text-soft`, `text-secondary`, `text-muted`,
`text-subtle`, `text-faint`, `text-disabled`, `heading`), accent as text (`link`, `link-hover`, `link-alt`), borders,
form controls (`input-*`), the outline navigation (`navbar-*`), the footer (`footer-*`), overlays and shadows,
layout manager canvas (`lm-*`), badges, selected items and options, status/category text (`danger-text`,
`update-text`, `atom-text`).

Accent colours that carry white text (buttons, the header, layout manager blocks, toasts, tooltips) are the same
in both modes. The accent used *as text* on a surface has its own token with a lighter dark value.

## Where the mode comes from

| Administration | Appearance | Genesis |
| --- | --- | --- |
| Joomla 5/6 (Atum) | Light, dark, or the operating system's (default); user setting in the profile's accessibility settings. Atum sets `data-bs-theme` and `data-color-scheme` on `<html>` (server side from the setting or the `osColorScheme` cookie, then `template.js` follows `prefers-color-scheme` live) | follows it |
| WordPress | none (admin colour schemes are accent palettes on a light page) | light |
| Grav 1.7 (Admin 1.10) | none (whitelabel colour scheme: fixed colours) | light |
| Grav 2 (Admin2) | Light, dark or the operating system's (default); user setting on Admin2's settings page, with a site default. Admin2 saves both on the server through the API plugin (`colorMode` in `user/config/admin-next.yaml` `ui.defaults` and in the account file, `admin_next.preferences`) | follows it (below) |
| phpBB 3.3 ACP | none | light |

Grav 2: the Genesis administration is a standalone page (`templates/genesis_admin2.html.twig`), not inside Admin2's
application, so it reads the setting itself: `Standalone::colorMode()` resolves it on the server as Admin2 does (the
user's value, else the site default, else the operating system's; `Access::colorMode()`), through the API plugin's
`PreferencesResolver`. Light or dark: `data-bs-theme` is in the HTML (no flash of the other mode). The operating
system's: `<html data-genesis-color-mode="system">`, and `admin/js/admin2-color-mode.js` (loaded in `<head>` from a
file, no inline script) sets `data-bs-theme` from `prefers-color-scheme` before the first paint and follows its
changes. Admin2's browser cache of the setting (localStorage `grav_admin_boot_cache`) is not read: the server is the
source Admin2 itself syncs to. A setting changed in Admin2 applies to the Genesis page on its next load.

Because the tokens are inherited from `<html>`, everything the scripts add later (modals and popovers appended to
`[data-genesis-container]`, tooltips appended to `<body>`, toasts) follows the mode too, and a change of the
attribute restyles the page without a reload. `color-scheme: dark` is set on the container in dark mode for native
controls (scrollbars, select lists, date inputs).

## Tests

- `tests/integration/Admin/AdminColourContrastTest.php` resolves the tokens of the compiled CSS: the same
  selector-based pairs in both modes, every dark text/surface pair (WCAG AA 4.5:1, input borders 3:1), and that
  every used token is defined in both modes.
- `tests/integration/Grav/Admin2AccessTest.php`: Admin2's setting resolution (user, site default, system).
- `tests/js/admin/main-boot.test.js`: `main.js` leaves the host's colour mode alone.
- `tests/js/grav/admin2-color-mode.test.js`: the operating system's mode on the Grav 2 page, live.
- `tests/e2e/specs/admin-color-modes.spec.ts`: Joomla and Grav 2 in both appearances, axe-core and screenshots of
  every major screen, live switch; Grav 2's own light and dark setting (`@mutating`); WordPress, Grav 1.7 and phpBB
  stay light with a dark operating system.

## Adding a colour

Use an existing token when the role matches. Otherwise add `'<name>': (<light>, <dark>)` to the map (check the
dark value against the surfaces it is used on, and add the pair to `darkTokenPairs()` in the contrast test).
Do not write `[data-bs-theme="dark"] .component { ... }` rules.
