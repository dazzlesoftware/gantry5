# Installing built Genesis packages on WordPress

## Requirements

- A supported WordPress installation
- PHP 8.3 or newer
- Administrator access and a current backup

## Install the Genesis plugin

1. Sign in to WordPress Admin.
2. Open **Plugins > Add New Plugin > Upload Plugin**.
3. Upload `wordpress-pkg_genesis_v<version>.zip` without extracting it.
4. Select **Install Now**, then **Activate Plugin**.
5. Confirm that the Genesis administration entry appears in WordPress Admin.

For an upgrade, upload the newer ZIP and allow WordPress to replace the installed plugin when prompted.

## Install a Genesis theme

1. Open **Appearance > Themes > Add New Theme > Upload Theme**.
2. Upload `wordpress-tpl_genesis_<theme>_v<version>.zip` without extracting it.
3. Select **Install Now**, then preview or activate the theme.
4. Clear any WordPress page cache or reverse-proxy cache.

Install and activate the Genesis plugin before activating a Genesis theme.

## Outline import and widgets

The Genesis **Import** page imports an outline export file. From a WordPress export file, each
sidebar of the file gets the widgets of the file, in its order; the sidebar's other widgets become
inactive widgets (**Appearance > Widgets > Inactive Widgets**). Importing the same file again, or a
newer export of the same site, does not duplicate widgets (`Genesis\WordPress\WidgetImporter`):

- Every exported widget carries its source: the Genesis id of the exporting installation (option
  `genesis_site_id`, created once) and its widget id. A widget created by an import keeps that
  identity and the hash of the settings it received (instance key `genesis_import`, kept when the
  widget is edited in WordPress).
- A widget imported before and **not changed on this site** is updated with the file's settings
  (or left as it is when they are the same).
- A widget imported before and **edited on this site** since is kept as edited.
- A widget imported before and **deleted** is created again.
- **Widgets that were not created by an import are never overwritten.** An export file of another
  installation never maps to the local widget that has the same id (each installation numbers its
  widgets on its own). An export file of this installation brings back the widget it came from,
  without changing it when its settings differ (reported as a conflict).
- Export files made before widgets had a source are matched by their settings.
- **Import the widgets as copies** (option of the Import page) adds every widget of the file as a
  new, independent widget, as earlier versions did.

After the import, the page lists how many widgets were created, updated, already up to date,
kept because they were changed on the site, not overwritten (conflicts), or added as copies.
Tests: `tests/integration/Admin/Controller/WordpressWidgetImportTest.php` and
`WordpressImportExportTest.php`.
