<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Joomla\Content\Provider;

use Joomla\Component\Content\Site\Helper\RouteHelper as ContentRouteHelper;
use Joomla\Component\Tags\Site\Helper\RouteHelper as TagsRouteHelper;

/**
 * Joomla articles (com_content): categories and subcategories, tags,
 * featured articles, authors, custom fields, intro / full text and images.
 */
class ArticlesProvider extends AbstractTableProvider
{
    protected string $component = 'com_content';
    protected string $table = '#__content';
    protected string $typeAlias = 'com_content.article';
    protected string $type = 'article';
    protected ?string $categoryExtension = 'com_content';
    protected ?string $frontpageTable = '#__content_frontpage';
    protected string $fieldsContext = 'com_content.article';

    public function getName(): string
    {
        return 'joomla.articles';
    }

    public function getLabel(): string
    {
        return 'Articles';
    }

    public function getGroup(): string
    {
        return 'Joomla';
    }

    protected function itemRoute(int $id, string $alias, int $catid, string $language): string
    {
        return ContentRouteHelper::getArticleRoute($id . ':' . $alias, $catid, $language);
    }

    protected function categoryRoute(int $catid, string $language): string
    {
        return ContentRouteHelper::getCategoryRoute($catid, $language);
    }

    protected function tagRoute(int $id, string $alias, string $language): string
    {
        return \class_exists(TagsRouteHelper::class) ? \Joomla\CMS\Router\Route::_(TagsRouteHelper::getComponentTagRoute($id . ':' . $alias, $language)) : '';
    }
}
