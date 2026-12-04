<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Component\Particle\Migration;

/**
 * Where the migrated settings are stored, and the settings they override.
 */
class ParticleMigrationContext
{
    /** Settings of a layout item (layout.yaml). */
    public const LAYOUT = 'layout';
    /** Particle defaults of an outline (particles/<type>.yaml). */
    public const DEFAULTS = 'defaults';

    /** @var callable(string): array<string, mixed>|null */
    protected $inherited;

    /** @var array<string, array<string, mixed>> */
    protected array $cache = [];

    /**
     * @param string $outline the outline (configuration folder) the settings belong to
     * @param string $location LAYOUT or DEFAULTS
     * @param callable(string): array<string, mixed>|null $inherited the settings a particle type inherits
     *        (layout items: the outline's particle defaults); called only when a migration asks
     */
    public function __construct(public readonly string $outline, public readonly string $location = self::LAYOUT, ?callable $inherited = null)
    {
        $this->inherited = $inherited;
    }

    /**
     * The settings the stored settings of this particle type override (layout items: the particle
     * defaults of the outline; defaults of an outline: those of the base outline), as they were
     * before anything was migrated.
     *
     * @return array<string, mixed>
     */
    public function inherited(string $type): array
    {
        if ($this->inherited === null) {
            return [];
        }
        if (!array_key_exists($type, $this->cache)) {
            $this->cache[$type] = ($this->inherited)($type);
        }

        return $this->cache[$type];
    }
}
