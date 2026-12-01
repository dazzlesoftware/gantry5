#!/usr/bin/env bash
# Runs the Genesis tests on PHP 8.3, 8.4 and 8.5 (tests/php83, tests/php84, tests/php85, tests/integration).
# Arguments go to bin/test, e.g.:  php-tests.sh --php=8.5   php-tests.sh --suite=php84   php-tests.sh --filter=Layout
source "$(dirname -- "${BASH_SOURCE[0]}")/_common.sh"
cd "$REPOSITORY_ROOT"
require_php83
exec php bin/test "$@"
