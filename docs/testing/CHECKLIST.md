# Test coverage programme – progress checklist

Working checklist for `GenesisFramework.txt` (comprehensive automated test coverage).
Kept in the repository so work can resume in any session. Update it as stages complete.

Legend: `[x]` done · `[~]` in progress · `[ ]` not started · `[!]` blocked

## Blockers

- [x] Docker Desktop is running (started 2026-12-01). CMS containers bind to 127.0.0.1 only and
  have no restart policy (workstation policy).

## Stages (spec §27)

1. [x] Audit repository and history
   - [x] Existing tests, build system, CI reviewed
   - [x] Git history review for historical regressions (`HISTORICAL_REGRESSIONS.md`)
   - [x] Gantry 5 comparison (`GANTRY5_COMPARISON.md`); upstream security fixes after the fork ported
2. [x] Feature inventory (`FEATURE_INVENTORY.md`, `FEATURE_COVERAGE_MATRIX.md`; first pass, regenerate with the script it names)
3. [x] Testing architecture
   - [x] One folder per PHP version (`tests/php83`, `php84`, `php85`) + `tests/integration`
   - [x] `php bin/test` on PHP 8.3 / 8.4 / 8.5, CI matrix 8.3–8.5
   - [x] Test platform renders full pages (`Support/TestTheme`, `Support/twig`); real themes read-only
   - [x] PHPStan level 1 (`phpstan.neon.dist`, CI); level 2 backlog: 63 PHPDoc findings
   - [x] Vitest for JavaScript (`tests/js`, CI `tests-js.yaml`)
   - [x] Playwright (end-to-end, visual regression, axe-core): `tests/e2e`, 369/369
   - [x] Coverage reports (PHP: Xdebug 8.4, `tests/README.md` "Coverage"; JavaScript: `npm run test:js:coverage`)
4. [x] Docker CMS environments (Joomla 5.4, WordPress 6.9, Grav 1.7): `docker/testing`, `bin/e2e`
5. [x] Shared framework tests: layouts, presets, full pages, config, compiled files, outlines,
   assignments, menus, error handler, page attributes, production particle cache, performance budgets
6. [x] Platform-specific tests: source checks (`tests/php83`), security source checks, runtime via e2e on each CMS
7. [x] Particle tests and admin field tests
   - [x] Every engine particle renders with its defaults, in debug mode (`ParticleRenderingTest`)
   - [x] Every theme particle renders with its theme (`php bin/test --suite=themes`)
   - [x] Every blueprint parses and every field type has a template (`BlueprintFieldTypesTest`)
   - [x] Per-field-type rendering, validation and persistence tests (`tests/integration/Fields`)
   - [~] Particle output checks beyond "renders" (agent: `tests/integration/Particles/Output`)
8. [x] Integration and end-to-end tests
9. [~] Security (done: `tests/integration/Security`), accessibility (fields: names, ids, roles; pages via axe in e2e), performance (budgets)
10. [x] Visual regression tests (Playwright, 54 initial baselines)
11. [x] CI/CD: PHP matrix + PHPStan (`tests.yaml`), JavaScript (`tests-js.yaml`); e2e workflow pending
12–17. [~] Full run, fixes, coverage measurement, gap filling
18. [~] Testing documentation set (`tests/README.md`, `tests/js/README.md`, `docs/testing/*`)

## Bugs found and fixed so far

- Joomla: `StyleHelper` / assignments / `CompiledConfig` / `Layout` / `Atoms` / outline collection type errors with numeric outline ids
- Joomla: `onContentCleanCache` event creation (save assignments 500)
- Layout presets with "keep particles" (`Cannot use object of type stdClass as array`)
- WordPress admin: `content` service overwritten (empty Content Source)
- Error page handler type error hiding errors
- 13 themes loading a removed `accordion.js`
- PHP 8.4/8.5 deprecations: `E_USER_ERROR` in 48 WordPress themes, `curl_close()`, `setAccessible()`
- phpBB admin development mirror out of date (old admin bundle and templates); now enforced by `PhpbbAdminMirrorTest`
- JavaScript inventory out of date (CI check would fail); `remote-options.js` swallowed request errors
- Tests reading maintainer notes from a stale path (now `tests/MaintainerNotes.php`)
- Joomla admin pages without an outline (themes, about, menu) failing on `genesis.config`; icon settings set to `false` were ignored
- **Security:** 33 theme particles loaded scripts from the compromised `cdn.polyfill.io`
- 6 theme particles with Twig syntax errors (stray `{% do`, Twig 1 `for ... if`); 13 failing on empty item lists; Carmine menu including a missing template
- Custom HTML particle failing with empty HTML (`html` and `trans` filters with null)
- PHP 8.5: menu items without children (null array offset)
- `GenesisTrait` kept the container from before `Genesis::restart()` (theme installer, Joomla plugin)
- Invalid field types in 59 blueprints (`type.text`, `input.textarea`, `input.select`, incl. the shared To Top particle)
