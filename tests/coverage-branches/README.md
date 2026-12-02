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
  that name exists in the namespace, so no test can hit it (419 in `src/classes`, 2026-12-02).

```bash
# PHP with Xdebug 3 (WampServer: C:/wamp64/bin/php/php8.4.x/php.exe); ~30 min with 24 workers
COVERAGE_PHP=/path/to/php8.4 python tests/coverage-branches/run.py tests/.sites/coverage-branches/raw 24
XDEBUG_MODE=coverage /path/to/php8.4 -d memory_limit=-1 tests/coverage-branches/merge.php tests/.sites/coverage-branches/raw tests/.sites/coverage-branches/result
```

Tests that run in separate processes are only counted when the collector also loads in the child
processes: add an ini file with `auto_prepend_file=<absolute path of prepend.php>` and
`memory_limit=-1` to a folder listed in `PHP_INI_SCAN_DIR`.

Result 2026-12-02: branches 92.12 % (8256/8962), lines 98.80 % (24746/25047); without the 419
frameless fallback branches about 96 %.
