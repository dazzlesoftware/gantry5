# Branch coverage of the shared classes

`--path-coverage` through PHPUnit is impractical for this code base: Xdebug caps paths at 4096 per
function, many methods reach that cap, and php-code-coverage processes all of them for every test
(12 of 2351 tests in 2.5 hours). These scripts measure branch coverage of `src/classes` instead:

- `prepend.php` is loaded with `-d auto_prepend_file`: it limits Xdebug to `src/classes` (on
  Windows Xdebug compares backslash paths), starts branch-check coverage and writes one raw dump
  per PHP process to `tests/.sites/coverage-branches/raw` (or `COV_OUT`).
- `run.py` runs every `tests/integration/**/*Test.php` in its own PHPUnit process, in parallel,
  without the `theme-particles` group.
- `merge.php` merges the dumps (branches matched by position: opcode ids differ between processes),
  adds the files no test loaded with zero hits (`unloaded.php`), and reports through the
  php-code-coverage inside `tests/phpunit.phar`: `<prefix>.tsv` per file, `<prefix>.gaps.txt`
  (unhit branches per function), `<prefix>.txt`.
- `frameless.php` counts the branches PHP 8.4+ adds for unqualified calls of frameless functions
  (`in_array`, `implode`, ...) in namespaced code: their fallback block only runs if a function of
  that name exists in the namespace, so no test can hit it. `src/` calls them fully qualified since
  2026-12-03 (0 such branches; `tests/php84` checks it): `qualify-frameless.php` fixes new ones.

```bash
# PHP with Xdebug 3 (WampServer: C:/wamp64/bin/php/php8.4.x/php.exe); 50-75 min with 16-24 workers
# (two test files take most of it). Xdebug from another folder: -d zend_extension=<full path>, or
# PHPRC=<folder with a php.ini copy> when the php.ini names a missing Xdebug DLL (WampServer 8.3).
COVERAGE_PHP=/path/to/php8.4 python tests/coverage-branches/run.py tests/.sites/coverage-branches/raw 24
XDEBUG_MODE=coverage /path/to/php8.4 -d memory_limit=-1 tests/coverage-branches/merge.php tests/.sites/coverage-branches/raw tests/.sites/coverage-branches/result
```

Tests that run in separate processes are only counted when the collector also loads in the child
processes: add an ini file with `auto_prepend_file=<absolute path of prepend.php>` and
`memory_limit=-1` to a folder listed in `PHP_INI_SCAN_DIR`.

Result 2026-12-03 (PHP 8.4, child processes included): branches 97.09 % (7694/7925), lines
99.11 % (25046/25271); before the frameless calls were qualified 91.95 % (8525/9271), 96.35 % on
PHP 8.3. Every unhit branch of that baseline is classified in
[docs/testing/coverage/BRANCH_AUDIT.md](../../docs/testing/coverage/BRANCH_AUDIT.md).
