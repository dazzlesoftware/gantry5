# Genesis feature inventory

Generated from the source tree (read-only scan, 2026-12-01). Every feature has a stable ID used by
[FEATURE_COVERAGE_MATRIX.md](FEATURE_COVERAGE_MATRIX.md). IDs are derived from file/type names, so they stay stable
when descriptions change; a new particle, field type or theme gets a new ID automatically when the inventory is regenerated.

Platform codes: J = Joomla 5/6, WP = WordPress 6.8+, G = Grav 1.7, phpBB = phpBB 3.3. `J/WP/G/phpBB` = shared code that ships to every platform.

ID prefixes: `CORE-` shared runtime classes, `ADM-PAGE-`/`ADM-JSON-` admin controllers and their templates, `ADM-FIELD-<type>` admin field types,
`ADM-JS-` admin JavaScript, `FE-JS-` frontend JavaScript, `PART-` particles (`PART-JOOMLA-`, `PART-WP-`, `PART-GRAV-` platform particles), `ATOM-` atoms,
`PAGE-` page settings, `STYLE-` SCSS, `TWIG-filter-`/`TWIG-func-`/`TWIG-tag-` Twig extensions, `STREAM-` stream schemes,
`JOOMLA-`/`WP-`/`GRAV-`/`PHPBB-` platform integrations, `CLI-`, `BUILD-` packaging and tooling, `THEME-` themes.

## Summary

| Area | Features |
| --- | ---: |
| Core | 41 |
| Layout | 2 |
| Page settings | 7 |
| Styles | 10 |
| Twig | 44 |
| Streams | 14 |
| Admin | 36 |
| Admin field | 71 |
| Admin JS | 11 |
| Frontend JS | 3 |
| Particle | 78 |
| Atom | 6 |
| Platform: Joomla | 27 |
| Platform: WordPress | 20 |
| Platform: Grav | 9 |
| Platform: phpBB | 6 |
| CLI | 1 |
| Build/Packaging | 10 |
| Theme | 50 |
| **Total** | **446** |

Counts behind the areas: 5 engine atoms, 78 particles (engine + platform), 70 field-type templates (shared + Joomla + WordPress),
50 themes (+ one generated WordPress child theme per full theme), 932 theme particle templates, 835 theme layout presets.

### Admin routes (shared controllers, all platforms)

| Controller | Actions (httpVerbs) |
| --- | --- |
| Html/About | index |
| Html/Cache | index |
| Html/Configurations | index, create, createForm, duplicate, duplicateForm, rename, delete, confirmDeletion |
| Html/Configurations/Assignments | index, save |
| Html/Configurations/Layout | index, create, save, preset, switchLayout, listSwitches, particle, validate, update, replace, destroy |
| Html/Configurations/Page | index, save, atom, atomValidate, formfield |
| Html/Configurations/Settings | index, display, formfield, save, reset |
| Html/Configurations/Styles | index, display, formfield, compile, save, reset |
| Html/Export | index |
| Html/Import | index, import |
| Html/Install | index |
| Html/Menu | index, edit, editItem, item, particle, widget, selectModule, selectParticle, selectWidget, validate, validateParticle, save, update, replace, destroy |
| Html/Positions | index, create, rename, duplicate, delete, save, particle, selectParticle, validateParticle |
| Html/Themes | index |
| Json/Atoms | index, atom |
| Json/Changelog | index |
| Json/Confirmdeletion | index |
| Json/Content | index, search, terms |
| Json/Devprod | index |
| Json/Filepicker | index, subfolder, upload, delete, displayFile, downloadFile |
| Json/Fontpicker | index |
| Json/Icons (+FontAwesome5/6/7, Lucide, Tabler) | index |
| Json/Layouts | index, particle |
| Json/Particle | index, particle, selectParticle, selectModule, validate, update, replace, destroy |
| Json/Unsaved | index |
| WP only: Html/Configurations/Content | index, display, formfield, save, reset |
| WP only: Json/Widget | select, widget, validate |

Platform routers map URLs onto these controllers: Joomla `index.php?option=com_genesis&view=<route>` (`src/platforms/joomla/classes/Genesis/Admin/Router.php`),
WordPress `admin.php?page=layout-manager&view=<route>` + `wp_ajax_genesis`, Grav `/admin/genesis/<route>`, phpBB ACP module.

## Core

| ID | Platforms | Description | Source |
| --- | --- | --- | --- |
| `CORE-assignments` | J/WP/G/phpBB | Outline assignments: store, match current page, AssignmentFilter scoring | Framework/Assignments.php, Component/Assignments/* |
| `CORE-atoms` | J/WP/G/phpBB | Page atoms per outline with inheritance | Framework/Atoms.php, templates/layout/atoms.html.twig |
| `CORE-blueprints` | J/WP/G/phpBB | Particle/page/style blueprints: compile, import@, extends, defaults, form schema | Component/Config/CompiledBlueprints.php, BlueprintForm.php, BlueprintSchema.php |
| `CORE-compiled-files` | J/WP/G/phpBB | YAML/PHP compile cache with checksum, cache-miss on unreadable file | Component/File/CompiledFile.php, CompiledYamlFile.php |
| `CORE-config-compiled` | J/WP/G/phpBB | Outline configuration compiled from YAML cascades and cached as PHP | Component/Config/CompiledConfig.php, CompiledBase.php, ConfigFileFinder.php |
| `CORE-config-global` | J/WP/G/phpBB | Nested config object, global settings (production, debug, compile_yaml, compile_twig, asset_timestamps) | Component/Config/Config.php, Framework/Services/ConfigServiceProvider.php |
| `CORE-config-validation` | J/WP/G/phpBB | Server-side validation of posted particle/settings values | Component/Config/Validation.php, ValidationException.php |
| `CORE-container` | J/WP/G/phpBB | DI container (Pimple), Genesis::instance()/restart(), service registration, debug flag | src/classes/Genesis/Framework/Genesis.php, Framework/Base/Genesis.php |
| `CORE-content-providers` | J/WP (providers), all (manual) | Content provider API: registry, query normalisation, manual content, item mapping, permission-aware caching, failure isolation, legacy migration | Component/Content/Provider/* |
| `CORE-controllers` | J/WP/G/phpBB | RESTful controller base (httpVerbs map, authorize, params) | Component/Controller/*, Component/Admin/HtmlController.php, JsonController.php |
| `CORE-debugbar` | J/WP/G | Debug bar integration | platforms/joomla/plg_system_genesis_debugbar, platforms/wordpress/genesis_debugbar, platforms/grav/genesis/Debugger.php |
| `CORE-document` | J/WP/G/phpBB | Asset pipeline: scripts/styles/frameworks per location, inline, priorities, url rewriting, timestamps | Component/Content/Document/HtmlDocument.php, Block/HtmlBlock.php, ContentBlock.php |
| `CORE-error-handling` | J/WP/G/phpBB | Whoops error pages (html/json), debugger hook | Framework/Services/ErrorServiceProvider.php, Component/Whoops/SystemFacade.php |
| `CORE-events` | J/WP/G/phpBB | Genesis events (admin.init.theme, admin.layout.save, admin.styles, content.providers ...) | Component/Event/Event.php, Admin/Events/* |
| `CORE-exporter` | J/WP | Export outlines/positions/menus as a zip | Framework/Exporter.php, src/platforms/{joomla,wordpress}/Framework/Exporter.php, Admin/Controller/Html/Export.php |
| `CORE-importer` | WP/G | Import exported outlines | Admin/Controller/Html/Import.php, src/platforms/{wordpress,grav}/Framework/Importer.php |
| `CORE-layout-format` | J/WP/G/phpBB | Layout YAML format 3 (Bootstrap columns); format 0/1/2 rejected | Component/Layout/LayoutReader.php, Version/CompactFormat.php, Version/Format3.php |
| `CORE-layout-inheritance` | J/WP/G/phpBB | Section/particle/atom/position inheritance between outlines (include/clear) | Layout.php + engines/common/genesis-core/admin/blueprints/layout/inheritance/* |
| `CORE-layout-model` | J/WP/G/phpBB | Layout object: load/save/index, sections, particles index, prepareColumns, copySections, inheritAll, positions | Component/Layout/Layout.php |
| `CORE-layout-presets` | J/WP/G | Layout presets shipped per theme and preset loading ("keep particles") | themes/*/common/layouts/*.yaml, engines/joomla/genesis-core/layouts/*.yaml, Json/Layouts.php |
| `CORE-layout-render` | J/WP/G/phpBB | Full page render: section, container, grid, block (col-N), div, wrapper, offcanvas, atoms | engines/common/genesis-core/templates/page.html.twig, layout/*.html.twig |
| `CORE-markdown` | J/WP/G/phpBB | Parsedown(+Extra) wrapper for \|markdown and {% markdown %} | Framework/Markdown/* |
| `CORE-markup-instagram` | J/WP/G/phpBB | Instagram feed fetch + cache used by instagramgallery | TwigExtension::instagramFeed, genesis-instagram stream |
| `CORE-menu` | J/WP/G/phpBB | Menu model: items, levels, columns, particles/modules in menu, visibility, dropdown direction | Component/Menu/AbstractMenu.php, Item.php, src/platforms/*/Framework/Menu.php |
| `CORE-outlines` | J/WP/G/phpBB | Outline collection: list, inheriting/inherited outlines, outlines with section/particle/atom | Framework/Outlines.php, Component/Outline/OutlineCollection.php, Framework/Configurations.php |
| `CORE-page` | J/WP/G/phpBB | Page settings: head, body attributes, assets, icon fonts | Framework/Page.php, Framework/Base/Page.php, engines/common/genesis-core/blueprints/page/* |
| `CORE-particle-cache` | J/WP/G/phpBB | Rendered particle HTML cached in production; dynamic (CMS content) particles bypass it | Component/Theme/ThemeTrait.php (static particle HTML cache, production mode) |
| `CORE-phpbb-runtime` | phpBB | phpBB runtime bridge (guarded superglobals, request) | src/platforms/phpbb/classes/Genesis/phpBB/Runtime.php, NullEventDispatcher.php |
| `CORE-platform-adapter` | J/WP/G/phpBB | Platform abstraction: paths, streams, error handler paths, content-provider registration, permissions (authorize), file upload/export adapters | Framework/Base/Platform.php + src/platforms/*/Framework/Platform.php |
| `CORE-positions` | J/WP/G/phpBB | Module positions (Positions manager data, position particles, chrome) | Framework/Positions.php, Component/Position/* |
| `CORE-request-response` | J/WP/G/phpBB | Request input wrapper and Html/Json/Redirect responses | Component/Request/*, Component/Response/*, Framework/Request.php |
| `CORE-router` | J/WP/G/phpBB | Admin request routing (path -> controller/method), ajax/json format, nonce | Component/Router/Router.php, RouterInterface.php, src/platforms/*/Admin/Router.php |
| `CORE-scss-compiler` | J/WP/G/phpBB | Compile theme + genesis-core-responsive SCSS per outline with style variables, caching and warnings | Component/Stylesheet/ScssCompiler.php, CssCompiler.php, Scss/Functions.php |
| `CORE-site` | J/WP/G/phpBB | Site info exposed to Twig | Framework/Site.php, Framework/Base/Site.php |
| `CORE-streams` | J/WP/G/phpBB | genesis-* stream schemes resolved through the UniformResourceLocator | Framework/Services/StreamsServiceProvider.php, Component/Filesystem/Streams.php |
| `CORE-styles-presets` | J/WP/G/phpBB | Style presets (colour schemes) and style variables per outline | Admin/Styles.php, themes/*/common/genesis/presets.yaml, plg_genesis_preset |
| `CORE-system-messages` | J/WP/G/phpBB | Platform system messages (messages system particle) | Component/System/Messages.php |
| `CORE-theme-installer` | J/WP/G | Install/update theme: copy default outlines, create default style, media | Component/Theme/ThemeInstaller.php, Framework/ThemeInstaller.php, src/platforms/*/Framework/ThemeInstaller.php |
| `CORE-theme-runtime` | J/WP/G/phpBB | Theme runtime: getContent() of particles/atoms/positions, Twig env, theme.yaml details, parent/child themes | Component/Theme/AbstractTheme.php, ThemeTrait.php, ThemeDetails.php, Framework/Theme.php |
| `CORE-translator` | J/WP/G/phpBB | Translations (\|trans filter, platform language files, js-translations) | Component/Translator/*, Component/Gettext/Gettext.php, Framework/Translator.php, platform Translators |
| `CORE-utils` | J/WP/G/phpBB | Utility classes (collections, url parsing, remote fetch) | Component/Collection/*, Serializable, Url/Url.php, Remote/Response.php, Framework/Exception.php |

## Layout

| ID | Platforms | Description | Source |
| --- | --- | --- | --- |
| `CORE-content-templates` | J/WP/G/phpBB | Content wrappers for particle/atom/position/spacer/system/missing/unknown | engines/common/genesis-core/templates/content/*.html.twig, partials/particle.html.twig |
| `CORE-layout-blueprints` | J/WP/G/phpBB | Admin blueprints for section/container/block/div/offcanvas settings, inheritance forms, menu block, position chrome | engines/common/genesis-core/admin/blueprints/{layout,menu,position}/* |

## Page settings

| ID | Platforms | Description | Source |
| --- | --- | --- | --- |
| `PAGE-assets` | J/WP/G/phpBB | Page settings group `assets` | engines/common/genesis-core/blueprints/page/assets.yaml |
| `PAGE-body` | J/WP/G/phpBB | Page settings group `body` | engines/common/genesis-core/blueprints/page/body.yaml |
| `PAGE-content-source` | J/WP/G/phpBB | Shared content source partial (import@ into content particles) | engines/common/genesis-core/blueprints/content/source.yaml |
| `PAGE-fontawesome` | J/WP/G/phpBB | Page settings group `fontawesome` | engines/common/genesis-core/blueprints/page/fontawesome.yaml |
| `PAGE-head` | J/WP/G/phpBB | Page settings group `head` | engines/common/genesis-core/blueprints/page/head.yaml |
| `PAGE-lucide` | J/WP/G/phpBB | Page settings group `lucide` | engines/common/genesis-core/blueprints/page/lucide.yaml |
| `PAGE-tabler` | J/WP/G/phpBB | Page settings group `tabler` | engines/common/genesis-core/blueprints/page/tabler.yaml |

## Styles

| ID | Platforms | Description | Source |
| --- | --- | --- | --- |
| `STYLE-admin` | J/WP/G/phpBB | Admin stylesheet (incl. .hide regression fixed in 1.0.0) | platforms/common/scss/admin/*, platforms/*/genesis/admin/scss |
| `STYLE-bootstrap-vendor` | J/WP/G/phpBB | Vendored Bootstrap 5.3.x SCSS, unmodified | engines/common/genesis-core/scss/vendor/bootstrap5/* |
| `STYLE-breakpoints` | J/WP/G/phpBB | Bootstrap $grid-breakpoints from outline Styles > Breakpoints | scss/configuration/genesis-core/_breakpoints.scss, genesis-core/mixins/_breakpoints.scss |
| `STYLE-color-schemer` | J/WP/G/phpBB | Colour functions library | scss/vendor/color-schemer/* |
| `STYLE-configuration` | J/WP/G/phpBB | Style variable defaults (base, core, layout, typography, fontawesome) | scss/configuration/genesis-core/*.scss |
| `STYLE-core` | J/WP/G/phpBB | Genesis Core base styles: nav/dropdowns, mobile menu, offcanvas, forms, typography, utilities | scss/genesis-core.scss, genesis-core/{_core,_forms,_nav,_mobilemenu,_offcanvas,_typography,_utilities,_bootstrap}.scss, theme/* |
| `STYLE-particles` | J/WP/G/phpBB | Per-particle styles | scss/genesis-core/particles/_*.scss (56 partials, incl. orphan _medialightbox.scss) |
| `STYLE-platform-engines` | J/WP/G/phpBB | Platform engine SCSS | engines/{joomla,wordpress,grav,phpbb}/genesis-core/scss/* |
| `STYLE-responsive` | J/WP/G/phpBB | Per-outline responsive CSS (containers, col tiers, visibility) | scss/genesis-core-responsive.scss, genesis-core/_responsive*.scss, theme/breakpoints/* |
| `STYLE-themes` | J/WP/G | Theme SCSS (46 themes) | themes/*/common/scss/* |

## Twig

| ID | Platforms | Description | Source |
| --- | --- | --- | --- |
| `TWIG-cache` | J/WP/G/phpBB | Compiled Twig cache (compile_twig) | Component/Twig/TwigCacheFilesystem.php |
| `TWIG-filter-array` | J/WP/G/phpBB | Twig filter `\|array` | src/classes/Genesis/Component/Twig/TwigExtension.php |
| `TWIG-filter-attribute_array` | J/WP/G/phpBB | Twig filter `\|attribute_array` | src/classes/Genesis/Component/Twig/TwigExtension.php |
| `TWIG-filter-base64` | J/WP/G/phpBB | Twig filter `\|base64` | src/classes/Genesis/Component/Twig/TwigExtension.php |
| `TWIG-filter-bool` | J/WP/G/phpBB | Twig filter `\|bool` | src/classes/Genesis/Component/Twig/TwigExtension.php |
| `TWIG-filter-fieldName` | J/WP/G/phpBB | Twig filter `\|fieldName` | src/classes/Genesis/Component/Twig/TwigExtension.php |
| `TWIG-filter-float` | J/WP/G/phpBB | Twig filter `\|float` | src/classes/Genesis/Component/Twig/TwigExtension.php |
| `TWIG-filter-html` | J/WP/G/phpBB | Twig filter `\|html` | src/classes/Genesis/Component/Twig/TwigExtension.php |
| `TWIG-filter-imagesize` | J/WP/G/phpBB | Twig filter `\|imagesize` | src/classes/Genesis/Component/Twig/TwigExtension.php |
| `TWIG-filter-int` | J/WP/G/phpBB | Twig filter `\|int` | src/classes/Genesis/Component/Twig/TwigExtension.php |
| `TWIG-filter-json_decode` | J/WP/G/phpBB | Twig filter `\|json_decode` | src/classes/Genesis/Component/Twig/TwigExtension.php |
| `TWIG-filter-markdown` | J/WP/G/phpBB | Twig filter `\|markdown` | src/classes/Genesis/Component/Twig/TwigExtension.php |
| `TWIG-filter-nicetime` | J/WP/G/phpBB | Twig filter `\|nicetime` | src/classes/Genesis/Component/Twig/TwigExtension.php |
| `TWIG-filter-repeat` | J/WP/G/phpBB | Twig filter `\|repeat` | src/classes/Genesis/Component/Twig/TwigExtension.php |
| `TWIG-filter-string` | J/WP/G/phpBB | Twig filter `\|string` | src/classes/Genesis/Component/Twig/TwigExtension.php |
| `TWIG-filter-substr` | J/WP/G/phpBB | Twig filter `\|substr` | src/classes/Genesis/Component/Twig/TwigExtension.php |
| `TWIG-filter-trans` | J/WP/G/phpBB | Twig filter `\|trans` | src/classes/Genesis/Component/Twig/TwigExtension.php |
| `TWIG-filter-trans_key` | J/WP/G/phpBB | Twig filter `\|trans_key` | src/classes/Genesis/Component/Twig/TwigExtension.php |
| `TWIG-filter-truncate_html` | J/WP/G/phpBB | Twig filter `\|truncate_html` | src/classes/Genesis/Component/Twig/TwigExtension.php |
| `TWIG-filter-truncate_text` | J/WP/G/phpBB | Twig filter `\|truncate_text` | src/classes/Genesis/Component/Twig/TwigExtension.php |
| `TWIG-filter-url` | J/WP/G/phpBB | Twig filter `\|url` | src/classes/Genesis/Component/Twig/TwigExtension.php |
| `TWIG-filter-values` | J/WP/G/phpBB | Twig filter `\|values` | src/classes/Genesis/Component/Twig/TwigExtension.php |
| `TWIG-func-array` | J/WP/G/phpBB | Twig function `array()` | TwigExtension.php |
| `TWIG-func-colorContrast` | J/WP/G/phpBB | Twig function `colorContrast()` | TwigExtension.php |
| `TWIG-func-get_cookie` | J/WP/G/phpBB | Twig function `get_cookie()` | TwigExtension.php |
| `TWIG-func-imagesize` | J/WP/G/phpBB | Twig function `imagesize()` | TwigExtension.php |
| `TWIG-func-instagram_feed` | J/WP/G/phpBB | Twig function `instagram_feed()` | TwigExtension.php |
| `TWIG-func-is_selected` | J/WP/G/phpBB | Twig function `is_selected()` | TwigExtension.php |
| `TWIG-func-json_decode` | J/WP/G/phpBB | Twig function `json_decode()` | TwigExtension.php |
| `TWIG-func-nested` | J/WP/G/phpBB | Twig function `nested()` | TwigExtension.php |
| `TWIG-func-parse_assets` | J/WP/G/phpBB | Twig function `parse_assets()` | TwigExtension.php |
| `TWIG-func-preg_match` | J/WP/G/phpBB | Twig function `preg_match()` | TwigExtension.php |
| `TWIG-func-preg_split` | J/WP/G/phpBB | Twig function `preg_split()` | TwigExtension.php |
| `TWIG-func-taxonomy_categories` | G | Twig function `taxonomy_categories (Grav only)()` | TwigExtension.php |
| `TWIG-func-url` | J/WP/G/phpBB | Twig function `url()` | TwigExtension.php |
| `TWIG-joomla-date` | J | Joomla override of \|date filter (Joomla timezone) | src/platforms/joomla/classes/Genesis/Framework/Theme.php |
| `TWIG-tag-assets` | J/WP/G/phpBB | Twig tag `{% assets %}` | Component/Twig/TokenParser/TokenParserAssets.php + Node |
| `TWIG-tag-markdown` | J/WP/G/phpBB | Twig tag `{% markdown %}` | Component/Twig/TokenParser/TokenParserMarkdown.php + Node |
| `TWIG-tag-pageblock` | J/WP/G/phpBB | Twig tag `{% pageblock %}` | Component/Twig/TokenParser/TokenParserPageblock.php + Node |
| `TWIG-tag-scripts` | J/WP/G/phpBB | Twig tag `{% scripts %}` | Component/Twig/TokenParser/TokenParserScripts.php + Node |
| `TWIG-tag-styles` | J/WP/G/phpBB | Twig tag `{% styles %}` | Component/Twig/TokenParser/TokenParserStyles.php + Node |
| `TWIG-tag-switch` | J/WP/G/phpBB | Twig tag `{% switch %}` | Component/Twig/TokenParser/TokenParserSwitch.php + Node |
| `TWIG-tag-throw` | J/WP/G/phpBB | Twig tag `{% throw %}` | Component/Twig/TokenParser/TokenParserThrow.php + Node |
| `TWIG-tag-try` | J/WP/G/phpBB | Twig tag `{% try %}` | Component/Twig/TokenParser/TokenParserTryCatch.php + Node |

## Streams

| ID | Platforms | Description | Source |
| --- | --- | --- | --- |
| `STREAM-genesis-admin` | J/WP/G/phpBB | Stream `genesis-admin://` | Framework/Base/Platform.php + platform overrides |
| `STREAM-genesis-assets` | J/WP/G/phpBB | Stream `genesis-assets://` | Framework/Base/Platform.php + platform overrides |
| `STREAM-genesis-blueprints` | J/WP/G/phpBB | Stream `genesis-blueprints://` | Framework/Base/Platform.php + platform overrides |
| `STREAM-genesis-cache` | J/WP/G/phpBB | Stream `genesis-cache://` | Framework/Base/Platform.php + platform overrides |
| `STREAM-genesis-config` | J/WP/G/phpBB | Stream `genesis-config://` | Framework/Base/Platform.php + platform overrides |
| `STREAM-genesis-engine` | J/WP/G/phpBB | Stream `genesis-engine://` | Framework/Base/Platform.php + platform overrides |
| `STREAM-genesis-engines` | J/WP/G/phpBB | Stream `genesis-engines://` | Framework/Base/Platform.php + platform overrides |
| `STREAM-genesis-instagram` | J/WP/G/phpBB | Stream `genesis-instagram://` | Framework/Base/Platform.php + platform overrides |
| `STREAM-genesis-layouts` | J/WP/G/phpBB | Stream `genesis-layouts://` | Framework/Base/Platform.php + platform overrides |
| `STREAM-genesis-media` | J/WP/G/phpBB | Stream `genesis-media://` | Framework/Base/Platform.php + platform overrides |
| `STREAM-genesis-particles` | J/WP/G/phpBB | Stream `genesis-particles://` | Framework/Base/Platform.php + platform overrides |
| `STREAM-genesis-positions` | J/WP/G/phpBB | Stream `genesis-positions://` | Framework/Base/Platform.php + platform overrides |
| `STREAM-genesis-theme` | J/WP/G/phpBB | Stream `genesis-theme://` | Framework/Base/Platform.php + platform overrides |
| `STREAM-genesis-themes` | J/WP/G/phpBB | Stream `genesis-themes://` | Framework/Base/Platform.php + platform overrides |

## Admin

| ID | Platforms | Description | Source |
| --- | --- | --- | --- |
| `ADM-ADMIN-theme` | J/WP/G/phpBB | Admin theme (Twig env for admin), theme list, particle list/categories for picker, styles blueprints | src/classes/Genesis/Admin/{Theme,ThemeList,Page,Particles,Styles}.php |
| `ADM-CHROME` | J/WP/G/phpBB | Admin page chrome: navigation, outline selector, icon fonts, js translations, update notices | platforms/common/templates/partials/{base,layout,header,navigation,configuration-selector,outlines-list,updates,php_unsupported,js-translations,genesis-details}.html.twig; platform partials/page.html.twig |
| `ADM-COLOR-MODES` | J and Grav 2 (light/dark), WP/Grav 1.7/phpBB (light) | Admin colour modes: semantic colour tokens (`--g-admin-*`) with light and dark values; dark follows the host administration (`data-bs-theme="dark"`: Joomla Atum; Grav 2 Admin2's appearance setting of the user, read on the server, or the operating system's), no Genesis switch | platforms/common/scss/admin/_color-modes.scss, platforms/joomla/com_genesis/admin/scss/joomla-admin/_color-modes.scss, platforms/grav/genesis/admin/scss/grav-admin/_color-modes.scss, platforms/grav/genesis/admin/js/admin2-color-mode.js, src/platforms/grav/classes/Genesis/Grav/Admin2/Standalone.php |
| `ADM-JSON-atoms` | J/WP/G/phpBB | Atom picker/settings JSON | src/classes/Genesis/Admin/Controller/Json/Atoms.php; platforms/common/templates/modals/atom.html.twig |
| `ADM-JSON-changelog` | J/WP/G/phpBB | Changelog popup | src/classes/Genesis/Admin/Controller/Json/Changelog.php; platforms/common/templates/ajax/changelog.html.twig |
| `ADM-JSON-confirmdeletion` | J/WP/G/phpBB | Confirm outline deletion | src/classes/Genesis/Admin/Controller/Json/Confirmdeletion.php; platforms/common/templates/ajax/confirm-deletion.html.twig |
| `ADM-JSON-content` | J/WP/G/phpBB | Content provider search/items/terms for content.* fields | src/classes/Genesis/Admin/Controller/Json/Content.php; platforms/common/templates/- |
| `ADM-JSON-devprod` | J/WP/G/phpBB | Production/development mode toggle | src/classes/Genesis/Admin/Controller/Json/Devprod.php; platforms/common/templates/- |
| `ADM-JSON-filepicker` | J/WP/G/phpBB | File picker: browse, subfolder, upload, delete, display, download | src/classes/Genesis/Admin/Controller/Json/Filepicker.php; platforms/common/templates/ajax/filepicker*.html.twig |
| `ADM-JSON-fontpicker` | J/WP/G/phpBB | Google/local font picker | src/classes/Genesis/Admin/Controller/Json/Fontpicker.php; platforms/common/templates/ajax/fontpicker.html.twig |
| `ADM-JSON-icons` | J/WP/G/phpBB | Icon picker lists (FA5/6/7, Lucide, Tabler) | src/classes/Genesis/Admin/Controller/Json/Icons.php + Icons/{FontAwesome5,FontAwesome6,FontAwesome7,Lucide,Tabler}.php; platforms/common/templates/ajax/icons.html.twig |
| `ADM-JSON-layouts` | J/WP/G/phpBB | Layout preset/outline picker for the Layout Manager | src/classes/Genesis/Admin/Controller/Json/Layouts.php; platforms/common/templates/layouts/picker.html.twig, layouts/switcher.html.twig |
| `ADM-JSON-particle` | J/WP/G/phpBB | Particle/module picker and particle module settings (Joomla module, WP widget) | src/classes/Genesis/Admin/Controller/Json/Particle.php; platforms/common/templates/modals/particle-picker.html.twig |
| `ADM-JSON-unsaved` | J/WP/G/phpBB | Unsaved-changes / particle-loss warnings | src/classes/Genesis/Admin/Controller/Json/Unsaved.php; platforms/common/templates/ajax/unsaved.html.twig, ajax/particles-loss.html.twig |
| `ADM-PAGE-about` | J/WP/G/phpBB | About page (theme details, changelog link) | src/classes/Genesis/Admin/Controller/Html/About.php; platforms/common/templates/pages/about/about.html.twig |
| `ADM-PAGE-assignments` | J/WP/G/phpBB | Outline assignments editor | src/classes/Genesis/Admin/Controller/Html/Configurations/Assignments.php; platforms/common/templates/pages/configurations/assignments/assignments.html.twig |
| `ADM-PAGE-cache` | J/WP/G/phpBB | Clear cache action | src/classes/Genesis/Admin/Controller/Html/Cache.php; platforms/common/templates/- |
| `ADM-PAGE-configurations` | J/WP/G/phpBB | Outlines list: create, duplicate (with/without inheritance), rename, delete, confirm deletion | src/classes/Genesis/Admin/Controller/Html/Configurations.php; platforms/common/templates/pages/configurations/configurations.html.twig, ajax/outline-new, confirm-deletion |
| `ADM-PAGE-export` | J/WP/G/phpBB | Export outlines zip | src/classes/Genesis/Admin/Controller/Html/Export.php; platforms/common/templates/- |
| `ADM-PAGE-import` | J/WP/G/phpBB | Import zip | src/classes/Genesis/Admin/Controller/Html/Import.php; platforms/common/templates/pages/import/import.html.twig |
| `ADM-PAGE-install` | J/WP/G/phpBB | Theme install / sample-content install page | src/classes/Genesis/Admin/Controller/Html/Install.php; platforms/common/templates/pages/install/install.html.twig |
| `ADM-PAGE-layout` | J/WP/G/phpBB | Layout Manager: index, save, preset load (keep particles), switch layout, particle settings modal, validate, history, row picker | src/classes/Genesis/Admin/Controller/Html/Configurations/Layout.php; platforms/common/templates/pages/configurations/layouts/*.html.twig, layouts/*.html.twig, modals/particle*.html.twig |
| `ADM-PAGE-menu` | J/WP/G/phpBB | Menu editor: menu/item settings, columns, particle/module/widget items, validate | src/classes/Genesis/Admin/Controller/Html/Menu.php; platforms/common/templates/pages/menu/*.html.twig, menu/*.html.twig, modals/module-picker |
| `ADM-PAGE-page-settings` | J/WP/G/phpBB | Page settings + Atoms (atom modal, validate) | src/classes/Genesis/Admin/Controller/Html/Configurations/Page.php; platforms/common/templates/pages/configurations/page/page.html.twig, page/atoms.html.twig, modals/atom*.html.twig |
| `ADM-PAGE-positions` | J/WP/G/phpBB | Positions manager: create, rename, duplicate, delete, add particle/module, save | src/classes/Genesis/Admin/Controller/Html/Positions.php; platforms/common/templates/pages/positions/*.html.twig |
| `ADM-PAGE-settings` | J/WP/G/phpBB | Particle defaults per outline (display, formfield, reset, save) | src/classes/Genesis/Admin/Controller/Html/Configurations/Settings.php; platforms/common/templates/pages/configurations/settings/*.html.twig |
| `ADM-PAGE-styles` | J/WP/G/phpBB | Styles: presets, style variables, compile CSS, reset | src/classes/Genesis/Admin/Controller/Html/Configurations/Styles.php; platforms/common/templates/pages/configurations/styles/*.html.twig, layouts/css-warnings.html.twig |
| `ADM-PAGE-themes` | J/WP/G/phpBB | Installed themes list | src/classes/Genesis/Admin/Controller/Html/Themes.php; platforms/common/templates/pages/themes/themes.html.twig |
| `ADM-ROUTER-grav` | G | Grav admin routes (admin/genesis/..., nonce) | src/platforms/grav/classes/Genesis/Admin/Router.php, EventListener.php |
| `ADM-ROUTER-joomla` | J | Joomla admin routes (view=..., format=json, theme/outline params, ACL) | src/platforms/joomla/classes/Genesis/Admin/Router.php, platforms/joomla/com_genesis/admin/genesis.php |
| `ADM-ROUTER-phpbb` | phpBB | phpBB ACP module routes | src/platforms/phpbb/classes/Genesis/Admin/Router.php, platforms/phpbb/genesis/acp/* |
| `ADM-ROUTER-wordpress` | WP | WordPress admin routes (admin.php?page=layout-manager, wp_ajax_genesis, nonce) | src/platforms/wordpress/classes/Genesis/Admin/Router.php, platforms/wordpress/genesis/admin/init.php |
| `ADM-TPL-error` | J/WP/G/phpBB | Admin error / notification pages | platforms/common/templates/error.html.twig, pages/custom/notification.html.twig |
| `ADM-TPL-forms` | J/WP/G/phpBB | Form renderer: field dispatch, override toggles (inheritance), show_when | platforms/common/templates/forms/{form,fields,field,input,override}.html.twig, partials/field.html.twig |
| `ADM-WP-content-tab` | WP | WordPress outline "Content" settings tab | src/platforms/wordpress/classes/Genesis/Admin/Controller/Html/Configurations/Content.php, Admin/Content.php, admin/templates/pages/configurations/content/* |
| `ADM-WP-widget` | WP | Widget picker/settings for menu & positions | src/platforms/wordpress/classes/Genesis/Admin/Controller/Json/Widget.php, modals/widget*.html.twig |

## Admin field

| ID | Platforms | Description | Source |
| --- | --- | --- | --- |
| `ADM-FIELD-button.button` | J/WP/G/phpBB | Field type `button.button` | platforms/common/templates/forms/fields/button/button.html.twig |
| `ADM-FIELD-button.dropdown.dropdown` | J/WP/G/phpBB | Field type `button.dropdown.dropdown` | platforms/common/templates/forms/fields/button/dropdown/dropdown.html.twig |
| `ADM-FIELD-button.dropdown.dropdown-separated` | J/WP/G/phpBB | Field type `button.dropdown.dropdown-separated` | platforms/common/templates/forms/fields/button/dropdown/dropdown-separated.html.twig |
| `ADM-FIELD-button.group.group` | J/WP/G/phpBB | Field type `button.group.group` | platforms/common/templates/forms/fields/button/group/group.html.twig |
| `ADM-FIELD-checkboxes.checkboxes` | J/WP/G/phpBB | Field type `checkboxes.checkboxes` | platforms/common/templates/forms/fields/checkboxes/checkboxes.html.twig |
| `ADM-FIELD-collection.keyvalue` | J/WP/G/phpBB | Field type `collection.keyvalue` | platforms/common/templates/forms/fields/collection/keyvalue.html.twig |
| `ADM-FIELD-collection.list` | J/WP/G/phpBB | Field type `collection.list` | platforms/common/templates/forms/fields/collection/list.html.twig |
| `ADM-FIELD-container.set` | J/WP/G/phpBB | Field type `container.set` | platforms/common/templates/forms/fields/container/set.html.twig |
| `ADM-FIELD-container.tabs` | J/WP/G/phpBB | Field type `container.tabs` | platforms/common/templates/forms/fields/container/tabs.html.twig |
| `ADM-FIELD-content.items` | J/WP/G/phpBB | Field type `content.items` | platforms/common/templates/forms/fields/content/items.html.twig |
| `ADM-FIELD-content.ordering` | J/WP/G/phpBB | Field type `content.ordering` | platforms/common/templates/forms/fields/content/ordering.html.twig |
| `ADM-FIELD-content.source` | J/WP/G/phpBB | Field type `content.source` | platforms/common/templates/forms/fields/content/source.html.twig |
| `ADM-FIELD-content.terms` | J/WP/G/phpBB | Field type `content.terms` | platforms/common/templates/forms/fields/content/terms.html.twig |
| `ADM-FIELD-enable.enable` | J/WP/G/phpBB | Field type `enable.enable` | platforms/common/templates/forms/fields/enable/enable.html.twig |
| `ADM-FIELD-genesis.atoms` | J/WP/G/phpBB | Field type `genesis.atoms` | platforms/common/templates/forms/fields/genesis/atoms.html.twig |
| `ADM-FIELD-genesis.inherit` | J/WP/G/phpBB | Field type `genesis.inherit` | platforms/common/templates/forms/fields/genesis/inherit.html.twig |
| `ADM-FIELD-genesis.module` | J/WP/G/phpBB | Field type `genesis.module` | platforms/common/templates/forms/fields/genesis/module.html.twig |
| `ADM-FIELD-genesis.outlines` | J/WP/G/phpBB | Field type `genesis.outlines` | platforms/common/templates/forms/fields/genesis/outlines.html.twig |
| `ADM-FIELD-genesis.particle` | J/WP/G/phpBB | Field type `genesis.particle` | platforms/common/templates/forms/fields/genesis/particle.html.twig |
| `ADM-FIELD-genesis.particles` | J/WP/G/phpBB | Field type `genesis.particles` | platforms/common/templates/forms/fields/genesis/particles.html.twig |
| `ADM-FIELD-genesis.widget` | WP | Field type `genesis.widget` | platforms/wordpress/genesis/admin/templates/forms/fields/genesis/widget.html.twig |
| `ADM-FIELD-input.block-variations` | J/WP/G/phpBB | Field type `input.block-variations` | platforms/common/templates/forms/fields/input/block-variations.html.twig |
| `ADM-FIELD-input.checkbox` | J/WP/G/phpBB | Field type `input.checkbox` | platforms/common/templates/forms/fields/input/checkbox.html.twig |
| `ADM-FIELD-input.color` | J/WP/G/phpBB | Field type `input.color` | platforms/common/templates/forms/fields/input/color.html.twig |
| `ADM-FIELD-input.colorpicker` | J/WP/G/phpBB | Field type `input.colorpicker` | platforms/common/templates/forms/fields/input/colorpicker.html.twig |
| `ADM-FIELD-input.date` | J/WP/G/phpBB | Field type `input.date` | platforms/common/templates/forms/fields/input/date.html.twig |
| `ADM-FIELD-input.datetime` | J/WP/G/phpBB | Field type `input.datetime` | platforms/common/templates/forms/fields/input/datetime.html.twig |
| `ADM-FIELD-input.datetime-local` | J/WP/G/phpBB | Field type `input.datetime-local` | platforms/common/templates/forms/fields/input/datetime-local.html.twig |
| `ADM-FIELD-input.email` | J/WP/G/phpBB | Field type `input.email` | platforms/common/templates/forms/fields/input/email.html.twig |
| `ADM-FIELD-input.file` | J/WP/G/phpBB | Field type `input.file` | platforms/common/templates/forms/fields/input/file.html.twig |
| `ADM-FIELD-input.filepicker` | J/WP/G/phpBB | Field type `input.filepicker` | platforms/common/templates/forms/fields/input/filepicker.html.twig |
| `ADM-FIELD-input.fonts` | J/WP/G/phpBB | Field type `input.fonts` | platforms/common/templates/forms/fields/input/fonts.html.twig |
| `ADM-FIELD-input.group.group` | J/WP/G/phpBB | Field type `input.group.group` | platforms/common/templates/forms/fields/input/group/group.html.twig |
| `ADM-FIELD-input.hidden` | J/WP/G/phpBB | Field type `input.hidden` | platforms/common/templates/forms/fields/input/hidden.html.twig |
| `ADM-FIELD-input.icon` | J/WP/G/phpBB | Field type `input.icon` | platforms/common/templates/forms/fields/input/icon.html.twig |
| `ADM-FIELD-input.image` | J/WP/G/phpBB | Field type `input.image` | platforms/common/templates/forms/fields/input/image.html.twig |
| `ADM-FIELD-input.imagepicker` | J/WP/G/phpBB | Field type `input.imagepicker` | platforms/common/templates/forms/fields/input/imagepicker.html.twig |
| `ADM-FIELD-input.month` | J/WP/G/phpBB | Field type `input.month` | platforms/common/templates/forms/fields/input/month.html.twig |
| `ADM-FIELD-input.multicheckbox` | J/WP/G/phpBB | Field type `input.multicheckbox` | platforms/common/templates/forms/fields/input/multicheckbox.html.twig |
| `ADM-FIELD-input.number` | J/WP/G/phpBB | Field type `input.number` | platforms/common/templates/forms/fields/input/number.html.twig |
| `ADM-FIELD-input.password` | J/WP/G/phpBB | Field type `input.password` | platforms/common/templates/forms/fields/input/password.html.twig |
| `ADM-FIELD-input.radio` | J/WP/G/phpBB | Field type `input.radio` | platforms/common/templates/forms/fields/input/radio.html.twig |
| `ADM-FIELD-input.radios` | J/WP/G/phpBB | Field type `input.radios` | platforms/common/templates/forms/fields/input/radios.html.twig |
| `ADM-FIELD-input.range` | J/WP/G/phpBB | Field type `input.range` | platforms/common/templates/forms/fields/input/range.html.twig |
| `ADM-FIELD-input.reset` | J/WP/G/phpBB | Field type `input.reset` | platforms/common/templates/forms/fields/input/reset.html.twig |
| `ADM-FIELD-input.search` | J/WP/G/phpBB | Field type `input.search` | platforms/common/templates/forms/fields/input/search.html.twig |
| `ADM-FIELD-input.section-variations` | J/WP/G/phpBB | Field type `input.section-variations` | platforms/common/templates/forms/fields/input/section-variations.html.twig |
| `ADM-FIELD-input.selectize` | J/WP/G/phpBB | Field type `input.selectize` | platforms/common/templates/forms/fields/input/selectize.html.twig |
| `ADM-FIELD-input.submit` | J/WP/G/phpBB | Field type `input.submit` | platforms/common/templates/forms/fields/input/submit.html.twig |
| `ADM-FIELD-input.tel` | J/WP/G/phpBB | Field type `input.tel` | platforms/common/templates/forms/fields/input/tel.html.twig |
| `ADM-FIELD-input.text` | J/WP/G/phpBB | Field type `input.text` | platforms/common/templates/forms/fields/input/text.html.twig |
| `ADM-FIELD-input.time` | J/WP/G/phpBB | Field type `input.time` | platforms/common/templates/forms/fields/input/time.html.twig |
| `ADM-FIELD-input.url` | J/WP/G/phpBB | Field type `input.url` | platforms/common/templates/forms/fields/input/url.html.twig |
| `ADM-FIELD-input.videopicker` | J/WP/G/phpBB | Field type `input.videopicker` | platforms/common/templates/forms/fields/input/videopicker.html.twig |
| `ADM-FIELD-input.week` | J/WP/G/phpBB | Field type `input.week` | platforms/common/templates/forms/fields/input/week.html.twig |
| `ADM-FIELD-joomla-formfield-particle` | J | Joomla JForm field "particle" used by mod_genesis_particle / menu item | platforms/joomla/com_genesis/site/fields/particle.php |
| `ADM-FIELD-joomla.categories` | J | Field type `joomla.categories` | platforms/joomla/com_genesis/admin/templates/forms/fields/joomla/categories.html.twig |
| `ADM-FIELD-key.key` | J/WP/G/phpBB | Field type `key.key` | platforms/common/templates/forms/fields/key/key.html.twig |
| `ADM-FIELD-menu.item` | J/WP/G/phpBB | Field type `menu.item` | platforms/common/templates/forms/fields/menu/item.html.twig |
| `ADM-FIELD-menu.list` | J/WP/G/phpBB | Field type `menu.list` | platforms/common/templates/forms/fields/menu/list.html.twig |
| `ADM-FIELD-select.date` | J/WP/G/phpBB | Field type `select.date` | platforms/common/templates/forms/fields/select/date.html.twig |
| `ADM-FIELD-select.select` | J/WP/G/phpBB | Field type `select.select` | platforms/common/templates/forms/fields/select/select.html.twig |
| `ADM-FIELD-select.selectize` | J/WP/G/phpBB | Field type `select.selectize` | platforms/common/templates/forms/fields/select/selectize.html.twig |
| `ADM-FIELD-separator.note` | J/WP/G/phpBB | Field type `separator.note` | platforms/common/templates/forms/fields/separator/note.html.twig |
| `ADM-FIELD-separator.separator` | J/WP/G/phpBB | Field type `separator.separator` | platforms/common/templates/forms/fields/separator/separator.html.twig |
| `ADM-FIELD-textarea.editor` | J/WP/G/phpBB | Field type `textarea.editor` | platforms/common/templates/forms/fields/textarea/editor.html.twig |
| `ADM-FIELD-textarea.textarea` | J/WP/G/phpBB | Field type `textarea.textarea` | platforms/common/templates/forms/fields/textarea/textarea.html.twig |
| `ADM-FIELD-toggle.toggle` | J/WP/G/phpBB | Field type `toggle.toggle` | platforms/common/templates/forms/fields/toggle/toggle.html.twig |
| `ADM-FIELD-unknown.unknown` | J/WP/G/phpBB | Field type `unknown.unknown` | platforms/common/templates/forms/fields/unknown/unknown.html.twig |
| `ADM-FIELD-wordpress.categories` | WP | Field type `wordpress.categories` | platforms/wordpress/genesis/admin/templates/forms/fields/wordpress/categories.html.twig |
| `ADM-FIELD-wordpress.posts` | WP | Field type `wordpress.posts` | platforms/wordpress/genesis/admin/templates/forms/fields/wordpress/posts.html.twig |

## Admin JS

| ID | Platforms | Description | Source |
| --- | --- | --- | --- |
| `ADM-JS-assignments` | J/WP/G/phpBB | Assignments toggles, filter, select all | platforms/common/application/assignments/index.js |
| `ADM-JS-changelog` | J/WP/G/phpBB | Changelog modal | platforms/common/application/changelog/index.js |
| `ADM-JS-configurations` | J/WP/G/phpBB | Outline create/duplicate/rename dropdowns | platforms/common/application/configurations/* |
| `ADM-JS-fields` | J/WP/G/phpBB | Form submit, show_when, multicheckbox | platforms/common/application/fields/* |
| `ADM-JS-layoutmanager` | J/WP/G/phpBB | Layout Manager drag/drop, blocks, history (undo/redo), inheritance UI, row picker, column normalisation | platforms/common/application/lm/*, lm/blocks/* |
| `ADM-JS-menumanager` | J/WP/G/phpBB | Menu manager drag/drop, resizer, extra items | platforms/common/application/menu/* |
| `ADM-JS-pickers` | J/WP/G/phpBB | Field widgets: collections (list/edit all), colorpicker, filepicker, fontpicker, iconpicker, instance picker, keyvalue | platforms/common/application/particles/{collections,colorpicker,filepicker,fonts,icons,instancepicker,keyvalue,menu}/* |
| `ADM-JS-positions` | J/WP/G/phpBB | Positions cards, drag/drop | platforms/common/application/positions/* |
| `ADM-JS-styles-pagesettings` | J/WP/G/phpBB | Styles preset selection, compile; page settings atoms | platforms/common/application/styles/index.js, pagesettings/index.js |
| `ADM-JS-ui` | J/WP/G/phpBB | Modal, popover, selectize, toastr, tooltips, collapse, drag events, eraser, progresser | platforms/common/application/ui/* |
| `ADM-JS-utils` | J/WP/G/phpBB | DOM, request, history, ajaxify-links, save-state, field-validation, remote-options, translate, wp-widgets-customizer | platforms/common/application/utils/* |

## Frontend JS

| ID | Platforms | Description | Source |
| --- | --- | --- | --- |
| `FE-JS-core` | J/WP/G/phpBB | Genesis public JS API, menu (dropdowns, touch, mobile breakpoint), native offcanvas, to-top, swiper bootstrap | assets/common/application/{main,menu,offcanvas,totop}/*, swiper.js |
| `FE-JS-icons` | J/WP/G/phpBB | Icon font kits (FA5/6/7, Lucide, Tabler CSS) | assets/common/js/font-awesome{5,6,7}-*.min.js, fonts/webfonts |
| `FE-JS-particles` | J/WP/G/phpBB | Particle JS controllers loaded by particle templates | assets/common/js/*.js (86 files: genesis-*.js controllers, audioplayer, video, swiper, gmap, openstreetmap ...) |

## Particle

| ID | Platforms | Description | Source |
| --- | --- | --- | --- |
| `PART-GRAV-breadcrumbs` | G | grav breadcrumbs (particle, platform override/addition) | engines/grav/genesis-core/particles/breadcrumbs.{yaml,html.twig} |
| `PART-GRAV-contentarray` | G | grav contentarray (particle, platform override/addition) | engines/grav/genesis-core/particles/contentarray.{yaml,html.twig} |
| `PART-GRAV-feed` | G | grav feed (particle, platform override/addition) | engines/grav/genesis-core/particles/feed.{yaml,html.twig} |
| `PART-GRAV-langswitcher` | G | grav langswitcher (particle, platform override/addition) | engines/grav/genesis-core/particles/langswitcher.{yaml,html.twig} |
| `PART-GRAV-login` | G | grav login (particle, platform override/addition) | engines/grav/genesis-core/particles/login.{yaml,html.twig} |
| `PART-GRAV-search` | G | grav search (particle, platform override/addition) | engines/grav/genesis-core/particles/search.{yaml,html.twig} |
| `PART-JOOMLA-contentarray` | J | joomla contentarray (particle, platform override/addition) | engines/joomla/genesis-core/particles/contentarray.{yaml,html.twig} |
| `PART-JOOMLA-module` | J | joomla module (position, platform override/addition) | engines/joomla/genesis-core/particles/module.{yaml,html.twig} |
| `PART-JOOMLA-position` | J | joomla position (position, platform override/addition) | engines/joomla/genesis-core/particles/position.{yaml,html.twig} |
| `PART-WP-contentarray` | WP | wordpress contentarray (particle, platform override/addition) | engines/wordpress/genesis-core/particles/contentarray.{yaml,html.twig} |
| `PART-WP-loginform` | WP | wordpress loginform (particle, platform override/addition) | engines/wordpress/genesis-core/particles/loginform.{yaml,html.twig} |
| `PART-WP-menu` | WP | wordpress menu (particle, platform override/addition) | engines/wordpress/genesis-core/particles/menu.{yaml,html.twig} |
| `PART-WP-position` | WP | wordpress position (position, platform override/addition) | engines/wordpress/genesis-core/particles/position.{yaml,html.twig} |
| `PART-WP-widget` | WP | wordpress widget (position, platform override/addition) | engines/wordpress/genesis-core/particles/widget.{yaml,html.twig} |
| `PART-accordion` | J/WP/G/phpBB | Accordion (particle) | engines/common/genesis-core/particles/accordion.{yaml,html.twig} + scss/genesis-core/particles/_accordion.scss |
| `PART-advancedprogressbar` | J/WP/G/phpBB | Advanced Progress Bar (particle) | engines/common/genesis-core/particles/advancedprogressbar.{yaml,html.twig} + scss/genesis-core/particles/_advancedprogressbar.scss |
| `PART-advancedtable` | J/WP/G/phpBB | Advanced Table (particle) | engines/common/genesis-core/particles/advancedtable.{yaml,html.twig} + scss/genesis-core/particles/_advancedtable.scss |
| `PART-alert` | J/WP/G/phpBB | Alert (particle) | engines/common/genesis-core/particles/alert.{yaml,html.twig} + scss/genesis-core/particles/_alert.scss |
| `PART-animatedheading` | J/WP/G/phpBB | Animated Heading (particle) | engines/common/genesis-core/particles/animatedheading.{yaml,html.twig} + scss/genesis-core/particles/_animatedheading.scss |
| `PART-animatednumber` | J/WP/G/phpBB | Animated Number (particle) | engines/common/genesis-core/particles/animatednumber.{yaml,html.twig} + scss/genesis-core/particles/_animatednumber.scss |
| `PART-articlesscroller` | J/WP/G/phpBB | Articles Scroller (particle) | engines/common/genesis-core/particles/articlesscroller.{yaml,html.twig} + scss/genesis-core/particles/_articlesscroller.scss |
| `PART-audioplayer` | J/WP/G/phpBB | Audio Player (particle) | engines/common/genesis-core/particles/audioplayer.{yaml,html.twig} + scss/genesis-core/particles/_audioplayer.scss |
| `PART-blocknumber` | J/WP/G/phpBB | Block Number (particle) | engines/common/genesis-core/particles/blocknumber.{yaml,html.twig} + scss/genesis-core/particles/_blocknumber.scss |
| `PART-branding` | J/WP/G/phpBB | Branding (particle) | engines/common/genesis-core/particles/branding.{yaml,html.twig} |
| `PART-button` | J/WP/G/phpBB | Button (particle) | engines/common/genesis-core/particles/button.{yaml,html.twig} + scss/genesis-core/particles/_button.scss |
| `PART-buttongroup` | J/WP/G/phpBB | Button Group (particle) | engines/common/genesis-core/particles/buttongroup.{yaml,html.twig} + scss/genesis-core/particles/_buttongroup.scss |
| `PART-calendar` | J/WP/G/phpBB | Calendar (particle) | engines/common/genesis-core/particles/calendar.{yaml,html.twig} + scss/genesis-core/particles/_calendar.scss |
| `PART-clients` | J/WP/G/phpBB | Clients (particle) | engines/common/genesis-core/particles/clients.{yaml,html.twig} + scss/genesis-core/particles/_clients.scss |
| `PART-content` | J/WP/G/phpBB | Page Content (system) | engines/common/genesis-core/particles/content.{yaml,html.twig} |
| `PART-contentcarousel` | J/WP/G/phpBB | Content Carousel (particle) | engines/common/genesis-core/particles/contentcarousel.{yaml,html.twig} + scss/genesis-core/particles/_contentcarousel.scss |
| `PART-contentcarouselpro` | J/WP/G/phpBB | Content Carousel Pro (particle) | engines/common/genesis-core/particles/contentcarouselpro.{yaml,html.twig} + scss/genesis-core/particles/_contentcarouselpro.scss |
| `PART-copyright` | J/WP/G/phpBB | Copyright (particle) | engines/common/genesis-core/particles/copyright.{yaml,html.twig} |
| `PART-custom` | J/WP/G/phpBB | Custom HTML (particle) | engines/common/genesis-core/particles/custom.{yaml,html.twig} |
| `PART-date` | J/WP/G/phpBB | Date (particle) | engines/common/genesis-core/particles/date.{yaml,html.twig} |
| `PART-divider` | J/WP/G/phpBB | Divider (particle) | engines/common/genesis-core/particles/divider.{yaml,html.twig} + scss/genesis-core/particles/_divider.scss |
| `PART-dynamictabs` | J/WP/G/phpBB | Dynamic Tabs (particle) | engines/common/genesis-core/particles/dynamictabs.{yaml,html.twig} + scss/genesis-core/particles/_dynamictabs.scss |
| `PART-feature` | J/WP/G/phpBB | Feature (particle) | engines/common/genesis-core/particles/feature.{yaml,html.twig} + scss/genesis-core/particles/_feature.scss |
| `PART-flipbox` | J/WP/G/phpBB | Flip Box (particle) | engines/common/genesis-core/particles/flipbox.{yaml,html.twig} + scss/genesis-core/particles/_flipbox.scss |
| `PART-flipboxpro` | J/WP/G/phpBB | Flip Box Pro (particle) | engines/common/genesis-core/particles/flipboxpro.{yaml,html.twig} + scss/genesis-core/particles/_flipboxpro.scss |
| `PART-genesisfeatures` | J/WP/G/phpBB | Genesis Features (particle) | engines/common/genesis-core/particles/genesisfeatures.{yaml,html.twig} |
| `PART-gmap` | J/WP/G/phpBB | Google Map (particle) | engines/common/genesis-core/particles/gmap.{yaml,html.twig} + scss/genesis-core/particles/_gmap.scss |
| `PART-heading` | J/WP/G/phpBB | Heading (particle) | engines/common/genesis-core/particles/heading.{yaml,html.twig} + scss/genesis-core/particles/_heading.scss |
| `PART-icon` | J/WP/G/phpBB | Icon (particle) | engines/common/genesis-core/particles/icon.{yaml,html.twig} + scss/genesis-core/particles/_icon.scss |
| `PART-iconsgroup` | J/WP/G/phpBB | Icons Group (particle) | engines/common/genesis-core/particles/iconsgroup.{yaml,html.twig} + scss/genesis-core/particles/_iconsgroup.scss |
| `PART-image` | J/WP/G/phpBB | Image (particle) | engines/common/genesis-core/particles/image.{yaml,html.twig} + scss/genesis-core/particles/_image.scss |
| `PART-imagecarousel` | J/WP/G/phpBB | Image Carousel (particle) | engines/common/genesis-core/particles/imagecarousel.{yaml,html.twig} + scss/genesis-core/particles/_imagecarousel.scss |
| `PART-imagecontent` | J/WP/G/phpBB | Image Content (particle) | engines/common/genesis-core/particles/imagecontent.{yaml,html.twig} + scss/genesis-core/particles/_imagecontent.scss |
| `PART-imagelayouts` | J/WP/G/phpBB | Image Layouts (particle) | engines/common/genesis-core/particles/imagelayouts.{yaml,html.twig} + scss/genesis-core/particles/_imagelayouts.scss |
| `PART-imageoverlay` | J/WP/G/phpBB | Image Overlay (particle) | engines/common/genesis-core/particles/imageoverlay.{yaml,html.twig} + scss/genesis-core/particles/_imageoverlay.scss |
| `PART-imagepopover` | J/WP/G/phpBB | Image Popover (particle) | engines/common/genesis-core/particles/imagepopover.{yaml,html.twig} + scss/genesis-core/particles/_imagepopover.scss |
| `PART-instagramgallery` | J/WP/G/phpBB | Instagram Gallery (particle) | engines/common/genesis-core/particles/instagramgallery.{yaml,html.twig} + scss/genesis-core/particles/_instagramgallery.scss |
| `PART-logo` | J/WP/G/phpBB | Logo / Image (particle) | engines/common/genesis-core/particles/logo.{yaml,html.twig} |
| `PART-menu` | J/WP/G/phpBB | Menu (particle) | engines/common/genesis-core/particles/menu.{yaml,html.twig} |
| `PART-messages` | J/WP/G/phpBB | System Messages (system) | engines/common/genesis-core/particles/messages.{yaml,html.twig} |
| `PART-mobile-menu` | J/WP/G/phpBB | Mobile Menu (particle) | engines/common/genesis-core/particles/mobile-menu.{yaml,html.twig} |
| `PART-modal` | J/WP/G/phpBB | Modal Popup (particle) | engines/common/genesis-core/particles/modal.{yaml,html.twig} + scss/genesis-core/particles/_modal.scss |
| `PART-openstreetmap` | J/WP/G/phpBB | OpenStreetMap (particle) | engines/common/genesis-core/particles/openstreetmap.{yaml,html.twig} + scss/genesis-core/particles/_openstreetmap.scss |
| `PART-person` | J/WP/G/phpBB | Person (particle) | engines/common/genesis-core/particles/person.{yaml,html.twig} + scss/genesis-core/particles/_person.scss |
| `PART-pieprogress` | J/WP/G/phpBB | Pie Progress (particle) | engines/common/genesis-core/particles/pieprogress.{yaml,html.twig} + scss/genesis-core/particles/_pieprogress.scss |
| `PART-position` | J/WP/G/phpBB | Module Position (position) | engines/common/genesis-core/particles/position.{yaml,html.twig} |
| `PART-pricelist` | J/WP/G/phpBB | Price List (particle) | engines/common/genesis-core/particles/pricelist.{yaml,html.twig} + scss/genesis-core/particles/_pricelist.scss |
| `PART-pricing` | J/WP/G/phpBB | Pricing Table (particle) | engines/common/genesis-core/particles/pricing.{yaml,html.twig} + scss/genesis-core/particles/_pricing.scss |
| `PART-progressbar` | J/WP/G/phpBB | Progress Bar (particle) | engines/common/genesis-core/particles/progressbar.{yaml,html.twig} + scss/genesis-core/particles/_progressbar.scss |
| `PART-simplecounter` | J/WP/G/phpBB | Simple Counter (particle) | engines/common/genesis-core/particles/simplecounter.{yaml,html.twig} + scss/genesis-core/particles/_simplecounter.scss |
| `PART-social` | J/WP/G/phpBB | Social (particle) | engines/common/genesis-core/particles/social.{yaml,html.twig} |
| `PART-socialshare` | J/WP/G/phpBB | Social Share (particle) | engines/common/genesis-core/particles/socialshare.{yaml,html.twig} + scss/genesis-core/particles/_socialshare.scss |
| `PART-soundcloud` | J/WP/G/phpBB | SoundCloud (particle) | engines/common/genesis-core/particles/soundcloud.{yaml,html.twig} + scss/genesis-core/particles/_soundcloud.scss |
| `PART-spacer` | J/WP/G/phpBB | Spacer (spacer) | engines/common/genesis-core/particles/spacer.{yaml,html.twig} |
| `PART-swipercarousel` | J/WP/G/phpBB | Swiper Carousel (particle) | engines/common/genesis-core/particles/swipercarousel.{yaml,html.twig} |
| `PART-tabbedcards` | J/WP/G/phpBB | Tabbed Cards (particle) | engines/common/genesis-core/particles/tabbedcards.{yaml,html.twig} + scss/genesis-core/particles/_tabbedcards.scss |
| `PART-tabimage` | J/WP/G/phpBB | Tab Image (particle) | engines/common/genesis-core/particles/tabimage.{yaml,html.twig} + scss/genesis-core/particles/_tabimage.scss |
| `PART-teamcarousel` | J/WP/G/phpBB | Team Carousel (particle) | engines/common/genesis-core/particles/teamcarousel.{yaml,html.twig} + scss/genesis-core/particles/_teamcarousel.scss |
| `PART-testimonialcard` | J/WP/G/phpBB | Testimonial (particle) | engines/common/genesis-core/particles/testimonialcard.{yaml,html.twig} + scss/genesis-core/particles/_testimonialcard.scss |
| `PART-testimonialcarousel` | J/WP/G/phpBB | Testimonial Carousel (particle) | engines/common/genesis-core/particles/testimonialcarousel.{yaml,html.twig} + scss/genesis-core/particles/_testimonialcarousel.scss |
| `PART-textblock` | J/WP/G/phpBB | Text Block (particle) | engines/common/genesis-core/particles/textblock.{yaml,html.twig} + scss/genesis-core/particles/_textblock.scss |
| `PART-timeline` | J/WP/G/phpBB | Timeline (particle) | engines/common/genesis-core/particles/timeline.{yaml,html.twig} + scss/genesis-core/particles/_timeline.scss |
| `PART-totop` | J/WP/G/phpBB | To Top (particle) | engines/common/genesis-core/particles/totop.{yaml,html.twig} |
| `PART-video` | J/WP/G/phpBB | Video (particle) | engines/common/genesis-core/particles/video.{yaml,html.twig} |

## Atom

| ID | Platforms | Description | Source |
| --- | --- | --- | --- |
| `ATOM-JOOMLA-frameworks` | J | joomla frameworks (atom, platform override/addition) | engines/joomla/genesis-core/particles/frameworks.{yaml,html.twig} |
| `ATOM-analytics` | J/WP/G/phpBB | Google Analytics (atom) | engines/common/genesis-core/particles/analytics.{yaml,html.twig} |
| `ATOM-assets` | J/WP/G/phpBB | Custom CSS / JS (atom) | engines/common/genesis-core/particles/assets.{yaml,html.twig} |
| `ATOM-frameworks` | J/WP/G/phpBB | JavaScript Frameworks (atom) | engines/common/genesis-core/particles/frameworks.{yaml,html.twig} |
| `ATOM-lightcase` | J/WP/G/phpBB | Lightcase (atom) | engines/common/genesis-core/particles/lightcase.{yaml,html.twig} |
| `ATOM-singlepagenav` | J/WP/G/phpBB | Single Page Nav (atom) | engines/common/genesis-core/particles/singlepagenav.{yaml,html.twig} |

## Platform: Joomla

| ID | Platforms | Description | Source |
| --- | --- | --- | --- |
| `JOOMLA-ajax-particle` | J | Frontend particle AJAX endpoint | plg_system_genesis/genesis.php onAjaxParticle |
| `JOOMLA-assignments` | J | Assignments by menu item and template style | src/platforms/joomla/classes/Genesis/Joomla/Assignments/*, Framework/Assignments.php |
| `JOOMLA-cachehelper` | J | Cache cleaning events | src/platforms/joomla/classes/Genesis/Joomla/CacheHelper.php, EventDispatcher.php |
| `JOOMLA-com-admin` | J | Administrator component entry, ACL, options | platforms/joomla/com_genesis/admin/{genesis.php,genesis.xml,access.xml,config.xml} |
| `JOOMLA-com-site` | J | Site component: custom page view, router (PHP 8.5 router fix in 1.0.0) | platforms/joomla/com_genesis/site/{genesis.php,router.php,views/custom} |
| `JOOMLA-content-providers` | J | Articles + Genesis component providers, JoomlaContentCache | src/platforms/joomla/classes/Genesis/Joomla/Content/Provider/* |
| `JOOMLA-document` | J | Joomla document/asset integration (WebAssetManager, Bootstrap JS de-dup) | src/platforms/joomla/classes/Genesis/Framework/{Document,Page,Site,Theme,Platform,Translator}.php |
| `JOOMLA-engine-twig` | J | Joomla template entry points (index, component, error, offline, raw) | engines/joomla/genesis-core/twig/{index,component,error,offline,raw}.html.twig, partials/* |
| `JOOMLA-exporter` | J | Joomla outline/menu export | src/platforms/joomla/classes/Genesis/Framework/Exporter.php |
| `JOOMLA-legacy-layouts` | J | Joomla position-import layout presets | engines/joomla/genesis-core/layouts/_joomla_-_{beez3,genesis4,protostar}.yaml |
| `JOOMLA-lib` | J | Library package: loader, bootstrap, vendor | platforms/joomla/lib_genesis |
| `JOOMLA-menu` | J | Joomla menu adapter for the menu particle and editor | src/platforms/joomla/classes/Genesis/Framework/Menu.php, Joomla/MenuHelper.php |
| `JOOMLA-menu-item-form` | J | Genesis menu-item options in Joomla menu manager | plg_system_genesis/genesis.php onContentPrepareData/onContentPrepareForm, forms/menu_item.xml |
| `JOOMLA-mod-particle` | J | Particle module (any particle as a Joomla module) | platforms/joomla/mod_genesis_particle |
| `JOOMLA-object-finders` | J | Finder/object API used by particles (categories, articles, modules) | src/platforms/joomla/classes/Genesis/Joomla/{Category,Contact,Content,MenuItem,Module,Object}/* |
| `JOOMLA-outlines` | J | Outlines backed by template styles | src/platforms/joomla/classes/Genesis/Framework/Outlines.php, Admin/ThemeList.php |
| `JOOMLA-package` | J | Package manifest, installer script, Genesis Core engine package | platforms/joomla/{pkg_genesis.xml,install.php,genesis_core} |
| `JOOMLA-plg-preset` | J | Preset switching via URL / cookie (onGenesisThemeInit, onGenesisUpdateCss) | platforms/joomla/plg_genesis_preset |
| `JOOMLA-plg-quickicon` | J | Dashboard quick icon / update notice | platforms/joomla/plg_quickicon_genesis |
| `JOOMLA-plg-system-render` | J | Document output post-processing, module chrome/particle module rendering | plg_system_genesis/genesis.php onAfterDispatch/onAfterRender/onRenderModule |
| `JOOMLA-plg-system-routing` | J | Load theme/outline for site, style/outline selection, admin redirects | plg_system_genesis/genesis.php onAfterRoute/onAfterRouteSite/onAfterRouteAdmin |
| `JOOMLA-style-sync` | J | Keep template styles and outlines in sync (save, copy, delete) | plg_system_genesis/genesis.php onGenesisSaveConfig/onExtensionBeforeSave/AfterSave/BeforeDelete/onContentBeforeSave |
| `JOOMLA-stylehelper` | J | Template style lookup/update by outline id | src/platforms/joomla/classes/Genesis/Joomla/StyleHelper.php |
| `JOOMLA-template-identity` | J | tpl_<theme> identity and installer compatibility | themes/*/joomla/templateDetails.xml, install.php |
| `JOOMLA-templateinstaller` | J | Theme/template installation, default styles, sample menus | src/platforms/joomla/classes/Genesis/Joomla/{TemplateInstaller,Manifest}.php, Framework/ThemeInstaller.php |
| `JOOMLA-theme-overrides` | J | Joomla layout overrides and module chrome shipped by themes | themes/*/joomla/html/* |
| `JOOMLA-updates` | J | Update server XML (package, JED, tpl_argon, tpl_neon) | platforms/joomla/updates/*.xml |

## Platform: WordPress

| ID | Platforms | Description | Source |
| --- | --- | --- | --- |
| `WP-admin-init` | WP | Admin scripts, wp_ajax_genesis layout manager endpoint, upgrader hooks, nav menu item types/walker, unique slug | platforms/wordpress/genesis/admin/init.php |
| `WP-admin-settings` | WP | Genesis settings page, plugin action links, network admin | platforms/wordpress/genesis/admin/settings.php |
| `WP-ajax-particle` | WP | Frontend particle AJAX (incl. anonymous) | src/platforms/wordpress (wp_ajax_particle / wp_ajax_nopriv_particle) |
| `WP-assignments` | WP | Assignments: archive, context, language, menu, post, taxonomy (+walker) | src/platforms/wordpress/classes/Genesis/WordPress/Assignments/* |
| `WP-child-themes` | WP | Generated child themes (46) | themes/*-child/wordpress, bin/generate-wordpress-child-themes.php |
| `WP-content-provider` | WP | Posts/pages/CPT provider, WP object cache | src/platforms/wordpress/classes/Genesis/WordPress/Content/* |
| `WP-customizer-widgets` | WP | Widget forms in the Customizer | platforms/common/application/utils/wp-widgets-customizer.js |
| `WP-debugbar` | WP | Debug bar plugin | platforms/wordpress/genesis_debugbar |
| `WP-engine-views` | WP | WordPress view partials (page, page_head, messages) | engines/wordpress/genesis-core/views/partials/* |
| `WP-import-export` | WP | Outline export/import | src/platforms/wordpress/classes/Genesis/Framework/{Exporter,Importer}.php |
| `WP-integrations` | WP | BuddyPress and WooCommerce assignments/support | src/platforms/wordpress/classes/Genesis/WordPress/Integration/{BuddyPress,WooCommerce}/* |
| `WP-menu` | WP | WP menu adapter, Genesis menu item metadata | src/platforms/wordpress/classes/Genesis/Framework/Menu.php, WordPress/NavMenuEditWalker.php |
| `WP-multilanguage` | WP | Polylang / WPML / core language adapters | src/platforms/wordpress/classes/Genesis/WordPress/MultiLanguage/* |
| `WP-outlines` | WP | Outline storage and chooser | src/platforms/wordpress/classes/Genesis/Framework/{Outlines,OutlineChooser}.php |
| `WP-plugin-bootstrap` | WP | Plugin bootstrap: PHP check, defaults, textdomain, kses streams, theme update cache, backup/restore theme settings on upgrade | platforms/wordpress/genesis/genesis.php, uninstall.php, readme.txt |
| `WP-postquery` | WP | Post queries for contentarray | src/platforms/wordpress/classes/Genesis/WordPress/{PostQuery,Utilities}.php |
| `WP-rest` | WP | REST API endpoints | - |
| `WP-shortcodes` | WP | [loadposition] shortcode | src/platforms/wordpress (add_shortcode loadposition) |
| `WP-theme-integration` | WP | Theme supports, enqueue, template_include, Timber, the_content/excerpt filters, preset cookie | src/platforms/wordpress/classes/Genesis/Framework/Theme.php |
| `WP-widgets` | WP | Particle widget, widget positions/sidebars, widget filters | src/platforms/wordpress/classes/Genesis/WordPress/{Widgets.php,Widget/Particle.php} |

## Platform: Grav

| ID | Platforms | Description | Source |
| --- | --- | --- | --- |
| `GRAV-admin` | G | Admin integration (routes, header, nonce) | src/platforms/grav/classes/Genesis/Admin/*, platforms/grav/genesis/admin/* |
| `GRAV-assignments` | G | Assignments by language, page, type | src/platforms/grav/classes/Genesis/Grav/Assignments/* |
| `GRAV-engine-templates` | G | Grav page templates (default, blog, form, modular, offline, error, particle(.json), snipcart, module chrome) and page blueprints | engines/grav/genesis-core/templates/* and blueprints/pages/* |
| `GRAV-errors` | G | Grav error handler (upstream 5.6.7 added allowed()) | src/platforms/grav/classes/Genesis/Framework/Services/ErrorServiceProvider.php |
| `GRAV-framework` | G | Grav platform adapter, menu from pages | src/platforms/grav/classes/Genesis/Framework/{Document,Menu,Page,Platform,Site,Theme,Translator,Genesis}.php |
| `GRAV-importer` | G | Outline import | src/platforms/grav/classes/Genesis/Framework/Importer.php |
| `GRAV-pages` | G | Plugin pages (genesis, offline, particle AJAX) | platforms/grav/genesis/pages/*.md, templates/genesis.{html,json}.twig |
| `GRAV-plugin` | G | Grav plugin: events (cache clear, theme init, admin menu, page templates, maintenance/offline, page-not-found, output), permissions | platforms/grav/genesis/{genesis.php,genesis.yaml,blueprints.yaml,permissions.yaml} |
| `GRAV-themes-generator` | G | Generates Grav theme folders | bin/generate-grav-themes.php |

## Platform: phpBB

| ID | Platforms | Description | Source |
| --- | --- | --- | --- |
| `PHPBB-acp` | phpBB | ACP module hosting the Genesis admin | platforms/phpbb/genesis/{acp,adm}/* |
| `PHPBB-admin-mirror` | phpBB | Development mirror of platforms/common admin | platforms/phpbb/genesis/admin/{common,templates} |
| `PHPBB-engine-templates` | phpBB | phpBB index/page_head templates | engines/phpbb/genesis-core/templates/* |
| `PHPBB-ext` | phpBB | phpBB extension, event listener, migrations | platforms/phpbb/genesis/{ext.php,config/services.yml,event/listener.php,migrations/*} |
| `PHPBB-framework` | phpBB | phpBB adapter: request, document, menu, assignments by type | src/platforms/phpbb/classes/Genesis/Framework/*, phpBB/Assignments/AssignmentsType.php |
| `PHPBB-styles` | phpBB | phpBB style (Argon only) | platforms/phpbb/genesis/styles, themes/argon/phpbb |

## CLI

| ID | Platforms | Description | Source |
| --- | --- | --- | --- |
| `CLI-grav-childtheme` | G | `bin/plugin genesis child-theme` Grav CLI | platforms/grav/genesis/cli/ChildThemeCommand.php |

## Build/Packaging

| ID | Platforms | Description | Source |
| --- | --- | --- | --- |
| `BUILD-composer` | all | Vendor install per platform | bin/composer-install, bin/composer-update, composer.json (build-dev/build-prod) |
| `BUILD-deploy-scripts` | all | Local deploy scripts | bin/tools/windows/*-deploy-builds.bat |
| `BUILD-gulp-esbuild` | all | JS bundles (esbuild) and SCSS builds | gulpfile.js, assets/common/gulpfile.js, platforms/common/gulpfile.js, engines/common/genesis-core/gulpfile.js |
| `BUILD-icons` | all | Icon list generators for the icon picker | bin/generate-icon-libraries.mjs, generate-fontawesome-icons.mjs (+.bat) |
| `BUILD-js-audit` | all | JavaScript inventory audit | bin/audit-javascript.mjs, JAVASCRIPT-INVENTORY.json |
| `BUILD-language` | all | Language file conversion | bin/language-convert |
| `BUILD-phing` | all | Phing packaging per platform (Joomla pkg, WP plugin, Grav plugin, phpBB ext, themes) | bin/build, bin/builder/build*.xml, build.ini, classes, generate-checksums.php |
| `BUILD-scss-validate` | all | SCSS validation scripts | bin/validate-{platform,joomla,wordpress,grav}-scss.php |
| `BUILD-test-runner` | all | Multi-PHP test runner and CI | bin/test, bin/tools/*/php-tests.*, .github/workflows/tests.yaml |
| `BUILD-theme-generators` | all | Generate platform theme folders and particle styles | bin/generate-grav-themes.php, bin/generate-wordpress-child-themes.php, bin/builder/generate-particle-styles.ps1 |

## Theme

| ID | Platforms | Description | Source |
| --- | --- | --- | --- |
| `THEME-aeonix` | grav/joomla/wordpress | Theme aeonix: platforms grav/joomla/wordpress + WP child; 18 particle blueprints, 19 particle templates, 18 layouts, 8 style presets | themes/aeonix |
| `THEME-aetheria` | grav/joomla/wordpress | Theme aetheria: platforms grav/joomla/wordpress + WP child; 19 particle blueprints, 19 particle templates, 21 layouts, 10 style presets | themes/aetheria |
| `THEME-akari` | grav/joomla/wordpress | Theme akari: platforms grav/joomla/wordpress + WP child; 23 particle blueprints, 27 particle templates, 15 layouts, 4 style presets | themes/akari |
| `THEME-alchemy` | grav/joomla/wordpress | Theme alchemy: platforms grav/joomla/wordpress + WP child; 22 particle blueprints, 28 particle templates, 14 layouts, 6 style presets | themes/alchemy |
| `THEME-altairis` | grav/joomla/wordpress | Theme altairis: platforms grav/joomla/wordpress + WP child; 22 particle blueprints, 23 particle templates, 17 layouts, 6 style presets | themes/altairis |
| `THEME-apex` | grav/joomla/wordpress | Theme apex: platforms grav/joomla/wordpress + WP child; 22 particle blueprints, 23 particle templates, 18 layouts, 5 style presets | themes/apex |
| `THEME-apogee` | grav/joomla/wordpress | Theme apogee: platforms grav/joomla/wordpress + WP child; 21 particle blueprints, 28 particle templates, 15 layouts, 4 style presets | themes/apogee |
| `THEME-aquila` | grav/joomla/wordpress | Theme aquila: platforms grav/joomla/wordpress + WP child; 23 particle blueprints, 29 particle templates, 14 layouts, 6 style presets | themes/aquila |
| `THEME-argon` | grav/joomla/phpbb/wordpress | Theme argon: platforms grav/joomla/phpbb/wordpress + WP child; 3 particle blueprints, 3 particle templates, 5 layouts, 6 style presets | themes/argon |
| `THEME-atelier` | grav/joomla/wordpress | Theme atelier: platforms grav/joomla/wordpress + WP child; 26 particle blueprints, 33 particle templates, 14 layouts, 4 style presets | themes/atelier |
| `THEME-axiom` | grav/joomla/wordpress | Theme axiom: platforms grav/joomla/wordpress + WP child; 23 particle blueprints, 24 particle templates, 18 layouts, 6 style presets | themes/axiom |
| `THEME-base` | joomla | Theme base: platforms joomla; 0 particle blueprints, 0 particle templates, 0 layouts, 0 style presets | themes/base |
| `THEME-bastion` | grav/joomla/wordpress | Theme bastion: platforms grav/joomla/wordpress + WP child; 16 particle blueprints, 17 particle templates, 23 layouts, 6 style presets | themes/bastion |
| `THEME-borealis` | grav/joomla/wordpress | Theme borealis: platforms grav/joomla/wordpress + WP child; 19 particle blueprints, 20 particle templates, 18 layouts, 5 style presets | themes/borealis |
| `THEME-cadence` | grav/joomla/wordpress | Theme cadence: platforms grav/joomla/wordpress + WP child; 18 particle blueprints, 19 particle templates, 16 layouts, 6 style presets | themes/cadence |
| `THEME-calypso` | grav/joomla/wordpress | Theme calypso: platforms grav/joomla/wordpress + WP child; 14 particle blueprints, 15 particle templates, 27 layouts, 6 style presets | themes/calypso |
| `THEME-carmine` | grav/joomla/wordpress | Theme carmine: platforms grav/joomla/wordpress + WP child; 23 particle blueprints, 23 particle templates, 18 layouts, 6 style presets | themes/carmine |
| `THEME-castora` | grav/joomla/wordpress | Theme castora: platforms grav/joomla/wordpress + WP child; 19 particle blueprints, 20 particle templates, 18 layouts, 6 style presets | themes/castora |
| `THEME-celestia` | grav/joomla/wordpress | Theme celestia: platforms grav/joomla/wordpress + WP child; 18 particle blueprints, 19 particle templates, 27 layouts, 6 style presets | themes/celestia |
| `THEME-citrine` | grav/joomla/wordpress | Theme citrine: platforms grav/joomla/wordpress + WP child; 16 particle blueprints, 17 particle templates, 23 layouts, 6 style presets | themes/citrine |
| `THEME-cognita` | grav/joomla/wordpress | Theme cognita: platforms grav/joomla/wordpress + WP child; 25 particle blueprints, 26 particle templates, 18 layouts, 6 style presets | themes/cognita |
| `THEME-elara` | grav/joomla/wordpress | Theme elara: platforms grav/joomla/wordpress + WP child; 18 particle blueprints, 19 particle templates, 23 layouts, 10 style presets | themes/elara |
| `THEME-firecrest` | grav/joomla/wordpress | Theme firecrest: platforms grav/joomla/wordpress + WP child; 20 particle blueprints, 25 particle templates, 14 layouts, 4 style presets | themes/firecrest |
| `THEME-gryphon` | grav/joomla/wordpress | Theme gryphon: platforms grav/joomla/wordpress + WP child; 23 particle blueprints, 31 particle templates, 15 layouts, 4 style presets | themes/gryphon |
| `THEME-kovana` | grav/joomla/wordpress | Theme kovana: platforms grav/joomla/wordpress + WP child; 22 particle blueprints, 27 particle templates, 15 layouts, 4 style presets | themes/kovana |
| `THEME-krypton` | grav/joomla/wordpress | Theme krypton: platforms grav/joomla/wordpress + WP child; 21 particle blueprints, 22 particle templates, 17 layouts, 6 style presets | themes/krypton |
| `THEME-leviathan` | grav/joomla/wordpress | Theme leviathan: platforms grav/joomla/wordpress + WP child; 14 particle blueprints, 14 particle templates, 15 layouts, 8 style presets | themes/leviathan |
| `THEME-lilium` | grav/joomla/wordpress | Theme lilium: platforms grav/joomla/wordpress + WP child; 19 particle blueprints, 24 particle templates, 8 layouts, 3 style presets | themes/lilium |
| `THEME-lucida` | grav/joomla/wordpress | Theme lucida: platforms grav/joomla/wordpress + WP child; 19 particle blueprints, 24 particle templates, 15 layouts, 4 style presets | themes/lucida |
| `THEME-lumina` | grav/joomla/wordpress | Theme lumina: platforms grav/joomla/wordpress + WP child; 18 particle blueprints, 19 particle templates, 27 layouts, 6 style presets | themes/lumina |
| `THEME-meridian` | grav/joomla/wordpress | Theme meridian: platforms grav/joomla/wordpress + WP child; 26 particle blueprints, 32 particle templates, 14 layouts, 6 style presets | themes/meridian |
| `THEME-morphos` | grav/joomla/wordpress | Theme morphos: platforms grav/joomla/wordpress + WP child; 20 particle blueprints, 21 particle templates, 18 layouts, 6 style presets | themes/morphos |
| `THEME-mosaic` | grav/joomla/wordpress | Theme mosaic: platforms grav/joomla/wordpress + WP child; 17 particle blueprints, 18 particle templates, 18 layouts, 6 style presets | themes/mosaic |
| `THEME-mythara` | grav/joomla/wordpress | Theme mythara: platforms grav/joomla/wordpress + WP child; 21 particle blueprints, 22 particle templates, 18 layouts, 6 style presets | themes/mythara |
| `THEME-nectarion` | grav/joomla/wordpress | Theme nectarion: platforms grav/joomla/wordpress + WP child; 17 particle blueprints, 18 particle templates, 21 layouts, 6 style presets | themes/nectarion |
| `THEME-neon` | grav/joomla/wordpress | Theme neon: platforms grav/joomla/wordpress + WP child; 1 particle blueprints, 1 particle templates, 10 layouts, 4 style presets | themes/neon |
| `THEME-neon-demo` | grav | Theme neon-demo: platforms grav; 2 particle blueprints, 1 particle templates, 0 layouts, 0 style presets | themes/neon-demo |
| `THEME-nocturne` | grav/joomla/wordpress | Theme nocturne: platforms grav/joomla/wordpress + WP child; 18 particle blueprints, 19 particle templates, 17 layouts, 6 style presets | themes/nocturne |
| `THEME-nuclide` | grav/joomla/wordpress | Theme nuclide: platforms grav/joomla/wordpress + WP child; 19 particle blueprints, 20 particle templates, 17 layouts, 6 style presets | themes/nuclide |
| `THEME-omicron` | grav/joomla/wordpress | Theme omicron: platforms grav/joomla/wordpress + WP child; 22 particle blueprints, 23 particle templates, 18 layouts, 6 style presets | themes/omicron |
| `THEME-pelagia` | grav/joomla/wordpress | Theme pelagia: platforms grav/joomla/wordpress + WP child; 23 particle blueprints, 29 particle templates, 15 layouts, 3 style presets | themes/pelagia |
| `THEME-pinnacle` | grav/joomla/wordpress | Theme pinnacle: platforms grav/joomla/wordpress + WP child; 15 particle blueprints, 16 particle templates, 17 layouts, 6 style presets | themes/pinnacle |
| `THEME-quark` | grav/joomla/wordpress | Theme quark: platforms grav/joomla/wordpress + WP child; 19 particle blueprints, 20 particle templates, 18 layouts, 8 style presets | themes/quark |
| `THEME-relic` | grav/joomla/wordpress | Theme relic: platforms grav/joomla/wordpress + WP child; 20 particle blueprints, 21 particle templates, 19 layouts, 5 style presets | themes/relic |
| `THEME-summit` | grav/joomla/wordpress | Theme summit: platforms grav/joomla/wordpress + WP child; 19 particle blueprints, 24 particle templates, 18 layouts, 5 style presets | themes/summit |
| `THEME-umber` | grav/joomla/wordpress | Theme umber: platforms grav/joomla/wordpress + WP child; 19 particle blueprints, 20 particle templates, 20 layouts, 6 style presets | themes/umber |
| `THEME-valora` | grav/joomla/wordpress | Theme valora: platforms grav/joomla/wordpress + WP child; 24 particle blueprints, 25 particle templates, 17 layouts, 6 style presets | themes/valora |
| `THEME-verbatim` | grav/joomla/wordpress | Theme verbatim: platforms grav/joomla/wordpress + WP child; 23 particle blueprints, 24 particle templates, 18 layouts, 6 style presets | themes/verbatim |
| `THEME-virelia` | grav/joomla/wordpress | Theme virelia: platforms grav/joomla/wordpress + WP child; 22 particle blueprints, 23 particle templates, 18 layouts, 6 style presets | themes/virelia |
| `THEME-vortex` | grav/joomla/wordpress | Theme vortex: platforms grav/joomla/wordpress + WP child; 22 particle blueprints, 23 particle templates, 18 layouts, 5 style presets | themes/vortex |

