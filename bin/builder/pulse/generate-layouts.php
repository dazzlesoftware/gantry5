<?php

declare(strict_types=1);

/**
 * Generates the Pulse layout presets: themes/pulse/common/layouts/*.yaml, and the home preset of
 * WordPress, Grav and phpBB (themes/pulse/<platform>/layouts/home.yaml).
 *
 *   php bin/builder/pulse/generate-layouts.php
 *
 * Production presets (default, sidebars, centered, dashboard, focused, authentication, error,
 * offline, body only) carry no placeholder content. The demonstration presets (demo_*) come from
 * demo-layouts.php: static fixtures only (manual particle items and themes/pulse/common/images/demo).
 * Edit this script rather than the YAML files, then run it and commit both.
 *
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use Symfony\Component\Yaml\Yaml;

$out = dirname(__DIR__, 3) . '/themes/pulse/common/layouts';
$img = 'genesis-theme://images/demo/';
// Production presets carry no placeholder links; demo-layouts.php switches this on.
$GLOBALS['PULSE_DEMO'] = false;

// ---------------------------------------------------------------- shared pieces
function header_row(bool $minimal = false): array
{
    if ($minimal) {
        return [[ 'logo-1101 3', 'spacer-1102 7', 'appearance-1103 2' ]];
    }
    return [[
        'sidebartoggle-1001 1',
        'logo-1002 2',
        'searchbar-1003 4',
        'actionbuttons-1004 1',
        'notifications-1005 1',
        'appearance-1006 1',
        'accountmenu-1007 2',
    ]];
}

function header_content(bool $minimal = false): array
{
    if ($minimal) {
        return [
            'logo-1101' => ['title' => 'Logo', 'block' => ['class' => 'pulse-block-logo']],
            'spacer-1102' => ['title' => 'Spacer', 'block' => ['variations' => 'pulse-grow']],
            'appearance-1103' => ['title' => 'Appearance Switcher'],
        ];
    }
    return [
        'sidebartoggle-1001' => ['title' => 'Sidebar Toggle'],
        'logo-1002' => ['title' => 'Logo', 'block' => ['class' => 'pulse-block-logo']],
        'searchbar-1003' => ['title' => 'Search Bar', 'block' => ['variations' => 'pulse-grow']],
        'actionbuttons-1004' => ['title' => 'Action Buttons', 'block' => ['variations' => 'pulse-push-end'], 'attributes' => ['items' => !$GLOBALS['PULSE_DEMO'] ? [] : [
            ['text' => 'Create', 'link' => '#', 'icon' => 'fa-solid fa-plus', 'style' => 'secondary', 'icononly' => '0', 'hidemobile' => '1', 'visibility' => 'registered', 'target' => '_self'],
        ]]],
        'notifications-1005' => ['title' => 'Notifications'],
        'appearance-1006' => ['title' => 'Appearance Switcher'],
        'accountmenu-1007' => ['title' => 'Account Menu'],
    ];
}

function main_rows(array $extraTop = [], array $extraBottom = []): array
{
    return array_merge(
        [['position-position-2001']],
        $extraTop,
        [['system-messages-2002']],
        [['system-content-2003']],
        $extraBottom,
        [['position-position-2004']]
    );
}

function main_content(): array
{
    return [
        'position-position-2001' => ['title' => 'Content Header', 'attributes' => ['key' => 'content-header']],
        'position-position-2004' => ['title' => 'Content Footer', 'attributes' => ['key' => 'content-footer']],
    ];
}

function nav_rows(): array
{
    return $GLOBALS['PULSE_DEMO']
        ? [['sidebarnav-3001'], ['sidebarnav-3002'], ['position-position-3003']]
        : [['sidebarnav-3001'], ['position-position-3003']];
}

function nav_content(): array
{
    $nav = [
        'sidebarnav-3001' => ['title' => 'Main Navigation', 'attributes' => ['source' => 'menu', 'menu' => '', 'label' => 'Main', 'defaulticon' => 'fa-solid fa-circle']],
        'sidebarnav-3002' => ['title' => 'Explore', 'attributes' => ['source' => 'manual', 'title' => 'Explore', 'separator' => '1', 'items' => [
            ['text' => 'Trending', 'link' => '#', 'icon' => 'fa-solid fa-fire'],
            ['text' => 'Live now', 'link' => '#', 'icon' => 'fa-solid fa-tower-broadcast'],
            ['text' => 'Music', 'link' => '#', 'icon' => 'fa-solid fa-music'],
            ['text' => 'Gaming', 'link' => '#', 'icon' => 'fa-solid fa-gamepad'],
        ]]],
        'position-position-3003' => ['title' => 'Sidebar Modules', 'attributes' => ['key' => 'navsidebar']],
    ];
    if (!$GLOBALS['PULSE_DEMO']) {
        unset($nav['sidebarnav-3002']);
    }
    return $nav;
}

function footer_rows(): array
{
    return [['footerlinks-4001']];
}

function footer_content(): array
{
    return [
        'footerlinks-4001' => ['title' => 'Footer Links', 'attributes' => ['items' => !$GLOBALS['PULSE_DEMO'] ? [] : [
            ['text' => 'About', 'link' => '#', 'target' => '_self'],
            ['text' => 'Terms', 'link' => '#', 'target' => '_self'],
            ['text' => 'Privacy', 'link' => '#', 'target' => '_self'],
            ['text' => 'Help', 'link' => '#', 'target' => '_self'],
        ], 'note' => '© {year}']],
    ];
}

function overlay_rows(): array
{
    return [['position-position-5001']];
}

function overlay_content(): array
{
    return ['position-position-5001' => ['title' => 'Overlay (modals)', 'attributes' => ['key' => 'overlay']]];
}

/**
 * @param array $o name, title(image), header(min), nav(none|rail|overlay), right(bool), mainClass, containerClass,
 *                 mainRows, content(extra), footer(bool)
 */
function layout(array $o): array
{
    $nav = $o['nav'] ?? 'rail';
    $right = $o['right'] ?? false;
    $minimal = $o['minimal'] ?? false;

    $containerBlocks = [];
    if ($nav !== 'none') {
        $containerBlocks[] = ['navsidebar 2' => nav_rows()];
    }
    $containerBlocks[] = ['mainbar ' . ($right ? ($nav !== 'none' ? 7 : 9) : ($nav !== 'none' ? 10 : 12)) => $o['mainRows'] ?? main_rows()];
    if ($right) {
        $containerBlocks[] = ['sidebar 3' => $o['rightRows'] ?? [['position-position-6001']]];
    }

    $layout = [
        '/header/' => header_row($minimal),
        '/container-main/' => [$containerBlocks],
        '/footer/' => ($o['footer'] ?? true) ? footer_rows() : [],
        '/overlay/' => overlay_rows(),
    ];
    if (!$layout['/footer/']) {
        $layout['/footer/'] = new ArrayObject();
    }

    $structure = [
        'header' => ['type' => 'section', 'subtype' => 'header', 'attributes' => ['boxed' => '3', 'class' => 'pulse-header']],
        'navsidebar' => ['type' => 'section', 'subtype' => 'aside', 'attributes' => ['class' => trim('pulse-sidebar ' . ($nav === 'overlay' ? 'pulse-sidebar-overlay' : '')), 'variations' => ''], 'block' => ['class' => 'pulse-col-navsidebar']],
        'mainbar' => ['type' => 'section', 'subtype' => 'main', 'attributes' => ['class' => trim('pulse-main ' . ($o['mainClass'] ?? ''))], 'block' => ['class' => 'pulse-col-main']],
        'sidebar' => ['type' => 'section', 'subtype' => 'aside', 'attributes' => ['class' => 'pulse-rightbar'], 'block' => ['class' => 'pulse-col-rightbar']],
        'container-main' => ['attributes' => ['boxed' => '3', 'class' => trim('pulse-shell ' . ($o['containerClass'] ?? ''))]],
        'footer' => ['type' => 'section', 'subtype' => 'footer', 'attributes' => ['boxed' => '3', 'class' => 'pulse-footer']],
        'overlay' => ['type' => 'section', 'attributes' => ['boxed' => '3', 'class' => 'pulse-overlay-region']],
    ];
    if ($nav === 'none') {
        unset($structure['navsidebar']);
    }
    if (!$right) {
        unset($structure['sidebar']);
    }

    $content = array_merge(
        header_content($minimal),
        $nav !== 'none' ? nav_content() : [],
        main_content(),
        $right ? ['position-position-6001' => ['title' => 'Right Sidebar', 'attributes' => ['key' => 'sidebar']]] : [],
        footer_content(),
        overlay_content(),
        $o['content'] ?? []
    );

    return [
        'version' => 3,
        'preset' => [
            'image' => 'genesis-admin://images/layouts/' . ($o['image'] ?? 'default') . '.png',
            'name' => $o['name'],
            'timestamp' => 1767225600,
        ],
        'layout' => $layout,
        'structure' => $structure,
        'content' => $content,
    ];
}

$layouts = [];

// ------------------------------------------------------------- base presets
$layouts['default'] = layout(['name' => 'default']);
$layouts['full_width'] = layout(['name' => 'full_width', 'nav' => 'overlay', 'image' => 'body-only']);
$layouts['left_sidebar'] = layout(['name' => 'left_sidebar', 'image' => 'left-sidebar']);
$layouts['right_sidebar'] = layout(['name' => 'right_sidebar', 'nav' => 'overlay', 'right' => true, 'image' => 'right-sidebar']);
$layouts['both_sidebars'] = layout(['name' => 'both_sidebars', 'right' => true, 'image' => 'two-sidebars']);
$layouts['centered'] = layout(['name' => 'centered', 'nav' => 'overlay', 'mainClass' => 'pulse-centered', 'image' => 'body-only']);
$layouts['dashboard'] = layout(['name' => 'dashboard', 'right' => true, 'containerClass' => 'pulse-dashboard', 'mainClass' => 'pulse-dense', 'image' => 'two-sidebars']);
$layouts['focused'] = layout(['name' => 'focused', 'nav' => 'overlay', 'containerClass' => 'pulse-focused', 'footer' => false, 'image' => 'body-only']);

// Home: a streaming-site front page fed by Joomla articles (featured hero with "up next", latest
// grid, most viewed carousel). Without the joomla.articles source (other platforms) the particles
// fall back to their manual items, which are empty here, and render nothing.
$home = layout(['name' => 'home', 'image' => 'default', 'mainRows' => [
    ['position-position-2001'],
    ['mediafeatured-8001'],
    ['mediagrid-8002'],
    ['mediacarousel-8003'],
    ['system-messages-2002'],
    ['system-content-2003'],
    ['position-position-2004'],
]]);
$articles = static fn (array $query): array => $query + ['source' => 'joomla.articles', 'orderby' => 'published', 'ordering' => 'DESC'];
$home['content'] += [
    'mediafeatured-8001' => ['title' => 'Featured', 'attributes' => ['eyebrow' => 'Featured', 'primarytext' => 'Watch now', 'primaryicon' => 'fa-solid fa-play', 'upnext' => 3, 'upnexttitle' => 'Up next',
        'content' => $articles(['featured' => 'only', 'limit' => 4]), 'items' => []]],
    'mediagrid-8002' => ['title' => 'Latest', 'attributes' => ['title' => 'Latest', 'titleicon' => 'fa-solid fa-clock-rotate-left', 'maxcolumns' => 4, 'rows' => 2,
        'content' => $articles(['featured' => 'exclude', 'limit' => 12]), 'items' => []]],
    'mediacarousel-8003' => ['title' => 'Most viewed', 'attributes' => ['title' => 'Most viewed', 'titleicon' => 'fa-solid fa-fire', 'minwidth' => '17rem',
        'content' => $articles(['orderby' => 'hits', 'limit' => 10]), 'items' => []]],
];
$layouts['home'] = $home;

// Home of the other platforms (themes/pulse/<platform>/layouts/home.yaml, which replaces the common
// preset there). WordPress: posts (sticky posts are the featured ones), most discussed by comments.
// Grav and phpBB have no content source: their home is the page (Grav) or the board index (phpBB)
// in the shell, with the module positions around it.
$platformLayouts = [];
$posts = static fn (array $query): array => $query + ['source' => 'wordpress.post', 'orderby' => 'published', 'ordering' => 'DESC'];
$wordpressHome = $home;
$wordpressHome['content']['mediafeatured-8001']['attributes']['content'] = $posts(['featured' => 'only', 'limit' => 4]);
$wordpressHome['content']['mediagrid-8002']['attributes']['content'] = $posts(['featured' => 'exclude', 'limit' => 12]);
$wordpressHome['content']['mediacarousel-8003'] = ['title' => 'Most discussed', 'attributes' => ['title' => 'Most discussed', 'titleicon' => 'fa-solid fa-comments', 'minwidth' => '17rem',
    'content' => $posts(['orderby' => 'comments', 'limit' => 10]), 'items' => []]];
$platformLayouts['wordpress']['home'] = $wordpressHome;

$pageHome = layout(['name' => 'home', 'image' => 'default']);
$platformLayouts['grav']['home'] = $pageHome;
$platformLayouts['phpbb']['home'] = $pageHome;

// Authentication: minimal header, a centred card, no sidebar.
$auth = layout(['name' => 'authentication', 'nav' => 'none', 'minimal' => true, 'mainClass' => 'pulse-auth', 'image' => 'body-only',
    'mainRows' => [['system-messages-2002'], ['system-content-2003']]]);
unset($auth['content']['position-position-2001'], $auth['content']['position-position-2004']);
$layouts['authentication'] = $auth;

// ------------------------------------------------------------- error / offline / body only
$err = layout(['name' => '_error', 'nav' => 'none', 'minimal' => true, 'mainClass' => 'pulse-centered pulse-error',
    'mainRows' => [['system-content-2003']]]);
unset($err['content']['position-position-2001'], $err['content']['position-position-2004'], $err['layout']['/overlay/'], $err['structure']['overlay'], $err['content']['position-position-5001']);
$layouts['_error'] = $err;

$off = layout(['name' => '_offline', 'nav' => 'none', 'minimal' => true, 'mainClass' => 'pulse-auth pulse-offline',
    'mainRows' => [['system-messages-2002'], ['system-content-2003']]]);
unset($off['content']['position-position-2001'], $off['content']['position-position-2004'], $off['layout']['/overlay/'], $off['structure']['overlay'], $off['content']['position-position-5001']);
$layouts['_offline'] = $off;

$layouts['_body_only'] = [
    'version' => 3,
    'preset' => ['image' => 'genesis-admin://images/layouts/body-only.png', 'name' => '_body_only', 'timestamp' => 1767225600],
    'layout' => ['/mainbar/' => [['system-messages-6659'], ['system-content-5845']]],
    'structure' => ['mainbar' => ['type' => 'section', 'subtype' => 'main', 'attributes' => ['boxed' => '3', 'class' => 'pulse-main pulse-body-only']]],
];

// ------------------------------------------------------------- demonstration presets
require __DIR__ . '/demo-layouts.php';

$write = static function (string $folder, string $file, array $data): void {
    $yaml = Yaml::dump($data, 20, 2, Yaml::DUMP_EMPTY_ARRAY_AS_SEQUENCE);
    $yaml = str_replace("[]", "{  }", $yaml);
    if (!is_dir($folder)) {
        mkdir($folder, 0777, true);
    }
    file_put_contents("{$folder}/{$file}.yaml", $yaml);
    echo basename(dirname($folder)) . "/layouts/{$file}.yaml\n";
};

foreach ($layouts as $file => $data) {
    $write($out, $file, $data);
}
foreach ($platformLayouts as $platform => $files) {
    foreach ($files as $file => $data) {
        $write(dirname($out, 2) . "/{$platform}/layouts", $file, $data);
    }
}
