<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Component\Particle\Migration;

use Genesis\Component\Content\Provider\ContentManager;
use Genesis\Component\File\CompiledYamlFile;
use DazzleSoftware\Toolbox\ResourceLocator\UniformResourceLocator;
use Pimple\Container;

/**
 * Theme particles saved with the former "Content Source: Joomla" select (`source: joomla` and the
 * Joomla article filters) stored as the content source they map to (ContentManager::upgrade(), the
 * same mapping as the admin forms and as genesis.content.legacy() at render).
 *
 * Only particles whose blueprint declares `legacy_content` and whose own stored settings hold a
 * legacy setting are changed: settings that only inherit the legacy source (from the particle
 * defaults) are left alone, so they keep following the settings they inherit; the inherited
 * settings are migrated where they are stored. The render-time mapping (legacy()) stays as the
 * fallback for settings that were never migrated.
 */
class LegacyContentMigration implements ParticleMigrationInterface
{
    public const ID = 'genesis.legacy_content';

    /** @var array<string, array{settings: array<string, string>, defaults: array<string, mixed>}|null> */
    protected array $blueprints = [];

    public function __construct(protected Container $container)
    {
    }

    public function id(): string
    {
        return self::ID;
    }

    public function version(): int
    {
        return 1;
    }

    public function particles(): array
    {
        return [self::ANY];
    }

    public function migrate(string $type, array $settings, ParticleMigrationContext $context): array
    {
        $legacy = $this->legacyContent($type);
        if ($legacy === null || !$this->hasLegacySettings($settings, $legacy['settings'])) {
            return $settings;
        }

        /** @var ContentManager $content */
        $content = $this->container['content'];

        $migrated = $content->upgrade($settings, $legacy['settings'], $legacy['defaults'], 'source', $context->inherited($type));

        // upgrade() returns the settings unchanged when nothing applies: keep the same array.
        return $migrated == $settings ? $settings : $migrated;
    }

    /**
     * The stored settings hold the legacy source or one of the legacy settings it maps.
     *
     * @param array<string, mixed> $settings
     * @param array<string, string> $paths
     */
    protected function hasLegacySettings(array $settings, array $paths): bool
    {
        if (($settings['source'] ?? null) === ContentManager::LEGACY_SOURCE) {
            return true;
        }

        foreach ($paths ?: ContentManager::LEGACY_ARTICLE_SETTINGS as $path) {
            $value = $settings;
            foreach (explode('.', $path) as $segment) {
                if (!is_array($value) || !array_key_exists($segment, $value)) {
                    continue 2;
                }
                $value = $value[$segment];
            }

            return true;
        }

        return false;
    }

    /**
     * The `legacy_content` of the particle's blueprint (the arguments its template passes to
     * genesis.content.legacy()), or null when the particle has none.
     *
     * @return array{settings: array<string, string>, defaults: array<string, mixed>}|null
     */
    protected function legacyContent(string $type): ?array
    {
        if (array_key_exists($type, $this->blueprints)) {
            return $this->blueprints[$type];
        }

        $this->blueprints[$type] = null;
        if (!\preg_match('/^[A-Za-z0-9_-]+$/', $type)) {
            return null;
        }

        /** @var UniformResourceLocator $locator */
        $locator = $this->container['locator'];
        $filename = $locator->findResource("genesis-particles://{$type}.yaml");
        if (!is_string($filename) || $filename === '') {
            return null;
        }

        $file = CompiledYamlFile::instance($filename);
        $blueprint = (array) $file->content();
        $file->free();

        if (!isset($blueprint['legacy_content']) || !is_array($blueprint['legacy_content'])) {
            return null;
        }

        return $this->blueprints[$type] = [
            'settings' => array_map('strval', (array) ($blueprint['legacy_content']['settings'] ?? [])),
            'defaults' => (array) ($blueprint['legacy_content']['defaults'] ?? []),
        ];
    }
}
