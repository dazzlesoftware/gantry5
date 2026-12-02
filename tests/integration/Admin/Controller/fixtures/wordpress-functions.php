<?php

declare(strict_types=1);

/**
 * The WordPress functions and globals that the WordPress Exporter, Importer and Widgets classes
 * use, for WordpressImportExportTest (in its own PHP process: they would change the other tests).
 * Options are kept in $GLOBALS['wp_test_options']; current_user_can() answers
 * $GLOBALS['wp_test_admin'].
 */

defined('ABSPATH') || define('ABSPATH', dirname(__DIR__, 4) . '/');

$GLOBALS['wp_test_options'] = [];
$GLOBALS['wp_test_admin'] = true;
$GLOBALS['wp_test_referer_checks'] = [];

function get_option(string $option, mixed $default = false): mixed
{
    return $GLOBALS['wp_test_options'][$option] ?? $default;
}

function update_option(string $option, mixed $value): bool
{
    $GLOBALS['wp_test_options'][$option] = $value;

    return true;
}

function current_user_can(string $capability): bool
{
    return $capability === 'manage_options' && $GLOBALS['wp_test_admin'];
}

function check_admin_referer(string $action): int
{
    $GLOBALS['wp_test_referer_checks'][] = $action;

    return 1;
}

function get_bloginfo(string $show): string
{
    return $show === 'version' ? '6.8' : '';
}

function wp_get_nav_menu_object(string $menu): object|false
{
    return $menu === 'mainmenu' ? (object) ['name' => 'Main Menu'] : false;
}
