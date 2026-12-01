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
 * Capabilities a content provider can declare.
 *
 * Particle forms show a filter or display option only when the selected
 * provider declares the matching capability, and the query builder ignores
 * criteria a provider does not support.
 */
final class ContentCapability
{
    /** Pick individual or multiple content items. */
    public const ITEMS = 'items';
    /** Filter by category. */
    public const CATEGORIES = 'categories';
    /** Include items from subcategories of the selected categories. */
    public const SUBCATEGORIES = 'subcategories';
    /** Filter by tag. */
    public const TAGS = 'tags';
    /** Filter by author. */
    public const AUTHORS = 'authors';
    /** Filter featured / sticky items. */
    public const FEATURED = 'featured';
    /** Filter by additional taxonomies (see ContentProviderInterface::getTaxonomies()). */
    public const TAXONOMIES = 'taxonomies';
    /** Items carry custom field values. */
    public const FIELDS = 'fields';
    /** Items carry an introductory / excerpt text. */
    public const EXCERPT = 'excerpt';
    /** Items carry a full text. */
    public const FULLTEXT = 'fulltext';
    /** Items carry a primary image. */
    public const IMAGES = 'images';
    /** Items carry a second (full / featured) image. */
    public const SECONDARY_IMAGE = 'secondary_image';
    /** Items carry a hit / view counter. */
    public const HITS = 'hits';
    /** Results can be paged with an offset. */
    public const PAGINATION = 'pagination';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            self::ITEMS, self::CATEGORIES, self::SUBCATEGORIES, self::TAGS, self::AUTHORS, self::FEATURED,
            self::TAXONOMIES, self::FIELDS, self::EXCERPT, self::FULLTEXT, self::IMAGES, self::SECONDARY_IMAGE,
            self::HITS, self::PAGINATION,
        ];
    }
}
