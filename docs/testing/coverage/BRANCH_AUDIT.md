# PHP branch coverage audit (2026-12-03)

Every branch of `src/classes` that the integration suite did not execute, classified.
Machine-readable list: [`branch-audit.csv`](branch-audit.csv) (one row per Xdebug branch:
`file, function, line, line_end, branch_op, class, reason, status_after`).

Measured as in [`tests/coverage-branches`](../../../tests/coverage-branches/README.md): every
`tests/integration/**/*Test.php` in its own PHPUnit process with Xdebug 3.5.3 branch coverage
(child processes included through `PHP_INI_SCAN_DIR`), dumps merged by position. The baseline is
commit `ab128cd6d` (develop, 2026-12-03).

## Numbers

| Run | php-code-coverage branches | Xdebug branches (methods, functions) | JMP_FRAMELESS fallbacks |
| --- | --- | --- | --- |
| PHP 8.3.37, baseline | 7661 / 7951 = **96.35 %** | 8153 / 8498 (345 unhit) | none (not compiled) |
| PHP 8.4.28, baseline | 8525 / 9271 = **91.95 %** | 8879 / 9665 (786 unhit) | 434 (431 unhit) |
| PHP 8.5.13, baseline | 8525 / 9271 = **91.95 %** | 8879 / 9665 (786 unhit) | 431 (428 unhit) |
| PHP 8.4.28, after this change | 7694 / 7925 = **97.09 %** | 8026 / 8289 (263 unhit) | 0 |

Lines: 98.94 % (25019/25286) before, 99.11 % (25046/25271) after. The 2026-12-02 figure (92.12 %,
8256/8962) was measured on an older tree. On 8.3 the baseline is already at 96.35 %: the
difference to 8.4/8.5 is the frameless fallbacks (8.3 compiles none). The one test that failed in
a coverage run (`Layouts/PerformanceTest` on 8.3 under Xdebug, a timing threshold) passes without
Xdebug.

php-code-coverage counts fewer branches than Xdebug reports (it drops some), so the CSV, which
lists the raw Xdebug branches, has more rows (786) than the report's uncovered count (746).
`status_after` compares each baseline branch with the after run at the same line (mapped through
the diff): "uncovered" rows can share one branch after the change (269 rows, 263 unhit branches).

## Classes of the 786 unhit branches of the baseline (PHP 8.4)

| Class | Branches | After this change |
| --- | --- | --- |
| php-version | 432 | 431 removed: call fully qualified; 1 no unhit branch left on the line (changed by the qualification) |
| reachable | 159 | 100 uncovered; 49 covered by the new tests; 10 no unhit branch left on the line (changed by the qualification) |
| platform | 81 | 77 uncovered; 3 covered by the new tests; 1 no unhit branch left on the line (changed by the qualification) |
| defensive | 67 | 66 uncovered; 1 covered by the new tests |
| cms-version | 23 | 22 uncovered; 1 no unhit branch left on the line (changed by the qualification) |
| dead | 19 | 18 removed: dead/obsolete code deleted; 1 uncovered |
| obsolete | 5 | 3 uncovered; 2 removed: dead/obsolete code deleted |
| total | 786 | |

- **php-version** (432): 431 are the fallback PHP 8.4+ compiles for an unqualified call of a
  frameless function in a namespace (`JMP_FRAMELESS`): it calls
  `Genesis\...\in_array()` if such a function exists, which it never does (nothing in src,
  platforms, themes or tests defines a function in a `Genesis\` namespace). One more (Folder::all,
  line 147) is the same fallback counted at a shifted position (see Measurement artefacts).
- **reachable**: an input exists; most of these need a fixture the suite does not have yet
  (menu id maps, compact layouts with nested block details, admin requests without optional
  fields). Tests were added for the import/export, menu/layout validation and legacy content ones.
- **platform**: only on a CMS, a server setup or an operating system the in-process suite does
  not have: the Genesis debug bar (`GENESIS_DEBUGGER`), WordPress functions (`wp_rand`,
  nonces), PHP without mbstring/fileinfo/zip/cURL, symbolic links (Windows without the privilege;
  the tests exist and run on Linux CI), HTTP downloads that exit, administrator sessions.
- **cms-version**: Joomla/WordPress/Grav specific paths of shared code (Joomla exporter
  configuration, CMS content export, WordPress widget forwarding, Grav Admin's SCSS loader).
- **defensive**: error handling for failures that cannot be produced in-process without
  breaking the file system or the PHP runtime (lock/save failures, `mkdir()` races,
  unresolvable streams, malformed source maps, `preg_split()` failures). Kept.
- **obsolete**: support for software no longer supported: APC's `apc_compile_file()`
  (removed), the Twig < 3 cache class, the disabled menu particle cache (`false && ...`,
  a Gantry 5 FIXME), `http_response_code()` missing (PHP < 5.4).
- **dead**: no input reaches it: the BlueprintSchema "strict" mode (`$rules['validation']` holds
  a field name, never `'strict'`; nothing sets it) with the exception handling built for it, and
  the non-string branch of `HtmlDocument::escape(string $string)` (removed). The exit edge of
  `do { } while (true)` in `Atoms::createId()` is a compiler artefact with no source to remove.

## The frameless fallbacks: verified on the PHP version matrix

- The list of frameless functions was taken from the compiler: a namespaced file calling every
  internal function with 0 to 3 arguments, dumped with `opcache.opt_debug_level=0x10000`.
  PHP 8.4.28 and 8.5.13: `class_exists, dechex, dirname, implode, in_array, is_numeric, max, min,
  preg_match, preg_replace, property_exists, str_contains, str_replace, str_starts_with, strpos,
  strstr, strtr, substr, trim` (for some argument counts). PHP 8.6.0 adds `clamp, ltrim, rtrim,
  str_ends_with, strtolower, strtoupper`. PHP 8.3.37: none (no `JMP_FRAMELESS` opcode).
- So the branches exist on 8.4 and 8.5 and not on 8.3; no PHP version can execute them without a
  namespaced function of the same name. The coverage runs on 8.3 and 8.5 (table above) confirm it.
- They are an artefact of unqualified calls, not of missing tests. The fix is in the code:
  867 calls in 141 files of `src/` are now fully qualified (`\in_array(...)`, as a few calls already
  were), with `tests/coverage-branches/qualify-frameless.php`. This removes the fallback branch
  and its run-time namespace check (performance-neutral or better); `src/` compiles with 0
  `JMP_FRAMELESS` on 8.4, 8.5 and 8.6 (691 before on 8.4). PSR-12 (phpcs.xml.dist) allows it; no
  new phpcs warnings (four lines pushed over 120 characters were rewrapped).
  `tests/php84/PHP84CompatibilityTest::testSharedCodeCallsFramelessFunctionsFullyQualified`
  fails on an unqualified frameless call in `src/`.
- Not done: platforms/, themes/ and engines/ (namespaced PHP outside `src/`, not measured here);
  the same script handles them (`php tests/coverage-branches/qualify-frameless.php platforms`).

## Measurement artefacts

- The merge matches branches by position, because opcode numbers of a function can differ between
  processes. In `Folder::all()` the frameless fallbacks were counted at shifted positions: three
  fallbacks showed as "hit" and line 147 as unhit. With the calls qualified the function has no
  such branches.
- `Framework/Page.php` is loaded by no test: the test platform replaces it (each CMS has its own).

## Removed code (verified: no caller in src, platforms, themes, engines, Twig, YAML or JS)

- `BlueprintSchema`: the "strict" branches of `validateArray()`/`filterArray()` and the
  `RuntimeException` catch of `validate()`; `Validator::message()`'s fallback for exceptions
  without field messages (its only source was the strict mode) and its unused parameter.
- `HtmlDocument::escape()`: the non-string branch (typed `string` parameter).
- `TwigCacheFilesystem::write()`: `apc_compile_file()`.

## Recommendations (not done)

- `TwigCacheFilesystem` and the `Environment::VERSION_ID > 3` switch in `AbstractTheme::renderer()`
  are Twig 1/2 support: every platform requires Twig ^3.27. Removing the class is an API change.
- `platforms/joomla/install.php` still calls `apc_clear_cache()` (APC).
- The reachable rows of the CSV with status `uncovered` are the list for further tests.
