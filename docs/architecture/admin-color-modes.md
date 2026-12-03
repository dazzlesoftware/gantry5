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
same two selectors (Joomla: `joomla-admin/_color-modes.scss`, `body-bg` and `brand-text`).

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
| Grav 2 (Admin2) | light, dark or system, kept in Admin2's own (SPA) state | light: the standalone `/admin/genesis` page does not read Admin2's preference yet, and the Grav platform stylesheet (`grav-g-admin.css`) is not tokenised |
| phpBB 3.3 ACP | none | light |

Because the tokens are inherited from `<html>`, everything the scripts add later (modals and popovers appended to
`[data-genesis-container]`, tooltips appended to `<body>`, toasts) follows the mode too, and a change of the
attribute restyles the page without a reload. `color-scheme: dark` is set on the container in dark mode for native
controls (scrollbars, select lists, date inputs).

## Tests

- `tests/integration/Admin/AdminColourContrastTest.php` resolves the tokens of the compiled CSS: the same
  selector-based pairs in both modes, every dark text/surface pair (WCAG AA 4.5:1, input borders 3:1), and that
  every used token is defined in both modes.
- `tests/js/admin/main-boot.test.js`: `main.js` leaves the host's colour mode alone.
- `tests/e2e/specs/admin-color-modes.spec.ts`: Joomla in both appearances, axe-core and screenshots of every
  major screen, live switch.

## Adding a colour

Use an existing token when the role matches. Otherwise add `'<name>': (<light>, <dark>)` to the map (check the
dark value against the surfaces it is used on, and add the pair to `darkTokenPairs()` in the contrast test).
Do not write `[data-bs-theme="dark"] .component { ... }` rules.
