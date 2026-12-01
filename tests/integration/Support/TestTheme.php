<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Support;

use Genesis\Framework\Theme;
use Twig\Loader\FilesystemLoader;
use Twig\Loader\LoaderInterface;

/**
 * The theme used by the integration tests: a theme folder in the temporary
 * site, rendered with the repository's shared engine (genesis-core).
 *
 * Like the platform themes (e.g. Joomla's Theme::getTwigPaths()), the default
 * Twig namespace holds the theme's twig folder and the platform's page
 * partials, here tests/integration/Support/twig, so full pages render
 * (@genesis-core/page.html.twig includes 'partials/page_head.html.twig').
 */
final class TestTheme extends Theme
{
    protected function setTwigLoaderPaths(LoaderInterface $loader): ?FilesystemLoader
    {
        $loader = parent::setTwigLoaderPaths($loader);

        if ($loader) {
            $paths = (array) static::genesis()['locator']->findResources('genesis-theme://twig');
            $paths[] = GENESIS_ROOT . '/tests/integration/Support/twig';
            foreach ($paths as $path) {
                if (is_dir($path)) {
                    $loader->addPath($path);
                }
            }
        }

        return $loader;
    }
}
