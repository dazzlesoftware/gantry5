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
 * A source of dynamic content for particles.
 *
 * Providers live in the platform layer (src/platforms/<platform>) or in a
 * third-party extension, and are registered with ContentProviderRegistry.
 * The shared framework only talks to this interface.
 *
 * Providers must:
 *  - apply the CMS's own visibility rules (publication state and dates,
 *    access levels / capabilities, password protection, language) in
 *    query() and search(), for the current user;
 *  - use parameterized or whitelisted SQL only;
 *  - load related data (categories, tags, authors, fields) for a whole
 *    result set in batches rather than per item.
 */
interface ContentProviderInterface
{
    /**
     * Unique, stable machine name stored in particle settings, e.g.
     * "joomla.articles", "wordpress.post", "blog.posts". Lowercase letters,
     * digits, ".", "_" and "-" only.
     */
    public function getName(): string;

    /** Human readable name shown in the Content Source list. */
    public function getLabel(): string;

    /** Group label for the Content Source list, e.g. "Joomla" or "Genesis Blog". */
    public function getGroup(): string;

    /**
     * Whether the provider can be used now (extension installed and enabled,
     * tables present). Unavailable providers are not offered in the admin and
     * particles that reference them fall back to their manual content.
     */
    public function isAvailable(): bool;

    /**
     * @return list<string> ContentCapability constants.
     */
    public function getCapabilities(): array;

    public function supports(string $capability): bool;

    /**
     * Supported orderings. Keys are passed back as ContentQuery::$orderBy.
     * "published", "modified", "title" and "random" are recommended for all
     * providers.
     *
     * @return array<string, string> key => label
     */
    public function getOrderings(): array;

    /**
     * Taxonomies that can be filtered. "category" and "tag" are the standard
     * keys; others (custom taxonomies) need the TAXONOMIES capability.
     *
     * @return array<string, string> key => label
     */
    public function getTaxonomies(): array;

    public function query(ContentQuery $query): ContentResult;

    /**
     * Searchable item selector. Either searches by title ($term) or resolves
     * already selected $ids to their titles.
     *
     * @param list<int|string> $ids
     * @return list<array{id: int|string, title: string, group?: string}>
     */
    public function search(string $term, int $limit = 20, array $ids = []): array;

    /**
     * Searchable term selector for a taxonomy from getTaxonomies().
     *
     * @param list<int|string> $ids
     * @return list<array{id: int|string, title: string}>
     */
    public function searchTerms(string $taxonomy, string $term, int $limit = 20, array $ids = []): array;

    /**
     * Values that change what the current visitor may see, e.g. language and
     * access levels. They are part of every cache key, so cached content is
     * never shared between visitors with different permissions.
     *
     * @return array<string, mixed>
     */
    public function getCacheContext(): array;

    /**
     * Cache group, chosen so the CMS clears it when content changes (for
     * Joomla the component name, e.g. "com_content").
     */
    public function getCacheGroup(): string;
}
