<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\WordPress\Content;

use Genesis\Component\Content\Provider\ContentCacheInterface;

/**
 * Stores content results as transients (or the persistent object cache).
 *
 * Keys include WordPress's own "last changed" values for posts and terms,
 * which core bumps whenever a post, its terms or its meta change. Edits
 * therefore produce new keys immediately; old entries expire on their own.
 */
final class WordPressContentCache implements ContentCacheInterface
{
    /** @var array<string, array<string, mixed>> */
    private array $local = [];

    public function get(string $group, string $key): ?array
    {
        $key = $this->key($group, $key);
        if (isset($this->local[$key])) {
            return $this->local[$key];
        }

        $value = get_transient($key);

        return is_array($value) ? $value : null;
    }

    public function set(string $group, string $key, array $value, int $lifetime): void
    {
        $key = $this->key($group, $key);
        $this->local[$key] = $value;
        set_transient($key, $value, $lifetime);
    }

    private function key(string $group, string $key): string
    {
        $changed = wp_cache_get_last_changed('posts') . ':' . wp_cache_get_last_changed('terms');

        // Transient names are limited to 172 characters.
        return 'genesis_c_' . md5($group . '|' . $key . '|' . $changed);
    }
}
