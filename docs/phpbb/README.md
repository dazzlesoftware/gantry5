# Installing built Genesis packages on phpBB

## Requirements

- phpBB 3.3 or newer
- PHP 8.3 or newer
- Filesystem access to the phpBB installation and a current backup

## Install the Genesis extension

1. Disable the existing Genesis extension before upgrading it: open **ACP > Customise > Manage extensions** and select **Disable**. Do not select **Delete data** for a normal upgrade.
2. Extract `phpbb-ext_dazzlesoftware_genesis_v<version>.zip`.
3. Copy the extracted `dazzlesoftware/genesis` directory to `<phpbb-root>/ext/dazzlesoftware/genesis`. The final file `<phpbb-root>/ext/dazzlesoftware/genesis/composer.json` must exist; avoid an extra nested directory.
4. Remove the previous extension files first when upgrading, then place the new directory at the same path. Keep the extension disabled while replacing files.
5. In **ACP > Customise > Manage extensions**, enable **Genesis**.
6. Purge phpBB's cache from the ACP **General** page.

The built extension contains its runtime dependencies. Do not run Composer inside the live phpBB installation.

## Install a Genesis style

1. Extract `phpbb-style_<theme>_v<version>.zip`.
2. Copy the extracted `<theme>` directory to `<phpbb-root>/styles/<theme>`. Confirm that `<phpbb-root>/styles/<theme>/style.cfg` exists.
3. Open **ACP > Customise > Style management > Install Styles** and install the style.
4. Make it the default style if required, then purge phpBB's cache.

Install and enable the Genesis extension before installing a Genesis style. Before replacing an active style during an upgrade, temporarily switch the board's default to another installed style.

## Navigation of a Genesis style

Genesis renders the page around phpBB's board (logo, menus, footer); phpBB's own navigation bar stays inside
the board.

- **Genesis menu.** The menu items of a Genesis menu on phpBB are the board's pages
  (`Genesis\phpBB\MenuSource`, `Genesis\Framework\Menu`): the board index with the categories and forums the
  visitor may see as its submenu, the FAQ, the search, the member list and the team page, each only when phpBB
  would link it for the visitor (the same permissions as phpBB's `page_header()`). The page shown is the active
  item (a topic marks its forum). The Menu Manager (ACP > Board Configuration > Genesis > Menu) changes their
  titles, icons and order, and adds particles; a menu of type *custom* has only the items made there. Argon's
  phpBB layout has the Menu particle in the Navigation row and the Mobile Menu in the offcanvas: below the
  mobile menu breakpoint the menu opens from the offcanvas toggle.
- **phpBB's navigation bar** (`navbar_header.html`, `navbar_footer.html` of the style): quick links, FAQ,
  ACP/MCP, notifications, private messages, the user menu, login and registration, the breadcrumbs and the
  search box. Its lists are inside `<nav>` landmarks (named by the extension's `genesis_frontend` language
  file), its dropdown toggles report their state (`aria-expanded`) and close with Escape (`forum_fn.js`).
- **Upgrading a board** whose outline was saved before the Menu particle existed: the saved layout
  (`styles/<theme>/custom/config/default/layout.yaml`) keeps its old Navigation row. Add the Menu particle in
  the Layout Manager, or load the *default* preset.

The style's stylesheets (prosilver's, in `styles/<theme>/theme`) apply to phpBB's page only: it is wrapped in
`<div id="phpbb">` (prosilver's `<body id="phpbb" class="nojs ...">`, which Genesis renders) and their selectors
are scoped with `:where(#phpbb)`, which adds no specificity. Bootstrap's and the theme's base styles are
reconciled with prosilver's in `scss/_phpbb-compat.scss`. phpBB's navigation bar has the class `phpbb-navbar`
(Bootstrap's `.navbar` is Genesis' menu).

## Build only phpBB packages

From `bin/builder`, run:

```console
vendor\bin\phing -f build.xml phpbb-prod
```

The extension and style ZIP files are written to `dist` at the repository root.
