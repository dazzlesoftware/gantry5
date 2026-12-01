# Historical regressions to guard with tests

Bug-fix commits mined from the full history (8,206 commits; about 3,100 match `fix|bug|regression|issue|#NNN`),
filtered to areas that **still exist in Genesis**, and ranked by how much damage a recurrence would do (data loss,
security, site-wide breakage first). Feature IDs refer to [FEATURE_INVENTORY.md](FEATURE_INVENTORY.md).
Issue numbers `#NNNN` are Gantry 5 GitHub issues. "Covered" means an existing test would fail if the bug came back.

How the list was built: `git log -i -E --grep='regression'`, `--grep='fix'` filtered to commits referencing an issue,
then grouped by area; Genesis-era fixes come from commits after `fb606872b` and the 1.0.0 entries of `CHANGELOG.md`.

## Top 25 to test first

| # | Area (feature ID) | Commit | Bug | Covered? |
| ---: | --- | --- | --- | --- |
| 1 | Error handling (`CORE-error-handling`, `JOOMLA-ajax-particle`, `WP-ajax-particle`) | `c26316d36`, `5e8d37f4d` (upstream, after fork) | Whoops debug page with environment/secrets shown to anonymous particle AJAX requests | No, fix not in Genesis |
| 2 | File picker (`ADM-JSON-filepicker`) | `10906f2a9` (upstream, after fork); `3125390fa`, `67f11b261` (#1852), `bbd55e84b` (#3407) | Path traversal outside allowed roots; upper-case extensions rejected; Joomla upload broken | No |
| 3 | Layout inheritance (`CORE-layout-inheritance`) | `e983d7581` (#1617) | Base outline lost all particles when loading another outline with inheritance | No |
| 4 | Layout presets (`CORE-layout-presets`) | `1ceba3c30` (#1593) | Particles lost in offcanvas section when loading a preset in an older format | No |
| 5 | Layout presets (`CORE-layout-model`) | Genesis 1.0.0 (CHANGELOG; `LayoutJsonInputTest`) | Loading a preset with "keep particles" failed: `Cannot use object of type stdClass as array` | **Yes** `LayoutJsonInputTest` |
| 6 | Outlines (`CORE-outlines`) | Genesis 1.0.0 (`267ba5278` + working tree) | Joomla outlines with numeric ids failed: `Layout::index(): Argument #1 must be of type string, int given` | **Yes** `NumericOutlineIdsTest` |
| 7 | Outlines (`CORE-outlines`) | `7a4d579d6` (#1719) | Duplicating an outline also copied its assignments | No |
| 8 | Outlines (`JOOMLA-style-sync`) | `eae13ff73` (#2915), `50b780fe2` (#1461) | Duplicate default outline -> permission error; extra Default outline on non-English Joomla | No |
| 9 | Assignments (`CORE-assignments`) | `e63f417ac` (#1501) | Wrongly rendered `disabled` attribute made assignments get lost on next save | No |
| 10 | Assignments (`CORE-config-compiled`) | Genesis 1.0.0 | `CompiledConfig::loadFile()` type error once a numeric outline has saved assignments (site down) | **Yes** `CompiledConfigTest` |
| 11 | Collections field (`ADM-FIELD-collection.list`) | `f5c0f2fa3`/`290dcf45c` (#761-#768), `91d176227` (#1869), `1f2945199` (#1817), `58bf20501` (#1924), `11c314a3b` (#1995) | Collections broken; "Edit all items" wiped values; nested selectors lost values; nested lists in tabs broken | No |
| 12 | Container fields (`ADM-FIELD-container.set`, `container.tabs`) | `711c47237` (#1889), `5f533b178` (#1877, #1882) | Values inside `container.set`/`container.tabs` not saved after 5.4.7 | No |
| 13 | Field defaults (`ADM-TPL-forms`, `CORE-blueprints`) | `27e7c5d0d` | Default field values were never used | Partly (defaults reach rendering in `ParticleRenderingTest`) |
| 14 | SCSS (`CORE-scss-compiler`) | `cd3c23349` (#816), `216b0dea6` (#1752, #1847), `c2dc23e73` (#2926), Genesis 1.0.0 (scssphp `file://` URLs) | Saved styles not recompiled in production; core SCSS changes not detected; new files not detected; CSS recompiled on every request | No |
| 15 | SCSS (`CORE-scss-compiler`) | `905014408` (#1401), `0265ae7af` (#1594) | Local fonts/images in CSS broken; wrong protocol in compiled CSS on mixed http/https sites | No |
| 16 | Twig cache (`TWIG-cache`) | `f49066b40` (#1250) | Disabling "Compile twig" wrote directories to the drive root | No |
| 17 | Menu (`CORE-menu`) | `5b3624ddc` (#2957), `1c478eafb` (#2968, #2997), `254ae10fd` (#1532), `27ba2b6c7` (#3025), `d50e4b50e` (#2947) | Items in wrong columns with hidden items; empty dropdowns; disabled items shown; fatal on inaccessible child; error on unsaved particles in level 2 | No |
| 18 | Menu (`JOOMLA-menu-item-form`, `WP-menu`) | `836e3885d` (#2954), `76c4bb4e4` (#1656), `fe17dbc2e` (#2814), `f86ce2072` (#1669), `b295c92ba` (#1016) | Menu columns / CSS field lost on save from Joomla; items reordered after viewing child level or WP import or title edit | No (needs CMS) |
| 19 | Positions (`CORE-positions`, `ADM-PAGE-positions`) | `9601a8df5` (#1682), `a00366b95` (#1682), `e52c2a5a6` (#1790), `9c3bc8b22` (#1797) | Position key edits lost; data lost on rename; new particles of same type not saved; positions rendered escaped HTML | No |
| 20 | Atoms (`CORE-atoms`) | `c5676d680` (#1671), `6fff3253d` (#1883) | Disabled atoms still rendered; atom caching in production | No |
| 21 | Block attributes (`CORE-layout-render`) | `65749f4dc` (#1577, #1580), `c40524416`, `b74f64916` (#959) | Block attributes not rendered when section inherits; missing `g-wrapper` classes; every item rendered with a size | No |
| 22 | Particle ids (`CORE-theme-runtime`) | `a7d666f97` (#2088) | Same HTML id used twice in particles | No (only `id="<particle>-1-particle"` presence) |
| 23 | Mobile menu / offcanvas (`PART-mobile-menu`, `FE-JS-core`) | `ee110e705`, `e7aac867d`, `5855de150` (#1620), `186c0fe8d` (#1939), `37ab661ff` (#3198) | Empty mobile menu offcanvas on all themes; touch scroll expanded parents; toggle hidden with icon-only menus | Source-check only (`FrontendCoreModulesTest`) |
| 24 | Dropdowns (`STYLE-core`, `FE-JS-core`) | `2e7b9d495`, `816604373` (#2972) | Dropdown menus invisible on click-only interaction; dropdown direction classes not rendered | No |
| 25 | Admin chrome (`ADM-CHROME`, `STYLE-admin`) | Genesis 1.0.0 | Admin pages outside an outline failed ("Please set current configuration..."); admin CSS lost `.hide`, so every form showed "Inheriting from" | Chrome **yes** (`AdminChromeTest`); `.hide` no |

## By area

### Layout Manager, layouts and inheritance

| Commit | Description | Feature ID | Covered? |
| --- | --- | --- | --- |
| `e983d7581` (#1617) | Base outline lost particles when loading an inheriting outline | `CORE-layout-inheritance` | No |
| `571140a8b` (#2257) | Clearing inheritance threw `array_intersect_key(): Argument #1 is not an array` | `CORE-layout-inheritance` | No |
| `870d374f9` (#1585) | Inheritance converted associative arrays to objects, dropping associative lists | `CORE-layout-inheritance` | No |
| `65f12b938` | Layout reference conflict check broke inheritance and older layouts | `CORE-layout-model` | No |
| `1ceba3c30` (#1593) | Offcanvas particles lost when loading older-format preset | `CORE-layout-presets` | No |
| `65749f4dc` (#1577, #1580) | Block attributes missing when parent section inherits | `CORE-layout-render` | No |
| `b74f64916` (#959) | Every item rendered with a size, not only blocks | `CORE-layout-render` | No |
| `3d15c8091` (#472, #477) | Subtype handling regression | `CORE-layout-format` | Source-check (`LayoutTest::testCompactLayoutNormalizesLegacyFalseSubtype`) |
| `a05e9e35e` | Layout/Menu Manager item settings not clickable (5.3.3) | `ADM-JS-layoutmanager` | No |
| `c33af2caf` (Genesis) | Drag lock-up in LM, menu, page settings, positions (eraser) | `ADM-JS-ui` | No |
| `7ee8eceae` (Genesis) | Regression fix across Layout, Menu, Positions, Particle, Layouts controllers and `Layout.php` | `ADM-PAGE-layout` | No |
| Genesis 1.0.0 | Keep-particles preset load with JSON-posted columns | `CORE-layout-model` | **Yes** `LayoutJsonInputTest` |

### Outlines, assignments, configuration

| Commit | Description | Feature ID | Covered? |
| --- | --- | --- | --- |
| `7a4d579d6` (#1719) | Outline duplication copied assignments | `CORE-outlines` | No |
| `4798c344b` (#1555) | Title editing for new outlines | `ADM-PAGE-configurations` | No |
| `1ba203267` (#2686) | Bad configuration with forced outlines | `CORE-assignments` | No |
| `26cb50dc7` (#1521) | Global filter for assignments | `ADM-JS-assignments` | No |
| `e63f417ac` (#1501) | `disabled` attribute lost assignments on next save | `ADM-PAGE-assignments` | No |
| `cba346d16` (#2704) | Joomla 4 menu assignments | `JOOMLA-assignments` | No (CMS) |
| `5f29532b2` | WordPress assignments regression | `WP-assignments` | No (CMS) |
| `6b67d56fe` (#2557), `fe78dfd21` (#1773), `0d4d56a6a` (#2115) | Grav page/home/language assignments | `GRAV-assignments` | No (CMS) |
| `0f016e580` (#1785) | WordPress deleted/renamed Home outline reverted | `WP-outlines` | No (CMS) |
| `eae13ff73` (#2915), `50b780fe2` (#1461), `32e500268` (#1724) | Duplicate/extra default outline; theme prefix in outline names | `JOOMLA-style-sync` | No (CMS) |
| Genesis 1.0.0 | Numeric outline ids (`Layout::index()`, `CompiledConfig::loadFile()`, `StyleHelper::getStyle()`) | `CORE-outlines`, `JOOMLA-stylehelper` | **Yes** `NumericOutlineIdsTest`, `CompiledConfigTest`, `JoomlaApiCompatibilityTest::testStyleHelperAcceptsOutlineIdsAsStrings` (source) |
| Genesis 1.0.0 | Saving assignments on Joomla: "No subject given for the onContentCleanCache event" | `JOOMLA-cachehelper` | Source-check (`testCacheCleanEventIsCreatedLikeJoomlaCore`) |
| `984bb5f83` (Genesis) | Fixes in `AbstractAssignments`, `CompiledFile`, `CompactFormat`, `OutlineCollection`, Joomla admin router | several | Partly (`PHP83TypesTest` source-checks) |

### Admin fields

| Commit | Description | Feature ID | Covered? |
| --- | --- | --- | --- |
| `f5c0f2fa3`, `290dcf45c` (#761-#768) | All collections broken | `ADM-FIELD-collection.list` | No |
| `91d176227` (#1869), `d256046ca` (#1612), `5df7c20b8` (#1612) | "Edit all items" removed values / made nested collections non-editable / stuck collapsed | `ADM-FIELD-collection.list`, `ADM-JS-pickers` | No |
| `0f4c0a690` (#1867), `1f2945199` (#1817) | Nested field selector (`main.items`) broke collections / lost value | `ADM-FIELD-collection.list` | No |
| `11c314a3b` (#1995), `58bf20501` (#1924) | Nested `collection.list` in `container.tabs`; multi-item edit | `ADM-FIELD-container.tabs` | No |
| `711c47237` (#1889), `5f533b178` (#1877, #1882) | `container.set` / `container.tabs` regressions | `ADM-FIELD-container.set` | No |
| `c800df413` (#3243) | "INVALID FIELDS" alert with large collections | `ADM-FIELD-collection.list` | No |
| `97c86e835` (#1402) | Single select with multiple values | `ADM-FIELD-select.select` | No |
| `b6f4908c5`, `734c967a5` (Genesis), `b8bc0df78` (Genesis) | Selectize regressions; block-variations input; dropdown | `ADM-FIELD-input.selectize`, `ADM-FIELD-input.block-variations` | Source-check (`AdministrationDomFacadeRemovalTest::testSelectizeUsesTheNativeControlAsItsInitializationGuard`) |
| `abea80c6e`, `ffc7de61e` (#1574), `0184d8e15` (#1661) | Colorpicker regression / z-index / specificity | `ADM-FIELD-input.colorpicker` | No |
| `3125390fa` (#1311), `67f11b261` (#1852), `459d9dbb6` (#1697), `84ecdcef4` (#1478) | Filepicker field regression; upper-case extensions; listing mode; sort order | `ADM-FIELD-input.filepicker`, `ADM-JSON-filepicker` | No |
| `27e7c5d0d` | Default field values never used | `CORE-blueprints` | Partly |
| Genesis 1.0.0 | 59 blueprints used invalid field types (`type.text`, `input.textarea`, `input.select`) and showed "unknown field" | `ADM-FIELD-*` | **Yes** `BlueprintFieldTypesTest` |
| Genesis 1.0.0 | Content Source empty in WordPress admin (`content` service replaced) | `ADM-FIELD-content.source`, `ADM-WP-content-tab` | No |
| Genesis 1.0.0 | Icon picker exited unless WordPress loaded (`ABSPATH` guard) | `ADM-JSON-icons` | **Yes** `PlatformIsolationTest::testIconListsLoadOnEveryPlatform` (source) |

### Menu

| Commit | Description | Feature ID | Covered? |
| --- | --- | --- | --- |
| `5b3624ddc` (#2957) | Items in wrong columns when some are hidden | `CORE-menu` | No |
| `1c478eafb` (#2968, #2997) | Parent shows dropdown icon and empty dropdown when all children disabled | `CORE-menu` | No |
| `254ae10fd` (#1532) | Disabled items shown on frontend | `CORE-menu` | No |
| `27ba2b6c7`/`8ff2b7112` (#3025) | Fatal error when a child item is inaccessible | `CORE-menu` | No |
| `d50e4b50e` (#2947) | Error in level 2 menus with particles not yet saved | `CORE-menu` | No |
| `8ec9dc61b` (#1778) | Items from 3rd level down not expanding | `FE-JS-core` | No |
| `8aef1eb41`, `af96cb74f` (#2932) | Particle/module/widget items rendered by third-party menus | `JOOMLA-menu`, `WP-menu` | No (CMS) |
| `2d7e1fde7` (#1715), `6d6cbbb42`/`782ae82c3` (#2889) | Widgets/particles missing from menu; PHP 8 error adding widget | `WP-widgets` | No (CMS) |
| `f60c680cb` (#1629), `d6f7d8f96` (#2107) | `aria-hidden` on icons; missing `title` attribute | `PART-menu` | No |
| Genesis 1.0.0 | Menus broken on PHP 8.5 (null array offset for items without children) | `CORE-menu` | Partly (menu renders in `ParticleRenderingTest` with an empty test menu) |
| `7aead7fdd`, `2e7b9d495` (Genesis) | Nav dropdown styles; dropdowns invisible on click-only | `STYLE-core` | No |

### Styles / SCSS

| Commit | Description | Feature ID | Covered? |
| --- | --- | --- | --- |
| `cd3c23349` (#816) | Saving outline style did not update CSS in production | `CORE-scss-compiler`, `ADM-PAGE-styles` | No |
| `216b0dea6` (#1752, #1847) | Core SCSS change not detected after update in production | `CORE-scss-compiler` | No |
| `c2dc23e73` (#2926) | New SCSS files not detected in development | `CORE-scss-compiler` | No |
| `905014408` (#1401), `0265ae7af` (#1594) | Local fonts/images broken; wrong protocol in compiled CSS | `CORE-scss-compiler` | No |
| `a8c370d38`, `7e6788234` | SCSS compiler regression; `breakpoint` mixin regression | `STYLE-breakpoints` | Source-check (`GenesisCoreArchitectureTest::testBootstrapBreakpointsAreTheOnlyBreakpointSystem`) |
| `91f44dcac` (Genesis; containers fix per CHANGELOG "Genesis Core") | Theme CSS recompiled on every request (scssphp `file://` import URLs); containers capped at 1140px | `CORE-scss-compiler`, `STYLE-responsive` | No |
| Genesis 1.0.0 | Admin stylesheet lost `.hide` when Genesis Core retired it | `STYLE-admin` | No |

### Particles and rendering

| Commit | Description | Feature ID | Covered? |
| --- | --- | --- | --- |
| `a7d666f97` (#2088) | Same HTML id used twice in particles | `CORE-theme-runtime` | No |
| `e5faec3ff` | Broken `markdown` Twig filter | `TWIG-filter-markdown` | No |
| `ecd03abbc` | `TwigNodePageblock` class not found | `TWIG-tag-pageblock` | Load only (`SharedClassesLoadTest`) |
| `9472aa40e`/`f3264c485` | JSON layout/menu saving vs mod_security | `ADM-PAGE-layout` | No |
| `1c6e7c69b`, `7c43bd3b1`, `9d8b1e968`, `132492f14` (#1917), `3f88442ac` (#2085), `0e5b4c5ec` (#1699) | Twig autoescape: raw content escaped / double escaping | `TWIG-filter-html`, `PART-WP-contentarray`, `PART-GRAV-contentarray` | Partly (engine particles render; escaping not asserted) |
| `8dace0a7b` (#2480) | WordPress Posts particle pagination | `PART-WP-contentarray` | No |
| `21689b43c`, `5d9883523` (#570) | Joomla Module particle regression; unicode lost | `PART-JOOMLA-module` | No |
| `a09813a45` (#2859) | Bootstrap 5 scripts could not be disabled by the frameworks atom | `ATOM-frameworks` | No |
| Genesis 1.0.0 | Custom HTML particle failed with empty HTML (`html`, `trans`, `trans_key`, `fieldName` filters on null) | `PART-custom`, `TWIG-filter-*` | **Yes** (`ParticleRenderingTest` expects empty output) |
| Genesis 1.0.0 | Twig syntax errors and empty-list failures in theme particles (Akari, Apogee, Gryphon, Lilium, lists in 10 themes ...) | `THEME-*` | **Yes** `ThemeParticleRenderingTest` |
| Genesis 1.0.0 | `cdn.polyfill.io` in 33 theme particles | `FE-JS-particles` | **Yes** `CompromisedCdnTest` |
| Genesis 1.0.0 | `accordion.js` removed but still loaded by 13 themes | `FE-JS-particles` | **Yes** `ThemeJavaScriptConsolidationTest::testEveryDeclaredThemeOrSharedJavaScriptAssetExists` |
| Genesis 1.0.0 | `dependencies: {platform: <name>}` given as a string | `CORE-blueprints` | No |

### Positions

| Commit | Description | Feature ID | Covered? |
| --- | --- | --- | --- |
| `9601a8df5`, `a00366b95`, `90fde0e7d`, `01de3861a` (#1682) | Key edits lost; data lost on rename; wrong position name on moved modules; AJAX position HTML | `ADM-PAGE-positions`, `CORE-positions` | No |
| `e52c2a5a6` (#1790) | Multiple new particles of the same type not saved | `ADM-PAGE-positions` | No |
| `9c3bc8b22` (#1797) | Positions rendered escaped HTML | `PART-position` | No |
| `0c0c638d0` (#1803), `0ac2888ab` (#1741) | Add button broken; changes indicator missing | `ADM-JS-positions` | No |
| `b921397a3`, `af93c1521` (#2703) | Positions not working when folder missing | `CORE-positions`, `GRAV-framework` | No |

### Platforms and security

| Commit | Description | Feature ID | Covered? |
| --- | --- | --- | --- |
| `c26316d36`, `5e8d37f4d`, `5f4d04c4c` (upstream after fork) | Whoops for anonymous AJAX; secrets in error pages; 404/JSON for invalid particle requests | `CORE-error-handling`, `*-ajax-particle` | No (not ported) |
| `10906f2a9` (upstream after fork) | PathGuard, ModuleEditorAccess, Import hardening | `ADM-JSON-filepicker`, `ADM-PAGE-import` | No (not ported) |
| `691fcaa56`, `0529769f6` (#1476) | Permissions for editing particle modules without Genesis admin access | `JOOMLA-mod-particle` | No (CMS) |
| `132963213` (#2488) | Inconsistent admin permissions | `CORE-controllers`, `CORE-platform-adapter` | No |
| `b7fc48883` (#554), `f384181b6`, `2771b3a86` | Nonce support / verification | `CORE-router`, `ADM-ROUTER-*` | No |
| `05438acec` (#1756) | Links not using streams were rewritten in platform filter events | `CORE-document` | No |
| `8de66ec97` (#1833), `982c3faa6` (#1449) | Cache cleaner / cache clearing (Joomla, Grav) | `JOOMLA-cachehelper`, `GRAV-plugin` | Source-check (Joomla) |
| `3920937d3` (#3169), `637af36e6`/`a8bd63380` (#1846) | Grav prod/dev toggle | `ADM-JSON-devprod`, `GRAV-plugin` | No |
| `2758c7d4b` (#1845) | Fatal error editing menu item / particle module when theme isn't default | `JOOMLA-plg-system-routing` | No |
| `ad261487f` (#3376), `e94e838d7` (#3375) | Twig cache error; compile error `WarningField` | `TWIG-cache`, `JOOMLA-com-admin` | Compile only (`PhpSyntaxTest`) |
| Genesis 1.0.0 | PHP 8.5 fatal in Joomla component router; `TypeError` in assets atom and Joomla style assignments | `JOOMLA-com-site`, `ATOM-assets` | Compile/deprecations (`PhpSyntaxTest`, `PHP85CompatibilityTest`); assets atom renders |
| Genesis 1.0.0 | Joomla loaded its own Bootstrap JS next to Genesis' (double-bound `data-bs-*` toggles) | `JOOMLA-document` | No |
| Genesis 1.0.0 | Error page handler failed with its own type error (`SystemFacade::setHttpResponseCode()`) | `CORE-error-handling` | **Yes** `SystemFacadeTest` |
| Genesis 1.0.0 | WordPress admin route opened the wrong page; main blog query replaced the global query; WP menus not loaded | `ADM-ROUTER-wordpress`, `WP-postquery`, `WP-menu` | Source-check (`WordPressApiCompatibilityTest`) |

## Notes

- About 3,100 commits mention fix/bug/regression/issue; most concern removed code (Nucleus, jQuery/MooTools admin,
  Gantry 4 migration, Joomla 3/4 APIs, PHP 5/7). They are not listed.
- Genesis-era commit messages are often generic (`bug fix`, `Regression Fix`); their content was read from `git show --stat`
  and matched with `CHANGELOG.md`.
- Every regression marked "No (CMS)" needs the Docker CMS containers (`docs/testing/KNOWN_ISSUES.md`), unless the logic
  can be moved behind the platform adapter and tested on the test platform.
