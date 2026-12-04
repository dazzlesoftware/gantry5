# Genesis end-to-end tests

Playwright (TypeScript) tests that run against real Joomla, WordPress, Grav 1.7, Grav 2 and phpBB 3.3 sites in Docker,
with Genesis and the **Argon** theme installed from the **built packages** in `dist/` (so packaging is
tested too). Argon is used because it is the reference theme with Joomla, WordPress, Grav and phpBB variants.

## Quick start

```bash
cd tests/e2e && npm install && npx playwright install chromium firefox webkit   # once
npm run test:e2e                    # or, from the repository root: bin/e2e
npm run test:e2e -- --build         # rebuild the packages first (composer build-dev, ~13 min)
```

`npm run test:e2e` (= `node tests/e2e/scripts/run.mjs`, also `bin/e2e`):

1. checks that `dist/{joomla,wordpress,grav}-pkg_genesis_develop.zip` and the `*-tpl_argon_develop.zip`
   packages exist (only those of the platforms selected by `E2E_PLATFORMS`; Grav 1.7 and Grav 2 use the same
   `grav-*` packages; phpBB uses `phpbb-ext_dazzlesoftware_genesis_develop.zip` and `phpbb-style_argon_develop.zip`) (`--build` runs the equivalent of `composer build-dev` first: `bin/composer-install` with `--no-dev`, then
   `bin/build dev`, called as `php bin/composer-install && php bin/build dev` because Composer on Windows
   cannot execute the extensionless scripts; `bin/build` refuses vendor folders with development dependencies);
2. recreates the environments: `docker compose -f docker/testing/compose.yaml down -v`, then `up -d --build --wait`;
3. provisions them (`docker/testing/provision/*.sh`);
4. runs Playwright in two phases: **readonly** (everything not tagged `@mutating`, 4 workers) and
   **mutating** (`@mutating` admin changes, 1 worker, after the read-only phase so screenshots are taken
   on pristine sites);
5. copies container and CMS logs to `artifacts/logs/` and prints per-project pass/fail/skip counts;
6. **stops and deletes the environments** (`docker compose down -v`).

Packages built on another branch than `develop` (also in a linked worktree) are named `*_dev-<branch>.zip`: set
`GENESIS_BUILD_SUFFIX=dev-<branch>` (and `GENESIS_E2E_THEME` for another theme than Argon); `run.mjs` checks for those
packages and passes both variables to the provisioning scripts inside the containers.

Options: `--keep` (leave the environments running), `--only-env` (start + provision, no tests),
`--skip-env` (test already running environments), `--update-baselines` (create *missing* screenshots),
`-- <playwright args>` (passed to both phases). Filters: `E2E_PLATFORMS=grav,grav2` (platforms:
`joomla`, `wordpress`, `grav`, `grav2`, `phpbb`; also an input of the manual CI run), `E2E_BROWSERS=chromium,webkit`,
`E2E_VIEWPORTS=desktop`, `E2E_WORKERS=2`.

Stop leftover environments at any time:

```bash
docker compose -f docker/testing/compose.yaml down -v
```

## Environments (docker/testing/compose.yaml)

| Site | URL (127.0.0.1 only) | Stack | Admin |
| --- | --- | --- | --- |
| Joomla | http://127.0.0.1:18081 | `joomla:5-php8.3-apache` (5.4.x) + `mariadb:11.4` | `/administrator/` |
| WordPress | http://127.0.0.1:18082 | `wordpress:6-php8.3-apache` (6.9.x) + `mariadb:11.4`, WP-CLI `wordpress:cli-php8.3` | `/wp-admin/` |
| Grav | http://127.0.0.1:18083 | `php:8.3-apache` + Grav **1.7.53.12** with Admin (`docker/testing/grav/Dockerfile`) | `/admin` |
| Grav 2 | http://127.0.0.1:18084 | `php:8.3-apache` + Grav **2.2.35** with Admin2 and the API plugin, no classic Admin (`docker/testing/grav2/Dockerfile`) | `/admin` (Admin2); Genesis: `/admin/genesis` |
| phpBB | http://127.0.0.1:18085 | `php:8.3-apache` + phpBB **3.3.19** (official release zip, SHA-256 checked, `docker/testing/phpbb/Dockerfile`) + `mariadb:11.4` | `/adm/` (ACP, after the board login); Genesis: ACP > Board Configuration > Genesis |

Workstation rules honoured by the setup: every port is published on `127.0.0.1` only, no service has a
restart policy, volumes are disposable (`down -v`), nothing is installed as a service or scheduled task,
and no existing local site or database is touched.

Genesis supports Grav 1.7 and Grav 2 (`platforms/grav/genesis/blueprints.yaml`); both are pinned to a release.
On Grav 2, Admin2 cannot host the Genesis administration (Admin2 is an application talking to the API), so
Genesis serves it at `/admin/genesis` and Admin2's Genesis page (`/admin/plugin/genesis`) hands the signed-in
user over to it. The `grav2` platform signs in on that page, so the tests never open Admin2's dashboard, whose
security self-test deliberately requests protected files (HTTP 403).

phpBB's ACP asks for the password again (re-authentication) and accepts only URLs that carry the session id
(`sid`): the `phpbb` platform signs in on the board, then in the ACP, and builds the Genesis URL from the session
cookie (`phpbb3_e2e_sid`; the provisioning fixes the cookie name). phpBB also rejects a form posted in the second it
was created, so the sign-ins wait one second before posting.

The ports can be moved (`E2E_JOOMLA_PORT`, `E2E_WORDPRESS_PORT`, `E2E_GRAV_PORT`, `E2E_GRAV2_PORT`, `E2E_PHPBB_PORT`, always on
127.0.0.1) and the Compose project renamed (`COMPOSE_PROJECT_NAME`), to run a second set of environments next to
the default one. `run.mjs` points the tests at a moved port (`E2E_<PLATFORM>_URL` defaults to
`http://127.0.0.1:<E2E_<PLATFORM>_PORT>`) and passes WordPress' site URL to its provisioning; set `E2E_<PLATFORM>_URL` only
for another address:

```bash
COMPOSE_PROJECT_NAME=genesis-e2e-dev E2E_GRAV_PORT=18093 E2E_GRAV2_PORT=18094 \
E2E_GRAV_URL=http://127.0.0.1:18093 E2E_GRAV2_URL=http://127.0.0.1:18094 \
E2E_PLATFORMS=grav,grav2 npm run test:e2e
```

### Test credentials (TEST ONLY, fixed values)

| | Value |
| --- | --- |
| CMS admin user (all sites; on Grav 2 with Admin2 permissions `api.login` + `api.super` only) | `e2eadmin` / `Genesis-E2E-Test-2026` (`e2eadmin@example.test`) |
| MariaDB (Joomla, WordPress, phpBB) | user `e2e` / `e2e-test-only`, root `e2e-root-test-only` |

They exist only inside the throw-away containers. Never reuse them anywhere else.

### Deterministic content (docker/testing/provision)

- **Joomla** (`joomla.sh`): the image's entrypoint installs Joomla (`installation/joomla.php install`);
  the script installs `joomla-pkg_genesis` and `joomla-tpl_argon` with `cli/joomla.php extension:install`,
  makes the Argon style the default site template, creates 3 featured articles (Web Services API, dates
  fixed to 2026-01-01) and 3 *Main Menu* items assigned to the Argon style (`joomla-menu.php`), and hides
  article hit counters (they change on every visit and would break the screenshots).
- **WordPress** (`wordpress.sh`, WP-CLI): installs WordPress, removes sample content, installs the
  Genesis plugin and the `wp_argon` theme, creates Home/About/Blog pages + 3 posts (fixed dates), a static
  front page and a *Main Menu*.
- **Grav 1.7 and Grav 2** (`grav.sh`, for both services): copies Grav, unzips the Genesis plugin and the Argon theme, writes
  `system.yaml`/`site.yaml`, creates 4 pages and the admin user with `bin/plugin login new-user`.
  Grav 1.7: Admin notifications/news feeds are disabled so the browser makes no external requests.
  Grav 2: Admin2 at `/admin`; the admin user gets Admin2 permissions only (`--admin-type api`), so the
  Genesis administration is tested with them.
- **phpBB** (`phpbb.sh`, with `phpbb-sql.php`): copies phpBB, installs it with the CLI installer
  (`install/phpbbcli.php install`, admin `e2eadmin`) and removes `install/`; unzips the Genesis extension to
  `ext/dazzlesoftware/genesis` and the Argon style to `styles/argon` (as `docs/phpbb/README.md` describes),
  enables the extension (`bin/phpbbcli.php extension:enable`), installs the style (phpBB has no CLI command for
  that: the row `acp_styles` writes) and makes it the forced default style. Test-board settings: cookie name
  `phpbb3_e2e`, no CAPTCHA after failed logins (the tests fail logins on purpose), no *Who is online* or
  birthday list (they change with every test). The installer's category, forum, topic and post are renamed
  (*Genesis Test Forum*, *Genesis Test Topic*, deterministic post text) and every date is 2026-01-01 10:00 UTC.
  The board index shows the current time (*It is currently ...*): that line is masked in the screenshots
  (`clockSelectors` in `support/platforms.ts`).

## Projects: platform x browser x viewport

`<platform>-<browser>-<viewport>`, e.g. `joomla-chromium-desktop`, `grav-webkit-mobile`, `grav2-firefox-tablet`
(45 projects).

- Browsers: Chromium, Firefox, WebKit (Playwright builds).
- Viewports: desktop 1440x900, tablet 768x1024, mobile 390x844 (touch; `isMobile` on Chromium/WebKit,
  Firefox does not support `isMobile` and runs the same size with touch).
- `specs/frontend.spec.ts` and `specs/phpbb-board.spec.ts` (phpBB only) run in all projects; `specs/admin*.spec.ts` run at the desktop viewport only.

## What is tested

| Spec | Checks |
| --- | --- |
| `frontend.spec.ts` (home + a content page) | HTTP 200 and fixture text; Genesis Core CSS + theme CSS loaded; Bootstrap CSS active (`--bs-blue`, `.d-none`); Bootstrap 5.3 JS available (`window.bootstrap.Offcanvas.VERSION`); no horizontal overflow; exactly one navigation mode per viewport (desktop menu, or offcanvas toggle that opens a Bootstrap offcanvas containing the menu); axe-core scan; `toHaveScreenshot` full page |
| `phpbb-board.spec.ts` (phpBB only, signed in to the board) | axe-core scan of the posting form (new topic; reply with its topic review), the member list, team page, member search and a profile, the private message form and settings, and UCP pages (signature, avatar, global and display preferences, notification options, subscriptions); the posting form's option panels are tabs (`aria-selected` follows the panel shown, Space activates a tab), the topic icons and the message field are named, the topic review's post links are named; the desktop Genesis main menu with an open submenu (hovered; the submenu indicator of a parent item in the dropdown has its link's colour and at least 3:1 against the dropdown) and an axe-core scan of that state (skipped below the mobile menu breakpoint, where the menu is in the offcanvas: Argon's offcanvas colours are a known AA failure). Nothing is submitted |
| `admin.spec.ts` | login, wrong password rejected; Genesis admin: default theme + outline navigation, themes list, layout manager, styles, page settings, particle defaults, outlines, menu editor, about; axe-core scan of the Genesis admin |
| `admin-color-modes.spec.ts` (Joomla, Grav 2) | the Genesis admin in the host's light and dark appearance (the browser's `prefers-color-scheme`, which both defaults follow: Atum's "use the operating system setting" sets `data-bs-theme` on `<html>`; Admin2's "follow the operating system" is passed on by the Genesis page of Grav 2, `admin2-color-mode.js`): themes, layout manager, particle settings modal, styles, colour picker, page settings, a selectize dropdown, particle defaults, assignments (the Argon template style; not on Grav 2, which has no outline with assignments), outlines, menu editor, about, the Extras popover, a notification, import. For each screen and mode: `data-bs-theme` is the mode, the Genesis surfaces follow it, an axe-core scan (colour contrast included) and a screenshot (`admin-<screen>-<mode>.png`, taken after fonts, stylesheets, AJAX and the fade-ins settled). Also: switching the appearance without a reload restyles the page and an open modal. Grav 2, `@mutating`: Admin2's own light or dark setting of the user (set through the API as Admin2's settings page does, then removed) wins over the operating system's, and is already in the HTML from the server. The other administrations (WordPress, Grav 1.7, phpBB) have no dark appearance: Genesis stays light there with a dark operating system |
| `admin-mutations.spec.ts` (`@mutating`) | outline create / duplicate / delete (persisted after reload); layout manager drag & drop of a particle, save, order persisted after reload; assignments toggle + save + reload; particle setting (copyright owner) edit + save, persisted after reload and shown on the frontend; styles colour change + save, persisted and applied on the frontend (computed style). Everything changed is restored / deleted. |
| `admin-import-export.spec.ts` (`@mutating`) | outline export from the Outlines page (zip download: manifest, outline list, base outline files, only the archive folders; Joomla's `custom.sql`), then the same file imported on the Import page (success message; the Grav "pages" option shown unchecked on Grav only). WordPress / Grav / Grav 2: the same outlines afterwards. Joomla: one new template style per exported style (same titles, layout manager opens them), existing outlines kept; the new styles are deleted at the end. WordPress: the "import the widgets as copies" option is shown unchecked (WordPress only), and the site's own widgets come back unchanged, without new widgets (the import summary lists only "unchanged"). |

Every test also fails on (`support/diagnostics.ts`): console errors, uncaught page errors, failed
requests (except requests cancelled by a navigation) and HTTP responses >= 400. Every Genesis admin AJAX
answer seen during a test must be JSON and must not have `success: false`. `KNOWN_ISSUES` in that file is
the (empty) list of tolerated problems; an entry needs a platform, an exact pattern and a reason.

## Accessibility baseline

`support/a11y-baseline.ts` lists the axe-core (WCAG 2.0/2.1 A + AA) violations that are known and
tolerated, per platform, area (frontend/admin), rule and node (selector). Anything not listed fails.
Every entry states where the problem comes from; remove entries as the problems are fixed. The full axe
result of every scan is attached to the test (`axe-frontend.json` / `axe-admin.json`) in the HTML report.

## Visual baselines

Screenshots live in `specs/__screenshots__/<os>/<project>/<page>.png` (`win32`, `linux`: rendering
differs between operating systems) and are compared with
`maxDiffPixelRatio: 0.01`, animations disabled, autoplaying Swiper carousels masked.

- A normal run **fails** when a baseline is missing (nothing is accepted silently).
- `npm run test:e2e -- --update-baselines` writes only the *missing* baselines
  (`--update-snapshots=missing`); existing baselines are never overwritten by the runner.
- The committed baselines are **initial baselines** created on 2026-12-01 from the working tree at that
  time (Windows 11, Playwright 1.65.1). Review them before trusting them; regenerate deliberately
  (delete the files, run with `--update-baselines`, review the images) when the design changes on purpose.
- Rendering differs between operating systems; baselines are only comparable on the OS they were made on.
- Linux baselines (CI) can be made on Windows or macOS with `bin/e2e-linux-baselines` (Playwright's
  Linux image on the environments' Docker network; start the environments with `bin/e2e --only-env`).

## Known issues found by the suite

The Genesis defects this suite found are fixed (CHANGELOG): the logo link without a name, the outline
card without a Duplicate button until reload, the override toggle not switched on when an inherited
value is edited, every Joomla page answering 500 (`ThemeList::reset()`), the particle defaults page
taking two minutes in Firefox, the frontend accessibility issues (social link names, Content Tabs
roles, Swiper bullets, Argon contrast). Still tolerated (`support/a11y-baseline.ts`): the admin colour
contrast and accessible-name/visible-text issues. Not a Genesis issue: Joomla Web Services
`POST /api/index.php/v1/menus/site/items` answers 500 for article menu items in this setup (also with
the Genesis plugin disabled), so provisioning uses the Menu table instead.

## Artifacts (git-ignored: `tests/e2e/artifacts/`)

`html-report-readonly/`, `html-report-mutating/` (open with `npx playwright show-report <dir>`),
`results-*.json`, `junit-*.xml`, `test-results-*/` (traces, screenshots and diffs of failures),
`logs/` (provisioning output, `compose.log` (also phpBB's PHP errors), Joomla `administrator/logs`, Grav `logs/` as
`grav-logs/` and `grav2-logs/`).

`node scripts/summarize.mjs artifacts/results-readonly.json artifacts/results-mutating.json --failures`
prints the per-project counts and the failures again.
