<?php

declare(strict_types=1);

/**
 * Integration test bootstrap: runs the real Genesis classes with the real
 * libraries (Toolbox, Twig, Pimple, Symfony YAML, ...), unlike tests/php83,
 * which mostly inspects source files.
 *
 * The libraries are installed per platform by `composer build-dev`
 * (bin/composer-install). Any platform's vendor folder works: the shared
 * libraries are the same.
 */

define('GENESIS_ROOT', dirname(__DIR__, 2));
define('GENESIS_TESTS', __DIR__);
define('GENESIS_DEBUGGER', false);
define('GENESIS_PLATFORM', 'test');
// Defined by the loader on real platforms.
define('GENESIS_VERSION', trim((string) file_get_contents(GENESIS_ROOT . '/VERSION')) ?: 'dev');
define('GENESIS_VERSION_DATE', date('Y-m-d'));

// Shared classes start with a direct-access guard that exits unless a CMS
// constant exists. Defining one is safe: shared code may not branch on CMS
// constants (tests/php83/PlatformIsolationTest).
define('IN_PHPBB', true);

$vendor = null;
foreach (['joomla/lib_genesis', 'wordpress/genesis', 'grav/genesis', 'phpbb/genesis'] as $package) {
    $autoload = GENESIS_ROOT . "/platforms/{$package}/vendor/autoload.php";
    if (is_file($autoload)) {
        $vendor = $autoload;
        break;
    }
}

if ($vendor === null) {
    fwrite(STDERR, "Integration tests need the Genesis libraries: run `composer build-dev` (or bin/composer-install) first.\n");
    exit(1);
}

$composer = require $vendor;

// Genesis\Loader normally detects the CMS; give it the already loaded libraries.
require_once GENESIS_ROOT . '/src/Loader.php';
(new \ReflectionProperty(\Genesis\Loader::class, 'loader'))->setValue(null, $composer);

// The vendor autoloaders map Genesis\ to their own (git-ignored) copy of src/.
// Load the repository sources first, so the code under edit is what runs.
spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'Genesis\\')) {
        return;
    }

    $file = GENESIS_ROOT . '/src/classes/' . str_replace('\\', '/', $class) . '.php';
    if (is_file($file)) {
        require $file;
    }
}, true, true);

// Test support: the test platform (Genesis\Framework\Platform) and test classes.
require GENESIS_TESTS . '/Support/Platform.php';
require GENESIS_TESTS . '/Support/Document.php';
require GENESIS_TESTS . '/Support/Menu.php';
require GENESIS_TESTS . '/Support/Page.php';
spl_autoload_register(static function (string $class): void {
    $prefix = 'Genesis\\Tests\\Integration\\';
    if (str_starts_with($class, $prefix)) {
        $file = GENESIS_TESTS . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
