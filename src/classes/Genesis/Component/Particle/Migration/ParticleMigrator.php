<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Component\Particle\Migration;

use Genesis\Component\Event\Event;
use Genesis\Component\Layout\Layout;
use Genesis\Debugger;
use Genesis\Framework\Services\ConfigServiceProvider;
use DazzleSoftware\Toolbox\File\YamlFile;
use DazzleSoftware\Toolbox\ResourceLocator\UniformResourceLocator;
use Pimple\Container;

/**
 * The `particle_migrations` service: applies the registered particle settings migrations to the
 * particles of a layout when it is saved (Layout::save()) and to the layouts and particle defaults
 * of imported outlines (migrateOutlines()), whether or not their settings forms were opened.
 *
 * Layouts store the version of every migration chain applied to their particles (the
 * `migrations` key of layout.yaml); a layout whose marker is current is not processed. Particles
 * no migration handles (unknown, custom and third-party particles) are never changed.
 *
 * Migrations come from Genesis (LegacyContentMigration) and from the Genesis event
 * `particles.migrations` (`$event['registry']->register(...)`), for themes and extensions.
 *
 * @see docs/architecture/particle-migrations.md
 */
class ParticleMigrator
{
    protected ?ParticleMigrationRegistry $registry = null;

    public function __construct(protected Container $container)
    {
    }

    public function registry(): ParticleMigrationRegistry
    {
        if ($this->registry === null) {
            $this->registry = new ParticleMigrationRegistry();
            $this->registry->register(new LegacyContentMigration($this->container));

            if (method_exists($this->container, 'fireEvent')) {
                try {
                    $this->container->fireEvent('particles.migrations', new Event(['registry' => $this->registry]));
                } catch (\Throwable $e) {
                    $this->report($e);
                }
            }
        }

        return $this->registry;
    }

    /**
     * The schema version marker of current settings: id => latest version of every chain.
     *
     * @return array<string, int>
     */
    public function versions(): array
    {
        return $this->registry()->versions();
    }

    /**
     * Migrates the particles of a layout in place and updates its marker (Layout::$migrations).
     * A layout whose marker is current is left alone.
     *
     * @return bool true when the settings of a particle changed
     */
    public function migrateLayout(Layout $layout): bool
    {
        $registry = $this->registry();
        if ($registry->isCurrent($layout->migrations)) {
            return false;
        }

        $outline = static::folder($layout->name);
        $context = new ParticleMigrationContext($outline, ParticleMigrationContext::LAYOUT, $this->defaultsLoader($outline));

        $changed = false;
        $failed = [];
        foreach ($layout->particleItems() as $item) {
            $type = (string) (!empty($item->subtype) ? $item->subtype : ($item->type ?? ''));
            if ($type === '' || static::inheritsAttributes($item)) {
                // Settings inherited from another outline are not stored in this layout: they are
                // migrated with the layout of that outline.
                continue;
            }

            $pending = $registry->pending($type, $layout->migrations);
            if (!$pending) {
                continue;
            }

            $settings = static::toArray($item->attributes ?? []);
            $migrated = $this->apply($type, $settings, $pending, $context, $failed);
            if ($migrated !== $settings) {
                $item->attributes = (object) $migrated;
                $changed = true;
            }
        }

        $layout->migrations = $this->marker($layout->migrations, $failed);

        return $changed;
    }

    /**
     * Migrates the settings of one particle.
     *
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $marker the versions already applied to them
     * @return array<string, mixed> the same array when nothing changed
     */
    public function migrate(string $type, array $settings, ParticleMigrationContext $context, array $marker = []): array
    {
        $pending = $this->registry()->pending($type, $marker);
        $failed = [];

        return $pending ? $this->apply($type, $settings, $pending, $context, $failed) : $settings;
    }

    /**
     * Migrates the layouts and particle defaults of outlines whose files were written without
     * Layout::save() (outline import). Every layout is migrated before any particle defaults, and
     * the base outline's defaults last, so each migration sees the settings inherited as they were
     * imported. Files whose particles need no change are not rewritten.
     *
     * @param string[] $outlines configuration folders
     * @return array{layouts: string[], defaults: string[]} what was rewritten (outline, outline/type)
     */
    public function migrateOutlines(array $outlines): array
    {
        $result = ['layouts' => [], 'defaults' => []];

        /** @var UniformResourceLocator $locator */
        $locator = $this->container['locator'];

        $outlines = array_values(array_unique(array_map(static fn ($outline): string => static::folder((string) $outline), $outlines)));
        foreach ($outlines as $outline) {
            try {
                if (!$locator->findResource("genesis-config://{$outline}/layout.yaml")) {
                    continue;
                }
                $layout = Layout::load($outline);
                if ($this->migrateLayout($layout)) {
                    $layout->save()->saveIndex();
                    $result['layouts'][] = $outline;
                }
            } catch (\Throwable $e) {
                $this->report($e);
            }
        }

        // The base outline last: the other outlines' defaults inherit its settings as imported.
        usort($outlines, static fn (string $a, string $b): int => ($a === 'default') <=> ($b === 'default'));
        $originals = [];
        foreach ($outlines as $outline) {
            foreach ($this->migrateDefaults($outline, $originals) as $type) {
                $result['defaults'][] = "{$outline}/{$type}";
            }
        }

        return $result;
    }

    /**
     * Migrates the particle defaults files of one outline (particles/<type>.yaml).
     *
     * @param array<string, array<string, mixed>> $originals the base outline's defaults as read
     *                                                        before they were migrated, by type
     * @return string[] the particle types whose file was rewritten
     */
    protected function migrateDefaults(string $outline, array &$originals): array
    {
        /** @var UniformResourceLocator $locator */
        $locator = $this->container['locator'];
        $folder = $locator->findResource("genesis-config://{$outline}/particles", true, true);
        if (!is_string($folder) || !is_dir($folder)) {
            return [];
        }

        $inherited = $outline === 'default' ? null : function (string $type) use (&$originals): array {
            if (!array_key_exists($type, $originals)) {
                $originals[$type] = $this->readDefaults('default', $type);
            }

            return $originals[$type];
        };
        $context = new ParticleMigrationContext($outline, ParticleMigrationContext::DEFAULTS, $inherited);

        $written = [];
        foreach ((array) glob($folder . '/*.yaml') as $filename) {
            $type = basename((string) $filename, '.yaml');
            if (!\preg_match('/^[A-Za-z0-9_-]+$/', $type) || is_link((string) $filename)) {
                continue;
            }

            try {
                $file = YamlFile::instance((string) $filename);
                $settings = (array) $file->content();
                $migrated = $this->migrate($type, $settings, $context);
                if ($migrated !== $settings) {
                    $file->save($migrated);
                    $written[] = $type;
                }
                $file->free();
            } catch (\Throwable $e) {
                $this->report($e);
            }
        }

        return $written;
    }

    /**
     * @param list<ParticleMigrationInterface> $steps
     * @param array<string, mixed> $settings
     * @param array<string, true> $failed chains that failed (not marked as applied)
     * @return array<string, mixed>
     */
    protected function apply(string $type, array $settings, array $steps, ParticleMigrationContext $context, array &$failed): array
    {
        $broken = [];
        foreach ($steps as $step) {
            $id = $step->id();
            if (isset($broken[$id])) {
                // A later step of a chain that failed for this particle.
                continue;
            }

            try {
                $settings = $step->migrate($type, $settings, $context);
            } catch (\Throwable $e) {
                $this->report($e);
                $broken[$id] = $failed[$id] = true;
            }
        }

        return $settings;
    }

    /**
     * The marker after a run: every chain at its latest version, except chains that failed.
     * Versions of chains that are no longer registered are kept.
     *
     * @param array<string, mixed> $marker
     * @param array<string, true> $failed
     * @return array<string, int>
     */
    protected function marker(array $marker, array $failed): array
    {
        $result = [];
        foreach ($marker as $id => $version) {
            $result[(string) $id] = (int) $version;
        }
        foreach ($this->registry()->versions() as $id => $version) {
            if (!isset($failed[$id])) {
                $result[$id] = \max($version, $result[$id] ?? 0);
            }
        }
        ksort($result);

        return $result;
    }

    /**
     * The particle defaults a layout item of the outline inherits (outline and base outline
     * configuration, without blueprint defaults), loaded once per run, only when asked.
     *
     * @return callable(string): array<string, mixed>
     */
    protected function defaultsLoader(string $outline): callable
    {
        $config = null;

        return function (string $type) use ($outline, &$config): array {
            if ($config === null) {
                try {
                    $config = ConfigServiceProvider::load($this->container, $outline, true, false);
                } catch (\Throwable $e) {
                    $this->report($e);
                    $config = false;
                }
            }

            return $config ? static::toArray($config->get("particles.{$type}")) : [];
        };
    }

    /**
     * @return array<string, mixed>
     */
    protected function readDefaults(string $outline, string $type): array
    {
        /** @var UniformResourceLocator $locator */
        $locator = $this->container['locator'];
        $filename = $locator->findResource("genesis-config://{$outline}/particles/{$type}.yaml");
        if (!is_string($filename) || $filename === '') {
            return [];
        }

        $file = YamlFile::instance($filename);
        $content = (array) $file->content();
        $file->free();

        return $content;
    }

    /**
     * The layout item takes its settings from another outline (CompactFormat does not store them).
     */
    protected static function inheritsAttributes(object $item): bool
    {
        $inherit = isset($item->inherit) ? (array) $item->inherit : [];

        return !empty($inherit['outline']) && \in_array('attributes', (array) ($inherit['include'] ?? []), true);
    }

    /**
     * Layout names as configuration folders (Layout::save()).
     */
    protected static function folder(string $name): string
    {
        return \strtolower((string) \preg_replace('|[^a-z\d_-]|ui', '_', $name));
    }

    /**
     * @return array<string, mixed>
     */
    protected static function toArray(mixed $value): array
    {
        if (is_array($value) && !array_filter($value, 'is_object')) {
            return $value;
        }
        if (is_object($value) && method_exists($value, 'toArray')) {
            return (array) $value->toArray();
        }

        return (array) json_decode((string) json_encode($value), true);
    }

    protected function report(\Throwable $e): void
    {
        if (\defined('GENESIS_DEBUGGER') && \GENESIS_DEBUGGER && method_exists(Debugger::class, 'addException')) {
            Debugger::addException($e);
        }

        error_log('Genesis particle migration: ' . $e->getMessage());
    }
}
