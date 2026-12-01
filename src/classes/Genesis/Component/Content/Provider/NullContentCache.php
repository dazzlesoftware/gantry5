<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Component\Content\Provider;

/**
 * Request-local cache, used when the platform has no persistent cache or
 * caching is disabled. Still prevents the same query from running twice
 * on one page.
 */
final class NullContentCache implements ContentCacheInterface
{
    /** @var array<string, array<string, mixed>> */
    private array $values = [];

    public function get(string $group, string $key): ?array
    {
        return $this->values[$group . ':' . $key] ?? null;
    }

    public function set(string $group, string $key, array $value, int $lifetime): void
    {
        $this->values[$group . ':' . $key] = $value;
    }
}
