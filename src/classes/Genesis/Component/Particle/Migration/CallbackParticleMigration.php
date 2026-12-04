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
 * A migration step made of a callback, for themes and extensions:
 *
 *   $registry->register(new CallbackParticleMigration('mytheme.slider', 2, ['slider'],
 *       static function (string $type, array $settings): array {
 *           if (isset($settings['speed'])) { ... }
 *           return $settings;
 *       }));
 */
class CallbackParticleMigration implements ParticleMigrationInterface
{
    /** @var callable(string, array<string, mixed>, ParticleMigrationContext): array<string, mixed> */
    protected $callback;

    /**
     * @param list<string> $particles particle types, or ['*']
     * @param callable(string, array<string, mixed>, ParticleMigrationContext): array<string, mixed> $callback
     */
    public function __construct(protected string $id, protected int $version, protected array $particles, callable $callback)
    {
        $this->callback = $callback;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function version(): int
    {
        return $this->version;
    }

    public function particles(): array
    {
        return $this->particles;
    }

    public function migrate(string $type, array $settings, ParticleMigrationContext $context): array
    {
        return ($this->callback)($type, $settings, $context);
    }
}
