<?php

declare(strict_types=1);

// Raw Xdebug branch data of one file no test loaded (merge.php zeroes the hits).
[, $file, $out] = $argv;
$root = dirname(__DIR__, 2);
define('GENESIS_ROOT', $root);
define('GENESIS_PLATFORM', 'test');
define('IN_PHPBB', true);
define('GENESIS_DEBUGGER', false);
define('GENESIS_VERSION', 'dev');
require $root . '/platforms/joomla/lib_genesis/vendor/autoload.php';
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'Genesis\\')) {
        $f = $root . '/src/classes/' . str_replace('\\', '/', $class) . '.php';
        if (is_file($f)) {
            require $f;
        }
    }
}, true, true);
xdebug_set_filter(XDEBUG_FILTER_CODE_COVERAGE, XDEBUG_PATH_INCLUDE, [$file]);
xdebug_start_code_coverage(XDEBUG_CC_UNUSED | XDEBUG_CC_DEAD_CODE | XDEBUG_CC_BRANCH_CHECK);
try {
    require_once $file;
} catch (\Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
}
$data = xdebug_get_code_coverage();
xdebug_stop_code_coverage();
file_put_contents($out, serialize($data));
