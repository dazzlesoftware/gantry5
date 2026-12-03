# Outline export and import

The Outlines page links to **Export** (a zip archive of the site's outlines) and **Import** (the
upload form). `Html\Export` and `Html\Import` (src/classes/Genesis/Admin/Controller/Html) do the
HTTP part; the platform `Exporter` and `Importer` classes decide what goes into an archive and
what an import writes. Both pages need the file manager permission (`filemanager.manage`; on
Joomla `core.admin` of com_templates or com_genesis), and every POST carries the security token of
the administration (the Joomla router checks the form token of the URL, WordPress a nonce).

## Archive

```
export.yaml                          manifest: genesis (version, format), platform, theme
outlines/outlines.yaml               outline titles, presets (Joomla: style id, home)
outlines/<outline>/<file>.yaml       outline configuration (index, layout, styles, page/*, particles/*, assignments)
menus/<menu>.yaml                    menu settings (Joomla: the Genesis menu items, for the Grav page conversion)
positions/...                        module positions
content/<id>-<alias>.yaml            Joomla articles (for the Grav page conversion)
files/<stream>/<path>                media files the configuration refers to
joomla/menus.yaml                    Joomla: menus and menu items with portable identities
joomla/mysql/custom.sql              Joomla: a quickstart dump for an empty site
```

`OutlineArchive` (src/classes/Genesis/Component/Outline) reads and checks archives: entries
outside the import folder, symbolic links, too many or too large entries, invalid YAML and media
files of other types are refused before anything is written.

## Joomla

On Joomla an outline is a template style (`#__template_styles`) with its configuration in
`genesis-config://<style id>/`. The import never changes an existing style:

- Every outline of the archive becomes a **new template style** of the theme (Table API, as the
  Outlines page creates styles). Its title comes from `outlines.yaml`; layout and atom
  inheritance by outline name is changed to the new style ids. An imported style is never the
  default style.
- The base and system outlines (`default`, `_error`, `_offline`, `_body_only`) replace their
  configuration.
- Importing the same archive again creates new styles again (styles have no identity that
  survives an export: their ids belong to the exporting site).

The Import page offers three Joomla options. Each needs its own permission
(`Platform::authorize()`); an option the user may not use is not shown and is refused (403) if
posted. Archives of other platforms import the outlines only.

### Menus (option "Import the Joomla menus", off by default; `import.menus`: core.create and core.edit of com_menus)

`joomla/menus.yaml` lists the site menus (client 0) and their items (not trashed) in menu order:

```yaml
menus:
  mainmenu: { title: Main Menu, description: '' }
items:
  - { id: 101, menutype: mainmenu, parent: 0, title: Home, alias: home, path: home, type: component,
      link: 'index.php?option=com_content&view=featured', component: com_content, language: '*',
      published: 1, access: 1, browserNav: 0, home: 1, img: '', note: '', params: {...} }
  - { id: 105, menutype: mainmenu, parent: 102, ... }   # parent: archive id of the parent, 0: first level
```

`MenuImport` (shared, pure PHP) with `Genesis\Joomla\Import\MenuStore` (Joomla Table API):

- Missing menu types are created; existing ones are not changed.
- An item the site already has is **used as it is**: same menu, path and language; else the same
  menu, mapped parent and language with the same alias (or the alias with `-<n>` an earlier import
  gave it, with the same type and link). A second import of the same archive creates nothing.
- Other items are created as the **last child of their parent**, in archive order, so the tree
  and the order are kept. **Archive ids are never used**: every new item gets a site id and the
  import maps archive id => site id. An alias already used at that level (Joomla's rule, also
  the first-level aliases `component` and site folder names) becomes `alias-2`, `alias-3`, ...
- Alias items (`Menu Item Alias`) point to the site id of their target; without one, the target
  is emptied and reported.
- Items of a component the site does not have (or that is disabled), and children of items that
  were not imported, are skipped and reported. Items are never the home page (one per language
  on a Joomla site); an unknown access level becomes Public.
- Component links keep the ids of the exporting site (`...&view=article&id=3`): the report lists
  them, as the articles and categories are not imported.

### Assignments (option "Import the assignments", off by default; `import.assignments`: core.edit of com_menus and core.edit.state of com_templates)

`outlines/<outline>/assignments.yaml` lists the menu items that use the style of the outline:

```yaml
menu:
  - { id: 102, menutype: mainmenu, path: blog, alias: blog, language: '*', link: 'index.php?...', title: Blog }
```

`AssignmentImport` assigns each item to the new style of its outline (`#__menu.template_style_id`):
the site id that the menu import mapped its archive id to, else the item of the same menu with
the same path (and language), else - for archives of older versions, which only have routes
(`page: [{<route>: 1}]`) - the only item of the site with that path. Items that are missing or
ambiguous are **reported, not imported**; the import does not fail because of them. An item that
was assigned to another style is reassigned.

### SQL (option "Run the SQL of the file", off by default; `import.sql`: Super Users, core.admin)

`joomla/mysql/custom.sql` runs only when a Super User ticks the option. `SqlImportValidator`
parses the whole file first; **one refused statement refuses the archive** (400, with the line and
the reason of the first five) before any style, file or menu is written. The SQL that runs is
never the text of the file: `SqlRunner` builds each statement from its parsed table, columns and
values (`SqlImportValidator::toSql()`, the site prefix, `quoteName()` and `quote()` of the
database driver) and runs them in one transaction after everything else.

Allowed, and nothing else (keywords in any case):

```sql
INSERT [IGNORE] INTO `#__table` (`col`, ...) VALUES (literal, ...)[, (literal, ...)]...;
UPDATE `#__table` SET `col` = literal[, ...] WHERE `key` = literal[ AND `key` = literal];
```

- Tables: `categories`, `contact_details`, `content`, `content_frontpage`, `fields_values`,
  `menu`, `menu_types`, `modules`, `modules_menu`, `workflow_associations`, written in backticks with the prefix placeholder (`` `#__content` ``,
  lower case). Not users, groups, view levels, assets, extensions, update sites, sessions,
  scheduler tasks, mail templates, tags (a nested set that is not rebuilt) or any other table.
- Literals: strings (`'...'` or `"..."`, MySQL escapes), decimal numbers, `NULL`. No functions
  (`LOAD_FILE`, `SLEEP`, `BENCHMARK`, ...), variables, sub-queries, column references, operators,
  hexadecimal/bit literals or charset introducers.
- Column lists are required, each column once, and must exist in the table.
- An `UPDATE` changes **one row**: its `WHERE` compares exactly the key of the table with ids
  (`id`; `content_frontpage`: `content_id`; `fields_values`: `field_id` and `item_id`;
  `modules_menu`: `moduleid` and `menuid`; `workflow_associations`: `item_id` and `extension`),
  and it cannot change the key, `lft`, `rgt`, `level` or `path`. On `menu`, `menu_types` and
  `modules` it only changes site rows (`AND client_id = 0` is added); on nested-set tables never
  the root (`AND id > 1`).
- `REPLACE` is refused (it deletes and replaces existing rows); `INSERT IGNORE` keeps them.
- `client_id` may only be 0; `asset_id` only 0 or NULL; the root node (id 0/1) of `menu` and
  `categories` is never written.
- Menu items and categories are placed by `parent_id` only: an `INSERT` names a `parent_id` of 1
  or more and no `lft`, `rgt` or `level`; the parent must be an existing site item or one the file
  inserts before. The rebuild computes the tree positions and paths, so every item is reachable.
- Menu items: `link` is empty, `index.php?...` or an `http(s)://` URL (no `javascript:` or
  `data:`); `home` stays 0.
- `fields_values` only for fields of articles, categories and contacts (`com_content.*`,
  `com_contact.*`), never user fields.
- Comments only on their own lines between statements (`# ...`, `-- ...`); block comments
  (also `/*! ... */`) and comments inside a statement are refused.
- Outside strings only ASCII letters, digits, space, tab, line breaks and `( ) , ; = `` ` ``
  (plus `-` and `.` in numbers): NUL bytes, other control characters and Unicode look-alikes
  of quotes or semicolons are refused. The file must be valid UTF-8, at most 16 MB and 10000
  statements.
- Refused: every other statement (`SELECT`, `SET`, `TRUNCATE`, `DELETE`, `DROP`, `ALTER`,
  `CREATE`, `LOAD DATA`, `CALL`, `GRANT`, ...), `INSERT ... SELECT`, `ON DUPLICATE KEY UPDATE`,
  `INTO OUTFILE`, database-qualified names, hard-coded prefixes.

The checks that need the site (columns, parents, field contexts: `SqlRunner::check()`) also run
before anything is written. After the statements the nested sets of `menu` and `categories` are
rebuilt in the same transaction; a database error or a failed rebuild rolls everything back and is
reported (the outlines are already imported). The caches are cleaned after the commit.

**Trust.** The allowed statements still write site content: article and module HTML, menu items,
access levels of the rows they write. Run the SQL of archives you trust only, as you would install
an extension (the option is limited to Super Users for that reason). These rules were tightened
after a security review (2026-12-03): one row per `UPDATE`, no `REPLACE`, no forged tree
positions, no script links, no home page change, no user field values.

**The `custom.sql` that the Joomla Exporter writes is always refused**: it is the quickstart
dump of Gantry 5 for an *empty* site (`TRUNCATE` of the menus and content, `SET`,
`SELECT @variable`, rows of `#__extensions` and `#__update_sites` with fixed ids). Running it on
an existing site would delete its content and install extension rows; none of it can be made
safe statement by statement. The option is for SQL written for an import (content rows with
`INSERT`/`UPDATE` into the tables above). The menus of an archive are imported by the menu
option instead.

### Modules and articles (not imported)

- **Articles and categories** need more than their rows: assets (permissions), workflow stages
  and associations, tags, custom fields, versions, the category tree, and the ids that menu
  links and modules refer to. The archive's `content/*.yaml` is a rendering-oriented
  representation (used by the Grav page conversion) without those parts; importing it with the
  Joomla models would create content whose permissions and workflow do not match the source,
  and the links of the imported menu items would still point to the source ids. Joomla's own
  tools (or the SQL option for prepared rows) are the right path.
- **Modules** are configured per site (positions of the target template, menu assignments by
  site menu ids, module types that may not be installed); the Genesis particles of an outline
  are part of its layout and are imported with it.

## Other platforms

- WordPress, Grav, phpBB: the archive replaces the outlines (and menus, positions or widgets of
  the same platform); assignments are imported only from archives of the same platform.
- Grav: the option "Convert the Joomla menus and articles to pages" (off by default) turns the
  menus and articles of a Joomla archive into pages, after deleting all pages.

## Tests

- `tests/integration/Component/Outline/SqlImportValidatorTest.php`: accepted statements and how
  they are rebuilt; refused files (stacked statements, comments, `DROP`, `INTO OUTFILE`,
  `LOAD_FILE`, `SLEEP`, prefix escapes, Unicode look-alikes, NUL bytes, ...).
- `tests/integration/Component/Outline/MenuImportTest.php`: fresh site, existing items,
  repeated import, conflicting ids and aliases, missing components and parents, assignments.
- `tests/integration/Admin/Controller/JoomlaImportTest.php`: the Import page with the Joomla
  options, permissions, refused SQL, reports.
- `tests/e2e/specs/admin-import-export.spec.ts`: export and import on every platform; on Joomla
  also the menus, assignments and SQL options against a real site.
