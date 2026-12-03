<?php

declare(strict_types=1);
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped,WordPress.WP.AlternativeFunctions.unlink_unlink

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
use Genesis\Component\Filesystem\Streams;
use Genesis\Component\Layout\Layout;
use Genesis\Component\Translator\Translator;
use Genesis\Framework\Genesis;
use Genesis\Framework\Platform;
use Genesis\Framework\Services\ErrorServiceProvider;
use DazzleSoftware\Toolbox\File\YamlFile;
use DazzleSoftware\Toolbox\ResourceLocator\UniformResourceLocator;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * Class ThemeInstaller
 * @package Genesis\Component\Theme
 */
abstract class ThemeInstaller
{
    /** @var bool Set to true if in Genesis. */
    public bool $initialized = false;
    /** @var array */
    public array $actions = [];

    /** @var string|null */
    protected ?string $name = null;
    /** @var array */
    protected ?array $outlines = null;
    /** @var object|null */
    protected ?object $script = null;

    /**
     * ThemeInstaller constructor.
     * @param string|null $extension
     */
    public function __construct(?string $extension = null)
    {
        if ($extension) {
            $this->name = $extension;
        }
    }

    /**
     * Select the theme to install (the admin Install page). Platforms with extension records
     * (Joomla) override this; elsewhere the id is the theme name.
     *
     * @param int|string|array $id
     */
    public function loadExtension(int|string|array $id): void
    {
        $name = \is_array($id) ? ($id['element'] ?? null) : $id;
        if ($name !== null && $name !== '') {
            $this->name = (string) $name;
        }
    }

    abstract public function getPath(): string;

    /**
     * Get list of available outlines.
     *
     * @param array $filter
     * @return array
     */
    public function getOutlines(?array $filter = null): array
    {
        if (!isset($this->outlines)) {
            $this->outlines = [];
            $path = $this->getPath();

            // If no outlines are given, try loading outlines.yaml file.
            $file = YamlFile::instance($path . '/install/outlines.yaml');

            if ($file->exists()) {
                // Load the list from the yaml file.
                $this->outlines = (array) $file->content();
                $file->free();

            } elseif (is_dir($path . '/install/outlines')) {
                // Build the list from the install folder.
                // recurse = false, full=true
                $folders = Folder::all($path . '/install/outlines', ['folders' => true, 'recursive' => false]);
                foreach ($folders as $folder) {
                    $this->outlines[basename($folder)] = [];
                }
            }

            // Always include system outlines.
            $this->outlines += ['default' => [], '_body_only' => [], '_error' => [], '_offline' => []];

        }

        return is_array($filter) ? array_intersect_key($this->outlines, array_flip($filter)) : $this->outlines;
    }

    /**
     * @param string $name
     * @return array
     */
    public function getOutline(?string $name): array|false
    {
        if ($name === null || $name === '') {
            return false;
        }

        $list = $this->getOutlines([$name]);

        return reset($list);
    }

    public function installDefaults(): void
    {
        $installerScript = $this->getInstallerScript();

        if ($installerScript && method_exists($installerScript, 'installDefaults')) {
            $installerScript->installDefaults($this);
        } else {
            $this->createDefaults();
        }
    }

    public function installSampleData(): void
    {
        $installerScript = $this->getInstallerScript();

        if ($installerScript && method_exists($installerScript, 'installSampleData')) {
            $installerScript->installSampleData($this);
        } else {
            $this->createSampleData();
        }
    }

    public function createDefaults(): void
    {
        $this->createOutlines();
    }

    public function createSampleData(): void
    {
    }

    /**
     * @param string $template
     * @param array $context
     * @return string
     */
    public function render(string $template, array $context = []): string
    {
        try {
            $loader = new FilesystemLoader();
            $loader->setPaths([$this->getPath() . '/install/templates']);

            $params = [
                'cache' => false, // Twig 3: no cache is false (null throws).
                'debug' => false,
                'autoescape' => 'html'
            ];

            $twig = new Environment($loader, $params);

            $name = $this->name;
            $context += [
                'name' => $this->translate($name),
                'actions' => $this->actions
            ];

            return $twig->render($template, $context);
        } catch (\Exception $e) {
            return '';
        }
    }

    /**
     * Set available outlines.
     *
     * @param array $outlines If parameter isn't provided, outlines list get reloaded from the disk.
     * @return $this
     */
    public function setOutlines(?array $outlines = null): static
    {
        $this->outlines = $outlines;

        return $this;
    }

    /**
     * @param array $filter
     */
    public function createOutlines(?array $filter = null): static
    {
        $outlines = $this->getOutlines($filter);

        foreach ($outlines as $folder => $params) {
            $this->createOutline($folder, $params);
        }

        return $this;
    }

    /**
     * @param string $folder
     * @param array $params
     * @return string|int
     */
    public function createOutline(string $folder, array $params = []): string|int
    {
        if (!$folder) {
            throw new \RuntimeException('Cannot create outline without folder name');
        }

        $this->initialize();

        $params += [
            'preset' => null,
            'title' => null
        ];

        $title = $params['title'] ?: ucwords(\trim(\strtr($folder, ['_' => ' '])));
        $preset = $params['preset'] ?: 'default';

        // Copy configuration for the new layout.
        if (($this->copyCustom($folder, $folder))) {
            // Update layout and save it.
            $layout = Layout::load($folder, $preset);
            $layout->save()->saveIndex();

            $this->actions[] = ['action' => 'outline_created', 'text' => $this->translate('GENESIS_INSTALLER_ACTION_OUTLINE_CREATED', $title)];
        }

        return $folder;
    }

    public function initialize(): void
    {
        if ($this->initialized) {
            return;
        }

        $name = $this->name;
        if ($name === null || $name === '') {
            throw new \LogicException('Theme name has not been initialized.');
        }
        $path = $this->getPath();

        // Remove compiled CSS files if they exist.
        $cssPath = $path . '/custom/css-compiled';
        if (is_dir($cssPath)) {
            Folder::delete($cssPath);
        } elseif (is_file($cssPath)) {
            @unlink($cssPath);
        }

        // Remove wrongly named file if it exists.
        $md5path = $path . '/MD5SUM';
        if (is_file($md5path)) {
            @unlink($md5path);
        }

        // Restart Genesis and initialize it.
        $genesis = Genesis::restart();
        $genesis['theme.name'] = $name;

        /** @var Streams $streams */
        $streams = $genesis['streams'];
        $streams->register();

        // Only add error service in debug mode, and only for logged-in administrators.
        if (ErrorServiceProvider::allowed($genesis) && $genesis->debug()) {
            $genesis->register(new ErrorServiceProvider());
        }

        /** @var Platform $patform */
        $patform = $genesis['platform'];

        /** @var UniformResourceLocator $locator */
        $locator = $genesis['locator'];

        // Initialize theme stream.
        $details = new ThemeDetails($name);
        $locator->addPath('genesis-theme', '', $details->getPaths(), false, true);

        // Initialize theme cache stream and clear theme cache.
        $cachePath = $patform->getCachePath() . '/' . $name;
        if (is_dir($cachePath)) {
            Folder::delete($cachePath);
        }
        Folder::create($cachePath);
        $locator->addPath('genesis-cache', 'theme', [$cachePath], true, true);

        /** @var Config $global */
        $global = $genesis['global'];

        CompiledYamlFile::$defaultCachePath = $locator->findResource('genesis-cache://theme/compiled/yaml', true, true);
        CompiledYamlFile::$defaultCaching = (bool) $global->get('compile_yaml', true);

        $this->initialized = true;
    }

    public function finalize(): void
    {
        // Copy standard outlines if they haven't been copied already.
        $this->copyCustom('default', 'default');
        $this->copyCustom('_body_only', '_body_only');
        $this->copyCustom('_error', '_error');
        $this->copyCustom('_offline', '_offline');

        $this->initialize();
    }

    /**
     * @param string $layout
     * @param string $id
     * @return bool True if files were copied over.
     */
    protected function copyCustom(string $layout, string|int $id): bool
    {
        $path = $this->getPath();

        // Only copy files if the target id doesn't exist.
        $dst = $path . '/custom/config/' . $id;
        if (!$layout || !$id || is_dir($dst)) {
            return false;
        }

        // New location for Genesis.3.2+
        $src = $path . '/install/outlines/' . $layout;
        if (!is_dir($src)) {
            // Old and deprecated location.
            $src = $path . '/install/layouts/' . $layout;
        }

        try {
            Folder::create($dst);
            if (is_dir($src)) {
                Folder::copy($src, $dst);
            }
        } catch (\Exception $e) {
            throw new \RuntimeException('Creating configuration for outline failed.', 500, $e);
        }

        return true;
    }

    /**
     * @param string $text
     * @return string
     */
    protected function translate(string $text, mixed ...$arguments): string
    {
        /** @var Translator $translator */
        $translator = Genesis::instance()['translator'];

        return $translator->translate($text, ...$arguments);
    }

    /**
     * @return object|null
     */
    protected function getInstallerScript(): ?object
    {
        if (!$this->script) {
            $className = ucfirst($this->name) . 'InstallerScript';

            if (!\class_exists($className)) {

                $path = "{$this->getPath()}/install.php";
                if (is_file($path)) {
                    require_once $path;
                }
            }

            if (\class_exists($className)) {
                $this->script = new $className;
            }
        }

        return $this->script;
    }
}
