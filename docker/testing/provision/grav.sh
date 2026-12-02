#!/usr/bin/env bash
# Provisions a Grav E2E site (runs inside the "grav" or "grav2" container, as root).
# Copies Grav (1.7 + Admin, or 2.x + Admin2/API) into the fresh web root, installs the Genesis plugin and the
# Argon theme from the built packages in /packages, creates the admin test user and deterministic pages.
# TEST ONLY.
set -euo pipefail

SUFFIX="${GENESIS_BUILD_SUFFIX:-develop}"
THEME="${GENESIS_E2E_THEME:-argon}"
WEB=/var/www/html
MARKER="$WEB/.e2e-provisioned"
log() { printf '[grav] %s\n' "$*"; }
AS_WWW() { runuser -u www-data -- "$@"; }

if [[ -f $MARKER ]]; then
  log "already provisioned ($(cat "$MARKER"))"
  exit 0
fi

pkg="/packages/grav-pkg_genesis_${SUFFIX}.zip"
tpl="/packages/grav-tpl_${THEME}_${SUFFIX}.zip"
[[ -f $pkg ]] || { echo "Missing $pkg (run the package build first)" >&2; exit 1; }
[[ -f $tpl ]] || { echo "Missing $tpl" >&2; exit 1; }

if [[ ! -f $WEB/index.php ]]; then
  # defines.php quotes the version with ' (1.7) or " (2.x).
  log "copying Grav $(grep -oE "GRAV_VERSION['\"], *['\"][^'\"]*" /usr/src/grav/system/defines.php | grep -oE "[0-9][^'\"]*$") into the web root"
  cp -a /usr/src/grav/. "$WEB/"
fi

# Grav 2 ships Admin2 (and the API plugin it uses) instead of the classic Admin.
ADMIN2=0
[[ -d $WEB/user/plugins/admin2 ]] && ADMIN2=1

log "installing $(basename "$pkg") and $(basename "$tpl")"
rm -rf "$WEB/user/plugins/genesis" "$WEB/user/themes/${THEME}"
unzip -q -o "$pkg" -d "$WEB/user/plugins/"
unzip -q -o "$tpl" -d "$WEB/user/themes/"

mkdir -p "$WEB/user/config/plugins"
cat > "$WEB/user/config/system.yaml" <<'YAML'
absolute_urls: false
timezone: 'UTC'
param_sep: ':'
home:
  alias: '/home'
pages:
  theme: argon
  markdown:
    extra: false
  process:
    markdown: true
    twig: false
  dateformat:
    default: 'Y-m-d H:i'
cache:
  enabled: true
  check:
    method: file
  driver: auto
twig:
  cache: true
  debug: false
assets:
  css_pipeline: false
  js_pipeline: false
errors:
  display: 0
  log: true
debugger:
  enabled: false
gpm:
  releases: stable
session:
  enabled: true
  initialize: true
  timeout: 7200
  name: grav-e2e-site
YAML
sed -i "s/^  theme: argon$/  theme: ${THEME}/" "$WEB/user/config/system.yaml"

cat > "$WEB/user/config/site.yaml" <<'YAML'
title: 'Genesis E2E Grav'
default_lang: en
author:
  name: 'E2E Admin'
  email: 'e2eadmin@example.test'
metadata:
  description: 'Genesis end-to-end test site'
YAML

if [[ $ADMIN2 == 1 ]]; then
  # Admin2 at the same route as the classic Admin; the Genesis admin is then /admin/genesis on both.
  cat > "$WEB/user/config/plugins/admin2.yaml" <<'YAML'
enabled: true
route: '/admin'
YAML
else
# The admin must not reach out to getgrav.org from the browser (notifications, news feed, popularity).
cat > "$WEB/user/config/plugins/admin.yaml" <<'YAML'
enabled: true
route: '/admin'
popularity:
  enabled: false
dashboard:
  days_of_stats: 7
widgets:
  dashboard-maintenance: false
  dashboard-statistics: false
  dashboard-notifications: false
  dashboard-feed: false
  dashboard-pages: true
notifications:
  feed: false
  dashboard: false
  plugins: false
  themes: false
YAML
fi

log "creating deterministic pages"
rm -rf "$WEB/user/pages"/*
page() { # folder title body
  mkdir -p "$WEB/user/pages/$1"
  cat > "$WEB/user/pages/$1/default.md" <<MD
---
title: '$2'
date: '2026-01-01 10:00'
published: true
---

$3
MD
}
page 01.home 'Home' 'Deterministic home page for the Genesis end-to-end tests.'
page 02.about 'About' 'Deterministic about page for the Genesis end-to-end tests.'
page 03.genesis-test-page-one 'Genesis Test Page One' 'Deterministic content for the Genesis end-to-end tests. First page.'
page 04.genesis-test-page-two 'Genesis Test Page Two' 'Deterministic content for the Genesis end-to-end tests. Second page.'

chown -R www-data:www-data "$WEB"

log "creating the admin test user"
rm -f "$WEB/user/accounts/e2eadmin.yaml"
admin_type=()
# Grav 2: Admin2 permissions (api.login, api.super) only, so the Genesis admin is tested with them alone.
[[ $ADMIN2 == 1 ]] && admin_type=(--admin-type api)
AS_WWW php "$WEB/bin/plugin" login new-user -u e2eadmin -p 'Genesis-E2E-Test-2026' -e e2eadmin@example.test -P b "${admin_type[@]}" -N 'E2E Admin' -t 'Test Admin' -l en

AS_WWW php "$WEB/bin/grav" clearcache >/dev/null
echo "theme=${THEME}" > "$MARKER"
chown www-data:www-data "$MARKER"
log "done"
