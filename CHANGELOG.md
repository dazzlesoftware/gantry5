# 1.0.0

## Layout manager rearrangement (unreleased)

1. [Common](#common)

   1.

      - Added rearranging layouts without drag and drop: an actions menu on every element (configure, move, move to, move up/down/left/right/first/last, duplicate, enable/disable, responsive settings, delete; only the possible entries), click-to-move with insertion slots (keyboard and touch, Escape cancels), a Move To dialog (region, section, row, position) and a Reorder tree (search, expand/collapse, multi-select, inherited/locked/system/disabled flags, Alt+arrow moves).
      - Added row header buttons (move up, move down, move) and row moves between sections; sections and containers can be swapped.
      - Added Bootstrap row settings (id, classes, gutters, horizontal and vertical alignment) and column settings per breakpoint (width 1-12, automatic or fill, offset, order, vertical alignment), rendered as Bootstrap classes on the frontend.
      - Added Ctrl/Cmd+Z, Ctrl/Cmd+Shift+Z and Ctrl+Y for undo and redo, an unsaved changes indicator and screen reader announcements for every change.
      - Removed the legacy drag and drop of the Layout Manager (draggable particles, rows, columns and sections, drop placeholders, drag handles, resize rails, the trash drop zone and the drag toggle). The menu manager and the positions page keep theirs.
      - Changed: click-to-move shows its insertion indicators on an overlay above the layout, so nothing moves or resizes while choosing a destination and Cancel restores the layout exactly.
      - Added Add particle to the menus of rows, columns, sections, containers and divs: search, choose the particle, choose where it goes, then its settings open.
      - Added Wider / Narrower column (one twelfth, traded with one neighbour) and Equal / Reset column widths for rows.
      - Added left/right (side by side) and up/down (stacked) move buttons under each particle's name, showing only the possible moves.
      - Changed: every structural change goes through one operations layer (`lm/operations.js`, rules in `lm/structure.js`) that prevents circular nesting, duplicate ids, orphaned rows and columns and rows over 12 columns, and records one undo step per change. See `docs/architecture/layout-manager.md`.
      - Changed: a section keeps an empty row when its last row is deleted or moved away; particles can be stacked in a column that holds one particle.
      - Fixed applying particle settings overwriting the column layout values (sizing, offset, order, alignment) of its column.

## Content providers and platform isolation (unreleased)

1. [Common](#common)

   1.

      - Added content providers: content particles now have a Content Source setting, either Manual Content (default, unchanged behaviour) or content from the CMS. Providers: Joomla Articles; Genesis Academy, Blog and Codex posts (Joomla, only when installed); WordPress posts, pages and custom post types.
      - Added the shared content model (`ContentItem`), `ContentQuery`, `ContentProviderRegistry` and the `genesis.content` Twig service, with CMS-native, permission- and language-aware caching.
      - Added a public provider API: Joomla event `onGenesisContentProviders`, WordPress action `genesis_content_providers`, Genesis event `content.providers`.
      - Added searchable, asynchronous item, category, tag and author selectors, and `show_when` conditional fields in particle forms, so only the options supported by the selected source are shown.
      - Gave Articles Scroller, Accordion, Content Carousel, Content Carousel Pro, Dynamic Tabs, Image Carousel, Swiper Carousel, Timeline, Team Carousel, Testimonial Carousel and Testimonial Card a content source. Particles showing CMS content skip the static particle HTML cache, so edits and access permissions always apply. Articles Scroller's former Current Platform settings are migrated automatically.
      - Removed platform branches from shared code: Articles Scroller, the admin dark mode toggle, file uploads and theme export now go through platform adapters.
      - Fixed the icon picker on Joomla, Grav and phpBB (icon lists exited unless WordPress was loaded).
      - Fixed the Content Source setting being empty in the WordPress administration: the admin router replaced the `content` service with the outline Content settings, now `admin_content`.
      - Fixed Joomla outline switching and layout saving failing with a `StyleHelper::getStyle()` / `update()` type error: outline ids are strings.
      - Fixed saving assignments on Joomla failing with "No subject given for the onContentCleanCache event", and with a type error when no default assignment was posted.
      - Fixed the site failing with a `CompiledConfig::loadFile()` type error once an outline with a numeric id (all Joomla outlines) has saved assignments.
      - Fixed Joomla outlines failing with "`Layout::index()` / `Layout::instance()`: Argument #1 ($name) must be of type string, int given": outline ids are array keys, where PHP makes numeric ids (all Joomla outlines) integers. The layout and atom entry points accept both; outlines inheriting from numeric outlines load again.
      - Fixed loading a layout preset with "keep particles" failing with "Cannot use object of type stdClass as array" (responsive columns posted by the layout manager), and warnings for posted sections without inheritance or children.
      - Fixed the error page handler failing with its own type error (`SystemFacade::setHttpResponseCode()`) and hiding the original error.
      - Restored `accordion.js` for the accordion overrides of 13 themes (Apex, Axiom, Bastion, Castora, Celestia, Citrine, Cognita, Lumina, Morphos, Relic, Umber, Virelia, Vortex), which loaded a removed script.
      - Added `php bin/test`: runs the tests on PHP 8.3, 8.4 and 8.5 (CI too). Tests are organised per PHP version: `tests/php83` (baseline; now also compiles every PHP file of every platform), `tests/php84` and `tests/php85` (what each version deprecates, checked in the source of every platform), plus `tests/integration`, which runs the real classes with their libraries on a test platform and loads every shared class. Checks of the git-ignored `local-notes/` registers are skipped when the folder is missing. `php83-tests` scripts are now `php-tests`. See `tests/README.md`.
      - **Security:** removed `cdn.polyfill.io` scripts from 33 theme particles (the domain was compromised in 2024 and served malicious code). The polyfilled features are native in all supported browsers.
      - Fixed Joomla administration pages outside an outline (themes, about, menu editor) failing with "Please set current configuration before using $genesis["config"]"; icon font settings set to `false` are now honoured.
      - Fixed theme particles: Twig syntax errors in Akari (mediaquotes, team), Apogee (testimonials, verticalmenu), Gryphon (testimonials) and Lilium (casestudies); empty item lists failing in `lists` (10 themes), Axiom flippingcards, Castora accordionslider and Lilium slider; Carmine's menu now uses the shared menu template.
      - Fixed the Custom HTML particle failing when its HTML is empty (`html`, `trans`, `trans_key` and `fieldName` Twig filters accept empty values).
      - Fixed menus on PHP 8.5 (null array offset for menu items without children).
      - Fixed classes keeping the Genesis container from before `Genesis::restart()` (theme installer, Joomla system plugin switching themes).
      - Fixed invalid field types in 59 blueprints (`type.text`, `input.textarea`, `input.select`; including the shared To Top particle), which showed as unknown fields.
      - Tests: every engine particle and every theme particle (932) is rendered in debug mode; every blueprint's field types are checked; admin page chrome is rendered. `php bin/test --suite=themes` runs the theme particles.
      - Fixed PHP 8.4/8.5 deprecations: `trigger_error()` with `E_USER_ERROR` in the WordPress `functions.php` of 48 themes, `curl_close()` in remote requests and `setAccessible()` in the Joomla theme installer.
      - Fixed `dependencies: {platform: <name>}` in particle blueprints when given as a string.
      - Fixed phpBB packages looking for engines in development-only paths.
      - Fixed the WordPress, Grav and phpBB deploy scripts failing in Expand-Archive when started from PowerShell 7.
      - Fixed particle, atom and position forms in the administration always showing "Inheriting from" and greyed-out settings: the admin stylesheet lost the `.hide` class when Genesis Core retired it.
      - **Security:** detailed error pages (Whoops) are only shown to logged-in administrators, never to visitors in development mode; request, cookie, session and environment data are hidden, and editor links and JSON stack traces are removed (ported from Gantry 5.6.5–5.6.7).
      - **Security:** the admin file picker only lists, serves and writes files in the media, theme images/custom and assets folders (`PathGuard`: symbolic links resolved; traversal, encoded traversal, drive and UNC paths refused); it never lists, serves, uploads or deletes PHP or configuration files, checks uploads by content (SVG files with scripts are refused) and only shows raster images inline (ported from Gantry 5.6.6). Uploads no longer accept css, js, json, less or scss files; pickers configured with a folder outside the allowed folders open the media folder.
      - **Security:** outline import requires the file manager permission and refuses archives with unsafe entry names before extracting them (ported from Gantry 5.6.6).
      - **Security:** Joomla users who may only manage modules reach only the JSON views of the particle module editor (403 otherwise); WordPress particle AJAX requests for unknown outlines or particles get a 404 instead of an error page, and `Genesis::admin()` requires `manage_options`; Grav no longer fails when checking whether error pages may be shown.
      - Fixed field validation (`Validation`): type-specific filters were never used (numbers stayed strings, lists became "Array"); `step` checks were inverted; dates and times were compared in UTC (every time was invalid on servers outside UTC); `#rgb` colours, and the JSON values `0`, `[]` and `false`, were rejected.
      - Fixed admin fields: required fields (`required: true`) showed no `*` and toggles, radios, checkboxes and keys were not required; descriptions containing `"` broke the tooltip attribute; an invalid saved colour crashed the settings page; unknown field types with child fields failed; the video picker icon; checkbox lists posted malformed names; key and key/value inputs had no accessible name; settings tabs now use the tab roles; item and term pickers announced untranslated labels.
      - Fixed renaming outlines: an empty title failed with "Uninitialized string offset", the "already exists" message named the wrong outline, and the renamed outline stayed listed under its old name.
      - Fixed compiled configuration files (layouts, outline indexes, settings) being read from a stale cache when the file was saved again within the same second (for example the outlines inheriting from a renamed outline).
      - Fixed pages failing with a type error when the outline has no page settings, and page `<html>`/`<body>` attribute values being printed unescaped.
      - Fixed `Genesis::restart()` keeping the layouts and atoms of the previous container; fixed the translator being cached across restarts.
      - Fixed the CSS compiler compiling into nothing (deprecation, then failure) when the target folder cannot be created; it now reports the target.
      - Fixed menus listing items without a path under a null key (PHP 8.5 deprecation).
      - Fixed the phpBB administration loading stale copies of the shared field templates, file picker, atoms page and base partial (`admin/templates` overrides the shared templates).
      - Fixed 30 defects in the admin JavaScript found by the new JavaScript tests (layout manager drops and cleanup, font/colour/icon pickers, selectize freezing on typing, title editing, menu editor sorting, toasts, modals, collapsing cards); see `tests/js`.
      - Fixed content tabs in 20 themes producing duplicate ids (two tab particles on a page targeted each other's panels; in 8 themes the tab script never ran), and the Articles Scroller failing on items whose date is not a date.
      - Tests: admin field types (`tests/integration/Fields`), full pages of every theme preset with compiled stylesheets (`tests/integration/Layouts`), outline management, assignments, menus, security hardening, particle output, and JavaScript unit tests with Vitest (`npm run test:js`).
      - Fixed the offcanvas rows taking the offcanvas' own id and classes (duplicate `g-offcanvas` id on every page of layouts with an offcanvas id).
      - Fixed 28 themes loading `animate.css` from the shared assets, where it does not exist (404 on every page; the themes ship it themselves), and two error outlines loading a nonexistent `demo.css`; removed the Joomla 3 branches of the Joomla page head.
      - Fixed 21 layout presets showing "Missing content": added the Horizontal Menu particle to Calypso, Celestia and Lumina and the Icon Menu particle to Aetheria (with their styles and defaults), and Neon's "3 Column - Right" preset now uses the page content.
      - Changed the GitHub links (admin changelog, issues, README, release downloads) to the `dazzlesoftware/gantry5` repository.
      - Added server-side validation of administration saves: particle defaults, page settings, styles, WordPress content settings, and the layout, menu, position, particle and atom settings dialogs. An invalid value is rejected with HTTP 400 and a message naming the field, and nothing is saved. Required fields, patterns, number ranges and steps, lengths and options are enforced as the browser does, from the same blueprints; fields an outline does not override are inherited, and unknown keys are kept.
      - Fixed `Validation` patterns matching only part of the value (`a|b` accepted `ab`); text fields no longer reject U+2028; added rules for multiple selectize fields, collection lists and key/value collections.
      - Fixed the Clients particle's Hover Scale step (0.1 made its default 1.05 invalid; now 0.01), and position keys rejecting underscores (`global_messages` in the Joomla "Genesis 4 center" presets of 23 themes).
      - Fixed the WordPress content settings save event using dynamic properties (deprecated in PHP 8.2).
      - Fixed the particle defaults page taking about two minutes to open in Firefox (and 5 s in Safari): every select field measured its size right after the previous one changed the page, forcing a full layout each time. Text is now measured on a canvas and the field widths are read once; the page opens in about 6 s in Firefox and 2 s elsewhere.
      - Fixed `{% case a or b %}` in the Twig `switch` tag matching any truthy value (Twig 3.21+), the `markdown` tag not dedenting text that starts with blank lines (indented text became a code block), and the markdown `escape_markup` option having no effect.
      - Fixed SCSS custom functions without an argument declaration failing on scssphp 2, `get-local-font-url()` requiring its optional weight, font lists with an empty name (trailing or double comma), and the compiler leaving a stylesheet open when another process holds its lock.
      - Fixed Gettext reading a second `.mo` file from the wrong position, dropping the original "0", and failing with a TypeError on truncated files.
      - Fixed saving styles ignoring the warnings title a theme compiler gives (it was shown as an outline named "__TITLE__"), and the Export page leaving an empty temporary file on every export.
      - Fixed redirects being sent as "500 Internal Server Error" (responses had no 3xx status codes), download progress with cURL on PHP 8 (deprecated `self` callable, cURL handles are objects), menu items missing from a saved column ordering moving other items between columns, menus without an active item, `OutlineCollection::getInheritedOutlines()` with element ids, and `Folder::shift()` with a null path.
      - Fixed compiled configuration files keeping their cache file open and locked when the YAML could not be read or another process held the lock (on Windows the cache folder could then not be removed).
      - Fixed saved layouts losing block widths: a block without a width was saved as 1 column, one wider than 12 columns as "12", and blocks with a width in percent only lost it. Blocks posted with a percentage now also store their Bootstrap span (`columns: {xs: …}`).
      - Fixed HTML/JS/CSS escaping without the mbstring extension turning every escaped character into code point 0.
      - Added outline export and import on WordPress, Grav and phpBB (ported from Gantry 5): the Outlines page has Import and Export buttons for file managers. The archive holds outlines, menu settings, module positions (WordPress: sidebar widgets) and the media files they refer to; importing replaces the site's outlines, and menu settings, positions and assignments are imported only from archives of the same platform. Joomla exports only (its outlines are template styles); its Import page answers 403.
      - Fixed outline import refusing every export (`Genesis:` written, `genesis:` expected; both are accepted now).
      - Security: the Export page needs the file manager permission; Import refuses archives with more than 5000 entries, more than 64 MB uncompressed, symbolic links, no outlines or invalid YAML before writing anything, copies only allowed media types, and removes the extracted files after a failed import.
      - Theme particles (Swiper, Latest News, Slideshow, Block Content, Testimonials, Accordion, Swiper Carousel, Article/News Tabs and others: 137 in 44 themes) load CMS content through content providers instead of Joomla-only fields, so they work on every platform with any source (Joomla articles, WordPress posts, Genesis Blog, …). Particles saved with the old Joomla source keep showing the same Joomla articles; choose the source again before re-saving them.
      - Fixed `truncate_text` / `truncate_html` failing when a particle's limit setting is empty.
      - Fixed the admin field `checkboxes.checkboxes`, which could not be saved (its value is now kept as JSON in one hidden input; the stored format is unchanged).
      - Admin accessibility: popover menus are keyboard-operable buttons, the header menu only contains list items, the outline selector search input has a name, selected selectize items are no longer tree items, and edit-title icons are no longer hidden from screen readers.
      - The changelog window shows a message with links to GitHub when the changelog cannot be downloaded.
      - Removed the unused MooTools framework (loaded from cdnjs): `Document::addFramework('mootools…')` now returns false.
      - Grav 2 support: Genesis runs on Grav 2 with Admin2 as well as on Grav 1.7. Admin2 shows Genesis in its sidebar and opens the Genesis administration at /admin/genesis through a single-use handoff, with the Grav 1.7 permissions plus their Admin2 equivalents (api.login/api.access, api.super, api.config.write). The plugin and the themes declare compatibility with Grav 1.7 and 2.0.
      - Fixed the Grav themes requiring Genesis ">=5.5" (Gantry 5's numbering), which the Genesis plugin never satisfies.
      - Fixed several instances of the lists, feature blocks, testimonials, strips slider, features slider, vertical menu and sliding menu particles on one page (shared ids).
      - Fixed layout preset values that were not options of their fields (Swiper ordering, Swiper Carousel, Nuclide link targets, Pelagia, Nectarion).
      - Accessibility: icon-only social links have an accessible name, Content Tabs have correct tab roles, Swiper bullets are labelled, and Argon's link, utility link, active tab and label colours meet WCAG AA contrast (visible change: darker teal).
      - Fixed the Swiper Carousel description being a heading; added Content Carousel Pro full width; theme search particles use the platform's search form (`Platform::searchForm()`).
      - Fixed menu columns getting the wrong items when the saved ordering has no first column, and validation of a single uploaded file failing with a TypeError.
      - Tests: PHP branch coverage of the shared classes measured and raised to 92 % (lines 98.8 %); `tests/coverage-branches` has the collector.
      - Fixed pages showing unstyled when they were requested while another request was compiling the theme's stylesheet (e.g. the first visits after a cache clear): the request now waits for the other compilation to finish.
      - Updated Parsedown to 1.8 and Parsedown Extra to 0.9 (the implicitly nullable parameter of 1.7 is deprecated on PHP 8.4); Twig inside a markdown paragraph is kept as it is (Parsedown 1.8 encodes `>` and `"` in text). Plain text `>` is now output as `&gt;`.
      - Updated the platform `composer.lock` files (they were out of date with their `composer.json`) and the bundled libraries (Twig 3.31, Symfony 7.4.25, Whoops 2.19, League URI 7.10, …; minor and patch versions, `composer audit` clean). `bin/composer-install` and `bin/composer-update` also handle the phpBB package.
      - Fixed the Modal particle's "Modal Title" and "Fullscreen" descriptions being cut short at a comma (unquoted YAML, rejected by Symfony YAML 7.4.25). The markdown `escape_markup` option now really escapes HTML.
      - Static analysis: PHPStan level 2 (was 1), with the reported type errors fixed.
      - Fixed the WordPress admin Install page failing (its installer had no `loadExtension()`), and the Export page failing on WordPress (which exports widget positions only; it now answers 403).
      - Fixed new, duplicated and renamed outline cards missing their Duplicate button until the page was reloaded.
      - Fixed assignment labels: clicking the label of an unassigned item did nothing (its input is disabled until assigned); items that cannot be assigned are left alone.
      - Fixed the offcanvas toggle staying visible when the offcanvas only holds an empty mobile-menu container inside a row.
      - Fixed the administration cookie domain including the port (`example.com:8080`).
      - Fixed the font picker hiding local fonts after a category change.
      - Fixed Divs being saved with `subtype: false` instead of `div`.
      - Fixed admin AJAX requests without a URL requesting the page "undefined", and AJAX navigation writing "[object Object]" for a successful response without markup.
      - Fixed the outline selector sending an empty rename for an edit-end event without details.
      - Fixed duplicating a collection item that has no saved data failing (`JSON.parse(undefined)`).
      - Fixed clearing a layout resetting the inheritance of sections that do not inherit (`hasInheritance` was not called).
      - Fixed `Genesis::restart()` keeping the admin theme list and the document of the previous container, and atoms being read and saved through the theme's own configuration (`genesis-theme://config`) instead of the configuration stream.
      - Security: theme and engine particle values printed into `<script>`, `<style>`, `style="..."` and inline script/style blocks are now escaped for JavaScript or CSS instead of only HTML (about 2,200 outputs in 405 templates): a value can no longer leave its JS string or value, or its CSS declaration or rule. A particle CSS field whose value is not a plain CSS value (for example `red;background:url(x)`) now renders empty.
      - Added Twig filters `css_value` (passes colours, lengths, keywords, gradients, `calc()`/`var()`, drops anything else), `css_url` (safe URLs for CSS `url()`) and `js_value` (bare JS literals: numbers and booleans as they are, anything else a quoted, hex-escaped string).
      - Tests: `TemplateCodeContextEscapingTest` fails for new unescaped template output in JS or CSS contexts; `ThemeParticleOutputTest` renders every theme particle with JavaScript and CSS payloads.
      - Tests: every admin save point is tested with valid and invalid values, and every theme's settings forms and layout preset particles are validated; integration tests no longer depend on file dates (asset URL timestamps failed 38 tests on a fresh clone).
      - Fixed themes without style presets (`genesis/presets.yaml`) failing in the style preset lookup, and style presets being kept across `Genesis::restart()`.
      - Fixed the shared assignments fallback calling WordPress functions; fixed restoring cached collections of outlines and positions.
      - Fixed layout presets whose rows added up to 13 columns, so the last column wrapped to its own line: the Joomla copyright rows of 9 themes (Aeonix, Carmine, Mosaic, Mythara, Nectarion, Omicron, Quark, Valora, Verbatim), Citrine (full width, right sidebar, two sidebars right, rows and columns), Virelia and Vortex (rows and columns) and the Vortex header.
      - Fixed the Aetheria FAQ demo content repeating the `g-mainbar` section id, and Lucida's default styles saving colours with a semicolon (`#FFFFFF;`); an invalid style value no longer stops the theme stylesheet from compiling (it is ignored with a warning).
      - **Security:** the package build refuses to package platform vendor folders with development dependencies installed (development packages of the WordPress and Joomla plugins shipped PHPUnit in a web-reachable folder when built without `composer build-dev`), and no longer ships libraries' `.phpunit.result.cache`.
      - Tests: installation packages (`dist/`) are checked for checksum integrity, completeness of the shared administration and engine, and development files (`tests/php83/PackageContentsTest.php`).
      - Fixed 34 more admin JavaScript defects found by the JavaScript tests: required selects always passed validation; menu editor drops corrupted column ordering, threw for particles on the top level and wrote invalid column widths; layout switch confirmation did nothing; popovers, selectize, togglers and collapsible cards failed in several states (see `tests/js`).
      - Fixed Joomla frontend pages failing with a type error when `JDEBUG` is defined as `'0'` (strict types).
      - Fixed Grav: Genesis themes never initialised (theme class alias), every page failed (event type hints for Grav 1.7), the Genesis administration failed (`Router::boot()` signature), and Particle Defaults and the Menu Editor failed for pages without a route.
      - Fixed Joomla 5.4 template style delete, duplicate and save failing in the Genesis system plugin (legacy generic events), outline rename receiving an int, and duplicated outline titles prefixed twice.
      - Fixed Save Styles doing nothing on a fresh Argon install (a `transparent` colour default failed the colour field's own pattern).
      - Fixed a legacy Bootstrap 2 row margin in the Joomla engine shifting every Joomla layout 20px off-screen between 768 and 959px.
      - Fixed both the desktop menu and the mobile menu toggle showing (with an empty offcanvas) at exactly the mobile menu breakpoint.
      - Fixed changed values in an outline not being saved unless the field's override toggle was switched on first: changing a value now switches it on.
      - Fixed the logo link having no accessible name for image and SVG logos (the name now comes from the logo's text, image alt, the SVG's own label or the tagline, otherwise "Home"/"Logo").
      - Fixed saving styles on Joomla failing with 500 when outlines with numeric ids (template styles) have compiled CSS, and compiling the CSS of all outlines on Joomla (`ThemeTrait::updateCss()`): outline ids are array keys, so numeric ids were ints under strict types.
      - Fixed `composer build-dev` / `build-prod`: they failed on Windows (scripts now run through `@php`), stopped after Composer's 300 second script timeout (a full build takes about 11 minutes), and `bin/composer-install` failed on the removed `compat` folders.
      - Tests: end-to-end tests with Playwright against Joomla 5.4, WordPress 6.9 and Grav 1.7 in Docker (127.0.0.1 only), Chromium, Firefox and WebKit at desktop, tablet and mobile sizes, with accessibility scans, visual baselines and console/network error checks (`tests/e2e`, `bin/e2e`).
      - **Security:** page and particle settings saves refuse names that are not plain identifiers (`../name` saved or deleted YAML files outside the configuration folder).
      - **Security:** engine particles: heading/tag options are restricted to h1–h6 in 17 particles (a value could add attributes to the element); Analytics and Single Page Nav values are escaped for JavaScript; Logo class and height could break out of their attribute; Video, SoundCloud and Google Maps settings could add embed parameters or close the map's script element.
      - **Security:** theme particles: about 175 escaping fixes in 46 themes (newsletter URLs inside `onsubmit` handlers in 27 themes, raw attributes, titles in `alt`), and double escaping removed where values showed `&amp;` as text.
      - Fixed engine particles: disabled items still shown in 8 particles; double-escaped copyright years, To Top titles, audio track labels and CMS titles; a bare `btn-` class in buttons, `btn-outline-link` and the Bootstrap 4 `card-block`; progress values and ARIA not clamped to 0–100; a rating of 0 showing 5 stars; options without effect (date class, image overlay alt); errors with empty text, a non-numeric month or columns, and non-date article dates; submenu ids shared by two menus on one page.
      - Fixed theme particles: duplicate ids when a particle is used twice on a page (content tabs in 20 themes, accordions in 13 themes, pricing tables in 40 themes and more in 63 templates), content tabs that never initialised in 8 themes, unbalanced markup, empty `id` attributes, and images printed as unresolved `genesis-media://` URLs.
      - Fixed `{% assets %}` blocks turning non-ASCII characters in inline scripts and styles into mojibake, and `truncate_text`/`truncate_html` failing on platforms without a `truncate()` implementation.
      - Fixed the administration: creating an outline from a posted layout, creating a layout from a preset, switching to an unknown outline, saving one page settings blueprint (405), validating page settings, outline values not shown as inherited particle settings, Styles reset and non-AJAX save showing old values, other outlines' CSS not invalidated after saving styles, layout listings for missing or unknown outlines, position create/rename/duplicate, particle validation in the menu editor and positions, two blank icons in the Tabler icon picker, the changelog of a version being cut at its first subheading, the theme installer report being blank, and a failed stylesheet compilation leaving an empty, locked CSS file that looked compiled.
      - Fixed `Twig` `nicetime` (always plural), `imagesize` with empty input and `is_selected` with booleans; the document's stream URL filter never matched `genesis-*://` URLs; HTML attribute escaping deprecated on PHP 8.5 for multibyte characters.
      - Fixed clearing a layout's sections leaving gaps in the children lists (`Layout::clearChildren()`), and two Nectarion test presets placing the page-level To Top and Mobile Menu particles twice.
      - Joomla: outline import. Each outline of an export file becomes a new template style of the theme (configuration in the style's folder, layout and atom inheritance follows the new style ids); the Import page is linked from the Outlines page. Assignments are not imported (they are menu items of the source site).
      - Grav: the Import page can convert the menus and articles of a Joomla export file to pages (an option, off by default, because it replaces the existing pages). The converter is hardened against path traversal and Twig injection from the archive, and finds the articles again (they were never found).
      - phpBB: a board installed from the packages works. The Genesis theme is found in the installed style (`styles/<theme>`), styles that are not Genesis styles are rendered by phpBB alone, and the ACP administers the default style's theme (every page answered "Theme not found!"). phpBB's `<meta>`, title and stylesheets are placed in `<head>` again (the head marker did not match).
      - Administration: the themes list no longer loads a placeholder image from placehold.it for a theme without a thumbnail; Argon for phpBB has a thumbnail, and its buttons reach WCAG AA contrast.
      - Admin accessibility: the settings-modal and preset-switcher tabs are valid ARIA tabs (`role="tab"`, `aria-selected`, `aria-controls`, matching panel ids) with Arrow, Home and End keys; colour contrast meets WCAG AA on the layout manager, Styles, Particle Defaults, Page, Assignments, Outlines and Menu pages and in every WordPress admin colour scheme; colour fields show black or white text, whichever contrasts more (WCAG luminance); menu editor and atom settings links and reorder handles are named; Undo/Redo carry `aria-disabled`.
      - Fixed the menu and instance-picker settings forms without an action posting to a "null…" URL; fixed the Grav admin stylesheet not compiling (breakpoints imported too late).
      - Saving a whole layout or menu validates every item's settings (particles, atoms, sections, blocks, menu items, menu particles): invalid values get HTTP 400, nothing is saved, and every invalid item is listed. Collection items are validated when the particle form posts them back, collections inside tabs (Article Tabs, News Tabs, Social Feed) are validated, text lengths count characters, and stored checkbox and on/off values validate.
      - `css_value` keeps quoted font names (`"Open Sans", sans-serif`) and still drops anything that can end a CSS value.
      - Theme particles saved with the former "Content Source: Joomla" setting show "Joomla: Articles" with their categories, limit and ordering in the admin forms, so saving them no longer requires choosing the source again.
      - Kovana: several Sliding Menus on one page open and close independently. Pelagia Topic List and Category List: the item title is a text field again (it was a date field, so the items could not be saved). Nectarion `particles_2`: removed test filler text from Articles Scroller dates.
      - **Security:** the AJAX globals of the Joomla, WordPress and Grav administration are escaped for JavaScript, and the file picker thumbnails, style swatches and Grav showcase background for CSS; the context escaping test now covers engine page templates and all administration templates.
      - Joomla: fixed outline export answering HTTP 500 (the browser downloaded Joomla's error page instead of the zip file): style ids are passed as strings, and the `custom.sql` dump and the menu save listener get the database from the container (`Table::getDatabase()` is protected in Joomla 6).
      - Fixed blueprints with `import@` keys on PHP 8.5 (null array offset in the schema parser); the WordPress deploy script keeps each theme's `custom` folder (the site's outlines) when it replaces the themes.
      - phpBB: fixed outline import and file picker uploads stopping with "Illegal use of $_FILES": uploads are read from the request object (`Request::$files`, phpBB's request on phpBB).
      - Administration: override checkboxes are square boxes again on Joomla (the text-field padding stretched them into pills) and keep their checked state visible in dark mode; in Joomla's dark mode inherited fields stay readable, and the particle badge (also in light mode) and footer version reach WCAG AA. WordPress and phpBB no longer offer the Genesis dark mode switch.
      - Grav: the layout manager title reaches WCAG AA contrast (it took Grav 1.7's admin text colour). The Genesis administration now passes the axe-core WCAG 2.1 AA scan on Joomla, WordPress, Grav 1.7, Grav 2 and phpBB with no admin baseline entries.
      - Tests: phpBB 3.3 end-to-end environment (`E2E_PLATFORMS=phpbb`, 127.0.0.1:18085); outline export and import end-to-end tests; `bin/e2e` with `E2E_PLATFORMS` removes only the selected environments; accessibility scans wait for the admin fade-in; a test run never writes a missing visual baseline (only `--update-baselines` does); theme presets and shipped particle defaults are validated item by item, and every layout preset of every theme is saved through the layout manager.
      - Documented the architecture in `docs/architecture/content-providers.md`.
      - Particle Styles for all 48 themes: the sections are shared by the engine (`blueprints/styles/particle-*.yaml`) and each theme keeps only its own default values. Saved particles keep their values. The Style Source field is hidden where a theme has no Particle Styles for a particle; its labels then lose the "Override" prefix. Save, load, export and import are tested for every theme (docs/architecture/particle-styles.md).
      - Admin colour modes: the Genesis administration uses semantic `--g-admin-*` colour tokens with light and dark values keyed on Bootstrap's `data-bs-theme`, so it follows Joomla's Atum and Grav 2's Admin2 appearance (light, dark, system) with no `!important` overrides (docs/architecture/admin-color-modes.md). Removed Genesis's own dark mode switch from the Grav administration; no administration has a competing appearance control.
      - Admin accessibility: dialogs have dialog semantics, a focus trap, focus return and a real close button; the layout-manager block actions work from the keyboard; links, invalid fields, Grav's text and simple buttons reach WCAG AA; the About page's author link is named.
      - Colour fields: the text colour of a swatch follows the WCAG contrast formula, also for translucent (blended over the background), named and `hsl()` colours.
      - WordPress administration: every built-in colour scheme with minimal accents, visible focus and readable notices.
      - Layout blocks stack on phones again (`col-12 col-md-N`) unless the block has its own small or medium widths.
      - Menus: themes style their dropdowns again (Core no longer extends Bootstrap's `.dropdown-menu`); nested dropdowns open beside their parent item; dropdowns and offcanvas menus of every theme reach WCAG AA, with readable offcanvas carets; the offcanvas close button is drawn in the panel's text colour. New SCSS helpers `wcag-contrast()`, `readable-color()` and `readable-background()`.
      - Mobile menu: no list markers and wrapped titles in offcanvas submenus.
      - Social icons of every theme reach 3:1 on their background colour or picture, also on hover (visible in Argon's header, Cadence, Celestia, Elara, Leviathan and Summit).
      - Layout manager: the action icons of a narrow block no longer cover its title; the title ends with an ellipsis and shows its full text on hover, also right to left.
      - Menu carets: the Font Awesome submenu indicators of 34 themes (mostly the indicator of a nested dropdown item) are drawn in the Font Awesome font again instead of as empty boxes; Core gives `.g-menu-parent-indicator::after` the solid Font Awesome face of the loaded version (`$fa-font-family`, `$fa-font-weight`).
      - Particle settings migrations: legacy particles are upgraded when a layout is saved or imported (docs/architecture/particle-migrations.md).
      - Joomla: outline import can bring the menus, assignments and validated `custom.sql` of Joomla archives (each option off by default and permission checked). SQL is checked before anything is written: only INSERT and UPDATE of allowed tables, one row per UPDATE by its key, no nested-set columns, existing parents, safe menu links, tree rebuild inside the transaction.
      - Joomla: style titles use the theme's name ("Argon - Default", not "tpl_argon - Default"), also for imported outlines, and outline titles strip both forms.
      - Joomla: menu items created through the Web Services API without an alias no longer fail with HTTP 500.
      - WordPress: re-imported widgets update the widgets they created instead of adding duplicates; the import reports them.
      - phpBB (Argon): the Genesis menu with items from the board; prosilver's styles scoped to the board; accessible navbar, posting form, member list and UCP pages; button text readable for any accent colour; one `symfony/yaml` per request (first page after a cache purge).
      - Branch coverage audit of `src/classes` (docs/testing/coverage/BRANCH_AUDIT.md): frameless function calls fully qualified, unreachable code removed, tests for the reachable branches; branches 91.95 % -> 97.09 % on PHP 8.4.
      - Tests: e2e accessibility of every admin page and the keyboard, admin colour modes of Joomla and Grav 2, phpBB board pages, Joomla import on Firefox and WebKit; the e2e runner passes the package suffix, theme and real ports to the provisioning; a spec filter that selects tests of only one phase (read-only or mutating) no longer fails the run.
      - New theme **Genesis Pulse** (Joomla, `themes/pulse`): a Bootstrap 5 application shell for video sharing and live-streaming sites, presentation only. Sticky header (sidebar toggle, logo, Smart Search, action buttons, notifications container, appearance switcher, com_users account menu), collapsible left sidebar (Joomla menus, icons, nested items, icon-only rail, offcanvas below 992px, persisted), optional right sidebar, content header/footer and overlay positions; dark, light and automatic appearance applied before the first paint; 16 Style sections mapped to CSS custom properties; 18 particles (media grid, carousel, featured, category, profile and stat cards, chips, section headers, empty states, footer links, component showcase); layout presets (default, full width, left/right/both sidebars, centred, dashboard, focused, authentication, error, offline) a `home` preset fed by Joomla articles (featured, latest, most viewed); video files in Featured Media (muted player, optional autoplay) and silent hover previews on media cards, never with reduced motion or data saving; Pulse compiles the Bootstrap components Genesis Core leaves out (cards, accordion, breadcrumb, pagination, badge, alert, progress, list group, toasts, modal, tooltip, popover, spinners, placeholders); separate demonstration presets with original artwork and short procedurally drawn video loops (`bin/builder/pulse/generate-demo-media.mjs`). Documentation: `docs/themes/pulse/README.md` and `CHECKLIST.md`.
      - Particle Styles: a theme may define the section of its own particle (a complete section, only for a theme particle with a Style Source field); the generator also reads `accent.primary` and the light palette's text colour for themes without `accent.color-1`.
      - Tests: Joomla provisioning sources `docker/testing/provision/joomla-theme-<theme>.sh` when present and names the default style after the installed theme; the Joomla platform of the e2e tests follows `GENESIS_E2E_THEME`; `specs/pulse.spec.ts` (shell, sidebar, offcanvas, appearance, persistence, search, accounts, Joomla pages, responsive widths 320-3840px, axe-core WCAG 2.2 in both modes, screenshots).
      - Genesis Pulse for WordPress (with the `pulse-child` child theme), Grav and phpBB: the same shell, particles, Styles and presets on every platform. The appearance and sidebar head script, skip link and toast region are shared partials (`common/particles/pulse/shell-top.html.twig`, `shell-bottom.html.twig`) included by the page template of each platform. The account menu (`PulseAccount`) uses wp-login on WordPress, the Login plugin on Grav (when enabled) and the UCP on phpBB; the header search uses WordPress search, Grav SimpleSearch (`route/query:<words>`, built in `pulse.js`) and phpBB `search.php`. `home` preset per platform: WordPress posts (sticky as featured, "Most discussed" by comments); Grav and phpBB the default shell. Styles for WordPress posts, blocks, comments and widgets, Grav pages, forms and Login plugin pages; phpBB's prosilver colours mapped to the Pulse colour tokens, so the board follows dark and light mode. The Account Menu only shows "Edit profile" when it differs from the profile link. Tests: `specs/pulse-platforms.spec.ts`.
      - Grav: without the SimpleSearch plugin (not installed or disabled) the platform has no site search (`Platform::searchForm()` is null), so search particles render no form instead of one whose results page does not exist.
      - Outline import refuses an archive whose layouts are not in layout format 3 (`version: 3` with a `layout` map), with the name of the outline, before anything is written; such outlines could not be loaded and only logged "Only Bootstrap layout format 3 is supported.".
      - `bin/generate-grav-themes.php` writes the Grav adapters as they are (Bootstrap breakpoint mixins, no Bourbon): it rewrote the SCSS of 46 themes with the former mixins. A test runs its `--check`.
      - Pulse: the Search Bar's Extra Parameters (hidden fields) work; with no site search and no action it renders no form. Prosilver's scripts in every Genesis phpBB style are classified as platform code in the JavaScript inventory.
      - Tests: the JavaScript unit tests load Bootstrap's ES module build, as the bundle does (with its CommonJS build, `window.bootstrap` had no components and 5 tests failed).
      - Tests: `bin/test` runs PHP with OPcache (`-d opcache.enable_cli=1`, see tests/README.md): without it PHP keeps every compiled configuration, blueprint and Twig file it includes until the process ends, and a full integration run exhausted the 1 GB memory limit. The stylesheet caches of the contrast test helpers are emptied after each test class.
      - Fixed module position particles on phpBB printing "AbstractFile::instance() should not be called with empty filename" (deprecation) while the positions folder does not exist: the position is empty.
      - phpBB: a style may define its own theme class in `includes/theme.php` (loaded by `Runtime::registerTheme()`, as on the other platforms), and may override `partials/page.html.twig`: the engine's `index.html.twig` extends `partials/page.html.twig` (engine default: `@genesis-core/page.html.twig`).
      - Genesis Core: `window.bootstrap` is a plain, extensible object again (it was the read-only module namespace), so Joomla's own Bootstrap scripts (Smart Search, category pages) no longer fail with "Cannot set property Collapse/Popover".

## Genesis Core (unreleased)

1. [Common](#common)

   1.

      - Replaced the Nucleus engine with Genesis Core: `engines/*/genesis-core`, the `@genesis-core` Twig namespace, `genesis-core/…` SCSS imports, `engine: genesis-core` in theme manifests and the `genesis_core` Joomla package. No Nucleus aliases are kept.
      - Made Bootstrap's `$grid-breakpoints` the only breakpoint definition, derived from each outline's Styles → Breakpoints settings, and replaced every `breakpoint()` mixin call with Bootstrap's `media-breakpoint-*` mixins.
      - Moved responsive Bootstrap output (containers, `.col-{bp}-*` tiers, responsive utilities and visibility classes) into `genesis-core-responsive.scss`, compiled and cached per outline so it follows the outline's breakpoints. The static `genesis-core.css` now holds only breakpoint-independent Bootstrap and Genesis styles.
      - Fixed page containers being capped at Bootstrap's default 1140px; containers now use the configured breakpoint widths.
      - Removed the unused Joomla Bootstrap 5/Cassiopeia stylesheet build, the `.float-left`, `.float-right`, `.hide`, `.full-height`, `.visible-print` and `.hidden-print` aliases, and unused Nucleus functions and mixins.
      - Stopped Joomla from loading its own Bootstrap JavaScript next to the bundled Genesis copy, which bound every `data-bs-*` toggle twice.
      - Fixed all 278 Sass `mixed-decls` deprecation warnings; every theme entry point now passes strict validation with unchanged CSS output.
      - Fixed theme CSS recompiling on every request (scssphp `file://` import URLs), the PHP 8.5 fatal error in the Joomla component router, and `TypeError`s in the assets atom and Joomla template-style assignments.
      - Upgraded Bootstrap from 5.0.2 to 5.3.9 (SCSS and bundled JavaScript). The vendored SCSS is now unmodified; Genesis's button and table customizations live in Genesis Core files.
      - Renamed the Argon and Neon Joomla templates from `tmpl_Argon`/`tmpl_neon` to `tpl_argon`/`tpl_neon`, matching every other theme.
      - Documented the architecture and migration steps in `docs/architecture/genesis-core.md`.

## 08/28/2026

1. [Common](#common)

   1.

      - Established Genesis as an independent framework and product line.
      - Adopted the Genesis identity across the administrator, themes, packages, language files, assets, documentation, update metadata, URLs and build tooling.
      - Updated ownership, authorship, copyright, support, download and release metadata.
      - Preserved compatibility paths for existing extensions, storage, APIs, package identifiers and filesystem locations where an immediate rename would break installed sites.
      - Consolidated the inherited framework and all modernization work into the Genesis `1.0.0` baseline.
      - Built a shared dependency-injection container, service-provider system, component model, platform abstraction and theme runtime.
      - Added stream-based loading for templates, configuration, assets, cache data and overrides.
      - Added cascading YAML, JSON and PHP configuration with persistence, validation, checksums, locking, caching and recovery.
      - Added Twig rendering with platform extensions, custom functions, filters, token parsers, asset helpers and URL helpers.
      - Added theme inheritance, parent-theme asset lookup, template overrides and blueprint inheritance.
      - Migrated the shared toolbox layer to current Symfony components.
      - Enabled strict types throughout first-party PHP and established PHP 8.3 as the minimum supported runtime.
      - Added PHP 8.4 compatibility, native parameter, property and return types, runtime-extension checks and graceful environment detection.
      - Added a responsive visual administrator for outlines, styles, settings, assignments, menus, themes and cache management.
      - Added a drag-and-drop Layout Manager with inheritance, presets, history, responsive columns and a categorized particle picker.
      - Rewrote first-party administration and frontend behavior as native ES6+ modules.
      - Removed first-party dependencies on jQuery, jQuery UI, MooTools, MooFx, Slick, Sifter, SortableJS and Dropzone.
      - Replaced the original grid foundation with Bootstrap 5-backed layout primitives and a native Offcanvas implementation.
      - Added per-breakpoint columns, responsive grids, nested layouts, layout migration tools and RTL ordering.
      - Added 52 theme families with shared assets and platform implementations where applicable.
      - Added Neon and Argon as maintained starter themes and reference implementations.
      - Added a broad catalog of core and theme particles with blueprints, Twig templates, JavaScript modules and SCSS.
      - Added native audio and video, Swiper-powered interactive components and OpenStreetMap support.
      - Added complete Font Awesome 7 support, icon generators and administrator icon search.
      - Added a shared SCSS foundation, current compiler support, validation, production builds, source maps and cache busting.
      - Added Composer, Node, packaging, deployment, continuous-integration, PHPUnit, PHP compatibility and PHP_CodeSniffer workflows.

   2.

      - Fixed branding and installer references that still pointed to retired project names or locations.
      - Fixed template load and rename regressions introduced during the Genesis transition.
      - Corrected About pages, repository links, update-server metadata and package references across supported platforms.
      - Fixed dynamic-property, namespace, class-alias, warning, deprecation and method-contract compatibility issues.
      - Fixed compiled YAML recovery when cache cleanup leaves an incomplete generated artifact.
      - Fixed router dispatch for platform response objects and unset-value handling in Twig and outline configuration.
      - Fixed lost administrator edits, stale history, incorrect inheritance, invalid collections, duplicate requests and drag lockups.
      - Fixed menu saving, resizing, touch behavior, event duplication, dropdowns, file selection, color pickers and position management.
      - Fixed empty mobile menus, click-activated dropdowns, block sizing, responsive navigation and layout-editor regressions.
      - Fixed theme load errors, manifests, mobile off-canvas output, Twig templates, dark mode and responsive presentation.
      - Fixed counters, sliders, carousel sizing, media, icons, content tabs and collection editing.
      - Fixed forms, placeholders, SVG icons, dialogs, tables, headings, menus and shared component styling.
      - Fixed build paths, package omissions, stale checksums, platform metadata and compatibility validation.
      - Removed abandoned assets, dead styles, retired integrations, generated logs and accidental development artifacts.

2. [WordPress](#wordpress)

   1.

      - Added complete WordPress integration for themes, child themes, widgets, menus, assignments, updates and content rendering.
      - Modernized the integration for WordPress 7, PHP 8.3 and PHP 8.4.
      - Updated Timber integration to its current filter, environment and query APIs.
      - Replaced global `query_posts()` usage across the theme catalog with isolated `WP_Query` and `Timber\PostQuery` handling that preserves the main query.
      - Updated theme compatibility headers to require WordPress 6.8 and PHP 8.3.
      - Added theme-update notifications, modern update-condition handling and automated API compatibility coverage.
      - Modernized AJAX input handling, sanitization, pagination, theme context, production asset loading and Debug Bar compatibility.

   2.

      - Fixed dynamic-property deprecations and page-assignment handling.
      - Fixed menu discovery by correctly initializing the lazy menu cache.
      - Fixed menu metadata and particle-label callbacks for the complete set of WordPress menu-item object types.
      - Fixed alternate content paths, footer hooks, translations, update conditions and theme integration regressions.
      - Fixed nullable URLs, images and unset configuration values causing strict-type failures in default layouts.

3. [Joomla](#joomla)

   1.

      - Added native Joomla 5 and Joomla 6 support without requiring a compatibility plugin.
      - Replaced removed and deprecated database access with `DatabaseInterface` services and constructor injection where supported.
      - Modernized application, menu, assignment, installer, update-manifest and administrator integrations.
      - Updated extension and theme manifests for Joomla 6 installation and updates.
      - Added article filtering by tag name and tag ID.
      - Moved new administrator error and status messages into language files.

   2.

      - Fixed dark-mode styling for the administrator, changelog dialogs and template views.
      - Fixed template duplication during theme updates, placeholder styling and SVG icons.
      - Fixed content-data and form events for Joomla's documented `object|array` payload contract.
      - Fixed content-before-save handling for array submissions and current `stdClass` model payloads.
      - Fixed missing active-outline handling on administrator error pages.
      - Fixed installer branding, class conflicts, menu tables, routes, database queries and native-version compatibility issues.

4. [Grav](#grav)

   1.

      - Added Grav support for themes, inheritance, streams, configuration, administration and page content.
      - Added generated Grav implementations for the supported theme catalog.
      - Added platform-aware asset, URL, taxonomy, modular-content and administration integrations.
      - Added automated packaging, deployment and validation workflows.

   2.

      - Fixed full site URL generation when Grav is installed below the web root.
      - Fixed production environment detection when the configured environment is `localhost`.
      - Fixed alternate user and plugin paths, cache behavior, theme loading and administrator compatibility.
      - Fixed inherited configuration and stream-resolution issues affecting generated themes.

5. [phpBB](#phpbb)

   1.

      - Restored phpBB as a supported platform with administration, packaging, layouts, menus, positions and forum content.
      - Added a complete phpBB implementation and the Argon reference theme.
      - Added categories, forums, topics, widgets, shared content, administration tabs and cross-template support.
      - Added platform files, installers, extension metadata and package build support.

   2.

      - Fixed missing package and platform files discovered during distribution validation.
      - Fixed administration, installer, path, icon, position and rendering issues.
      - Fixed particle output and shared theme behavior across phpBB layouts.
