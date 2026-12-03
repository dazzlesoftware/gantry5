<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Joomla\Content;

use Genesis\Joomla\Category\Category;
use Genesis\Joomla\Category\CategoryFinder;
use Genesis\Joomla\Object\Collection;
use Genesis\Joomla\Object\Finder;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;

/**
 * Class ContentFinder
 * @package Genesis\Joomla\Content
 */
class ContentFinder extends Finder
{
    /** @var string */
    protected string $table = '#__content';
    /** @var bool */
    protected bool $readonly = true;
    /** @var array */
    protected array $state = [];

    /**
     * Makes all created objects as readonly.
     *
     * @param bool $readonly
     * @return $this
     */
    public function readonly(bool $readonly = true): static
    {
        $this->readonly = (bool)$readonly;

        return $this;
    }

    /**
     * @param bool $object
     * @return Collection|string[]
     */
    public function find(bool $object = true): array|Collection
    {
        $ids = parent::find();

        if (!$object) {
            return $ids;
        }

        return Content::getInstances($ids, $this->readonly);
    }

    /**
     * @param int|int[] $ids
     * @param bool $include
     * @return $this
     */
    public function id(int|array $ids, bool $include = true): static
    {
        return $this->addToGroup('a.id', $ids, $include);
    }

    /**
     * @param int|int[] $ids
     * @param bool $include
     * @return $this
     */
    public function author(int|array $ids, bool $include = true): static
    {
        return $this->addToGroup('a.created_by', $ids, $include);
    }

    /**
     * @param int|int[] $ids
     * @param bool $include
     * @return $this
     */
    public function category(int|array|Collection $ids, bool $include = true): static
    {
        if ($ids instanceof Collection) {
            $ids = $ids->toArray();
        } else {
            $ids = (array)$ids;
        }

        array_walk($ids, static function (mixed &$item): void { $item = $item instanceof Category ? $item->id : (int) $item; });

        return $this->addToGroup('a.catid', $ids, $include);
    }

    /**
     * @param int|bool $featured
     * @return $this
     */
    public function featured(bool|int $featured = true): static
    {
        $featured = (int)((bool)$featured);
        $this->where('a.featured', '=', $featured);

        return $this;
    }

    /**
     * @param string|int|bool $language
     * @return $this
     */
    public function language(string|int|bool $language = true): static
    {
        if (!$language) {
            return $this;
        }
        if ($language === true || \is_numeric($language)) {
            /** @var CMSApplication $application */
            $application = Factory::getApplication();
            $language = $application->getLanguage()->getTag();
        }
        return $this->where('a.language', 'IN', [$language, '*']);
    }

    /**
     * @param int|int[] $published
     * @return $this
     */
    public function published(int|array $published = 1): static
    {
        if (!\is_array($published)) {
            $published = [(int)$published];
        }
        return $this->where('a.state', 'IN', $published);
    }

    /**
     * @param bool $authorised
     * @return $this
     */
    public function authorised(bool $authorised = true): static
    {
        if (!$authorised) {
            return $this;
        }

        $unpublished = CategoryFinder::getUnpublished('content');
        if ($unpublished) {
            $this->where('a.catid', 'NOT IN', $unpublished);
        }

        /** @var CMSApplication $application */
        $application = Factory::getApplication();
        $user = $application->getIdentity();
        if (!$user) {
            $this->skip = true;

            return $this;
        }

        // Filter by start and end dates.
            if (!$user->authorise('core.edit.state', 'com_content') && !$user->authorise('core.edit', 'com_content')) {
            // Define now date and use modern datetime null checks (Joomla 5)
            $nowDate = $this->db->quote((new Date('now', 'UTC'))->toSql());
            $nullDateUp = $this->query->isNullDatetime('a.publish_up');
            $nullDateDown = $this->query->isNullDatetime('a.publish_down');

            $this->query
                ->where('(' . $nullDateUp . ' OR a.publish_up <= ' . $nowDate . ')')
                ->where('(' . $nullDateDown . ' OR a.publish_down >= ' . $nowDate . ')')
                ->where('a.state >= 1')
            ;
        }

        $groups = $user->getAuthorisedViewLevels();

        $this->query->join('INNER', '#__categories AS c ON c.id = a.catid');

        return $this->where('a.access', 'IN', $groups)->where('c.access', 'IN', $groups);
    }

    /**
     * @param string $key
     * @param int|int[] $ids
     * @param bool $include
     * @return $this
     */
    protected function addToGroup(string $key, int|array $ids, bool $include = true): static
    {
        $ids = (array) $ids;
        $op = $include ? 'IN' : 'NOT IN';

        if (isset($this->state[$key][$op])) {
            $this->state[$key][$op] = array_merge($this->state[$key][$op], $ids);
        } else {
            $this->state[$key][$op] = $ids;
        }

        return $this;
    }

    protected function prepare(): void
    {
        foreach ($this->state as $key => $list) {
            foreach ($list as $op => $group) {
                $this->where($key, $op, array_unique($group));
            }
        }
    }

    public function tags(array $tagIds = []): static
    {
        if (empty($tagIds['id'][0])) {
            return $this;
        }

        $input = $tagIds['id'][0];
        $tagIdsArray = [];
        $tagNamesArray = [];

        // Separate IDs and names
        $items = array_map('trim', explode(',', $input));

        foreach ($items as $item) {
            if (\is_numeric($item)) {
                $tagIdsArray[] = (int)$item;
            } else {
                $tagNamesArray[] = $item;
            }
        }

        // If we have tag names, get their IDs
        if (!empty($tagNamesArray)) {
            // Use the same database object as other methods in this class
            $query = $this->db->getQuery(true)
                ->select($this->db->quoteName('id'))
                ->from($this->db->quoteName('#__tags'))
                ->where($this->db->quoteName('title') . ' IN (' . \implode(',', array_map([$this->db, 'quote'], $tagNamesArray)) . ')');

            $this->db->setQuery($query);
            $tagIdsFromNames = $this->db->loadColumn();

            if (!empty($tagIdsFromNames)) {
                $tagIdsArray = array_merge($tagIdsArray, $tagIdsFromNames);
            }
        }

        if (empty($tagIdsArray)) {
            return $this;
        }

        $this->query->join('INNER', '#__contentitem_tag_map AS t ON t.content_item_id = a.id');

        return $this->where('t.tag_id', 'IN', $tagIdsArray)->where('t.type_alias', '=', 'com_content.article');
    }
}
