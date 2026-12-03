<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Joomla\Content\Provider;

use Genesis\Component\Content\Provider\AbstractContentProvider;
use Genesis\Component\Content\Provider\ContentCapability;
use Genesis\Component\Content\Provider\ContentItem;
use Genesis\Component\Content\Provider\ContentQuery;
use Genesis\Component\Content\Provider\ContentResult;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Router\Route;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\DatabaseQuery;
use Joomla\Database\ParameterType;

/**
 * Content provider for a com_content-style Joomla table.
 *
 * Subclasses describe the table layout (columns, category / tag / featured
 * tables, field context, routes); this class builds the queries.
 *
 * Visibility for site visitors follows Joomla's own rules:
 *  - item published (state = 1) inside its publish_up / publish_down window,
 *  - item and category access within the visitor's view levels,
 *  - category published,
 *  - language = current language or "*" when multilingual is enabled,
 *  - featured "only" also honours the featured_up / featured_down window.
 *
 * All values are bound parameters or whitelisted column names, and related
 * data (authors, tags, custom fields) is loaded once per result set.
 */
abstract class AbstractTableProvider extends AbstractContentProvider
{
    /** @var string Component element, also the Joomla cache group cleaned on save. */
    protected string $component = '';
    protected string $table = '';
    /** @var string Content type alias, used by the tag map and custom fields. */
    protected string $typeAlias = '';
    protected string $type = '';
    protected string $introColumn = 'introtext';
    protected string $fullColumn = 'fulltext';
    protected ?string $excerptColumn = null;
    protected string $imagesColumn = 'images';
    /** @var array{0: string, 1: string}|null JSON keys for src / alt. */
    protected ?array $primaryImage = ['image_intro', 'image_intro_alt'];
    /** @var array{0: string, 1: string}|null */
    protected ?array $secondaryImage = ['image_fulltext', 'image_fulltext_alt'];
    protected string $categoryTable = '#__categories';
    protected ?string $categoryExtension = null;
    protected string $tagTable = '#__tags';
    protected string $tagMapTable = '#__contentitem_tag_map';
    protected ?string $frontpageTable = null;
    protected string $fieldsContext = '';

    protected array $capabilities = [
        ContentCapability::ITEMS,
        ContentCapability::CATEGORIES,
        ContentCapability::SUBCATEGORIES,
        ContentCapability::TAGS,
        ContentCapability::AUTHORS,
        ContentCapability::FEATURED,
        ContentCapability::FIELDS,
        ContentCapability::EXCERPT,
        ContentCapability::FULLTEXT,
        ContentCapability::IMAGES,
        ContentCapability::HITS,
        ContentCapability::PAGINATION,
    ];

    /** @var array<string, bool> */
    private static array $tables = [];

    /** @var array<int, string> */
    private array $categoryRoutes = [];

    abstract protected function itemRoute(int $id, string $alias, int $catid, string $language): string;

    abstract protected function categoryRoute(int $catid, string $language): string;

    protected function tagRoute(int $id, string $alias, string $language): string
    {
        return '';
    }

    public function isAvailable(): bool
    {
        return ComponentHelper::isEnabled($this->component)
            && $this->tableExists($this->table)
            && $this->tableExists($this->categoryTable);
    }

    public function getOrderings(): array
    {
        return [
            'published' => 'Published Date',
            'created' => 'Created Date',
            'modified' => 'Modified Date',
            'title' => 'Title',
            'ordering' => 'Ordering',
            'hits' => 'Hits',
            'id' => 'ID',
            'selection' => 'Selected Order',
            'random' => 'Random',
        ];
    }

    public function getCacheGroup(): string
    {
        // Joomla's AdminModel cleans the component cache group on save,
        // delete and state changes, which invalidates cached results.
        return $this->component;
    }

    public function getCacheContext(): array
    {
        $app = Factory::getApplication();
        $menu = method_exists($app, 'getMenu') && $app->isClient('site') ? $app->getMenu()->getActive() : null;

        return [
            'levels' => $this->viewLevels(),
            'language' => $app->getLanguage()->getTag(),
            'multilanguage' => $this->multilanguage(),
            'itemid' => $menu ? (int) $menu->id : 0,
        ];
    }

    public function query(ContentQuery $query): ContentResult
    {
        $db = $this->db();
        $base = $this->baseQuery(true);
        $this->applyFilters($base, $query);

        $count = clone $base;
        $count->select('COUNT(*)');
        $total = (int) $db->setQuery($count)->loadResult();

        if ($total === 0) {
            return new ContentResult([], 0, $query->offset, $query->limit);
        }

        $select = clone $base;
        $select->select($this->columns($query))
            ->select([
                $db->quoteName('c.title', 'category_title'),
                $db->quoteName('c.alias', 'category_alias'),
            ]);

        $ordering = $this->ordering($query);
        $selection = $ordering === 'selection' && $query->ids;
        if (!$selection) {
            $this->applyOrdering($select, $ordering, $query->direction);
            $select->setLimit($query->limit, $query->offset);
        }

        $rows = (array) $db->setQuery($select)->loadObjectList();

        if ($selection) {
            $position = array_flip(array_map('intval', $query->ids));
            usort($rows, static fn (object $a, object $b): int => ($position[(int) $a->id] ?? PHP_INT_MAX) <=> ($position[(int) $b->id] ?? PHP_INT_MAX));
            $rows = array_slice($rows, $query->offset, $query->limit);
        }

        return new ContentResult($this->items($rows, $query), $total, $query->offset, $query->limit);
    }

    public function search(string $term, int $limit = 20, array $ids = []): array
    {
        $db = $this->db();
        $query = $this->baseQuery(false)
            ->select([$db->quoteName('a.id'), $db->quoteName('a.title'), $db->quoteName('c.title', 'category_title')])
            ->order($db->quoteName('a.title') . ' ASC')
            ->setLimit($limit);

        $ids = ContentQuery::integers($ids);
        if ($ids) {
            $query->whereIn($db->quoteName('a.id'), $ids);
        } elseif ($term !== '') {
            $like = '%' . $db->escape($term, true) . '%';
            $query->where($db->quoteName('a.title') . ' LIKE :genesis_term')->bind(':genesis_term', $like);
        }

        $items = [];
        foreach ((array) $db->setQuery($query)->loadObjectList() as $row) {
            $items[] = ['id' => (int) $row->id, 'title' => (string) $row->title, 'group' => (string) $row->category_title];
        }

        return $items;
    }

    public function searchTerms(string $taxonomy, string $term, int $limit = 20, array $ids = []): array
    {
        $db = $this->db();
        $ids = ContentQuery::integers($ids);
        $like = '%' . $db->escape($term, true) . '%';

        switch ($taxonomy) {
            case 'category':
                $query = $db->getQuery(true)
                    ->select([$db->quoteName('id'), $db->quoteName('title'), $db->quoteName('level')])
                    ->from($db->quoteName($this->categoryTable))
                    ->whereIn($db->quoteName('published'), [0, 1])
                    ->order($db->quoteName('lft') . ' ASC');
                if ($this->categoryExtension) {
                    $extension = $this->categoryExtension;
                    $query->where($db->quoteName('extension') . ' = :genesis_extension')->bind(':genesis_extension', $extension);
                }
                break;

            case 'tag':
                $query = $db->getQuery(true)
                    ->select([$db->quoteName('id'), $db->quoteName('title')])
                    ->from($db->quoteName($this->tagTable))
                    ->whereIn($db->quoteName('published'), [0, 1])
                    ->order($db->quoteName('title') . ' ASC');
                if ($this->tagTable === '#__tags') {
                    // Skip the root of the core tag tree.
                    $query->where($db->quoteName('id') . ' > 1');
                }
                break;

            case 'author':
                $query = $db->getQuery(true)
                    ->select('DISTINCT ' . $db->quoteName('u.id') . ', ' . $db->quoteName('u.name', 'title'))
                    ->from($db->quoteName('#__users', 'u'))
                    ->join('INNER', $db->quoteName($this->table, 'a'), $db->quoteName('a.created_by') . ' = ' . $db->quoteName('u.id'))
                    ->order($db->quoteName('u.name') . ' ASC');
                $column = 'u.name';
                break;

            default:
                return [];
        }

        $prefix = $taxonomy === 'author' ? 'u.' : '';
        if ($ids) {
            $query->whereIn($db->quoteName($prefix . 'id'), $ids);
        } elseif ($term !== '') {
            $query->where($db->quoteName($column ?? 'title') . ' LIKE :genesis_term')->bind(':genesis_term', $like);
        }
        $query->setLimit($ids ? count($ids) : $limit);

        $terms = [];
        foreach ((array) $db->setQuery($query)->loadObjectList() as $row) {
            $level = (int) ($row->level ?? 1);
            $terms[] = ['id' => (int) $row->id, 'title' => str_repeat('- ', \max(0, $level - 1)) . $row->title];
        }

        return $terms;
    }

    /**
     * Items, categories and visibility rules shared by every query.
     */
    protected function baseQuery(bool $public): DatabaseQuery
    {
        $db = $this->db();
        $query = $db->getQuery(true)
            ->from($db->quoteName($this->table, 'a'))
            ->join('INNER', $db->quoteName($this->categoryTable, 'c'), $db->quoteName('c.id') . ' = ' . $db->quoteName('a.catid'));

        if ($this->categoryExtension) {
            $extension = $this->categoryExtension;
            $query->where($db->quoteName('c.extension') . ' = :genesis_category_extension')
                ->bind(':genesis_category_extension', $extension);
        }

        if (!$public) {
            return $query->whereIn($db->quoteName('a.state'), [0, 1]);
        }

        $levels = $this->viewLevels();
        $now = (new Date('now', 'UTC'))->toSql();
        $now2 = $now;

        $query->where($db->quoteName('a.state') . ' = 1')
            ->where($db->quoteName('c.published') . ' = 1')
            ->whereIn($db->quoteName('a.access'), $levels)
            ->whereIn($db->quoteName('c.access'), $levels)
            ->where('(' . $db->quoteName('a.publish_up') . ' IS NULL OR ' . $db->quoteName('a.publish_up') . ' <= :genesis_now_up)')
            ->where('(' . $db->quoteName('a.publish_down') . ' IS NULL OR ' . $db->quoteName('a.publish_down') . ' >= :genesis_now_down)')
            ->bind(':genesis_now_up', $now)
            ->bind(':genesis_now_down', $now2);

        if ($this->multilanguage()) {
            $query->whereIn($db->quoteName('a.language'), [Factory::getApplication()->getLanguage()->getTag(), '*'], ParameterType::STRING);
        }

        return $query;
    }

    protected function applyFilters(DatabaseQuery $query, ContentQuery $criteria): void
    {
        $db = $this->db();

        if ($exclude = ContentQuery::integers($criteria->exclude)) {
            $query->whereNotIn($db->quoteName('a.id'), $exclude);
        }

        if ($ids = ContentQuery::integers($criteria->ids)) {
            // Selected items take precedence over taxonomy filters.
            $query->whereIn($db->quoteName('a.id'), $ids);
        } else {
            if ($categories = ContentQuery::integers($criteria->categories)) {
                if ($criteria->subcategories) {
                    $categories = $this->withDescendants($categories);
                }
                $query->whereIn($db->quoteName('a.catid'), $categories);
            }

            if ($excluded = ContentQuery::integers($criteria->excludeCategories)) {
                $query->whereNotIn($db->quoteName('a.catid'), $excluded);
            }

            if ($criteria->tags) {
                $tags = $this->resolveTags($criteria->tags);
                if (!$tags) {
                    // Unknown tags: no match rather than no filter.
                    $query->where('1 = 0');
                } else {
                    // Built as a string: bound values of a sub-query are not
                    // carried into the outer query. Tag ids are integers.
                    $alias = $this->typeAlias;
                    $sub = $db->getQuery(true)
                        ->select($db->quoteName('m.content_item_id'))
                        ->from($db->quoteName($this->tagMapTable, 'm'))
                        ->where($db->quoteName('m.type_alias') . ' = :genesis_type_alias')
                        ->where($db->quoteName('m.tag_id') . ' IN (' . \implode(',', array_map('intval', $tags)) . ')');
                    $query->where($db->quoteName('a.id') . ' IN (' . $sub . ')')
                        ->bind(':genesis_type_alias', $alias);
                }
            }

            if ($authors = ContentQuery::integers($criteria->authors)) {
                $query->whereIn($db->quoteName('a.created_by'), $authors);
            }
        }

        if ($criteria->featured === ContentQuery::FEATURED_EXCLUDE) {
            $query->where($db->quoteName('a.featured') . ' = 0');
        } elseif ($criteria->featured === ContentQuery::FEATURED_ONLY) {
            $query->where($db->quoteName('a.featured') . ' = 1');

            if ($this->frontpageTable && $this->tableExists($this->frontpageTable)) {
                $now = (new Date('now', 'UTC'))->toSql();
                $now2 = $now;
                $query->join('LEFT', $db->quoteName($this->frontpageTable, 'fp'), $db->quoteName('fp.content_id') . ' = ' . $db->quoteName('a.id'))
                    ->where('(' . $db->quoteName('fp.featured_up') . ' IS NULL OR ' . $db->quoteName('fp.featured_up') . ' <= :genesis_featured_up)')
                    ->where('(' . $db->quoteName('fp.featured_down') . ' IS NULL OR ' . $db->quoteName('fp.featured_down') . ' >= :genesis_featured_down)')
                    ->bind(':genesis_featured_up', $now)
                    ->bind(':genesis_featured_down', $now2);
            }
        }
    }

    protected function applyOrdering(DatabaseQuery $query, string $ordering, string $direction): void
    {
        $db = $this->db();
        $direction = $direction === 'ASC' ? 'ASC' : 'DESC';

        if ($ordering === 'random') {
            $query->order($query->rand());

            return;
        }

        $columns = [
            'published' => 'a.publish_up',
            'created' => 'a.created',
            'modified' => 'a.modified',
            'title' => 'a.title',
            'ordering' => 'a.ordering',
            'hits' => 'a.hits',
            'id' => 'a.id',
            'selection' => 'a.id',
        ];

        if ($ordering === 'ordering') {
            $query->order($db->quoteName('c.lft') . ' ASC');
        }
        $query->order($db->quoteName($columns[$ordering] ?? 'a.publish_up') . ' ' . $direction)
            ->order($db->quoteName('a.id') . ' ' . $direction);
    }

    /**
     * @return list<string>
     */
    protected function columns(ContentQuery $query): array
    {
        $db = $this->db();
        $columns = ['id', 'title', 'alias', 'catid', 'created', 'created_by', 'created_by_alias', 'modified', 'publish_up', 'featured', 'hits', 'language', $this->imagesColumn, $this->introColumn];
        if ($this->excerptColumn) {
            $columns[] = $this->excerptColumn;
        }
        if ($query->withContent) {
            $columns[] = $this->fullColumn;
        }

        return array_map(static fn (string $column): string => $db->quoteName('a.' . $column), array_unique($columns));
    }

    /**
     * @param list<object> $rows
     * @return list<ContentItem>
     */
    protected function items(array $rows, ContentQuery $query): array
    {
        $ids = array_map(static fn (object $row): int => (int) $row->id, $rows);
        $authors = $this->authors(array_map(static fn (object $row): int => (int) $row->created_by, $rows));
        $tags = $this->tags($ids);
        $fields = $query->withFields ? $this->fields($ids) : [];

        $items = [];
        foreach ($rows as $row) {
            $id = (int) $row->id;
            $language = (string) $row->language;
            $images = json_decode((string) ($row->{$this->imagesColumn} ?? ''), true) ?: [];

            $item = new ContentItem();
            $item->id = $id;
            $item->type = $this->type;
            $item->provider = $this->getName();
            // Titles are HTML-safe text, like WordPress's get_the_title().
            $item->title = htmlspecialchars((string) $row->title, ENT_QUOTES | ENT_HTML5, 'UTF-8', false);
            $item->alias = (string) $row->alias;
            $intro = (string) ($row->{$this->introColumn} ?? '');
            $excerpt = $this->excerptColumn ? \trim((string) ($row->{$this->excerptColumn} ?? '')) : '';
            $item->excerpt = $excerpt !== '' ? $excerpt : $intro;
            $item->content = $query->withContent ? $intro . (string) ($row->{$this->fullColumn} ?? '') : '';
            $item->image = $this->image($images, $this->primaryImage, $item->title);
            $item->secondaryImage = $this->image($images, $this->secondaryImage, $item->title);
            $item->url = Route::_($this->itemRoute($id, $item->alias, (int) $row->catid, $language));
            $item->published = $this->date($row->publish_up ?: $row->created);
            $item->modified = $this->date($row->modified);
            $item->featured = (bool) $row->featured;

            $authorId = (int) $row->created_by;
            $authorName = \trim((string) $row->created_by_alias) ?: ($authors[$authorId] ?? '');
            $item->author = $authorName !== '' ? ['id' => $authorId, 'name' => $authorName, 'url' => ''] : null;

            $item->categories = [[
                'id' => (int) $row->catid,
                'title' => (string) $row->category_title,
                'alias' => (string) $row->category_alias,
                'url' => $this->categoryUrl((int) $row->catid, $language),
            ]];
            $item->tags = $tags[$id] ?? [];
            $item->fields = $fields[$id] ?? [];
            $item->meta = ['hits' => (int) $row->hits, 'language' => $language, 'created' => $this->date($row->created), 'created_by_alias' => \trim((string) $row->created_by_alias)];

            $items[] = $item;
        }

        return $items;
    }

    /**
     * @param array<string, mixed> $images
     * @param array{0: string, 1: string}|null $keys
     * @return array{src: string, alt: string}|null
     */
    protected function image(array $images, ?array $keys, string $title): ?array
    {
        if (!$keys || empty($images[$keys[0]]) || !is_string($images[$keys[0]])) {
            return null;
        }

        $src = HTMLHelper::cleanImageURL($images[$keys[0]])->url;
        $alt = isset($images[$keys[1]]) && is_string($images[$keys[1]]) ? $images[$keys[1]] : '';

        return ['src' => $src, 'alt' => $alt !== '' ? $alt : $title];
    }

    /**
     * @param list<int> $ids
     * @return array<int, string>
     */
    protected function authors(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if (!$ids) {
            return [];
        }

        $db = $this->db();
        $query = $db->getQuery(true)
            ->select([$db->quoteName('id'), $db->quoteName('name')])
            ->from($db->quoteName('#__users'))
            ->whereIn($db->quoteName('id'), $ids);

        return array_map('strval', (array) $db->setQuery($query)->loadAssocList('id', 'name'));
    }

    /**
     * @param list<int> $ids
     * @return array<int, list<array{id: int, title: string, alias: string, url: string}>>
     */
    protected function tags(array $ids): array
    {
        if (!$ids || !$this->tableExists($this->tagMapTable)) {
            return [];
        }

        $db = $this->db();
        $alias = $this->typeAlias;
        $query = $db->getQuery(true)
            ->select([$db->quoteName('m.content_item_id'), $db->quoteName('t.id'), $db->quoteName('t.title'), $db->quoteName('t.alias'), $db->quoteName('t.language')])
            ->from($db->quoteName($this->tagMapTable, 'm'))
            ->join('INNER', $db->quoteName($this->tagTable, 't'), $db->quoteName('t.id') . ' = ' . $db->quoteName('m.tag_id'))
            ->where($db->quoteName('m.type_alias') . ' = :genesis_tag_alias')
            ->whereIn($db->quoteName('m.content_item_id'), $ids)
            ->where($db->quoteName('t.published') . ' = 1')
            ->whereIn($db->quoteName('t.access'), $this->viewLevels())
            ->order($db->quoteName('t.title') . ' ASC')
            ->bind(':genesis_tag_alias', $alias);

        $tags = [];
        foreach ((array) $db->setQuery($query)->loadObjectList() as $row) {
            $tags[(int) $row->content_item_id][] = [
                'id' => (int) $row->id,
                'title' => (string) $row->title,
                'alias' => (string) $row->alias,
                'url' => $this->tagRoute((int) $row->id, (string) $row->alias, (string) $row->language),
            ];
        }

        return $tags;
    }

    /**
     * Custom field values (com_fields) for a result set, in one query.
     *
     * @param list<int> $ids
     * @return array<int, array<string, array{label: string, value: mixed}>>
     */
    protected function fields(array $ids): array
    {
        if (!$ids || !$this->fieldsContext || !ComponentHelper::isEnabled('com_fields')) {
            return [];
        }

        $db = $this->db();
        $context = $this->fieldsContext;
        $itemIds = array_map('strval', $ids);
        $query = $db->getQuery(true)
            ->select([$db->quoteName('v.item_id'), $db->quoteName('v.value'), $db->quoteName('f.name'), $db->quoteName('f.title')])
            ->from($db->quoteName('#__fields_values', 'v'))
            ->join('INNER', $db->quoteName('#__fields', 'f'), $db->quoteName('f.id') . ' = ' . $db->quoteName('v.field_id'))
            ->where($db->quoteName('f.context') . ' = :genesis_fields_context')
            ->where($db->quoteName('f.state') . ' = 1')
            ->whereIn($db->quoteName('f.access'), $this->viewLevels())
            ->whereIn($db->quoteName('v.item_id'), $itemIds, ParameterType::STRING)
            ->order($db->quoteName('f.ordering') . ' ASC')
            ->bind(':genesis_fields_context', $context);

        $fields = [];
        foreach ((array) $db->setQuery($query)->loadObjectList() as $row) {
            $id = (int) $row->item_id;
            $name = (string) $row->name;
            if (isset($fields[$id][$name])) {
                // Multiple values (checkboxes, list multiple, subform rows).
                $fields[$id][$name]['value'] = array_merge((array) $fields[$id][$name]['value'], [(string) $row->value]);
            } else {
                $fields[$id][$name] = ['label' => (string) $row->title, 'value' => (string) $row->value];
            }
        }

        return $fields;
    }

    /**
     * @param list<int|string> $tags Ids, titles or aliases.
     * @return list<int>
     */
    protected function resolveTags(array $tags): array
    {
        $ids = ContentQuery::integers($tags);
        $names = ContentQuery::names($tags);

        if ($names) {
            $db = $this->db();
            $select = $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName($this->tagTable))
                ->whereIn($db->quoteName('title'), $names, ParameterType::STRING);
            $byAlias = $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName($this->tagTable))
                ->whereIn($db->quoteName('alias'), $names, ParameterType::STRING);
            $ids = array_merge($ids, array_map('intval', (array) $db->setQuery($select)->loadColumn()), array_map('intval', (array) $db->setQuery($byAlias)->loadColumn()));
        }

        return array_values(array_unique($ids));
    }

    /**
     * Adds every descendant of the given categories (parent_id walk, which
     * also works when a nested set has not been rebuilt).
     *
     * @param list<int> $categories
     * @return list<int>
     */
    protected function withDescendants(array $categories): array
    {
        $db = $this->db();
        $query = $db->getQuery(true)
            ->select([$db->quoteName('id'), $db->quoteName('parent_id')])
            ->from($db->quoteName($this->categoryTable));
        if ($this->categoryExtension) {
            $extension = $this->categoryExtension;
            $query->where($db->quoteName('extension') . ' = :genesis_tree_extension')->bind(':genesis_tree_extension', $extension);
        }

        $children = [];
        foreach ((array) $db->setQuery($query)->loadObjectList() as $row) {
            $children[(int) $row->parent_id][] = (int) $row->id;
        }

        $result = $categories;
        $queue = $categories;
        while ($queue) {
            $parent = array_shift($queue);
            foreach ($children[$parent] ?? [] as $child) {
                if (!\in_array($child, $result, true)) {
                    $result[] = $child;
                    $queue[] = $child;
                }
            }
        }

        return $result;
    }

    protected function categoryUrl(int $catid, string $language): string
    {
        return $this->categoryRoutes[$catid] ??= ($catid > 0 ? Route::_($this->categoryRoute($catid, $language)) : '');
    }

    /**
     * @return list<int>
     */
    protected function viewLevels(): array
    {
        $user = Factory::getApplication()->getIdentity() ?? new User();
        $levels = array_values(array_unique(array_map('intval', $user->getAuthorisedViewLevels())));
        sort($levels);

        return $levels ?: [1];
    }

    protected function multilanguage(): bool
    {
        $app = Factory::getApplication();

        return $app->isClient('site') && Multilanguage::isEnabled();
    }

    protected function db(): DatabaseInterface
    {
        return Factory::getContainer()->get(DatabaseInterface::class);
    }

    protected function tableExists(string $table): bool
    {
        if (!isset(self::$tables[$table])) {
            $db = $this->db();
            $name = $db->replacePrefix($table);
            self::$tables[$table] = \in_array($name, $db->getTableList(), true);
        }

        return self::$tables[$table];
    }
}
