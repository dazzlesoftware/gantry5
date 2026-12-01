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
 * CMS-native cache for content query results.
 *
 * Implementations must invalidate a group when the CMS reports a content
 * change (Joomla cleans the component's cache group on save; WordPress
 * bumps the "posts" / "terms" last-changed values).
 */
interface ContentCacheInterface
{
    /**
     * @return array<string, mixed>|null
     */
    public function get(string $group, string $key): ?array;

    /**
     * @param array<string, mixed> $value
     */
    public function set(string $group, string $key, array $value, int $lifetime): void;
}
