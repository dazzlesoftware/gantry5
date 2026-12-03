# Installing built Genesis packages on Joomla

## Requirements

- A supported Joomla installation
- PHP 8.3 or newer
- A current backup of the site

## Install the Genesis framework

1. Sign in to the Joomla administrator interface.
2. Open **System > Install > Extensions**.
3. Upload `joomla-pkg_genesis_v<version>.zip` without extracting it.
4. Wait for Joomla to finish installing every extension in the package.
5. Open **System > Manage > Extensions** and verify that the Genesis system plugin is enabled.

The package installs the Genesis component, library, plugins, particle module, and shared media files together. Use the same upload procedure to upgrade an existing installation.

## Install a Genesis template

1. Open **System > Install > Extensions**.
2. Upload `joomla-tpl_genesis_<theme>_v<version>.zip` without extracting it.
3. Open **System > Site Templates > Styles**.
4. Select the installed Genesis template and make it the default, or assign it to selected menu items.
5. Clear Joomla's cache after changing templates.

Install the Genesis framework package before installing or enabling a Genesis template.

## Import outlines from another site

The Outlines page of Genesis has **Export** and **Import**. On Joomla every imported outline becomes a
new template style. The Import page can also create the menus of the archive, assign the menu items
of each outline to its new style, and (Super Users only) run the archive's `custom.sql` when every
statement is an allowed INSERT, REPLACE or UPDATE. All three are off by default; see
[Outline export and import](../architecture/outline-import-export.md) for what each does and what
the SQL may contain.
