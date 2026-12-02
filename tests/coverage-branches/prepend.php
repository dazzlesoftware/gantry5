<?php

declare(strict_types=1);

// Branch-coverage collector (see README.md), loaded with -d auto_prepend_file:
// one raw Xdebug dump (branch + path data) per PHP process.
// COV_INCLUDE: ';'-separated paths relative to the repository root (default src/classes).
$covRoot = str_replace('/', '\\', dirname(__DIR__, 2));
$covInclude = getenv('COV_INCLUDE') ?: 'src/classes';
$covOut = getenv('COV_OUT') ?: dirname(__DIR__, 2) . '/tests/.sites/coverage-branches/raw';
@mkdir($covOut, 0777, true);
$covPrefixes = [];
foreach (explode(';', $covInclude) as $rel) {
    // Xdebug compares against the normalised (backslash) file name on Windows.
    $covPrefixes[] = $covRoot . '\\' . trim(str_replace('/', '\\', $rel), '\\');
}
xdebug_set_filter(XDEBUG_FILTER_CODE_COVERAGE, XDEBUG_PATH_INCLUDE, $covPrefixes);
xdebug_start_code_coverage(XDEBUG_CC_UNUSED | XDEBUG_CC_DEAD_CODE | XDEBUG_CC_BRANCH_CHECK);
register_shutdown_function(static function () use ($covOut): void {
    $data = array_filter(
        xdebug_get_code_coverage(),
        static fn (string $f): bool => str_contains(str_replace('\\', '/', $f), '/src/classes/'),
        ARRAY_FILTER_USE_KEY
    );
    xdebug_stop_code_coverage();
    file_put_contents($covOut . '/' . getmypid() . '-' . uniqid() . '.ser', serialize($data));
});
