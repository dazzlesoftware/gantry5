<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Joomla\Content\Provider;

use Genesis\Component\Content\Provider\ContentCacheInterface;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Controller\OutputController;
use Joomla\CMS\Factory;

/**
 * Stores content results in Joomla's cache.
 *
 * Follows the site's System > Global Configuration > Cache setting. The
 * group is the component name (com_content, com_blog, ...), which Joomla
 * cleans whenever an item of that component is saved, deleted or changes
 * state, so edits show up immediately. Keys include the visitor's view
 * levels and language (see the providers' getCacheContext()).
 */
final class JoomlaContentCache implements ContentCacheInterface
{
    /** @var array<string, OutputController> */
    private array $controllers = [];

    /** @var array<string, array<string, mixed>> Request-local copy. */
    private array $local = [];

    public function get(string $group, string $key): ?array
    {
        if (isset($this->local[$group . $key])) {
            return $this->local[$group . $key];
        }

        $controller = $this->controller($group);
        if (!$controller) {
            return null;
        }

        $data = $controller->get($key);

        return is_array($data) ? $data : null;
    }

    public function set(string $group, string $key, array $value, int $lifetime): void
    {
        $this->local[$group . $key] = $value;
        $this->controller($group, $lifetime)?->store($value, $key);
    }

    private function controller(string $group, int $lifetime = 900): ?OutputController
    {
        $app = Factory::getApplication();
        if ((int) $app->get('caching', 0) < 1) {
            return null;
        }

        if (!isset($this->controllers[$group])) {
            /** @var OutputController $controller */
            $controller = Factory::getContainer()->get(CacheControllerFactoryInterface::class)->createCacheController('output', [
                'defaultgroup' => $group,
                'caching' => true,
                'lifetime' => \max(1, (int) ceil(\min($lifetime, (int) $app->get('cachetime', 15) * 60) / 60)),
            ]);
            $this->controllers[$group] = $controller;
        }

        return $this->controllers[$group];
    }
}
