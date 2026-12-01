<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\WordPress\Content;

use Genesis\Component\Content\Provider\AbstractContentProvider;
use Genesis\Component\Content\Provider\ContentCapability;
use Genesis\Component\Content\Provider\ContentItem;
use Genesis\Component\Content\Provider\ContentQuery;
use Genesis\Component\Content\Provider\ContentResult;

/**
 * Posts of one WordPress post type: posts, pages or a custom post type.
 *
 * Uses WP_Query with filters enabled, so WordPress decides visibility:
 *  - only published posts, plus private posts the user may read,
 *  - password protected posts are listed with their title only,
 *  - multilingual plugins (WPML, Polylang) filter by the current language,
 *  - term, meta and thumbnail caches are primed for the whole result set.
 */
class PostTypeProvider extends AbstractContentProvider
{
    private ?string $categoryTaxonomy = null;
    private ?string $tagTaxonomy = null;
    /** @var array<string, string> */
    private array $extraTaxonomies = [];

    public function __construct(protected string $postType)
    {
        $this->detectTaxonomies();
    }

    public function getName(): string
    {
        return 'wordpress.' . $this->postType;
    }

    public function getLabel(): string
    {
        $object = get_post_type_object($this->postType);

        return $object ? (string) $object->labels->name : $this->postType;
    }

    public function getGroup(): string
    {
        return 'WordPress';
    }

    public function isAvailable(): bool
    {
        return post_type_exists($this->postType);
    }

    public function getCapabilities(): array
    {
        $capabilities = [ContentCapability::ITEMS, ContentCapability::PAGINATION, ContentCapability::FIELDS];

        if ($this->categoryTaxonomy) {
            $capabilities[] = ContentCapability::CATEGORIES;
            if (is_taxonomy_hierarchical($this->categoryTaxonomy)) {
                $capabilities[] = ContentCapability::SUBCATEGORIES;
            }
        }
        if ($this->tagTaxonomy) {
            $capabilities[] = ContentCapability::TAGS;
        }
        if ($this->extraTaxonomies) {
            $capabilities[] = ContentCapability::TAXONOMIES;
        }
        if (post_type_supports($this->postType, 'author')) {
            $capabilities[] = ContentCapability::AUTHORS;
        }
        if ($this->postType === 'post') {
            // Sticky posts.
            $capabilities[] = ContentCapability::FEATURED;
        }
        if (post_type_supports($this->postType, 'excerpt') || post_type_supports($this->postType, 'editor')) {
            $capabilities[] = ContentCapability::EXCERPT;
        }
        if (post_type_supports($this->postType, 'editor')) {
            $capabilities[] = ContentCapability::FULLTEXT;
        }
        if (post_type_supports($this->postType, 'thumbnail')) {
            $capabilities[] = ContentCapability::IMAGES;
        }

        return $capabilities;
    }

    public function getOrderings(): array
    {
        $orderings = [
            'published' => 'Published Date',
            'modified' => 'Modified Date',
            'title' => 'Title',
            'ordering' => 'Menu Order',
            'comments' => 'Comment Count',
            'id' => 'ID',
            'selection' => 'Selected Order',
            'random' => 'Random',
        ];
        if (!post_type_supports($this->postType, 'page-attributes')) {
            unset($orderings['ordering']);
        }

        return $orderings;
    }

    public function getTaxonomies(): array
    {
        $taxonomies = [];
        if ($this->categoryTaxonomy) {
            $taxonomies['category'] = $this->taxonomyLabel($this->categoryTaxonomy);
        }
        if ($this->tagTaxonomy) {
            $taxonomies['tag'] = $this->taxonomyLabel($this->tagTaxonomy);
        }
        if ($this->supports(ContentCapability::AUTHORS)) {
            $taxonomies['author'] = 'Authors';
        }

        return $taxonomies + $this->extraTaxonomies;
    }

    public function getCacheGroup(): string
    {
        return 'genesis_content';
    }

    public function getCacheContext(): array
    {
        return [
            // Logged-in users can see private posts: never share their cache.
            'user' => is_user_logged_in() ? get_current_user_id() : 0,
            'locale' => function_exists('determine_locale') ? determine_locale() : get_locale(),
            'language' => (string) apply_filters('wpml_current_language', function_exists('pll_current_language') ? pll_current_language() : null),
            'blog' => get_current_blog_id(),
        ];
    }

    public function query(ContentQuery $query): ContentResult
    {
        $ordering = $this->ordering($query);
        $args = [
            'post_type' => $this->postType,
            'post_status' => $this->statuses(),
            'posts_per_page' => $query->limit,
            'offset' => $query->offset,
            'ignore_sticky_posts' => true,
            'suppress_filters' => false,
            'no_found_rows' => false,
            'update_post_term_cache' => true,
            'update_post_meta_cache' => true,
        ];

        $args += $this->orderArgs($ordering, $query->direction);

        if ($ids = ContentQuery::integers($query->ids)) {
            $args['post__in'] = $ids;
        } else {
            $taxQuery = $this->taxQuery($query);
            if ($taxQuery) {
                $args['tax_query'] = $taxQuery;
            }
            if ($this->supports(ContentCapability::AUTHORS) && ($authors = ContentQuery::integers($query->authors))) {
                $args['author__in'] = $authors;
            }
        }

        if ($exclude = ContentQuery::integers($query->exclude)) {
            $args['post__not_in'] = $exclude;
        }

        if ($this->postType === 'post' && $query->featured !== ContentQuery::FEATURED_INCLUDE) {
            $sticky = array_map('intval', (array) get_option('sticky_posts', []));
            if ($query->featured === ContentQuery::FEATURED_ONLY) {
                $args['post__in'] = isset($args['post__in']) ? array_values(array_intersect($args['post__in'], $sticky)) : $sticky;
                if (!$args['post__in']) {
                    return new ContentResult([], 0, $query->offset, $query->limit);
                }
            } else {
                $args['post__not_in'] = array_merge($args['post__not_in'] ?? [], $sticky);
            }
        }

        /**
         * Filters the WP_Query arguments of a Genesis content provider.
         *
         * @param array        $args
         * @param ContentQuery $query
         * @param string       $postType
         */
        $args = (array) apply_filters('genesis_content_query_args', $args, $query, $this->postType);

        $wpQuery = new \WP_Query($args);
        $posts = array_values(array_filter($wpQuery->posts, static fn ($post): bool => $post instanceof \WP_Post));

        if ($posts && function_exists('update_post_thumbnail_cache')) {
            update_post_thumbnail_cache($wpQuery);
        }

        $items = array_map(fn (\WP_Post $post): ContentItem => $this->item($post, $query), $posts);

        return new ContentResult($items, (int) $wpQuery->found_posts, $query->offset, $query->limit);
    }

    public function search(string $term, int $limit = 20, array $ids = []): array
    {
        $args = [
            'post_type' => $this->postType,
            'post_status' => ['publish', 'future', 'private'],
            'posts_per_page' => $limit,
            'orderby' => 'title',
            'order' => 'ASC',
            'ignore_sticky_posts' => true,
            'no_found_rows' => true,
            'suppress_filters' => false,
        ];

        if ($ids = ContentQuery::integers($ids)) {
            $args['post__in'] = $ids;
            $args['posts_per_page'] = count($ids);
        } elseif ($term !== '') {
            $args['s'] = $term;
        }

        $items = [];
        foreach ((new \WP_Query($args))->posts as $post) {
            if ($post instanceof \WP_Post) {
                $items[] = [
                    'id' => $post->ID,
                    'title' => wp_strip_all_tags(get_the_title($post)) ?: '#' . $post->ID,
                    'group' => $post->post_status !== 'publish' ? $post->post_status : '',
                ];
            }
        }

        return $items;
    }

    public function searchTerms(string $taxonomy, string $term, int $limit = 20, array $ids = []): array
    {
        $ids = ContentQuery::integers($ids);

        if ($taxonomy === 'author') {
            $args = ['number' => $ids ? count($ids) : $limit, 'fields' => ['ID', 'display_name'], 'orderby' => 'display_name'];
            if ($ids) {
                $args['include'] = $ids;
            } else {
                $args['has_published_posts'] = [$this->postType];
                if ($term !== '') {
                    $args['search'] = '*' . $term . '*';
                    $args['search_columns'] = ['display_name', 'user_nicename', 'user_login'];
                }
            }

            return array_map(static fn ($user): array => ['id' => (int) $user->ID, 'title' => (string) $user->display_name], get_users($args));
        }

        $name = $this->taxonomyName($taxonomy);
        if (!$name) {
            return [];
        }

        $args = ['taxonomy' => $name, 'hide_empty' => false, 'number' => $ids ? count($ids) : $limit];
        if ($ids) {
            $args['include'] = $ids;
        } elseif ($term !== '') {
            $args['search'] = $term;
        }

        $terms = get_terms($args);
        if (is_wp_error($terms)) {
            return [];
        }

        return array_map(static fn (\WP_Term $item): array => ['id' => $item->term_id, 'title' => $item->name], $terms);
    }

    protected function item(\WP_Post $post, ContentQuery $query): ContentItem
    {
        $item = new ContentItem();
        $item->id = $post->ID;
        $item->type = $post->post_type;
        $item->provider = $this->getName();
        $item->title = get_the_title($post);
        $item->alias = $post->post_name;
        $item->url = (string) get_permalink($post);
        $item->published = $this->date($post->post_date_gmt);
        $item->modified = $this->date($post->post_modified_gmt);
        $item->featured = $this->postType === 'post' && is_sticky($post->ID);

        // Password protected posts never expose their text.
        // Checked without the visitor's password cookie, because results are cached.
        $protected = $post->post_password !== '';
        if (!$protected) {
            $item->excerpt = (string) apply_filters('the_excerpt', get_the_excerpt($post));
            if ($query->withContent) {
                $item->content = (string) apply_filters('the_content', $post->post_content);
            }
        }

        $thumbnail = (int) get_post_thumbnail_id($post);
        if ($thumbnail && ($source = wp_get_attachment_image_src($thumbnail, 'large'))) {
            $alt = (string) get_post_meta($thumbnail, '_wp_attachment_image_alt', true);
            $item->image = ['src' => (string) $source[0], 'alt' => $alt !== '' ? $alt : wp_strip_all_tags($item->title)];
            $full = wp_get_attachment_image_src($thumbnail, 'full');
            $item->secondaryImage = $full ? ['src' => (string) $full[0], 'alt' => $item->image['alt']] : null;
        }

        if (post_type_supports($this->postType, 'author') && $post->post_author) {
            $authorId = (int) $post->post_author;
            $item->author = [
                'id' => $authorId,
                'name' => (string) get_the_author_meta('display_name', $authorId),
                'url' => (string) get_author_posts_url($authorId),
            ];
        }

        $item->categories = $this->terms($post, $this->categoryTaxonomy);
        $item->tags = $this->terms($post, $this->tagTaxonomy);

        if ($query->withFields && !$protected) {
            $item->fields = $this->fields($post);
        }

        $item->meta = [
            'comments' => (int) $post->comment_count,
            'status' => $post->post_status,
            'protected' => $protected,
            'format' => (string) get_post_format($post),
        ];
        foreach (array_keys($this->extraTaxonomies) as $taxonomy) {
            $item->meta['terms'][$taxonomy] = $this->terms($post, $taxonomy);
        }

        return $item;
    }

    /**
     * @return list<array{id: int, title: string, alias: string, url: string}>
     */
    protected function terms(\WP_Post $post, ?string $taxonomy): array
    {
        if (!$taxonomy) {
            return [];
        }

        $terms = get_the_terms($post, $taxonomy);
        if (!is_array($terms)) {
            return [];
        }

        return array_map(static function (\WP_Term $term): array {
            $link = get_term_link($term);

            return ['id' => $term->term_id, 'title' => $term->name, 'alias' => $term->slug, 'url' => is_wp_error($link) ? '' : (string) $link];
        }, $terms);
    }

    /**
     * Public custom fields (keys starting with "_" are private in WordPress).
     * Advanced Custom Fields values are used when ACF is active.
     *
     * @return array<string, array{label: string, value: mixed}>
     */
    protected function fields(\WP_Post $post): array
    {
        $fields = [];
        foreach ((array) get_post_meta($post->ID) as $key => $values) {
            $key = (string) $key;
            if ($key === '' || $key[0] === '_' || is_protected_meta($key, 'post')) {
                continue;
            }
            $values = array_map('maybe_unserialize', (array) $values);
            $fields[$key] = ['label' => $key, 'value' => count($values) === 1 ? $values[0] : $values];
        }

        if (function_exists('get_field_objects')) {
            foreach ((array) get_field_objects($post->ID) as $name => $field) {
                if (is_array($field)) {
                    $fields[(string) $name] = ['label' => (string) ($field['label'] ?? $name), 'value' => $field['value'] ?? null];
                }
            }
        }

        return $fields;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function taxQuery(ContentQuery $query): array
    {
        $taxQuery = [];

        if ($this->categoryTaxonomy && ($categories = ContentQuery::integers($query->categories))) {
            $taxQuery[] = ['taxonomy' => $this->categoryTaxonomy, 'field' => 'term_id', 'terms' => $categories, 'include_children' => $query->subcategories];
        }
        if ($this->categoryTaxonomy && ($excluded = ContentQuery::integers($query->excludeCategories))) {
            $taxQuery[] = ['taxonomy' => $this->categoryTaxonomy, 'field' => 'term_id', 'terms' => $excluded, 'operator' => 'NOT IN'];
        }
        if ($this->tagTaxonomy && $query->tags) {
            $tagQuery = ['relation' => 'OR'];
            if ($ids = ContentQuery::integers($query->tags)) {
                $tagQuery[] = ['taxonomy' => $this->tagTaxonomy, 'field' => 'term_id', 'terms' => $ids];
            }
            if ($names = ContentQuery::names($query->tags)) {
                $tagQuery[] = ['taxonomy' => $this->tagTaxonomy, 'field' => 'slug', 'terms' => array_map('sanitize_title', $names)];
                $tagQuery[] = ['taxonomy' => $this->tagTaxonomy, 'field' => 'name', 'terms' => $names];
            }
            $taxQuery[] = $tagQuery;
        }
        foreach ($query->terms as $key => $terms) {
            $name = $this->taxonomyName($key);
            if ($name && isset($this->extraTaxonomies[$key]) && ($ids = ContentQuery::integers($terms))) {
                $taxQuery[] = ['taxonomy' => $name, 'field' => 'term_id', 'terms' => $ids];
            }
        }

        if (count($taxQuery) > 1) {
            $taxQuery['relation'] = 'AND';
        }

        return $taxQuery;
    }

    /**
     * @return array<string, mixed>
     */
    protected function orderArgs(string $ordering, string $direction): array
    {
        $map = [
            'published' => 'date',
            'modified' => 'modified',
            'title' => 'title',
            'ordering' => 'menu_order',
            'comments' => 'comment_count',
            'id' => 'ID',
            'selection' => 'post__in',
            'random' => 'rand',
        ];

        return ['orderby' => $map[$ordering] ?? 'date', 'order' => $direction];
    }

    /**
     * @return list<string>
     */
    protected function statuses(): array
    {
        $statuses = ['publish'];
        $object = get_post_type_object($this->postType);
        if ($object && is_user_logged_in() && current_user_can($object->cap->read_private_posts)) {
            $statuses[] = 'private';
        }

        return $statuses;
    }

    protected function taxonomyName(string $key): ?string
    {
        return match (true) {
            $key === 'category' => $this->categoryTaxonomy,
            $key === 'tag' => $this->tagTaxonomy,
            isset($this->extraTaxonomies[$key]) => $key,
            default => null,
        };
    }

    protected function taxonomyLabel(string $taxonomy): string
    {
        $object = get_taxonomy($taxonomy);

        return $object ? (string) $object->labels->name : $taxonomy;
    }

    /**
     * Picks the primary category and tag taxonomies of the post type; other
     * public taxonomies become additional filters.
     */
    private function detectTaxonomies(): void
    {
        $taxonomies = get_object_taxonomies($this->postType, 'objects');

        foreach ($taxonomies as $name => $taxonomy) {
            if (!$taxonomy->public || $name === 'post_format') {
                continue;
            }
            if ($name === 'category' || (!$this->categoryTaxonomy && $taxonomy->hierarchical && !isset($taxonomies['category']))) {
                $this->categoryTaxonomy = $name;
            } elseif ($name === 'post_tag' || (!$this->tagTaxonomy && !$taxonomy->hierarchical && !isset($taxonomies['post_tag']))) {
                $this->tagTaxonomy = $name;
            }
        }

        foreach ($taxonomies as $name => $taxonomy) {
            if ($taxonomy->public && $name !== 'post_format' && $name !== $this->categoryTaxonomy && $name !== $this->tagTaxonomy) {
                $this->extraTaxonomies[$name] = (string) $taxonomy->labels->name;
            }
        }
    }
}
