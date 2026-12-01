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
 * Normalized content item shared by every provider.
 *
 * Particles read the same properties whether an item came from Joomla,
 * WordPress or a custom component. Provider-specific data goes into
 * $meta (e.g. hits, rating, difficulty) instead of new properties, so the
 * model does not couple to a CMS.
 *
 * Images:   ['src' => string, 'alt' => string]
 * Author:   ['id' => int|string, 'name' => string, 'url' => string]
 * Terms:    ['id' => int|string, 'title' => string, 'alias' => string, 'url' => string]
 * Fields:   [name => ['label' => string, 'value' => mixed]]
 *
 * Items are stored in the content cache as arrays (toArray / fromArray).
 */
final class ContentItem implements \JsonSerializable
{
    public string|int $id = '';
    /** @var string Provider-specific content type, e.g. "article", "post", "page", "lesson". */
    public string $type = '';
    /** @var string Provider name, e.g. "joomla.articles". */
    public string $provider = '';
    public string $title = '';
    public string $alias = '';
    /** @var string HTML introduction / excerpt. */
    public string $excerpt = '';
    /** @var string HTML full text (empty unless the query asked for it). */
    public string $content = '';
    /** @var array{src: string, alt: string}|null */
    public ?array $image = null;
    /** @var array{src: string, alt: string}|null */
    public ?array $secondaryImage = null;
    /** @var array{id: int|string, name: string, url: string}|null */
    public ?array $author = null;
    /** @var list<array{id: int|string, title: string, alias: string, url: string}> */
    public array $categories = [];
    /** @var list<array{id: int|string, title: string, alias: string, url: string}> */
    public array $tags = [];
    /** @var string ISO 8601 date. */
    public string $published = '';
    /** @var string ISO 8601 date. */
    public string $modified = '';
    public string $url = '';
    public bool $featured = false;
    /** @var array<string, array{label: string, value: mixed}> */
    public array $fields = [];
    /** @var array<string, mixed> Provider-specific metadata. */
    public array $meta = [];

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $item = new self();
        foreach (get_object_vars($item) as $key => $default) {
            if (array_key_exists($key, $data)) {
                $item->{$key} = $data[$key];
            }
        }

        return $item;
    }

    /**
     * The first (primary) category.
     *
     * @return array{id: int|string, title: string, alias: string, url: string}|null
     */
    public function category(): ?array
    {
        return $this->categories[0] ?? null;
    }

    /**
     * Value of a custom field, or $default when it is not set.
     */
    public function field(string $name, mixed $default = null): mixed
    {
        return $this->fields[$name]['value'] ?? $default;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = get_object_vars($this);
        $data['category'] = $this->category();

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
