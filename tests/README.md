# Genesis tests

Genesis is tested on **PHP 8.3, 8.4 and 8.5**, on every platform.

```bash
composer build-dev                # once: installs the libraries the integration suite needs
php bin/test                      # every suite on PHP 8.3, 8.4 and 8.5
php bin/test --php=8.5            # one PHP version (repeatable)
php bin/test --suite=php84        # one suite (repeatable): php83, php84, php85, integration, themes
php bin/test --filter=Layout      # anything else goes to PHPUnit
php bin/test --current            # only the PHP running the command (used by CI)
```

Shortcuts: `bin/tools/windows/php-tests.bat` and `bin/tools/unix/php-tests.sh` (same arguments).

`bin/test` finds each PHP version through `GENESIS_TEST_PHP_83` / `_84` / `_85`
(path to the php binary), then `php8.4` or `php84` on `PATH`, then the
WampServer folders (`C:/wamp64/bin/php/php8.4.*`). CI runs every suite on each
version (`.github/workflows/tests.yaml`).

`bin/test` runs PHP with OPcache enabled (`-d opcache.enable_cli=1`, see `OPCACHE` in `bin/test`). The integration
tests include thousands of compiled configuration, blueprint and Twig files; without OPcache PHP keeps them in the
process until it ends, and the integration suite outgrows the 1 GB memory limit. When running PHPUnit directly on
`phpunit.integration.xml.dist`, pass the same options:

```bash
php -d opcache.enable_cli=1 -d opcache.memory_consumption=512 -d opcache.interned_strings_buffer=64     -d opcache.max_accelerated_files=100000 tests/phpunit.phar -c phpunit.integration.xml.dist
```

## Layout

One folder per PHP version. **Every folder runs on every PHP version**: code
that is fine on 8.3 but breaks on 8.5 fails on every run, not only on 8.5.

| Folder | Suite | What it checks |
| --- | --- | --- |
| `tests/php83/` | php83 | The baseline: PHP 8.3 is the minimum version. Source rules and packaging: platform isolation, content providers, Joomla and WordPress API use, Genesis Core architecture, JavaScript and theme assets. `PhpSyntaxTest` compiles **every PHP file of every platform** (shared code, Joomla, WordPress, Grav, phpBB, engines, themes) with the running PHP version, so each version's compile-time errors and deprecations show up, including in code that needs its CMS to run. |
| `tests/php84/` | php84 | What PHP 8.4 deprecates: implicitly nullable parameters, `E_STRICT`, `trigger_error()` with `E_USER_ERROR`, CSV functions without `$escape`, `lcg_value()`, ... |
| `tests/php85/` | php85 | What PHP 8.5 deprecates: non-canonical casts (`(integer)`, `(boolean)`, ...), the backtick operator, `case X;`, `curl_close()` and other no-op close functions, `setAccessible()`, driver-specific `PDO::` constants, `$http_response_header`, ... and that CI covers 8.3, 8.4 and 8.5. |
| `tests/integration/` (group `theme-particles`) | themes | Per theme, one PHP process each (compiled templates of all themes do not fit in one process): every particle template (`themes/<theme>/common/particles`) rendered with its theme's blueprints and configuration; every layout preset (`themes/<theme>/common/layouts`) rendered as a full page with the theme's stylesheets compiled by the SCSS compiler (`Layouts/ThemePageTest`: document structure, Bootstrap grid, unique ids, assets that exist); theme particle output checks. Compiled CSS of a theme is shared by its tests (`tests/.sites/.cache/<theme>`); the first run of a theme compiles it (about 40 s). |
| `tests/integration/` | integration | The **real classes with the real libraries** (Toolbox, Twig, Pimple, YAML, ...) on the *test platform* (`tests/integration/Support/Platform.php`), a platform adapter whose streams point at a temporary site folder, so shared code runs as on a CMS. `SharedClassesLoadTest` loads every shared class, interface and trait on the running PHP version. `ParticleRenderingTest` renders every engine particle; `BlueprintFieldTypesTest` checks every blueprint's field types; `AdminChromeTest` renders the admin page chrome. Tests run in Genesis debug mode, so errors the templates would turn into "Error while rendering" fail the test. |

Main areas of `tests/integration`:

| Folder | What it checks |
| --- | --- |
| `Fields/` | Every administration field type (`FieldCatalogue`; `FieldDiscoveryTest` fails for an untested field template): rendering, saved and default values, what the admin save script posts (`Support/FormSubmission` mirrors `main.js`), escaping, translation, required fields, `show_when`, outline override toggles, accessibility; `Validation` rules; saving particle settings end to end (`FieldPersistenceTest`). |
| `Particles/` | Every engine particle renders (`ParticleRenderingTest`) and behaves (`Output/`: one class per particle, `ParticleOutputCoverageTest` fails for a particle without one; escaping policy in `Output/ParticleOutputTestCase.php`); production particle cache; theme particles (group `theme-particles`): every field filled with markers and injection probes (`ThemeParticleOutputTest`), balanced markup, no unresolved stream URLs, unique ids per instance (`ThemeParticleMarkupTest`); the settings forms of every theme and the particles of its layout presets pass the server-side validation of the admin saves (`ThemeSettingsValidationTest`, known preset data issues in `fixtures/presets-with-invalid-settings.txt`). |
| `Admin/` | Admin controllers driven through the shared admin router (`Support/DrivesAdmin.php`, `AdminRequest.php`, `TestAdminRouter.php`): outlines, layouts, page settings, particle settings, styles, menu editor, positions, JSON endpoints (layouts, particles, atoms, icons, font picker, changelog); admin page chrome; server-side validation of every save point (`ServerValidationTest`, `WordpressContentValidationTest`). |
| `Layouts/` | Full pages of every theme preset with compiled stylesheets (group `theme-particles`), the main menu's first dropdown and the mobile menu in the offcanvas panel of every theme's default layout meet WCAG AA contrast (`ThemeMenuContrastTest`: colours computed from the compiled stylesheets by `Support/CssCascade.php`, the menu opened by `Support/MenuContrast.php`), every theme preset saved through the layout manager, which validates every item (`ThemeLayoutPresetSaveTest`, group `theme-particles`; known preset data issues in `fixtures/layout-presets-rejected-on-save.txt`), page rendering, performance budgets. |
| `Component/` | Layouts, configuration, compiled files, outlines (create, duplicate, rename, delete, inheritance), assignments, menus, positions, theme installer, Twig extension, document assets, SCSS variables, error handler. |
| `Security/` | Path guard, file picker, import, error pages, restricted admin access. |
| `Blueprints/` | Blueprint field types. |

The test platform renders full pages like a CMS: `Support/TestTheme` adds `Support/twig`
(`index.html.twig`, `partials/page_head.html.twig`) to the default Twig namespace. A real theme
(`bootTheme('default', 'nectarion')`) is read-only: configuration the code saves goes to the
temporary site (`tests/.sites/<id>`).

Other suites:

- **JavaScript:** `npm run test:js` (Vitest, jsdom; `tests/js`, see `tests/js/README.md`), coverage
  with `npm run test:js:coverage` (`coverage/js`).
- **End to end:** Playwright against Joomla, WordPress and Grav in Docker (`tests/e2e`, see
  `tests/e2e/README.md`).
- **Packages:** `tests/php83/PackageContentsTest` checks the packages in `dist/` (build them with
  `composer build-dev`): checksums, shared administration and engine complete, no development files.
- **Static analysis:** `composer install && vendor/bin/phpstan analyse` (`phpstan.neon.dist`,
  level 2 over `src/classes`).

## Coverage

PHP coverage of the shared code (`src/classes`) needs Xdebug or PCOV (WampServer's PHP 8.4 and
8.5 have Xdebug):

```bash
XDEBUG_MODE=coverage php8.4 tests/phpunit.phar -c phpunit.integration.xml.dist     --exclude-group theme-particles --coverage-text --coverage-html coverage/php
```

Some tests run in separate processes (constants such as `GENESIS_DEBUG` can be set once per
process). A php.ini that names an extension that fails to load ("Failed loading ...") breaks them:
`bin/test` then runs that PHP with a copy of its php.ini without the failing lines (`PHPRC`, in
`tests/.sites/.php-ini`) and says so. Running PHPUnit directly, fix the php.ini or set `PHPRC`.

Shared by the folders: `tests/phpunit.phar` (PHPUnit 9.6), `tests/SourceCode.php`
(token-based source scanner for the version checks), `phpunit.xml.dist`
(php83, php84, php85) and `phpunit.integration.xml.dist` (integration).

Results:

- **Skipped:** checks of the maintainer notes (migration registers) are skipped when the notes are not available: `local-notes/`, `../gantry5_Notes/local-notes` or `GENESIS_NOTES_DIR` (`tests/MaintainerNotes.php`). Joomla- and WordPress-only checks skip outside their CMS.
- **Deprecations** raised inside a third-party library fail like any other: update or replace the library (none are known).

## Writing tests

- A bug fix comes with a test that fails without the fix.
- Behaviour belongs in `tests/integration`: extend `Genesis\Tests\Integration\Support\IntegrationTestCase`
  for a fresh container and a temporary site (`$this->siteFile('theme/config/46/assignments.yaml', ...)`).
- Something a PHP version deprecates or removes belongs in that version's folder (`tests/php86/` when 8.6 is supported:
  add the folder, a `php86` test suite in `phpunit.xml.dist`, the suite and version in `bin/test`, and the version in CI).
- Other rules about source code and packaging belong in `tests/php83`.
- Platform adapters (`src/platforms/<platform>`) need their CMS to run; test their shared contracts
  in `tests/integration` and their API use in `tests/php83` (`JoomlaApiCompatibilityTest`, `WordPressApiCompatibilityTest`).
