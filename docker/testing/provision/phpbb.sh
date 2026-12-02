#!/usr/bin/env bash
# Provisions the phpBB E2E board (runs inside the "phpbb" container, as root).
# Copies phpBB into the fresh web root, installs it with the CLI installer (install/phpbbcli.php), installs the
# Genesis extension and the Argon style from the built packages in /packages, enables the extension, installs
# the style and makes it the board's (forced) default, and makes the content and dates deterministic.
# TEST ONLY.
set -euo pipefail

SUFFIX="${GENESIS_BUILD_SUFFIX:-develop}"
THEME="${GENESIS_E2E_THEME:-argon}"
WEB=/var/www/html
MARKER="$WEB/.e2e-provisioned"
ADMIN_USER=e2eadmin
ADMIN_PASS=Genesis-E2E-Test-2026
# 2026-01-01 10:00:00 UTC: every date shown on the board.
FIXED_TIME=1767261600
log() { printf '[phpbb] %s\n' "$*"; }
AS_WWW() { runuser -u www-data -- "$@"; }
CLI() { AS_WWW php "$WEB/bin/phpbbcli.php" --no-interaction "$@"; }
SQL() { php /provision/phpbb-sql.php "$@"; }

if [[ -f $MARKER ]]; then
  log "already provisioned ($(cat "$MARKER"))"
  exit 0
fi

ext="/packages/phpbb-ext_dazzlesoftware_genesis_${SUFFIX}.zip"
style="/packages/phpbb-style_${THEME}_${SUFFIX}.zip"
[[ -f $ext ]] || { echo "Missing $ext (run the package build first)" >&2; exit 1; }
[[ -f $style ]] || { echo "Missing $style" >&2; exit 1; }

if [[ ! -f $WEB/index.php ]]; then
  log "copying phpBB $(grep -oE "PHPBB_VERSION', '[^']+" /usr/src/phpbb/includes/constants.php | grep -oE "[0-9][^']*$") into the web root"
  cp -a /usr/src/phpbb/. "$WEB/"
  chown -R www-data:www-data "$WEB"
fi

if ! grep -q PHPBB_INSTALLED "$WEB/config.php" 2>/dev/null; then
  log "installing phpBB (install/phpbbcli.php)"
  cat > /tmp/phpbb-install.yml <<YAML
installer:
    admin:
        name: ${ADMIN_USER}
        password: ${ADMIN_PASS}
        email: e2eadmin@example.test
    board:
        lang: en
        name: Genesis E2E phpBB
        description: Genesis end-to-end test board
    database:
        dbms: mysqli
        dbhost: phpbb-db
        dbport: ~
        dbuser: e2e
        dbpasswd: e2e-test-only
        dbname: phpbb
        table_prefix: e2e_
    email:
        enabled: false
        smtp_delivery: ~
        smtp_host: ~
        smtp_port: ~
        smtp_auth: ~
        smtp_user: ~
        smtp_pass: ~
    server:
        cookie_secure: false
        server_protocol: http://
        force_server_vars: false
        server_name: 127.0.0.1
        server_port: 80
        script_path: /
    extensions: []
YAML
  chown www-data /tmp/phpbb-install.yml
  AS_WWW php "$WEB/install/phpbbcli.php" install /tmp/phpbb-install.yml
  rm -f /tmp/phpbb-install.yml
fi
# phpBB refuses to show the board while install/ exists.
rm -rf "$WEB/install"

log "installing $(basename "$ext") and $(basename "$style")"
rm -rf "$WEB/ext/dazzlesoftware/genesis" "$WEB/styles/${THEME}"
mkdir -p "$WEB/ext"
unzip -q -o "$ext" -d "$WEB/ext/"
unzip -q -o "$style" -d "$WEB/styles/"
[[ -f $WEB/ext/dazzlesoftware/genesis/composer.json ]] || { echo "The extension package has no dazzlesoftware/genesis/composer.json" >&2; exit 1; }
[[ -f $WEB/styles/${THEME}/style.cfg ]] || { echo "The style package has no ${THEME}/style.cfg" >&2; exit 1; }
chown -R www-data:www-data "$WEB"

log "enabling the Genesis extension"
CLI extension:enable dazzlesoftware/genesis
CLI extension:show | grep -q 'dazzlesoftware/genesis' || { echo "The Genesis extension is not listed" >&2; exit 1; }

# phpBB has no CLI command to install a style: insert the row acp_styles::install_style() writes.
style_id=$(SQL "SELECT style_id FROM phpbb_styles WHERE style_path='${THEME}'" --scalar)
if [[ -z $style_id ]]; then
  copyright=$(grep -E '^copyright *=' "$WEB/styles/${THEME}/style.cfg" | sed -E 's/^copyright *= *//' | tr -d "'\r")
  SQL "INSERT INTO phpbb_styles (style_name, style_copyright, style_active, style_path, bbcode_bitfield, style_parent_id, style_parent_tree) VALUES ('${THEME}', '${copyright}', 1, '${THEME}', 'kNg=', 0, '')"
  style_id=$(SQL "SELECT style_id FROM phpbb_styles WHERE style_path='${THEME}'" --scalar)
fi
log "style ${THEME} = #${style_id}; making it the default style for everyone"
CLI config:set default_style "$style_id"
# A user's own style setting wins over the board default unless it is overridden.
CLI config:set override_user_style 1
SQL "UPDATE phpbb_users SET user_style=${style_id}"

log "test board configuration"
# Fixed cookie name: the tests read the session id from it (the ACP needs it in every URL).
CLI config:set cookie_name phpbb3_e2e
CLI config:set cookie_domain ''
# The tests log in (and fail to log in, on purpose) many times: no CAPTCHA after failed attempts.
CLI config:set max_login_attempts 0
CLI config:set ip_login_limit_max 0
# Who is online and the birthday list change with every test (guests, record dates): not displayed.
CLI config:set load_online 0
CLI config:set load_birthdays 0
CLI config:set board_timezone UTC
CLI config:set board_startdate "$FIXED_TIME"
CLI config:set record_online_date "$FIXED_TIME"
CLI config:set record_online_users 1

log "deterministic content"
SQL "UPDATE phpbb_forums SET forum_name='Genesis Test Category' WHERE forum_type=0"
SQL "UPDATE phpbb_forums SET forum_name='Genesis Test Forum', forum_desc='Deterministic forum for the Genesis end-to-end tests.', forum_last_post_subject='Genesis Test Topic', forum_last_post_time=${FIXED_TIME} WHERE forum_type=1"
SQL "UPDATE phpbb_topics SET topic_title='Genesis Test Topic', topic_time=${FIXED_TIME}, topic_last_post_time=${FIXED_TIME}, topic_last_view_time=${FIXED_TIME}, topic_last_post_subject='Genesis Test Topic', topic_views=1"
SQL "UPDATE phpbb_posts SET post_subject='Genesis Test Topic', post_time=${FIXED_TIME}, post_text='<t>Deterministic content for the Genesis end-to-end tests. First post.</t>', bbcode_uid='', bbcode_bitfield='', post_checksum=MD5('Deterministic content for the Genesis end-to-end tests. First post.')"
SQL "UPDATE phpbb_users SET user_regdate=${FIXED_TIME}, user_lastvisit=${FIXED_TIME}, user_lastmark=${FIXED_TIME}, user_last_active=${FIXED_TIME}, user_timezone='UTC'"

CLI cache:purge
echo "theme=${THEME} style_id=${style_id}" > "$MARKER"
chown www-data:www-data "$MARKER"
log "done"
