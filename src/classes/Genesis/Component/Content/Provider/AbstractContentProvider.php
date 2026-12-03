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
 * Convenience base class for providers.
 */
abstract class AbstractContentProvider implements ContentProviderInterface
{
    /** @var list<string> */
    protected array $capabilities = [];

    public function getGroup(): string
    {
        return '';
    }

    public function isAvailable(): bool
    {
        return true;
    }

    public function getCapabilities(): array
    {
        return $this->capabilities;
    }

    public function supports(string $capability): bool
    {
        return \in_array($capability, $this->getCapabilities(), true);
    }

    public function getOrderings(): array
    {
        return [
            'published' => 'Published Date',
            'modified' => 'Modified Date',
            'title' => 'Title',
            'random' => 'Random',
        ];
    }

    public function getTaxonomies(): array
    {
        $taxonomies = [];
        if ($this->supports(ContentCapability::CATEGORIES)) {
            $taxonomies['category'] = 'Categories';
        }
        if ($this->supports(ContentCapability::TAGS)) {
            $taxonomies['tag'] = 'Tags';
        }
        if ($this->supports(ContentCapability::AUTHORS)) {
            $taxonomies['author'] = 'Authors';
        }

        return $taxonomies;
    }

    public function searchTerms(string $taxonomy, string $term, int $limit = 20, array $ids = []): array
    {
        return [];
    }

    public function getCacheContext(): array
    {
        return [];
    }

    public function getCacheGroup(): string
    {
        return 'genesis_content';
    }

    /**
     * Ordering key validated against getOrderings(), falling back to the first.
     */
    protected function ordering(ContentQuery $query): string
    {
        $orderings = $this->getOrderings();

        return isset($orderings[$query->orderBy]) ? $query->orderBy : (string) array_key_first($orderings);
    }

    /**
     * Converts a CMS date to ISO 8601 (UTC input), or '' for empty / null dates.
     */
    protected function date(?string $value): string
    {
        if (!$value || \str_starts_with($value, '0000-00-00')) {
            return '';
        }

        try {
            return (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->format(DATE_ATOM);
        } catch (\Exception) {
            return '';
        }
    }
}
