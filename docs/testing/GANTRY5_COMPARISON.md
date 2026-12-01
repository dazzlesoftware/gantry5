# Genesis vs. Gantry 5

How Genesis differs from the Gantry 5 framework it was forked from, built from the git history (read-only:
`git log`, `git ls-tree` and `git show <rev>:<path>`; nothing was checked out). Use it to decide which upstream
behaviour still needs tests and which upstream behaviour was removed on purpose.

## Fork point

| | |
| --- | --- |
| Last upstream commit in Genesis history | `fb606872b` "Merge branch 'release/5.6.2'" (VERSION `5.6.2`) |
| First Genesis commit | `eb278c050` "Delete php_errors.log" (author Dazzle Software, LLC), parent `fb606872b` |
| Commits | 8,206 in total: 7,881 upstream (Matias Griese, Djamil Legato, Kevin DuCommun, ...) + 325 Genesis |
| Upstream tags present | up to `5.6.7`. Tags `5.6.3` to `5.6.7` are **not ancestors of `HEAD`**: their 25 commits were made upstream after the fork and never merged (see [Upstream fixes after the fork](#upstream-fixes-after-the-fork-not-in-genesis)). |

Method: the file lists of `src/`, `engines/`, `platforms/` and `themes/` at `fb606872b` were compared with the
working tree after mapping `Gantry`/`gantry5` to `Genesis`/`genesis` and `nucleus` to `genesis-core`.

## Summary

- **No upstream platform integration, admin page, admin controller, field type, Twig filter/function/tag or engine
  particle was lost.** Every upstream shared field template (62) still exists, plus 4 new `content/*` fields; every
  upstream controller exists except the Font Awesome 4 icon list; every Joomla/WordPress/Grav extension folder
  exists under its Genesis name.
- Everything removed is either the intentional Nucleus to Genesis Core + Bootstrap 5.3 replacement, the intentional
  drop of legacy JavaScript frameworks, or a JS module replaced by a newer implementation.
- One upstream behaviour is **dropped without a migration path**: layout files in format 0/1/2 (all Gantry 5 outlines)
  now throw `Only Bootstrap layout format 3 is supported.` This is consistent with Genesis being an independent product,
  but it is not tested and there is no importer for Gantry 5 outlines.
- The most important difference is **not a removal**: the upstream security releases 5.6.5 to 5.6.7 (after the fork)
  were never merged. Genesis has its own partial hardening of the file picker, but not the upstream error-page and
  import hardening.

## Removed: intentional (do not restore)

| Upstream | Genesis | Evidence |
| --- | --- | --- |
| Nucleus engine `engines/*/nucleus` (templates, particles, SCSS, `@nucleus` namespace) | Genesis Core `engines/*/genesis-core`, `@genesis-core`; same particle/template set plus 51 new particles and 1 new atom (69 blueprints) | `GenesisCoreArchitectureTest::testFormerNucleusEngineIsFullyRemoved`, CHANGELOG "Genesis Core" |
| Nucleus grid (`size-N`, `breakpoint()` mixins, Gantry breakpoints) | Bootstrap 5.3.9 grid (`col-N`, `$grid-breakpoints` from outline settings, per-outline `genesis-core-responsive.scss`) | commits `cda7ae509` (blocks render `col-N`), `e13ca04e3` (per-breakpoint columns), `91f44dcac` (BS 5.0.2 -> 5.3.9) |
| Layout format readers `Component/Layout/Version/Format0.php`, `Format1.php`, `Format2.php`; `LayoutReader::version()` defaulting to 0/1 | Only `Format3` (extends `CompactFormat`), `LayoutReader::version()` throws for anything but 3 | removed in `ef5a382c4`/`b177431bc` "Bootstrap Update"; all 835 theme presets and the 3 Joomla import presets are `version: 3`. **Risk:** Gantry 5 exports/outlines cannot be read; untested. |
| Frameworks atom options jQuery (+ UI Core, UI Sortable), MooTools (+ More), Bootstrap 2/3/4 | Bootstrap 5 only | `engines/common/genesis-core/particles/frameworks.yaml`, Joomla override; commit `e60d67094` "bootstrap changes. dropping legacy"; CHANGELOG "Removed first-party dependencies on jQuery, jQuery UI, MooTools ..." |
| `Admin/Controller/Json/Icons/FontAwesome4.php` | FontAwesome5/6/7 + Lucide + Tabler icon lists | `src/classes/Genesis/Admin/Controller/Json/Icons/` |
| `src/classes/Leafo` (bundled scssphp fork), `Component/Stylesheet/Scss/Compiler.php`, `LegacyCompiler.php` | `scssphp/scssphp` from Composer, single `ScssCompiler` | `vendor/scssphp`; CHANGELOG "current compiler support" |
| Admin JS on `elements`/`prime`/MooTools-era utilities: `utils/decouple.js`, `utils/elements.utils.js`, `utils/rAF-polyfill.js` | Native ES modules: `utils/dom.js`, `dom-collection.js`, `frame-listener.js`, `request.js` ... | `AdministrationDomFacadeRemovalTest`, `AdministrationEsModulesBuildTest` |
| `platforms/common/application/lm/drag.resizer.js` (drag to resize block widths) | Bootstrap column picker: `lm/row-picker.js`, `lm/normalize-grid-columns.js` | `lm/index.js` imports `row-picker.js`; block widths are Bootstrap columns |
| `platforms/common/application/lm/particles-sidebar.js` (fixed sidebar with search) | Categorised particle picker modal with search (`data-lm-particle-search` in `lm/index.js`) | `lm/index.js` lines ~630-670 |
| Starter themes Hydrogen, Helium (+ child, Hydrogen demo) | Neon, Argon (+ child, Neon demo) and 46 further themes | `git ls-tree fb606872b themes/`; Joomla update XML `tpl_g5_hydrogen.xml`/`tpl_g5_helium.xml` replaced by `tpl_neon.xml`/`tpl_argon.xml` |
| Helium theme particles `owlcarousel`, `copyright`, `totop` | Argon uses the core `swipercarousel` (layout `home_-_particles.yaml`: `owlcarousel-2455` -> `swipercarousel-2455`), core `copyright` and `totop` | commit `7bf868af2` (Owl -> Swiper across themes); `ThemeJavaScriptConsolidationTest::testUniformParticlesResolveFromCoreWithoutThemeOverrides` |
| `assets/joomla/css/bootstrap-gantry.css`, WordPress `Gantry-5.*` admin icon font | Genesis assets/branding | `assets/joomla`, `assets/wordpress` |
| Upstream docs `CSP-REQUIREMENTS.md`, `UPGRADE-5.5.md` | `docs/` tree | documentation only |

## Replaced or modernised (kept, behaviour changed)

| Area | Change | Test status |
| --- | --- | --- |
| Engine particles | 17 upstream common particles kept with the same options; `copyright` (+ css class, link, target, additional text), `custom` (+ title, title tag), `logo` (+ tagline, read-more link, style source) and `totop` (+ icon position, style source) gained options; `frameworks` lost legacy frameworks. 51 new core particles (accordion, swiper/content carousels, pricing, timeline, openstreetmap, audioplayer, video, ...) and a new `singlepagenav` atom. | All render with defaults (`ParticleRenderingTest`); option output not asserted |
| Platform particles | Joomla (`contentarray`, `module`, `position`, `frameworks`), WordPress (`contentarray`, `loginform`, `menu`, `position`, `widget`) and Grav (`breadcrumbs`, `contentarray`, `feed`, `langswitcher`, `login`, `search`) particles kept with identical option keys. | **Never rendered by a test** |
| Content particles | New content provider system (`Component/Content/Provider`, Joomla Articles/Genesis component, WordPress post types) behind 11 core particles; Articles Scroller's old platform settings migrated. | `ContentProviderTest` (fake providers), `PlatformIsolationTest` |
| Admin field types | All 62 upstream shared field templates kept; 4 added (`content/source`, `content/items`, `content/terms`, `content/ordering`); `show_when` conditional fields added (`fields/show-when.js`). | Template existence only |
| Twig | All 20 upstream filters and 12 functions kept; added `base64` filter and `instagram_feed()` function. Token parsers unchanged. | Real extension untested (php83 `TwigTest` uses a mock) |
| Page settings | Upstream `assets`, `body`, `fontawesome`, `head`; added `lucide`, `tabler` icon font settings. | `AdminChromeTest` (admin side) |
| Admin JavaScript | Rewritten from CommonJS/browserify on `elements`/`prime` to native ES modules bundled with esbuild; Selectize, Dropzone, SortableJS replaced by native code. | Source rules only |
| Frontend JavaScript | `assets/common/application` rewritten as ES modules; native Bootstrap 5 Offcanvas for the mobile menu. | Source rules only |
| Joomla plugins | Rewritten to Joomla 5/6 service providers + subscribers (`services/provider.php` in every plugin). | `JoomlaApiCompatibilityTest` |
| Platforms | phpBB added as a fourth platform (`src/platforms/phpbb`, `platforms/phpbb/genesis`, `engines/phpbb`). | Compile/deprecation checks only |
| Joomla template identity | Templates renamed `tpl_<theme>`. | `JoomlaTemplateIdentityTest` |
| PHP | Minimum PHP 8.3, strict types, native types; PHP 8.4/8.5 deprecations removed. | `PhpSyntaxTest`, `PHP84CompatibilityTest`, `PHP85CompatibilityTest` |

## Accidentally lost upstream features

None found. Checked: every file under upstream `src/classes/Gantry`, `src/platforms/*`, `platforms/common/templates`,
`platforms/common/blueprints`, `platforms/{joomla,wordpress,grav}`, `engines/*/nucleus/{particles,templates,blueprints,layouts,twig,views}`
and every upstream particle option key has a Genesis counterpart, except the intentional removals above.

Items that look like losses but are not:

- `engines/common/genesis-core/scss/genesis-core/particles/_medialightbox.scss` has no particle. It never had one: the
  file was added by Genesis (no upstream counterpart) and styles the lightbox used by `assets/common/js/genesis-media-lightbox.js`.
- Grav page templates (`blog_item`, `blog_list`, `form`, `modular/*`, `snipcart`, module chrome) and the Grav CLI
  (`platforms/grav/genesis/cli/ChildThemeCommand.php`) are all present.

Behaviour worth a test because it changed silently:

| Item | Why |
| --- | --- |
| Layout format < 3 | Throws instead of migrating. A test should pin the exact error (and ideally an import path) so a Gantry 5 outline or a stale cached layout fails clearly instead of breaking the admin. |
| Frameworks atom | Saved outlines from Gantry 5 may still contain `jquery`/`mootools` keys; they are now ignored. Theme particles that relied on jQuery would break silently. A test should assert no shipped template/JS uses `jQuery`/`$(`. |
| `CompactFormat::store()` still writes `version: 2` | `Format3::store()` overwrites it with 3. A round-trip test (store -> read) guards against a future change calling the parent. |

## Upstream fixes after the fork (not in Genesis)

These upstream commits are on tags `5.6.3` to `5.6.7`, which are not ancestors of `HEAD`. Genesis needs either an
equivalent fix or a test proving the issue does not exist.

| Commit | Upstream release | What it fixed | Genesis status (from source) |
| --- | --- | --- | --- |
| `c26316d36` | 5.6.5 | No Whoops debug page for anonymous particle AJAX requests: validate the outline, admin-only error handler, mask secrets | **Not ported.** `AbstractTheme::init()` registers `ErrorServiceProvider` whenever `production` is off, for every visitor; `ErrorServiceProvider` does not hide superglobals/environment. |
| `5e8d37f4d` | 5.6.5 (GAN-54) | 404 + JSON header for invalid particle requests, admin-only error pages, scrub error output, bundle CDN scripts, local changelog, `WP_Filesystem` chmod | **Not ported** (particle AJAX endpoints: Joomla `onAjaxParticle`, WordPress `wp_ajax_nopriv_particle`, Grav `initializeParticleAjax`). CDN part partly covered by Genesis' own `CompromisedCdnTest`. |
| `edd5e7735` | 5.6.5 | WordPress `Document` loads bundled Bootstrap/MooTools instead of CDN | Moot: legacy frameworks removed; Bootstrap 5 bundled. |
| `10906f2a9` (+ `526be43f1`, `7b233b03a`) | 5.6.6 | Security fixes: `Component/Filesystem/PathGuard.php` (file picker path containment), `Component/Admin/ModuleEditorAccess.php`, hardened `Html/Import.php`, `Json/Filepicker.php`, Router, Joomla admin entry | **Partly independent.** Genesis `Json/Filepicker` checks `filemanager.manage`, request tokens and file types, but still chroots with `str_replace('..', '', $drive)`; no PathGuard, no ModuleEditorAccess; `Html/Import` not hardened. Upstream shipped `PathGuardTest`, `FilepickerImagesOnlyTest`, `ModuleEditorAccessTest` (not in Genesis). |
| `acf718a85`, `df8343150` | 5.6.6 | WordPress outline export/import (`WordPress/OutlineArchive.php`) | Not ported; Genesis WordPress has the older `Exporter`/`Importer`. |
| `5f4d04c4c` | 5.6.7 | `ErrorServiceProvider::allowed()` for Grav; Joomla uses its own admin check | Not ported (depends on the 5.6.5 change). |
| `bbd55e84b` | 5.6.4 | File upload issue in Joomla (#3407) in `Json/Filepicker.php` | Check: Genesis rewrote the upload path; no test. |
| `37cee81ee`, `4302381d6` | 5.6.3 | Twig libraries for WordPress 7 / Joomla 5-6, compat Twig parser patches during build | Genesis maintains its own Twig/compat vendor trees. |

## Recommended tests from this comparison

1. Error handler: anonymous request with `production: false` must not get a Whoops page; JSON/AJAX errors must not
   include superglobals or environment values (`CORE-error-handling`, `JOOMLA-ajax-particle`, `WP-ajax-particle`).
2. File picker: `root`/`subfolder`/upload/delete with `..`, encoded traversal, absolute paths and stream escapes stay inside
   the allowed folders (`ADM-JSON-filepicker`).
3. Import: zip entries with `../` or absolute paths are rejected (`ADM-PAGE-import`, `CORE-importer`).
4. Layout format: version 2 data raises the documented error; every shipped preset loads and round-trips through
   `LayoutReader::store()`/`read()` (`CORE-layout-format`, `CORE-layout-presets`).
5. Platform particles render with defaults (`PART-JOOMLA-*`, `PART-WP-*`, `PART-GRAV-*`) on the test platform with stub
   data, like the engine particles.
