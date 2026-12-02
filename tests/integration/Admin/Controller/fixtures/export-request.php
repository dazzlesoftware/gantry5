<?php

declare(strict_types=1);

/**
 * One administration request to the Export page (Html\Export), in its own PHP process: the
 * page streams the zip file to the output and ends the process (exit), like a download on a
 * CMS. Run by ExportControllerTest with the temporary site folder as the argument; the zip
 * file is written to the standard output.
 */

use Genesis\Admin\Controller\Html\Export;
use Genesis\Component\Config\Config;
use Genesis\Framework\Genesis;
use Genesis\Framework\Platform;
use Genesis\Tests\Integration\Support\AdminRequest;
use Genesis\Tests\Integration\Support\TestTheme;

require dirname(__DIR__, 3) . '/bootstrap.php';

$site = $argv[1] ?? '';
if (!is_dir($site)) {
    fwrite(STDERR, "Usage: php export-request.php <site folder>\n");
    exit(2);
}

Platform::$site = $site;
$genesis = Genesis::restart();
$genesis['global'] = static fn () => new Config(['debug' => true, 'production' => false, 'compile_yaml' => true, 'compile_twig' => true]);
$genesis['streams']->register();

$genesis['theme.name'] = 'test';
$genesis['theme.path'] = $site . '/theme';
$genesis['theme'] = new TestTheme($site . '/theme', 'test');
$genesis['configuration'] = 'default';
$genesis['request'] = new AdminRequest('GET');

(new Export($genesis))->execute('GET', [], ['ajax' => false, 'location' => 'export', 'format' => 'html']);

// Not reached: the page ends the process after sending the file.
fwrite(STDERR, "The Export page returned.\n");
exit(3);
