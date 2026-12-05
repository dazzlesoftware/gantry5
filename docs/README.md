# Genesis package installation

Choose the guide for the platform where you want to install a built Genesis package:

- [Grav](grav/README.md)
- [Joomla](joomla/README.md)
- [WordPress](wordpress/README.md)
- [phpBB](phpbb/README.md)

The package ZIP files are created in the repository's `dist` directory. Do not rename or rearrange folders inside the archives before installation.

## Architecture

- [Genesis Core architecture](architecture/genesis-core.md): the Bootstrap 5 based rendering engine that replaced Nucleus, breakpoints, the Genesis layout layer and migration notes.
- [Platform isolation and dynamic particle content](architecture/content-providers.md): how shared code stays CMS independent, the content provider system (Joomla articles, Genesis Academy/Blog/Codex, WordPress post types), particle content sources, writing content particles and registering third-party providers.
- [Layout manager](architecture/layout-manager.md): rearranging layouts without drag and drop (actions menus, click-to-move, Move To, the reorder tree, shortcuts), Bootstrap row and column settings, the structure rules and the operations API.
- [Outline export and import](architecture/outline-import-export.md): the archive format, what each platform imports, and the Joomla options (menus, assignments, the validated SQL subset).

## Themes

- [Genesis Pulse](themes/pulse/README.md): the Bootstrap application-shell theme for video sharing and live-streaming sites (Joomla), with its [implementation checklist](themes/pulse/CHECKLIST.md).

## Testing

- [Running and writing tests](../tests/README.md): `php bin/test` runs the static and integration suites on PHP 8.3, 8.4 and 8.5.
