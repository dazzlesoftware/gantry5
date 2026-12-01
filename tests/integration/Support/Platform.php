<?php

declare(strict_types=1);

namespace Genesis\Framework;

/**
 * Test platform: the platform adapter used by the integration tests.
 *
 * Real platforms (Joomla, WordPress, Grav, phpBB) live in
 * src/platforms/<name>/classes and need their CMS. This one points every
 * stream at a temporary site folder (IntegrationTestCase::$site) and the
 * repository's shared engine, so shared code runs exactly as on a CMS.
 */
class Platform extends Base\Platform
{
    /** @var string Temporary site folder of the running test. */
    public static string $site = '';

    protected string $name = 'test';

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
        return static::$site . '/cache';
    }

    public function getThemesPaths(): array
    {
        return ['' => [static::$site . '/themes']];
    }

    public function getThemePaths(): array
    {
        return ['' => [static::$site . '/theme']];
    }

    public function getEnginesPaths(): array
    {
        return ['' => [GENESIS_ROOT . '/engines/common']];
    }

    public function getAssetsPaths(): array
    {
        return ['' => [GENESIS_ROOT . '/assets/common']];
    }

    public function getMediaPaths(): array
    {
        return ['' => [static::$site . '/media']];
    }

    public function getThemePreviewUrl(string $theme): ?string
    {
        return null;
    }

    public function getThemeAdminUrl(string $theme): ?string
    {
        return null;
    }
}
