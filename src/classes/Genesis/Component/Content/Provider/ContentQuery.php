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
 * Normalized, provider-independent content criteria.
 *
 * Built from a particle's `content` settings with fromArray(). All values are
 * validated here, so providers receive integers for ids, a whitelisted
 * direction and bounded limits.
 */
final class ContentQuery
{
    public const FEATURED_INCLUDE = 'include';
    public const FEATURED_EXCLUDE = 'exclude';
    public const FEATURED_ONLY = 'only';

    /** Hard upper bound for a single query. */
    public const MAX_LIMIT = 100;

    /** @var string Provider name, e.g. "joomla.articles". */
    public string $source = '';
    /** @var list<int|string> Selected items; when set, taxonomy filters are ignored. */
    public array $ids = [];
    /** @var list<int|string> Items that must never be returned. */
    public array $exclude = [];
    /** @var list<int|string> */
    public array $categories = [];
    /** @var list<int|string> */
    public array $excludeCategories = [];
    public bool $subcategories = false;
    /** @var list<int|string> */
    public array $tags = [];
    /** @var list<int|string> */
    public array $authors = [];
    /** @var array<string, list<int|string>> Additional taxonomy filters, keyed by taxonomy. */
    public array $terms = [];
    public string $featured = self::FEATURED_INCLUDE;
    public string $orderBy = 'published';
    public string $direction = 'DESC';
    public int $limit = 10;
    public int $offset = 0;
    /** Load the full text (lazy: skipped unless a particle displays it). */
    public bool $withContent = false;
    /** Load custom field values (lazy). */
    public bool $withFields = false;

    /**
     * @param array<string, mixed> $config Particle `content` settings.
     */
    public static function fromArray(array $config): self
    {
        $query = new self();
        $query->source = self::string($config['source'] ?? '');
        $query->ids = self::list($config['items'] ?? $config['ids'] ?? []);
        $query->exclude = self::list($config['exclude'] ?? []);
        $query->categories = self::list($config['categories'] ?? []);
        $query->excludeCategories = self::list($config['exclude_categories'] ?? []);
        $query->subcategories = self::bool($config['subcategories'] ?? false);
        $query->tags = self::list($config['tags'] ?? []);
        $query->authors = self::list($config['authors'] ?? []);

        foreach ((array) ($config['terms'] ?? []) as $taxonomy => $terms) {
            $taxonomy = \preg_replace('/[^a-z0-9_\-]/i', '', (string) $taxonomy);
            $terms = self::list($terms);
            if ($taxonomy !== '' && $terms) {
                $query->terms[$taxonomy] = $terms;
            }
        }

        $featured = self::string($config['featured'] ?? '');
        $query->featured = \in_array($featured, [self::FEATURED_EXCLUDE, self::FEATURED_ONLY], true) ? $featured : self::FEATURED_INCLUDE;

        $orderBy = \preg_replace('/[^a-z_]/', '', \strtolower(self::string($config['orderby'] ?? '')));
        $query->orderBy = $orderBy ?: 'published';

        $direction = \strtoupper(self::string($config['ordering'] ?? $config['direction'] ?? 'DESC'));
        if ($direction === 'RANDOM') {
            $query->orderBy = 'random';
            $direction = 'DESC';
        }
        $query->direction = $direction === 'ASC' ? 'ASC' : 'DESC';

        $query->limit = \max(1, \min(self::MAX_LIMIT, (int) ($config['limit'] ?? 10)));
        $query->offset = \max(0, (int) ($config['offset'] ?? 0));

        $text = self::string($config['text'] ?? 'excerpt');
        $query->withContent = self::bool($config['with_content'] ?? ($text === 'content'));
        $query->withFields = self::bool($config['with_fields'] ?? !empty($config['fields']));

        return $query;
    }

    /**
     * Values that identify the query for caching.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /**
     * Integer ids from a list (string ids are dropped).
     *
     * @param list<int|string> $values
     * @return list<int>
     */
    public static function integers(array $values): array
    {
        $ids = [];
        foreach ($values as $value) {
            if (is_int($value) || (is_string($value) && ctype_digit($value))) {
                $ids[] = (int) $value;
            }
        }

        return array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
    }

    /**
     * Non-numeric values from a list, e.g. tag names or slugs.
     *
     * @param list<int|string> $values
     * @return list<string>
     */
    public static function names(array $values): array
    {
        return array_values(array_unique(array_filter($values, static fn ($value): bool => is_string($value) && !ctype_digit($value))));
    }

    /**
     * Accepts arrays, comma separated strings and selectize values.
     *
     * @return list<int|string>
     */
    private static function list(mixed $value): array
    {
        if (is_string($value) || is_int($value)) {
            $value = explode(',', (string) $value);
        }

        $list = [];
        foreach ((array) $value as $item) {
            if (is_array($item)) {
                $item = $item['id'] ?? $item['value'] ?? null;
            }
            if (!is_scalar($item)) {
                continue;
            }
            $item = \trim((string) $item);
            if ($item === '' || mb_strlen($item) > 190) {
                continue;
            }
            $list[] = ctype_digit($item) ? (int) $item : $item;
        }

        return array_values(array_unique($list, SORT_REGULAR));
    }

    private static function string(mixed $value): string
    {
        return is_scalar($value) ? \trim((string) $value) : '';
    }

    private static function bool(mixed $value): bool
    {
        return \in_array($value, [true, 1, '1', 'true', 'on', 'yes', 'enable', 'show'], true);
    }
}
