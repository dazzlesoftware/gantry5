#!/usr/bin/env bash
# Provisions the Joomla E2E site (runs inside the "joomla" container, as root).
# The CMS itself is installed by the image entrypoint (installation/joomla.php install, see compose.yaml).
# This script installs the Genesis package + the Argon template from the built packages in /packages,
# makes Argon the default site template and creates deterministic test content through the Joomla API.
set -euo pipefail

SUFFIX="${GENESIS_BUILD_SUFFIX:-develop}"
THEME="${GENESIS_E2E_THEME:-argon}"
WEB=/var/www/html
ADMIN_USER=e2eadmin
ADMIN_PASS=Genesis-E2E-Test-2026
MARKER="$WEB/.e2e-provisioned"
SQL() { php /provision/joomla-sql.php "$@"; }
CLI() { runuser -u www-data -- php "$WEB/cli/joomla.php" --no-interaction "$@"; }
log() { printf '[joomla] %s\n' "$*"; }

if [[ -f $MARKER ]]; then
  log "already provisioned ($(cat "$MARKER"))"
  exit 0
fi

pkg="/packages/joomla-pkg_genesis_${SUFFIX}.zip"
tpl="/packages/joomla-tpl_${THEME}_${SUFFIX}.zip"
[[ -f $pkg ]] || { echo "Missing $pkg (run the package build first)" >&2; exit 1; }
[[ -f $tpl ]] || { echo "Missing $tpl" >&2; exit 1; }

# Joomla extracts an archive next to the archive file (InstallerHelper::unpack), and /packages is read-only:
# install from copies in Joomla's tmp folder.
install_zip() {
  local copy="$WEB/tmp/$(basename "$1")"
  cp "$1" "$copy" && chown www-data:www-data "$copy"
  log "installing $(basename "$1")"
  CLI extension:install --path="$copy"
  rm -f "$copy"
}
install_zip "$pkg"
install_zip "$tpl"

style_id=$(SQL "SELECT id FROM #__template_styles WHERE client_id=0 AND template IN ('${THEME}','tpl_${THEME}') ORDER BY id LIMIT 1" --scalar)
[[ -n $style_id ]] || { echo "Template style for ${THEME} was not created" >&2; SQL "SELECT id, template, title FROM #__template_styles"; exit 1; }
log "template style ${THEME} = #${style_id}; making it the default site template"
SQL "UPDATE #__template_styles SET home='0' WHERE client_id=0"
SQL "UPDATE #__template_styles SET home='1', title='${THEME^} - Default' WHERE id=${style_id}"

# Deterministic site configuration: no SEF suffix, no gzip, errors shown in the log only.
CLI config:set sef=1 sef_rewrite=0 sef_suffix=0 gzip=0 error_reporting=maximum debug=0 caching=0 offset=UTC
# Article hit counters change with every visit of the tests: do not display them (screenshots).
SQL "UPDATE #__extensions SET params=JSON_SET(params, '\$.show_hits', '0') WHERE type='component' AND element='com_content'"

# Content through the Joomla Web Services API (Basic authentication enabled for the test site only).
SQL "UPDATE #__extensions SET enabled=1 WHERE type='plugin' AND folder='api-authentication' AND element='basic'"
API() { curl -fsS -u "${ADMIN_USER}:${ADMIN_PASS}" -H 'Accept: application/vnd.api+json' -H 'Content-Type: application/json' "$@"; }
article() { # title alias text
  API -X POST http://localhost/api/index.php/v1/content/articles --data @- <<JSON | php -r '$j=json_decode(stream_get_contents(STDIN), true); echo $j["data"]["id"] ?? $j["data"]["attributes"]["id"];'
{"title":"$1","alias":"$2","articletext":"<p>$3</p>","catid":2,"language":"*","state":1,"featured":1,
 "created":"2026-01-01 10:00:00","publish_up":"2026-01-01 10:00:00","created_by_alias":"E2E"}
JSON
}
a1=$(article 'Genesis Test Article One' 'genesis-test-article-one' 'Deterministic content for the Genesis end-to-end tests. First article.')
a2=$(article 'Genesis Test Article Two' 'genesis-test-article-two' 'Deterministic content for the Genesis end-to-end tests. Second article.')
a3=$(article 'Genesis Test Article Three' 'genesis-test-article-three' 'Deterministic content for the Genesis end-to-end tests. Third article.')
log "articles: $a1 $a2 $a3"
# Make article dates fully deterministic (the API may stamp modified/created itself).
SQL "UPDATE #__content SET created='2026-01-01 10:00:00', modified='2026-01-01 10:00:00', publish_up='2026-01-01 10:00:00', hits=0"

# Menu items through the Web Services API, without an alias: Joomla's Menu table copies the alias into
# the path before store() generates it, so these requests fail in core ("Field 'path' doesn't have a
# default value") unless the Genesis system plugin is active (plg_system_genesis onContentBeforeSave).
# Provisioning therefore checks that workaround on every run.
com_content=$(SQL "SELECT extension_id FROM #__extensions WHERE type='component' AND element='com_content'" --scalar)
menuitem() { # title expectedAlias articleId
  local alias
  alias=$(API -X POST http://localhost/api/index.php/v1/menus/site/items --data @- <<JSON | php -r '$j=json_decode(stream_get_contents(STDIN), true); echo $j["data"]["attributes"]["alias"] ?? "";'
{"title":"$1","menutype":"mainmenu","type":"component","component_id":${com_content},
 "link":"index.php?option=com_content&view=article&id=$3","request":{"id":"$3"},
 "parent_id":1,"published":1,"language":"*","access":1,"browserNav":0}
JSON
)
  [[ "$alias" == "$2" ]] || { log "menu item '$1': alias '$alias', expected '$2'"; exit 1; }
}
menuitem 'Article One' 'article-one' "$a1"
menuitem 'Article Two' 'article-two' "$a2"
menuitem 'Article Three' 'article-three' "$a3"
# The Home menu item uses the Argon style explicitly (menu item -> template assignment).
SQL "UPDATE #__menu SET template_style_id=${style_id} WHERE menutype='mainmenu' AND client_id=0"
log "menu items: $(SQL "SELECT GROUP_CONCAT(CONCAT(id,':',alias)) FROM #__menu WHERE menutype='mainmenu'" --scalar)"

# Theme-specific fixtures (e.g. joomla-theme-pulse.sh), while the API is still enabled.
if [[ -f /provision/joomla-theme-${THEME}.sh ]]; then
  # shellcheck source=/dev/null
  source "/provision/joomla-theme-${THEME}.sh"
fi

# Basic API auth is not needed any more.
SQL "UPDATE #__extensions SET enabled=0 WHERE type='plugin' AND folder='api-authentication' AND element='basic'"

# Statistics / update notification plugins would prompt or reach out to the network from the admin.
SQL "UPDATE #__extensions SET enabled=0 WHERE type='plugin' AND ((folder='system' AND element='stats') OR (folder='quickicon' AND element IN ('joomlaupdate','extensionupdate','overridecheck','eos','phpversioncheck')) OR (folder='system' AND element='guidedtours'))"
SQL "UPDATE #__modules SET published=0 WHERE client_id=1 AND module IN ('mod_guidedtours','mod_post_installation_messages')" || true
SQL "UPDATE #__postinstall_messages SET enabled=0" || true

chown -R www-data:www-data "$WEB"
echo "style=${style_id} articles=${a1},${a2},${a3}" > "$MARKER"
log "done"
