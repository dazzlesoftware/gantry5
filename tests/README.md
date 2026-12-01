# Genesis tests

Genesis is tested on **PHP 8.3, 8.4 and 8.5**, on every platform.

```bash
composer build-dev                # once: installs the libraries the integration suite needs
php bin/test                      # every suite on PHP 8.3, 8.4 and 8.5
php bin/test --php=8.5            # one PHP version (repeatable)
php bin/test --suite=php84        # one suite (repeatable): php83, php84, php85, integration
php bin/test --filter=Layout      # anything else goes to PHPUnit
php bin/test --current            # only the PHP running the command (used by CI)
```

Shortcuts: `bin/tools/windows/php-tests.bat` and `bin/tools/unix/php-tests.sh` (same arguments).

`bin/test` finds each PHP version through `GENESIS_TEST_PHP_83` / `_84` / `_85`
(path to the php binary), then `php8.4` or `php84` on `PATH`, then the
WampServer folders (`C:/wamp64/bin/php/php8.4.*`). CI runs every suite on each
version (`.github/workflows/tests.yaml`).

## Layout

One folder per PHP version. **Every folder runs on every PHP version**: code
that is fine on 8.3 but breaks on 8.5 fails on every run, not only on 8.5.

| Folder | Suite | What it checks |
| --- | --- | --- |
| `tests/php83/` | php83 | The baseline: PHP 8.3 is the minimum version. Source rules and packaging: platform isolation, content providers, Joomla and WordPress API use, Genesis Core architecture, JavaScript and theme assets. `PhpSyntaxTest` compiles **every PHP file of every platform** (shared code, Joomla, WordPress, Grav, phpBB, engines, themes) with the running PHP version, so each version's compile-time errors and deprecations show up, including in code that needs its CMS to run. |
| `tests/php84/` | php84 | What PHP 8.4 deprecates: implicitly nullable parameters, `E_STRICT`, `trigger_error()` with `E_USER_ERROR`, CSV functions without `$escape`, `lcg_value()`, ... |
| `tests/php85/` | php85 | What PHP 8.5 deprecates: non-canonical casts (`(integer)`, `(boolean)`, ...), the backtick operator, `case X;`, `curl_close()` and other no-op close functions, `setAccessible()`, driver-specific `PDO::` constants, `$http_response_header`, ... and that CI covers 8.3, 8.4 and 8.5. |
| `tests/integration/` | integration | The **real classes with the real libraries** (Toolbox, Twig, Pimple, YAML, ...) on the *test platform* (`tests/integration/Support/Platform.php`), a platform adapter whose streams point at a temporary site folder, so shared code runs as on a CMS. `SharedClassesLoadTest` loads every shared class, interface and trait on the running PHP version. |

Shared by the folders: `tests/phpunit.phar` (PHPUnit 9.6), `tests/SourceCode.php`
(token-based source scanner for the version checks), `phpunit.xml.dist`
(php83, php84, php85) and `phpunit.integration.xml.dist` (integration).

Results:

- **Skipped:** the `local-notes/` register checks are skipped when that git-ignored maintainer folder is missing.
- **Incomplete:** a deprecation raised inside a third-party library (for example `erusev/parsedown` on PHP 8.4+) is reported as incomplete, not failed: it has to be fixed by updating the library.

## Writing tests

- A bug fix comes with a test that fails without the fix.
- Behaviour belongs in `tests/integration`: extend `Genesis\Tests\Integration\Support\IntegrationTestCase`
  for a fresh container and a temporary site (`$this->siteFile('theme/config/46/assignments.yaml', ...)`).
- Something a PHP version deprecates or removes belongs in that version's folder (`tests/php86/` when 8.6 is supported:
  add the folder, a `php86` test suite in `phpunit.xml.dist`, the suite and version in `bin/test`, and the version in CI).
- Other rules about source code and packaging belong in `tests/php83`.
- Platform adapters (`src/platforms/<platform>`) need their CMS to run; test their shared contracts
  in `tests/integration` and their API use in `tests/php83` (`JoomlaApiCompatibilityTest`, `WordPressApiCompatibilityTest`).
