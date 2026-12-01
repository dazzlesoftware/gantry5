#!/bin/sh
# Provisions the WordPress E2E site (runs in the one-off "wpcli" container, as uid 33 / www-data).
# Installs WordPress, the Genesis plugin + the Argon theme from the built packages in /packages and
# creates deterministic test content. TEST ENVIRONMENT ONLY.
set -eu

SUFFIX="${GENESIS_BUILD_SUFFIX:-develop}"
THEME="${GENESIS_E2E_THEME:-argon}"
URL="${WP_E2E_URL:-http://127.0.0.1:18082}"
MARKER=/var/www/html/.e2e-provisioned
log() { printf '[wordpress] %s\n' "$*"; }
wp() { command wp --path=/var/www/html "$@"; }

if [ -f "$MARKER" ]; then
  log "already provisioned ($(cat "$MARKER"))"
  exit 0
fi

pkg="/packages/wordpress-pkg_genesis_${SUFFIX}.zip"
tpl="/packages/wordpress-tpl_${THEME}_${SUFFIX}.zip"
[ -f "$pkg" ] || { echo "Missing $pkg (run the package build first)" >&2; exit 1; }
[ -f "$tpl" ] || { echo "Missing $tpl" >&2; exit 1; }

log "installing WordPress core"
wp core install --url="$URL" --title='Genesis E2E WordPress' \
  --admin_user=e2eadmin --admin_password='Genesis-E2E-Test-2026' --admin_email=e2eadmin@example.test --skip-email

wp option update timezone_string 'UTC'
wp option update blogdescription 'Genesis end-to-end test site'
wp option update permalink_structure '/%postname%/'
wp rewrite flush --hard
# Remove the bundled sample content and plugins so the content is fully deterministic.
wp post delete $(wp post list --post_type=post,page --format=ids) --force >/dev/null
wp comment delete $(wp comment list --format=ids) --force >/dev/null 2>&1 || true
wp plugin delete akismet hello >/dev/null 2>&1 || true

log "installing $(basename "$pkg")"
wp plugin install "$pkg" --activate
log "installing $(basename "$tpl")"
wp theme install "$tpl" --activate
wp theme list --fields=name,status

DATE='2026-01-01 10:00:00'
page() { wp post create --post_type=page --post_status=publish --post_date="$DATE" --post_title="$1" --post_name="$2" --post_content="<p>$3</p>" --porcelain; }
post() { wp post create --post_type=post --post_status=publish --post_date="$DATE" --post_title="$1" --post_name="$2" --post_content="<p>$3</p>" --porcelain; }
home=$(page 'Home' 'home' 'Deterministic home page for the Genesis end-to-end tests.')
about=$(page 'About' 'about' 'Deterministic about page for the Genesis end-to-end tests.')
p1=$(post 'Genesis Test Post One' 'genesis-test-post-one' 'Deterministic content for the Genesis end-to-end tests. First post.')
p2=$(post 'Genesis Test Post Two' 'genesis-test-post-two' 'Deterministic content for the Genesis end-to-end tests. Second post.')
p3=$(post 'Genesis Test Post Three' 'genesis-test-post-three' 'Deterministic content for the Genesis end-to-end tests. Third post.')
blog=$(page 'Blog' 'blog' '')
wp option update show_on_front page
wp option update page_on_front "$home"
wp option update page_for_posts "$blog"

log "creating main menu"
wp menu create 'Main Menu' >/dev/null
wp menu item add-post main-menu "$home" --title='Home' >/dev/null
wp menu item add-post main-menu "$about" --title='About' >/dev/null
wp menu item add-post main-menu "$blog" --title='Blog' >/dev/null
wp menu item add-post main-menu "$p1" --title='Post One' >/dev/null
# Assign the menu to every location the theme registers (if any).
for location in $(wp menu location list --format=ids 2>/dev/null || true); do
  wp menu location assign main-menu "$location" || true
done

echo "home=${home} about=${about} posts=${p1},${p2},${p3}" > "$MARKER"
log "done"
