<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Component\Content\Provider;

use Genesis\Component\Event\Event;
use Genesis\Debugger;
use Genesis\Framework\Base\Genesis;

/**
 * The `genesis.content` service.
 *
 * Particles call it from Twig:
 *
 *   {% set items = genesis.content.items(particle.content, particle.items, {
 *        title: 'title', link: 'url', image: 'image.src', text: 'text'
 *   }) %}
 *
 * When the particle's content source is "manual" (or the selected provider
 * is no longer available) the particle's own items are returned unchanged,
 * so manual content and existing sites keep working.
 */
class ContentManager
{
    public const MANUAL = 'manual';

    /** Default cache lifetime in seconds. */
    public const CACHE_LIFETIME = 900;

    /** Value of the legacy `source` setting of theme particles that loaded Joomla articles. */
    public const LEGACY_SOURCE = 'joomla';

    /** Provider those particles keep using until they are saved with a content source. */
    public const LEGACY_PROVIDER = 'joomla.articles';

    /** Legacy Joomla article settings of theme particles: content key => particle setting. */
    public const LEGACY_ARTICLE_SETTINGS = [
        'categories' => 'article.filter.categories',
        'items' => 'article.filter.articles',
        'featured' => 'article.filter.featured',
        'limit' => 'article.limit.total',
        'offset' => 'article.limit.start',
        'orderby' => 'article.sort.orderby',
        'ordering' => 'article.sort.ordering',
    ];

    protected ?ContentProviderRegistry $registry = null;
    protected ?ContentCacheInterface $cache = null;

    /** @var callable(ContentProviderRegistry): void */
    protected $registrar;

    /** @var callable(): ContentCacheInterface|null */
    protected $cacheFactory;

    /**
     * @param callable(ContentProviderRegistry): void $registrar Registers the platform providers.
     * @param callable(): ContentCacheInterface|null $cacheFactory
     */
    public function __construct(callable $registrar, ?callable $cacheFactory = null, protected ?Genesis $container = null)
    {
        $this->registrar = $registrar;
        $this->cacheFactory = $cacheFactory;
    }

    public function registry(): ContentProviderRegistry
    {
        if ($this->registry === null) {
            $this->registry = new ContentProviderRegistry();

            try {
                ($this->registrar)($this->registry);
                $this->container?->fireEvent('content.providers', new Event(['registry' => $this->registry]));
            } catch (\Throwable $e) {
                $this->report($e);
            }
        }

        return $this->registry;
    }

    public function provider(string $name): ?ContentProviderInterface
    {
        return $name === '' || $name === self::MANUAL ? null : $this->registry()->get($name);
    }

    /**
     * Content Source options for particle forms.
     *
     * @param list<string> $requires Capabilities the particle needs.
     * @return array<string, string>
     */
    public function sources(array $requires = [], bool $manual = true): array
    {
        $options = $manual ? [self::MANUAL => 'Manual Content'] : [];
        foreach ($this->registry()->all($requires) as $name => $provider) {
            $group = $provider->getGroup();
            $options[$name] = $group !== '' ? $group . ': ' . $provider->getLabel() : $provider->getLabel();
        }

        return $options;
    }

    /**
     * Capabilities, orderings and taxonomies per provider, for the admin UI.
     *
     * @return array<string, array{capabilities: list<string>, orderings: array<string, string>, taxonomies: array<string, string>}>
     */
    public function describe(): array
    {
        $description = [self::MANUAL => ['capabilities' => [], 'orderings' => [], 'taxonomies' => []]];
        foreach ($this->registry()->all() as $name => $provider) {
            $description[$name] = [
                'capabilities' => array_values($provider->getCapabilities()),
                'orderings' => $provider->getOrderings(),
                'taxonomies' => $provider->getTaxonomies(),
            ];
        }

        return $description;
    }

    /**
     * Default provider for the platform: the first one registered.
     */
    public function defaultSource(): string
    {
        return (string) (array_key_first($this->registry()->all()) ?? self::MANUAL);
    }

    /**
     * Whether particle settings point to an available provider.
     *
     * @param array<string, mixed>|null $config
     */
    public function isDynamic(mixed $config): bool
    {
        $config = $this->toArray($config);

        return $this->provider((string) ($config['source'] ?? '')) !== null;
    }

    /**
     * Runs a query through the cache. Never throws: a failing or missing
     * provider returns an empty result.
     *
     * @param array<string, mixed>|ContentQuery $query
     */
    public function query(array|ContentQuery $query, int $start = 0): ContentResult
    {
        if (is_array($query)) {
            $query = ContentQuery::fromArray($query);
        }
        if ($start > 0) {
            $query = clone $query;
            $query->offset += $start;
        }

        $provider = $this->provider($query->source);
        if (!$provider) {
            return ContentResult::empty();
        }

        $cache = $this->cache();
        $group = $provider->getCacheGroup();

        try {
            // Permission- and language-aware key: the provider context holds
            // the visitor's access levels, so cached results are never shared
            // across permission sets.
            $key = 'genesis.content.' . sha1(serialize([$query->toArray(), $provider->getCacheContext()]));

            $cached = $cache->get($group, $key);
            if (is_array($cached)) {
                return ContentResult::fromArray($cached);
            }

            $result = $provider->query($query);
            if ($query->orderBy !== 'random') {
                $cache->set($group, $key, $result->toArray(), static::CACHE_LIFETIME);
            }

            return $result;
        } catch (\Throwable $e) {
            $this->report($e);

            return ContentResult::empty();
        }
    }

    /**
     * Particle items: the manual items, or provider content mapped to the
     * particle's item shape.
     *
     * $map keys are the particle item properties; values are paths into the
     * normalized item (see value()). Mapped values are added to the full
     * normalized item, which stays available as `item.content_item`.
     *
     * @param array<string, mixed>|null $config Particle `content` settings.
     * @param iterable<mixed>|null $manual Particle manual items.
     * @param array<string, string> $map
     * @return list<array<string, mixed>>
     */
    public function items(mixed $config, mixed $manual = [], array $map = [], int $start = 0): array
    {
        $config = $this->toArray($config);

        if (!$this->isDynamic($config)) {
            return $this->manual($manual);
        }

        $items = [];
        foreach ($this->query($config, $start)->items as $item) {
            $items[] = $this->map($item, $config, $map);
        }

        return $items;
    }

    /**
     * Total number of matches for particle settings, for pagination.
     *
     * @param array<string, mixed>|null $config
     */
    public function total(mixed $config, mixed $manual = []): int
    {
        $config = $this->toArray($config);

        return $this->isDynamic($config) ? $this->query($config)->total : count($this->manual($manual));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, string> $map
     * @return array<string, mixed>
     */
    public function map(ContentItem $item, array $config = [], array $map = []): array
    {
        $data = $item->toArray();
        $data['text'] = $this->text($item, $config);
        $data['title_text'] = html_entity_decode(strip_tags($item->title), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Decoded text without markup, for templates that escape it themselves.
        $data['plaintext'] = \trim((string) \preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($this->text($item, ['length' => 0] + $config)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $data['image'] = $this->image($item, $config);
        $data['date'] = $item->published;
        $data['readmore'] = \trim((string) ($config['readmore'] ?? '')) ?: 'Read More';

        $mapped = [];
        foreach ($map as $target => $path) {
            // Non-string values are literals, e.g. {enabled: true}.
            $mapped[$target] = is_string($path) ? $this->value($data, $path) : $path;
        }

        // Custom field mapping: [{key: particle property, value: field name}].
        foreach ($this->fieldMap($config) as $target => $field) {
            $value = $item->field($field);
            if ($value !== null && $value !== '') {
                $mapped[$target] = $value;
            }
        }

        return $mapped + ['content_item' => $data];
    }

    /**
     * Reads a dot path from a mapped item. Supported roots include every
     * ContentItem property plus "text", "plaintext", "title_text", "image" and "date" (resolved from the
     * particle's display settings) and "category" (primary category).
     *
     * @param array<string, mixed> $data
     */
    public function value(array $data, string $path): mixed
    {
        $value = $data;
        foreach (explode('.', $path) as $segment) {
            if (is_array($value) && array_key_exists($segment, $value)) {
                $value = $value[$segment];
            } else {
                return null;
            }
        }

        return $value;
    }

    /**
     * Maps legacy particle settings to the `content` settings.
     *
     * @param array<string, mixed> $particle
     * @param array<string, string> $legacy content key => legacy particle key
     * @return array<string, mixed>
     */
    public function migrate(mixed $particle, array $legacy = [], string $manualKey = 'items', string $legacySourceKey = 'source'): array
    {
        $particle = $this->toArray($particle);
        $content = isset($particle['content']) && is_array($particle['content']) ? $particle['content'] : [];
        $source = (string) ($content['source'] ?? '');
        $legacySource = (string) ($particle[$legacySourceKey] ?? '');

        // Before the content provider settings existed, the particle loaded
        // CMS content unless "manual" was chosen. Keep doing that until the
        // particle is saved with a source or given manual items.
        $unset = $source === '' || ($source === self::MANUAL && empty($particle[$manualKey]));
        if (!$unset || $legacySource === self::MANUAL) {
            return $content;
        }

        $content['source'] = $this->defaultSource();
        foreach ($legacy as $key => $legacyKey) {
            if (isset($particle[$legacyKey]) && $particle[$legacyKey] !== '') {
                $content[$key] = $particle[$legacyKey];
            }
        }

        if (($content['orderby'] ?? '') === 'date') {
            $content['orderby'] = 'published';
        }

        return $content;
    }

    /**
     * Content settings of a theme particle made before content providers existed.
     *
     * Those particles had a "Content Source" select (`source: particle | joomla`) and
     * Joomla article filters (e.g. `article.filter.categories`). New `content`
     * settings win; otherwise a particle saved with `source: joomla` keeps showing
     * Joomla articles (provider joomla.articles) with its old filters, mapped to
     * content keys. Anything else is the particle's manual content. The settings
     * are mapped on the fly until the particle is saved with a content source.
     *
     * @param array<string, string> $legacy content key => dot path of the legacy setting
     *                                      (default: LEGACY_ARTICLE_SETTINGS)
     * @param array<string, mixed> $defaults content values for legacy settings that were not
     *                                       saved (the defaults of the old blueprint)
     * @return array<string, mixed>
     */
    public function legacy(mixed $particle, array $legacy = [], array $defaults = [], string $legacySourceKey = 'source'): array
    {
        $particle = $this->toArray($particle);
        $content = $this->toArray($particle['content'] ?? []);
        $source = (string) ($content['source'] ?? '');

        if (($source !== '' && $source !== self::MANUAL) || ($particle[$legacySourceKey] ?? '') !== self::LEGACY_SOURCE) {
            return $content;
        }

        $settings = ['source' => self::LEGACY_PROVIDER];
        foreach ($legacy ?: self::LEGACY_ARTICLE_SETTINGS as $key => $path) {
            $value = $this->value($particle, $path);
            if ($value !== null && $value !== '' && $value !== []) {
                $settings[$key] = $value;
            }
        }
        $settings += $defaults;

        // Joomla article finder orderings that providers name differently.
        if (isset($settings['orderby'])) {
            $orderby = \strtolower((string) $settings['orderby']);
            $settings['orderby'] = ['publish_up' => 'published', 'date' => 'published', 'alias' => 'title'][$orderby] ?? $orderby;
        }
        // The finder treated 0 as "no limit".
        if (isset($settings['limit']) && (int) $settings['limit'] <= 0) {
            $settings['limit'] = ContentQuery::MAX_LIMIT;
        }

        return $settings;
    }

    /**
     * Theme particle settings made before content providers existed, upgraded to the content
     * settings legacy() maps them to, for the admin forms: the form shows (and saves) the content
     * source "Joomla: Articles" with the old filters instead of Manual Content, so the particle
     * keeps its content without being set up again. The legacy source setting and the mapped
     * legacy settings are removed; values are normalized to the options of the content/query
     * fields (the same query as legacy() at render). Settings legacy() does not map are returned
     * unchanged.
     *
     * @param array<string, mixed> $particle  the stored settings (e.g. the attributes of a layout item)
     * @param array<string, string> $legacy   as legacy()
     * @param array<string, mixed> $defaults  as legacy()
     * @param array<string, mixed> $inherited the settings $particle overrides (the particle defaults):
     *                                        a particle that inherits `source: joomla` is upgraded too
     * @return array<string, mixed>
     */
    public function upgrade(mixed $particle, array $legacy = [], array $defaults = [], string $legacySourceKey = 'source', mixed $inherited = []): array
    {
        $particle = $this->toArray($particle);
        $merged = array_replace_recursive($this->toArray($inherited), $particle);
        $source = (string) ($this->toArray($merged['content'] ?? [])['source'] ?? '');
        if (($source !== '' && $source !== self::MANUAL) || ($merged[$legacySourceKey] ?? '') !== self::LEGACY_SOURCE) {
            return $particle;
        }

        $content = $this->legacy($merged, $legacy, $defaults, $legacySourceKey);

        // The values the content/query fields offer (ContentQuery reads them the same way).
        foreach (['categories', 'items'] as $key) {
            if (isset($content[$key]) && is_array($content[$key])) {
                $content[$key] = \implode(',', array_map('strval', $content[$key]));
            }
        }
        if (isset($content['ordering'])) {
            $ordering = \strtoupper((string) $content['ordering']);
            if ($ordering === 'RANDOM') {
                $content['orderby'] = 'random';
            }
            $content['ordering'] = $ordering === 'ASC' ? 'ASC' : 'DESC';
        }
        if (isset($content['featured']) && !\in_array($content['featured'], [ContentQuery::FEATURED_EXCLUDE, ContentQuery::FEATURED_ONLY], true)) {
            $content['featured'] = ContentQuery::FEATURED_INCLUDE;
        }
        if (isset($content['limit'])) {
            $content['limit'] = \max(1, \min(ContentQuery::MAX_LIMIT, (int) $content['limit']));
        }
        if (isset($content['offset'])) {
            $content['offset'] = \max(0, (int) $content['offset']);
        }

        unset($particle[$legacySourceKey]);
        foreach ($legacy ?: self::LEGACY_ARTICLE_SETTINGS as $path) {
            $this->unsetPath($particle, explode('.', $path));
        }
        // What legacy() reads at render; stored content settings (blueprint defaults) did not apply.
        $particle['content'] = $content;

        return $particle;
    }

    /**
     * Removes a dot path and the parents it leaves empty.
     *
     * @param array<string, mixed> $data
     * @param list<string> $path
     */
    protected function unsetPath(array &$data, array $path): void
    {
        $key = array_shift($path);
        if ($key === null || !array_key_exists($key, $data)) {
            return;
        }
        if ($path === []) {
            unset($data[$key]);

            return;
        }
        if (is_array($data[$key])) {
            $this->unsetPath($data[$key], $path);
            if ($data[$key] === []) {
                unset($data[$key]);
            }
        }
    }

    /**
     * Provider content in the shape of the Joomla article objects that theme
     * particles printed before content providers existed (`article.title`,
     * `article.route`, `article.introtext`, `article.text`,
     * `article.images.image_intro`, `article.categories|last`, ...), so their
     * templates work with any provider. Empty for Manual Content.
     *
     * @param array<string, mixed>|null $config Particle `content` settings (see legacy()).
     * @param bool $fullText Load the full text (`article.text`).
     * @return list<array<string, mixed>>
     */
    public function articles(mixed $config, bool $fullText = false, int $start = 0): array
    {
        $config = $this->toArray($config);
        if (!$this->isDynamic($config)) {
            return [];
        }
        if ($fullText) {
            $config['with_content'] = true;
        }

        $articles = [];
        foreach ($this->query($config, $start)->items as $item) {
            $articles[] = $this->article($item);
        }

        return $articles;
    }

    /**
     * One content item in the legacy Joomla article shape (see articles()).
     * Titles are plain text (templates escape them), texts are HTML.
     *
     * @return array<string, mixed>
     */
    public function article(ContentItem $item): array
    {
        $image = function (?array $image) use ($item): array {
            $alt = (string) ($image['alt'] ?? '');

            // Providers use the title when an image has no alternative text; Joomla's own value was empty.
            return [(string) ($image['src'] ?? ''), $alt === $item->title ? '' : $alt];
        };
        [$intro, $introAlt] = $image($item->image);
        [$full, $fullAlt] = $image($item->secondaryImage);

        $categories = array_map(static fn (array $category): array => $category + ['id' => '', 'title' => '', 'alias' => '', 'url' => ''] + ['route' => (string) ($category['url'] ?? '')], $item->categories);
        $author = (string) ($item->author['name'] ?? '');

        return [
            'id' => $item->id,
            'title' => $this->decode($item->title),
            'alias' => $item->alias,
            'route' => $item->url,
            'url' => $item->url,
            'introtext' => $item->excerpt,
            'text' => $item->content !== '' ? $item->content : $item->excerpt,
            'images' => [
                'image_intro' => $intro,
                'image_intro_alt' => $introAlt,
                'image_fulltext' => $full,
                'image_fulltext_alt' => $fullAlt,
            ],
            'publish_up' => $item->published,
            'created' => (string) ($item->meta['created'] ?? '') ?: $item->published,
            'modified' => $item->modified ?: $item->published,
            'author' => ['id' => $item->author['id'] ?? '', 'name' => $author, 'url' => (string) ($item->author['url'] ?? '')],
            // Joomla: only the "Author's Alias" of the article; other providers: the author's name.
            'created_by_alias' => array_key_exists('created_by_alias', $item->meta) ? (string) $item->meta['created_by_alias'] : $author,
            'category' => $categories[0] ?? ['id' => '', 'title' => '', 'alias' => '', 'url' => '', 'route' => ''],
            'categories' => $categories,
            'featured' => $item->featured,
            'hits' => (int) ($item->meta['hits'] ?? 0),
            'tags' => $item->tags,
            'fields' => $item->fields,
            'content_item' => $item->toArray(),
        ];
    }

    /**
     * Distinct categories of articles (articles()) in order of appearance, e.g.
     * for the category filter buttons of a news grid.
     *
     * @param iterable<mixed> $articles
     * @return list<array<string, mixed>>
     */
    public function categories(mixed $articles): array
    {
        $categories = [];
        foreach (is_iterable($articles) ? $articles : [] as $article) {
            $category = $this->toArray($article)['category'] ?? null;
            if (is_array($category) && ($category['id'] ?? '') !== '' && !isset($categories[(string) $category['id']])) {
                $categories[(string) $category['id']] = $category;
            }
        }

        return array_values($categories);
    }

    protected function decode(string $html): string
    {
        return html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * @param iterable<mixed>|null $manual
     * @return list<array<string, mixed>>
     */
    protected function manual(mixed $manual): array
    {
        $items = [];
        foreach (is_iterable($manual) ? $manual : [] as $item) {
            $item = $this->toArray($item);
            if ($item) {
                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * @param array<string, mixed> $config
     */
    protected function text(ContentItem $item, array $config): string
    {
        $mode = (string) ($config['text'] ?? 'excerpt');
        if ($mode === 'none' || $mode === '') {
            return '';
        }

        $text = $mode === 'content' && $item->content !== '' ? $item->content : ($item->excerpt !== '' ? $item->excerpt : $item->content);
        $length = (int) ($config['length'] ?? 0);

        if ($length > 0) {
            $plain = \trim((string) \preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            if (mb_strlen($plain) > $length) {
                $cut = mb_substr($plain, 0, $length);
                $space = mb_strrpos($cut, ' ');
                $plain = \rtrim($space !== false && $space > $length * 0.6 ? mb_substr($cut, 0, $space) : $cut, " \t.,;:") . '…';
            }

            return htmlspecialchars($plain, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return $text;
    }

    /**
     * @param array<string, mixed> $config
     * @return array{src: string, alt: string}|null
     */
    protected function image(ContentItem $item, array $config): ?array
    {
        return match ((string) ($config['image'] ?? 'primary')) {
            'none', '' => null,
            'secondary' => $item->secondaryImage ?? $item->image,
            default => $item->image ?? $item->secondaryImage,
        };
    }

    /**
     * @param array<string, mixed> $config
     * @return array<string, string>
     */
    protected function fieldMap(array $config): array
    {
        $map = [];
        foreach ((array) ($config['fields'] ?? []) as $key => $value) {
            if (is_array($value)) {
                // collection.keyvalue stores [{key: value}] pairs.
                foreach ($value as $k => $v) {
                    $map[(string) $k] = (string) $v;
                }
            } elseif (is_string($key)) {
                $map[$key] = (string) $value;
            }
        }

        return array_filter($map, static fn (string $field, string $target): bool => $field !== '' && $target !== '', ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Particle data arrives as arrays or config objects.
     *
     * @return array<string, mixed>
     */
    protected function toArray(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (is_object($value) && method_exists($value, 'toArray')) {
            return (array) $value->toArray();
        }
        if ($value instanceof \Traversable) {
            return iterator_to_array($value);
        }

        return [];
    }

    protected function cache(): ContentCacheInterface
    {
        if ($this->cache === null) {
            try {
                $this->cache = $this->cacheFactory ? ($this->cacheFactory)() : null;
            } catch (\Throwable $e) {
                $this->report($e);
            }
            $this->cache ??= new NullContentCache();
        }

        return $this->cache;
    }

    protected function report(\Throwable $e): void
    {
        if (\defined('GENESIS_DEBUGGER') && \GENESIS_DEBUGGER && method_exists(Debugger::class, 'addException')) {
            Debugger::addException($e);
        }

        error_log('Genesis content provider: ' . $e->getMessage());
    }
}
