<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

if (!defined('IN_PHPBB')) {
    exit;
}

if (empty($lang) || !is_array($lang)) {
    $lang = [];
}

// Board pages (loaded by the event listener on core.user_setup): the names of the navigation landmarks of the
// Genesis styles' navigation bars (navbar_header.html, navbar_footer.html).
$lang = array_merge($lang, [
    'GENESIS_PHPBB_NAV_BOARD' => 'Board links and account',
    'GENESIS_PHPBB_NAV_BREADCRUMBS' => 'Breadcrumbs',
    'GENESIS_PHPBB_NAV_FOOTER' => 'Board footer links',
    // The menu phpBB's script makes of the links that do not fit on one line (forum_fn.js).
    'GENESIS_PHPBB_MORE_LINKS' => 'More links',
    // The name of the comparison select next to a field of the member search (memberlist_search.html):
    // "Joined (comparison)" next to the date field named "Joined".
    'GENESIS_PHPBB_COMPARISON' => '%s (comparison)',
]);
