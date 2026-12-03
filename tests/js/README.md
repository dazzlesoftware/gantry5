# Genesis JavaScript unit tests

Vitest with a jsdom environment. The suite covers the administration application
(`platforms/common/application`, bundled into `platforms/common/js/main.js`) and the
frontend scripts (`assets/common/application`, bundled into `assets/common/js/main.js`
and `assets/common/js/swiper.js`).

## Running

Requires Node 22.22+ (jsdom 31 / Vitest 5). The gulp build itself still runs on Node 20.19.

```bash
npm ci                          # root: Vitest, jsdom, coverage
(cd assets/common && npm ci)    # bootstrap + swiper, imported by the frontend scripts

npm run test:js                 # whole suite once
npm run test:js:coverage        # + coverage report in coverage/js (git-ignored)
npm run test:js:watch           # watch mode
npx vitest run tests/js/admin/lm               # one folder
npx vitest run -t "serialises"                 # by test name
```

CI: `.github/workflows/tests-js.yaml` runs `npm run test:js:coverage` and uploads `coverage/js`.

## Layout

Tests mirror the source tree, one test file per module:

| Source | Tests |
| --- | --- |
| `platforms/common/application/<path>.js` | `tests/js/admin/<path>.test.js` |
| `assets/common/application/<path>.js` | `tests/js/frontend/<path>.test.js` |
| `platforms/grav/genesis/admin/js/<file>.js` | `tests/js/grav/<file>.test.js` |

A few modules have extra files for scenarios that need a fresh window (for example
`admin/utils/ajaxify-links-boot.test.js`), and `admin/lm/tabs.test.js` covers the
settings tabs wired in `lm/index.js`. `admin/menu/fixture.js` holds menu editor markup.

- `vitest.config.mjs` (repo root): jsdom, aliases `@admin` → `platforms/common/application`
  and `@frontend` → `assets/common/application`, coverage settings.
- `tests/js/setup.js`: the admin globals printed by the page templates
  (`GENESIS_PLATFORM`, `GENESIS_AJAX_URL`, ...) and the browser APIs jsdom lacks
  (2D canvas recording context, `matchMedia` with `window.__setMediaMatches()`,
  `scrollIntoView`, `elementFromPoint`).
- `tests/js/helpers.js`: `mockFetch()` (records URL, method, headers, body),
  `jsonResponse()`, `formBody()`, `flush()`, `installAnimate()` (Web Animations),
  `finishModalAnimations()`, `adminContainer()`.

The sources are plain ES modules and load as they are; no transform or dependency
inlining is needed. Every test file runs in its own jsdom window and module registry,
because most modules register delegated listeners on `<body>` when imported.

## Rules

- Only the network is mocked (`fetch` through `mockFetch`, `XMLHttpRequest` in the
  file-upload test) together with browser APIs jsdom does not implement. The module
  under test is never mocked; its real dependencies (dom-collection, modal, Bootstrap,
  Swiper, ...) run.
- Assert behaviour: DOM state, serialised data, request URLs/parameters, emitted events.
- A bug fix comes with a regression test that fails without the fix.
- After changing anything in `platforms/common/application`, rebuild and resync:
  `npx gulp js`, copy `platforms/common/js/main.js` (and `main.js.map`) to
  `platforms/phpbb/genesis/admin/common/js/`, then `node bin/audit-javascript.mjs`.

## jsdom notes

- jsdom reports CSS animation support, so `ui/modal.js` waits for `animationend`
  before removing a closed dialog: call `finishModalAnimations()`.
- There is no layout: tests that depend on geometry (drag and drop, colorpicker,
  reorderable lists, Swiper) stub `getBoundingClientRect`/`clientWidth` on the elements
  involved. Auto-scroll and touch branches of the drag code are not covered.
- jsdom logs "Not implemented: scrollBy / navigation to another Document" for code that
  scrolls or follows a link; these messages are expected.
- `dom()` (`utils/dom-collection.js`) returns a new wrapper on every call, unlike the
  prime/elements library it replaced. Comparing two wrappers (`a === b`) is always false
  and state stored on a wrapper is lost: compare `a[0] === b[0]` and keep state on the node.
  Several bugs found by this suite had this cause.

## Coverage

`npm run test:js:coverage`, 94 test files, 1391 tests (lines / branches):

| Area | Lines | Branches |
| --- | --- | --- |
| admin `utils/` | 99.9% | 93.9% |
| admin `ui/` (modal, toastr, popover, tooltips, selectize, drag & drop, ...) | 99.2% | 96.9% |
| admin `lm/` (layout manager, builder, blocks, history, row picker) | 99.5% | 93.5% |
| admin `particles/` (colorpicker, fonts, filepicker, icons, collections, keyvalue, ...) | 98.0% | 94.3% |
| admin `fields/` (show_when, submit, reset, multicheckbox) | 99.6% | 91.5% |
| admin `menu/` | 99.9% | 94.2% |
| admin `main.js` | 98.2% | 89.8% |
| admin `assignments/`, `configurations/`, `positions/`, `pagesettings/`, `changelog/`, `styles/` | 99.5-100% | 78-96% |
| frontend (`main`, `menu`, `offcanvas`, `totop`, `swiper`) | 96.4% | 89.9% |
| **Total** | **99.1%** | **94.1%** |

Most of the remaining branches are defensive fallbacks the markup never triggers,
IE/legacy paths, and layout-dependent drag code (see the jsdom notes above).
