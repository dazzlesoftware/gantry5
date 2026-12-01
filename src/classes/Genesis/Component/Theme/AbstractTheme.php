<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Component\Theme;

use Genesis\Component\Config\Config;
use Genesis\Component\File\CompiledYamlFile;
use Genesis\Component\Filesystem\Folder;
use Genesis\Component\Genesis\GenesisTrait;
use Genesis\Component\Twig\TwigCacheFilesystem;
use Genesis\Component\Twig\TwigExtension;
use Genesis\Framework\Genesis;
use Genesis\Framework\Platform;
use Genesis\Framework\Services\ErrorServiceProvider;
use DazzleSoftware\Toolbox\ResourceLocator\UniformResourceLocator;
use Twig\Cache\FilesystemCache;
use Twig\Environment;
use Twig\Extension\DebugExtension;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\Loader\LoaderInterface;

/**
 * Class AbstractTheme
 * @package Genesis\Component
 *
 * @property string $path
 * @property string $layout
 */
abstract class AbstractTheme
{
    use GenesisTrait;

    /** @var string */
    public string $name;
    /** @var string */
    public string $path;

    /** @var Environment|null */
    protected ?Environment $renderer = null;

    /**
     * Construct theme object.
     *
     * @param string $path
     * @param string $name
     */
    public function __construct(string $path, ?string $name = null)
    {
        if (!is_dir($path)) {
            throw new \LogicException('Theme not found!');
        }

        $this->name = $name ?: Genesis::basename($path);
        $this->path = $path;

        $this->init();
    }

    /**
     * Get context for render().
     *
     * @param array $context
     * @return array
     */
    public function getContext(array $context): array
    {
        $context['theme'] = $this;

        return $context;
    }

    /**
     * Define twig environment.
     *
     * @param Environment $twig
     * @param LoaderInterface $loader
     * @return Environment
     */
    public function extendTwig(Environment $twig, ?LoaderInterface $loader = null): Environment
    {
        if ($twig->hasExtension(TwigExtension::class)) {
            return $twig;
        }

        if (!$loader) {
            $loader = $twig->getLoader();
        }

        $this->setTwigLoaderPaths($loader);

        $twig->addExtension(new TwigExtension);

        return $twig;
    }

    /**
     * Return renderer.
     *
     * @return Environment
     */
    public function renderer(): Environment
    {
        if (!$this->renderer) {
            $genesis = static::genesis();

            /** @var Config $global */
            $global = $genesis['global'];

            $cachePath = $global->get('compile_twig', 1) ? $this->getCachePath('twig') : null;
            if ($cachePath) {
                /** @phpstan-ignore-next-line */
                if (Environment::VERSION_ID > 3) {
                    // Twig 3 support.
                    $cache = new FilesystemCache($cachePath, FilesystemCache::FORCE_BYTECODE_INVALIDATION);
                /** @phpstan-ignore-next-line */
                } else {
                    $cache = new TwigCacheFilesystem($cachePath, FilesystemCache::FORCE_BYTECODE_INVALIDATION);
                }
            } else {
                $cache = false;
            }
            $debug = $genesis->debug();
            $production = (bool) $global->get('production', 1);
            $loader = new FilesystemLoader();
            $params = [
                'cache' => $cache,
                'debug' => $debug,
                'auto_reload' => !$production,
                'autoescape' => 'html'
            ];

            $twig = new Environment($loader, $params);

            $this->setTwigLoaderPaths($loader);

            if ($debug) {
                $twig->addExtension(new DebugExtension());
            }

            $this->renderer = $this->extendTwig($twig, $loader);
        }

        return $this->renderer;
    }

    /**
     * Render a template file by using given context.
     *
     * @param string $file
     * @param array $context
     * @return string
     */
    public function render(string $file, array $context = []): string
    {
        // Include Genesis specific things to the context.
        $context = $this->getContext($context);

        return $this->renderer()->render($file, $context);
    }

    /**
     * Compile and render twig string.
     *
     * @param string $string
     * @param array $context
     * @return string
     */
    public function compile(string $string, array $context = []): string
    {
        $renderer = $this->renderer();
        $template = $renderer->createTemplate($string);

        // Include Genesis specific things to the context.
        $context = $this->getContext($context);

        return $template->render($context);
    }

    /**
     * Initialize theme.
     */
    protected function init(): void
    {
        $genesis = static::genesis();
        $genesis['streams']->register();

        // Only add the detailed error service for logged-in administrators (in debug mode or in
        // the admin). Never for visitors: development mode (production off) is not enough.
        if (ErrorServiceProvider::allowed($genesis) && ($genesis->debug() || $genesis->admin())) {
            $genesis->register(new ErrorServiceProvider);
        }

        // Initialize theme cache stream.
        $cachePath = $this->getCachePath();

        Folder::create($cachePath);

        /** @var UniformResourceLocator $locator */
        $locator = $genesis['locator'];
        $locator->addPath('genesis-cache', 'theme', [$cachePath], true, true);

        CompiledYamlFile::$defaultCachePath = $locator->findResource('genesis-cache://theme/compiled/yaml', true, true);
        CompiledYamlFile::$defaultCaching = (bool) $genesis['global']->get('compile_yaml', true);
    }

    /**
     * Set twig lookup paths to the loader.
     *
     * @param LoaderInterface $loader
     * @return FilesystemLoader|null
     * @internal
     */
    protected function setTwigLoaderPaths(LoaderInterface $loader): ?FilesystemLoader
    {
        if ($loader instanceof ChainLoader) {
            $new = new FilesystemLoader();
            $loader->addLoader($new);
            $loader = $new;
        } elseif (!($loader instanceof FilesystemLoader)) {
            return null;
        }

        $genesis = static::genesis();

        /** @var UniformResourceLocator $locator */
        $locator = $genesis['locator'];

        $loader->setPaths($locator->findResources('genesis-engine://templates'), 'genesis-core');
        $loader->setPaths($locator->findResources('genesis-particles://'), 'particles');

        return $loader;
    }

    /**
     * Get path to Twig cache.
     *
     * @param string $path
     * @return string
     */
    protected function getCachePath(string $path = ''): string
    {
        $genesis = static::genesis();

        /** @var Platform $patform */
        $patform = $genesis['platform'];

        // Initialize theme cache stream.
        return $patform->getCachePath() . '/' . $this->name . ($path ? '/' . $path : '');
    }

    /**
     * @deprecated 5.0.2
     */
    public function debug(): bool
    {
        return static::genesis()->debug();
    }

    /**
     * @deprecated 5.1.5
     */
    public function add_to_context(array $context): array
    {
        return $this->getContext($context);
    }

    /**
     * @deprecated 5.1.5
     */
    public function add_to_twig(Environment $twig, ?LoaderInterface $loader = null): Environment
    {
        return $this->extendTwig($twig, $loader);
    }
}
