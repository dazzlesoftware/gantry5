<?php

/**
 * PHPStan bootstrap: the integration test platform (libraries, constants, test platform
 * classes), plus the constants the CMS platforms define at runtime.
 */
require dirname(__DIR__) . '/integration/bootstrap.php';

defined('GENESIS_DEBUG') || define('GENESIS_DEBUG', false);
defined('GENESIS_ADMIN_PATH') || define('GENESIS_ADMIN_PATH', dirname(__DIR__, 2) . '/platforms/common');
