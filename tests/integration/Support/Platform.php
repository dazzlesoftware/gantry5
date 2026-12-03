<?php

declare(strict_types=1);

namespace Genesis\Framework;

/**
 * Test platform: the platform adapter used by the integration tests.
 *
 * Real platforms (Joomla, WordPress, Grav, phpBB) live in
 * src/platforms/<name>/classes and need their CMS. This one points every
 * stream at a temporary site folder (IntegrationTestCase::$site) and the
 * repository's shared engine and assets, so shared code runs as on a CMS.
 *
 * Like the real platforms, stream paths are relative to GENESIS_ROOT (the
 * resource locator's base): url() only resolves paths below it.
 */
class Platform extends Base\Platform
{
    /** @var string Temporary site folder of the running test (absolute, inside GENESIS_ROOT). */
    public static string $site = '';

    /** @var string|null Shared cache folder (absolute) instead of the site's own cache. */
    public static ?string $cache = null;

    /** @var string|null A real theme folder (relative to GENESIS_ROOT, e.g. "themes/nectarion/common") instead of the site's theme. */
    public static ?string $theme = null;

    /** @var string|null A shared media folder (relative to GENESIS_ROOT) instead of the site's own (compiled theme CSS shared by a theme's tests). */
    public static ?string $media = null;

    /** @var array<string, mixed>|null The site search a test describes (Platform::searchForm()); null: none, as the base platform. */
    public static ?array $searchForm = null;

    protected string $name = 'test';

    /** Outline export and import as on Grav and phpBB (the shared Exporter and Importer). */
    protected array $features = ['outline_export' => true, 'outline_import' => true];

    /** @var array<string, bool> Platform features a test adds (e.g. the Joomla import options). */
    public static array $testFeatures = [];

    /** @var list<string> Actions a test does not authorize (Platform::authorize()). */
    public static array $deniedActions = [];

    public function searchForm(): ?array
    {
        return static::$searchForm;
    }

    public function has(string $feature): bool
    {
        return static::$testFeatures[$feature] ?? parent::has($feature);
    }

    public function authorize(string $action, string|int|null $id = null): bool
    {
        return !\in_array($action, static::$deniedActions, true) && parent::authorize($action, $id);
    }

    public function __construct(\Pimple\Container $container)
    {
        parent::__construct($container);

        if (static::$theme !== null) {
            // A real theme is read-only for the tests: configuration the code saves (layouts,
            // outlines, particle settings) goes to the temporary site, which overrides the theme.
            $this->items['streams']['genesis-config']['prefixes'] = ['' => [static::relative(static::$site . '/theme/config'), 'genesis-theme://config']];
        }
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getVersion(): string
    {
        return '1.0.0';
    }

    public function getCachePath(): string
    {
        return static::$cache ?? static::$site . '/cache';
    }

    public function getThemesPaths(): array
    {
        return ['' => [static::relative(static::$site . '/themes')]];
    }

    public function getThemePaths(): array
    {
        // A real theme (with its own config/), or the temporary site's theme. Not both: paths of
        // compiled files must stay the same between tests for the shared theme cache.
        return ['' => [static::$theme ?? static::relative(static::$site . '/theme')]];
    }

    public function getEnginesPaths(): array
    {
        return ['' => ['engines/common']];
    }

    public function getAssetsPaths(): array
    {
        return ['' => ['assets/common']];
    }

    public function getMediaPaths(): array
    {
        return ['' => [static::$media ?? static::relative(static::$site . '/media')]];
    }

    public function getThemePreviewUrl(string $theme): ?string
    {
        return null;
    }

    public function getThemeAdminUrl(string $theme): ?string
    {
        return null;
    }

    protected static function relative(string $path): string
    {
        $root = str_replace('\\', '/', GENESIS_ROOT);

        return ltrim(substr(str_replace('\\', '/', $path), strlen($root)), '/');
    }
}
