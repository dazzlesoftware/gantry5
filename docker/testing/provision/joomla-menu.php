<?php
/**
 * Creates a published site menu item linking to an article (Joomla nested-set aware, via the Menu table).
 * Usage: php joomla-menu.php <menutype> <title> <alias> <articleId> <templateStyleId>
 * Prints the new menu item id. TEST ENVIRONMENT ONLY.
 *
 * The Web Services endpoint (POST /api/index.php/v1/menus/site/items) answers 500 for article items on
 * Joomla 5.4 in this setup, so the table API is used directly.
 */

declare(strict_types=1);

const _JEXEC = 1;
define('JPATH_BASE', '/var/www/html');
require JPATH_BASE . '/includes/defines.php';
require JPATH_BASE . '/includes/framework.php';

use Joomla\CMS\Factory;
use Joomla\CMS\Table\Menu as MenuTable;
use Joomla\Database\DatabaseInterface;

[, $menutype, $title, $alias, $articleId, $styleId] = $argv;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
Factory::$application = $container->get(\Joomla\Console\Application::class);

/** @var DatabaseInterface $db */
$db = $container->get(DatabaseInterface::class);
$query = $db->getQuery(true)
    ->select('extension_id')
    ->from('#__extensions')
    ->where("type = 'component' AND element = 'com_content'");
$componentId = (int) $db->setQuery($query)->loadResult();

$table = new MenuTable($db);
$table->setLocation(1, 'last-child');
$data = [
    'menutype' => $menutype,
    'title' => $title,
    'alias' => $alias,
    'link' => 'index.php?option=com_content&view=article&id=' . (int) $articleId,
    'type' => 'component',
    'published' => 1,
    'parent_id' => 1,
    'level' => 1,
    'component_id' => $componentId,
    'access' => 1,
    'template_style_id' => (int) $styleId,
    'language' => '*',
    'client_id' => 0,
    'browserNav' => 0,
    'img' => '',
    'params' => '{"menu_show":1}',
];

if (!$table->bind($data) || !$table->check() || !$table->store()) {
    fwrite(STDERR, 'Menu item failed: ' . $table->getError() . "\n");
    exit(1);
}
$table->rebuildPath($table->id);

echo $table->id;
