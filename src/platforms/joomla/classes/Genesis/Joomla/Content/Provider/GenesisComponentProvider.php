<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Joomla\Content\Provider;

use Genesis\Component\Content\Provider\ContentCapability;

/**
 * Posts from the Genesis Academy, Blog and Codex components.
 *
 * The three components share one schema (com_content derived) with their
 * own tables:
 *   #__{family}                items: summary (intro), body (full), excerpt,
 *                              media JSON (featured_image / _alt)
 *   #__{family}_categories     own category tree (extension = com_{family})
 *   #__{family}_tags           own tags, mapped by #__{family}_tag_map
 *                              with type_alias com_{family}.post
 *   #__{family}_frontpage      featured window
 * Custom fields use com_fields with context com_{family}.post.
 *
 * The provider is registered for each family but is only offered when the
 * component is installed, enabled and its tables exist.
 */
class GenesisComponentProvider extends AbstractTableProvider
{
    public const FAMILIES = [
        'academy' => 'Genesis Academy',
        'blog' => 'Genesis Blog',
        'codex' => 'Genesis Codex',
    ];

    protected string $introColumn = 'summary';
    protected string $fullColumn = 'body';
    protected ?string $excerptColumn = 'excerpt';
    protected string $imagesColumn = 'media';
    protected ?array $primaryImage = ['featured_image', 'featured_image_alt'];
    protected ?array $secondaryImage = null;
    protected string $type = 'post';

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

    public function __construct(protected string $family)
    {
        if (!isset(self::FAMILIES[$family])) {
            throw new \InvalidArgumentException(sprintf('Unknown Genesis component "%s".', $family));
        }

        $this->component = 'com_' . $family;
        $this->table = '#__' . $family;
        $this->typeAlias = 'com_' . $family . '.post';
        $this->fieldsContext = 'com_' . $family . '.post';
        $this->categoryTable = '#__' . $family . '_categories';
        $this->categoryExtension = 'com_' . $family;
        $this->tagTable = '#__' . $family . '_tags';
        $this->tagMapTable = '#__' . $family . '_tag_map';
        $this->frontpageTable = '#__' . $family . '_frontpage';
    }

    public function getName(): string
    {
        return $this->family . '.posts';
    }

    public function getLabel(): string
    {
        return 'Posts';
    }

    public function getGroup(): string
    {
        return self::FAMILIES[$this->family];
    }

    protected function itemRoute(int $id, string $alias, int $catid, string $language): string
    {
        $helper = $this->routeHelper();
        if ($helper && method_exists($helper, 'getPostRoute')) {
            return (string) $helper::getPostRoute($id . ':' . $alias, $catid, $language);
        }

        return 'index.php?option=' . $this->component . '&view=post&id=' . $id . ':' . rawurlencode($alias) . '&catid=' . $catid;
    }

    protected function categoryRoute(int $catid, string $language): string
    {
        $helper = $this->routeHelper();
        if ($helper && method_exists($helper, 'getCategoryRoute')) {
            return (string) $helper::getCategoryRoute($catid, $language);
        }

        return 'index.php?option=' . $this->component . '&view=category&id=' . $catid;
    }

    /**
     * @return class-string|null
     */
    protected function routeHelper(): ?string
    {
        $class = 'Joomla\\Component\\' . ucfirst($this->family) . '\\Site\\Helper\\RouteHelper';

        return \class_exists($class) ? $class : null;
    }
}
