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
 * One step of a particle settings migration.
 *
 * A migration is identified by its id (for example `genesis.legacy_content` or
 * `mytheme.slider`) and a version. Migrations with the same id form a chain: version 2 runs after
 * version 1. Layouts store, per id, the latest version applied to their particles (the `migrations`
 * key of layout.yaml), so a step runs once per layout; it must still be idempotent (applying it to
 * settings it already migrated returns them unchanged), because settings can come back from older
 * copies (a stale editor, an archive, an inherited outline).
 *
 * @see docs/architecture/particle-migrations.md
 */
interface ParticleMigrationInterface
{
    /** Particle types of `particles()` that mean every particle. */
    public const ANY = '*';

    /**
     * Identifier of the migration chain: letters, digits, '.', '_' and '-'.
     */
    public function id(): string;

    /**
     * Version of this step in its chain (1, 2, ...).
     */
    public function version(): int;

    /**
     * The particle types (layout item subtypes) this step applies to, or ['*'] for every particle.
     *
     * @return list<string>
     */
    public function particles(): array;

    /**
     * The migrated settings of one particle. Settings the step does not handle are returned
     * unchanged (the same array), never rebuilt: unchanged settings must stay byte-for-byte the same.
     *
     * @param string $type the particle type
     * @param array<string, mixed> $settings the stored settings (layout item attributes or particle defaults)
     * @return array<string, mixed>
     */
    public function migrate(string $type, array $settings, ParticleMigrationContext $context): array;
}
