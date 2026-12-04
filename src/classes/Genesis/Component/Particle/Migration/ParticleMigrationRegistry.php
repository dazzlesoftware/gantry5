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
 * The registered particle settings migrations, indexed by migration id and version, and by
 * particle type.
 */
class ParticleMigrationRegistry
{
    /** @var array<string, array<int, ParticleMigrationInterface>> id => version => step */
    protected array $migrations = [];

    /** @var array<string, list<ParticleMigrationInterface>>|null particle type => steps, in order */
    protected ?array $byType = null;

    /**
     * Adds a migration step. A step with the same id and version can only be registered once.
     *
     * @throws \InvalidArgumentException for an invalid id, version or particle type, or a duplicate step
     */
    public function register(ParticleMigrationInterface $migration): static
    {
        $id = $migration->id();
        $version = $migration->version();
        if (!\preg_match('/^[A-Za-z0-9._-]+$/', $id)) {
            throw new \InvalidArgumentException(sprintf('Invalid particle migration id "%s".', $id));
        }
        if ($version < 1) {
            throw new \InvalidArgumentException(sprintf('Particle migration %s: the version must be 1 or more.', $id));
        }
        $particles = $migration->particles();
        if (!$particles) {
            throw new \InvalidArgumentException(sprintf('Particle migration %s@%d applies to no particle.', $id, $version));
        }
        foreach ($particles as $type) {
            if (!is_string($type) || ($type !== ParticleMigrationInterface::ANY && !\preg_match('/^[A-Za-z0-9_-]+$/', $type))) {
                throw new \InvalidArgumentException(sprintf('Particle migration %s@%d: invalid particle type.', $id, $version));
            }
        }
        if (isset($this->migrations[$id][$version])) {
            throw new \InvalidArgumentException(sprintf('Particle migration %s@%d is already registered.', $id, $version));
        }

        $this->migrations[$id][$version] = $migration;
        ksort($this->migrations[$id]);
        $this->byType = null;

        return $this;
    }

    public function has(string $id, ?int $version = null): bool
    {
        return $version === null ? isset($this->migrations[$id]) : isset($this->migrations[$id][$version]);
    }

    /**
     * The latest version of every migration chain: the schema version marker of current settings.
     *
     * @return array<string, int> id => version, sorted by id
     */
    public function versions(): array
    {
        $versions = [];
        foreach ($this->migrations as $id => $steps) {
            $versions[$id] = (int) array_key_last($steps);
        }
        ksort($versions);

        return $versions;
    }

    /**
     * True when a marker records every registered migration at its latest version. Markers of
     * migrations that are no longer registered (a theme that was removed) do not matter.
     *
     * @param array<string, mixed> $marker id => version applied
     */
    public function isCurrent(array $marker): bool
    {
        foreach ($this->versions() as $id => $version) {
            if ((int) ($marker[$id] ?? 0) < $version) {
                return false;
            }
        }

        return true;
    }

    /**
     * The steps a marker has not applied yet, for one particle type, in order (chains in
     * registration order, each chain by version).
     *
     * @param array<string, mixed> $marker id => version applied
     * @return list<ParticleMigrationInterface>
     */
    public function pending(string $type, array $marker = []): array
    {
        $pending = [];
        foreach ($this->forType($type) as $migration) {
            if ($migration->version() > (int) ($marker[$migration->id()] ?? 0)) {
                $pending[] = $migration;
            }
        }

        return $pending;
    }

    /**
     * Every step that applies to one particle type, in order.
     *
     * @return list<ParticleMigrationInterface>
     */
    public function forType(string $type): array
    {
        if ($this->byType === null) {
            $this->byType = [];
            foreach ($this->migrations as $steps) {
                foreach ($steps as $migration) {
                    foreach (array_unique($migration->particles()) as $particle) {
                        $this->byType[$particle][] = $migration;
                    }
                }
            }
        }

        $steps = array_merge($this->byType[ParticleMigrationInterface::ANY] ?? [], $type === ParticleMigrationInterface::ANY ? [] : ($this->byType[$type] ?? []));
        if (!$steps) {
            return [];
        }

        // Chains in registration order, versions ascending.
        $order = array_flip(array_keys($this->migrations));
        usort($steps, static fn (ParticleMigrationInterface $a, ParticleMigrationInterface $b): int
            => [$order[$a->id()], $a->version()] <=> [$order[$b->id()], $b->version()]);

        return $steps;
    }
}
