<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Framework;

use Genesis\Component\Config\Config;
use Genesis\Component\Filesystem\Folder;
use Genesis\Component\Outline\OutlineArchive;
use Genesis\Component\Url\Url;
use DazzleSoftware\Toolbox\File\MarkdownFile;
use DazzleSoftware\Toolbox\ResourceLocator\UniformResourceLocator;
use Symfony\Component\Yaml\Yaml;

/**
 * Grav outline import: imports an archive of Html\Export that Html\Import extracted, like the
 * shared Importer (Genesis\Component\Outline\OutlineArchive): the outlines of the archive replace
 * the outlines of the site; menu settings, positions (genesis-positions://) and outline assignments
 * come from Grav archives only. Media files are copied, then the CSS is compiled again.
 *
 * With the "pages" option (the Import page's "Convert the Joomla menus and articles to pages"),
 * the menus and articles of a Joomla archive become Grav pages, as in Gantry 5, where Importer::all()
 * always did it (a demo site builder): all the pages of the site are replaced. menus() and
 * content() do the conversion.
 *
 * @package Genesis\Framework
 */
class Importer
{
    /** @var string */
    protected string $folder;
    /** @var array<string, mixed> */
    protected array $options;
    /** @var array */
    protected ?array $articles = null;
    /** @var array */
    protected array $categories = [];
    /** @var UniformResourceLocator */
    protected UniformResourceLocator $locator;

    /**
     * @param string $folder the extracted archive
     * @param array<string, mixed> $options pages: convert the menus and articles of a Joomla
     *                                      archive to pages (replaces all pages)
     */
    public function __construct(string $folder, array $options = [])
    {
        /** @var UniformResourceLocator $locator */
        $this->locator = Genesis::instance()['locator'];

        $this->folder = $folder;
        $this->options = $options;
    }

    /**
     * @return array{platform: string, outlines: string[], menus: string[], files: int, pages: bool}
     *         pages: whether the menus and articles became pages
     */
    public function all(): array
    {
        $archive = new OutlineArchive();

        $pages = false;
        if (!empty($this->options['pages'])) {
            $manifest = $archive->validate($this->folder);
            $pages = ($manifest['platform']['name'] ?? null) === 'joomla';
            if ($pages) {
                // Read and check the menus and articles before anything is written.
                $this->assertPageFiles();
            }
        }

        $result = $archive->import($this->folder, $this->locator, 'grav', function (string $source): void {
            $this->positions($source);
        });

        if ($pages) {
            $this->fetchArticles();
            $this->menus();
            $this->content();
        }

        // Particle settings of older formats in the imported layouts and particle defaults.
        Genesis::instance()['particle_migrations']->migrateOutlines($result['outlines']);
        OutlineArchive::updateCss(Genesis::instance()['theme'], $result['outlines']);

        return $result + ['pages' => $pages];
    }

    /**
     * Copies the media files of the archive (allowed media types only).
     */
    public function files(): void
    {
        (new OutlineArchive())->importFiles(
            "{$this->folder}/files",
            fn (string $uri): string|false => $this->locator->findResource($uri, true, true)
        );
    }

    /**
     * Replaces the positions (genesis-positions://) with the positions of the archive.
     */
    public function positions(?string $source = null): void
    {
        $folder = $this->locator->findResource('genesis-positions://', true, true);
        if (!is_string($folder) || $folder === '') {
            throw new \RuntimeException('Unable to resolve the positions import folder');
        }

        $archive = new OutlineArchive();
        $source ??= "{$this->folder}/positions";
        $archive->assertSafeTree($source);
        $archive->importPositions($source, $folder);
    }

    /**
     * Replaces the outlines with the outlines of the archive (without their assignments).
     */
    public function outlines(): void
    {
        $folder = $this->locator->findResource('genesis-config://', true, true);
        if (!is_string($folder) || $folder === '') {
            throw new \RuntimeException('Unable to resolve the outline import folder');
        }

        $outlines = (new OutlineArchive())->importOutlines("{$this->folder}/outlines", $folder, false);
        Genesis::instance()['particle_migrations']->migrateOutlines($outlines);
    }

    /**
     * Replaces all pages (page://) with the menus of a Joomla archive (menus/<menu>.yaml: items):
     * a page for each menu item. Call fetchArticles() first: the menu items of articles become
     * the pages of the articles.
     */
    public function menus(): void
    {
        $from = "{$this->folder}/menus";

        $pages = $this->locator->findResource('page://', true, true);
        if (is_string($pages) && is_dir($pages)) {
            Folder::delete($pages);
        }

        foreach ($this->yamlFiles($from) as $filename) {
            $menu = $this->readYaml($filename);
            if (is_array($menu['items'] ?? null)) {
                $this->menu($menu);
            }
        }
    }

    /**
     * The articles of a Joomla archive that are not menu items become blog items of their category
     * (page://category/<category>/<NN>.<alias>/blog_item.md).
     */
    public function content(): void
    {
        foreach ((array) $this->articles as $id => $filename) {
            $article = $this->readArticle($id);
            if (!$article) {
                continue;
            }

            $foldername = sprintf('%02d.%s', $id, $article['alias']);
            $folder = $this->locator->findResource("page://category/{$article['category']}/{$foldername}", true, true);
            if (!is_string($folder) || $folder === '') {
                throw new \RuntimeException('Unable to resolve the article import folder');
            }
            Folder::create($folder);

            $file = MarkdownFile::instance("{$folder}/blog_item.md");
            $file->header($article['header']);
            $file->markdown($article['content']);
            $file->save();
            $file->free();
        }
    }

    /**
     * Refuses archives whose menus or articles are not maps of valid YAML.
     */
    protected function assertPageFiles(): void
    {
        $archive = new OutlineArchive();
        foreach (['menus', 'content'] as $section) {
            $archive->assertSafeTree("{$this->folder}/{$section}");
            foreach ($this->yamlFiles("{$this->folder}/{$section}") as $file) {
                $this->readYaml($file);
            }
        }
    }

    /**
     * @param array $menu
     */
    protected function menu(array $menu): void
    {
        $config = new Config([]);
        $items = [];

        foreach ($menu['items'] as $path => $item) {
            if (!is_array($item)) {
                continue;
            }

            // Page folders are made of the aliases: letters, digits, '_' and '-' only.
            $segments = array_map([static::class, 'slug'], explode('/', \trim((string) $path, '/')));
            $path = \implode('/', $segments);
            $alias = (string) end($segments);
            $location = \str_replace('/', '/children/', $path);
            $pos = strrpos($location, '/');
            $children = $pos === false ? '' : \substr($location, 0, $pos);

            $ordering = $config->count($children, '/') + 1;
            $pos = strrpos($children, '/');
            $parent = $pos === false ? null : $config->get(\substr($children, 0, $pos), null, '/');

            $item['title'] = is_scalar($item['title'] ?? null) ? (string) $item['title'] : $alias;
            $item['link'] = is_string($item['link'] ?? null) ? $item['link'] : '';
            $item['ordering'] = $ordering;
            $item['alias'] = $alias;
            $item['path'] = $path;

            switch ($item['type'] ?? null) {
                case 'joomla.component':
                    $item['page'] = $this->createComponentPage($item);
                    break;
                case 'joomla.alias':
                    $item['page'] = $this->createAliasPage($item);
                    break;
                case 'url':
                    $item['alias'] = static::slug(\strtolower($item['title']));
                    $item['page'] = $this->createUrlPage($item);
                    break;
                case 'particle':
                    $item['page'] = $this->createParticlePage($item);
                    break;
                case 'separator':
                default:
                    $item['page'] = $this->createSeparatorPage($item);
            }

            $folder = sprintf('%s%02d.%s', (isset($parent['folder']) ? $parent['folder'] . '/' : ''), $item['ordering'], $item['alias']);
            $item['folder'] = $folder;

            $config->set($location, $item, '/');
            $items[] = $item;
        }

        foreach ($items as $menuitem) {
            $page = $menuitem['page'];
            $folder = $this->locator->findResource("page://{$menuitem['folder']}", true, true);
            if (!is_string($folder) || $folder === '') {
                throw new \RuntimeException('Unable to resolve the menu page import folder');
            }
            Folder::create($folder);

            $file = MarkdownFile::instance("{$folder}/{$page['type']}.md");
            $file->header($page['header']);
            $file->markdown($page['content']);
            $file->save();
            $file->free();
        }
    }

    /**
     * @return array
     */
    protected function fetchArticles(): array
    {
        if (!isset($this->articles)) {
            $this->articles = [];
            $this->categories = [];
            // content/categories.yaml and content/<id>-<alias>.yaml (Joomla Exporter).
            foreach ($this->yamlFiles("{$this->folder}/content") as $file) {
                $name = basename($file, '.yaml');
                if ($name === 'categories') {
                    $this->categories = $this->readYaml($file);
                } elseif (\preg_match('/^(\d+)(?:-|$)/', $name, $match) && (int) $match[1] > 0) {
                    $this->articles[(int) $match[1]] = $file;
                }
            }
            ksort($this->articles);
        }

        return $this->articles;
    }

    /**
     * @param string $id
     * @return string|null
     */
    protected function getCategoryAlias(string|int $id): ?string
    {
        return isset($this->categories[$id]['alias']) ? (string) $this->categories[$id]['alias'] : null;
    }

    /**
     * @param string $id
     * @return string|null
     */
    protected function getCategoryTitle(string|int $id): ?string
    {
        return isset($this->categories[$id]['title']) ? (string) $this->categories[$id]['title'] : null;
    }

    /**
     * @param string $id
     * @return array
     */
    protected function readArticle(string|int $id): array
    {
        if (!isset($this->articles[$id])) {
            return [];
        }

        $content = $this->readYaml($this->articles[$id]);
        $field = static fn (string $name): string => is_scalar($content[$name] ?? null) ? (string) $content[$name] : '';
        $date = static fn (string $name): ?string => !\in_array($field($name), ['', '0000-00-00 00:00:00'], true) ? $field($name) : null;
        $author = is_array($content['author'] ?? null) ? $content['author'] : [];
        $category = is_array($content['category'] ?? null) ? $content['category'] : [];

        $text = $field('introtext') . ($field('fulltext') !== '' ? "\n\n===\n\n" . $field('fulltext') : '');
        // Twig runs only for the url() calls of urlFilter(): an article with Twig syntax of its
        // own keeps its links as they are, without Twig.
        $twig = false;
        if (!\preg_match('/\{[{%#]/', $text)) {
            $filtered = $this->urlFilter($text);
            $twig = $filtered !== $text;
            $text = $filtered;
        }

        $article = [
            'type' => 'default',
            'alias' => static::slug($field('alias') ?: (string) $id),
            'catid' => $content['catid'] ?? null,
            'category' => static::slug(is_scalar($category['alias'] ?? null) ? (string) $category['alias'] : 'uncategorised'),
            'modified' => $date('modified'),
            'header' => [
                'title' => $field('title'),
                'author' => [
                    'username' => is_scalar($author['username'] ?? null) && $author['username'] !== '' ? (string) $author['username'] : null,
                    'alias' => $field('created_by_alias') ?: (is_scalar($author['realname'] ?? null) && $author['realname'] !== '' ? (string) $author['realname'] : null)
                ],
                'date' => $date('created'),
                'published' => ($content['state'] ?? null) === 1,
                'publish_date' => $date('publish_up'),
                'unpublish_date' => $date('publish_down'),
                'taxonomy' => [
                    'category' => is_scalar($category['title'] ?? null) && $category['title'] !== '' ? (string) $category['title'] : null
                ],
                'process' => [
                    'markdown' => false,
                    'twig' => $twig
                ],
                'metadata' => [
                    'keywords' => $field('metakey') ?: null,
                    'description' => $field('metadesc') ?: null
                ]
            ],
            'content' => $text
        ];

        $article = $this->filterNull($article);

        return $article;
    }

    /**
     * @param array $item
     * @return array
     */
    protected function createComponentPage(array $item): array
    {
        $page = [];

        $link = Url::parse($item['link'], true);
        $vars = is_array($link['vars'] ?? null) ? $link['vars'] : [];
        $view = $vars['view'] ?? null;
        switch ($vars['option'] ?? null) {
            case 'com_content':
                switch ($view) {
                    case 'article':
                        $id = (int) ($vars['id'] ?? 0);
                        $page = $this->readArticle($id);
                        unset($this->articles[$id]);
                        break;
                    case 'featured':
                        $page = [
                            'type' => 'blog_list',
                            'header' => [
                                'content' => [
                                    'items' => [],
                                    'limit' => 5,
                                    'order' => [
                                        'by' => 'date',
                                        'dir' => 'desc'
                                    ],
                                    'pagination' => true,
                                    'url_taxonomy_filters' => true
                                ],
                                'pagination' => 1
                            ]
                        ];
                        break;
                    case 'category':
                        // Category lists (layout "blog"; other layouts the same way).
                        $page = [
                            'type' => 'blog_list',
                            'header' => [
                                'content' => [
                                    'items' => ['@taxonomy.category' => $this->getCategoryTitle((int) ($vars['id'] ?? 0))],
                                    'limit' => 5,
                                    'order' => [
                                        'by' => 'date',
                                        'dir' => 'desc'
                                    ],
                                    'pagination' => true,
                                    'url_taxonomy_filters' => true
                                ],
                                'pagination' => 1
                            ]
                        ];
                        break;
                }
                break;
            case 'com_genesis':
                if ($view === 'error') {
                    $page = [
                        'header' => [
                            'Genesis' => [
                                'outline' => '_error'
                            ],
                            'http_response_code' => 404
                        ],
                        'content' => "Whoops. Looks like this page doesn't exist."
                    ];
                }
                break;
            case 'com_contact':
                $page = [
                    'header' => [
                        'cache_enable' => false,
                        'process' => [
                            'markdown' => true,
                            'twig' => true
                        ]
                    ],
                    'content' => "## Contact Form

{% include \"forms/form.html.twig\" with {form: forms( {route: '/form/contact'} )} %}"
                ];
                break;
            // Other components (com_search, ...): an empty page with the title of the menu item.
        }

        $page += [
            'type' => 'default',
            'header' => [],
            'content' => ''
        ];
        $page['header'] += [
            'menu' => $item['title'],
            'title' => $item['title']
        ];

        if ($page['header']['menu'] === $page['header']['title']) {
            unset($page['header']['menu']);
        }

        return $page;
    }

    /**
     * @param array $item
     * @return array
     */
    protected function createAliasPage(array $item): array
    {
        return [
            'type' => 'default',
            'header' => [
                'title' => $item['title'],
            ],
            'content' => ''
        ];
    }

    /**
     * @param array $item
     * @return array
     */
    protected function createUrlPage(array $item): array
    {
        return [
            'type' => 'default',
            'header' => [
                'menu' => $item['title'],
                'external_url' => $item['link']
            ],
            'content' => ''
        ];
    }

    /**
     * @param array $item
     * @return array
     */
    protected function createSeparatorPage(array $item): array
    {
        return [
            'type' => 'default',
            'header' => [
                'menu' => $item['title'],
                'routable' => false
            ],
            'content' => ''
        ];
    }

    /**
     * @param array $item
     * @return array
     */
    protected function createParticlePage(array $item): array
    {
        return [
            'type' => 'default',
            'header' => [
                'menu' => $item['title'],
                'routable' => false
            ],
            'content' => ''
        ];
    }

    /**
     * @param array $v
     * @return array
     */
    protected function filterNull(mixed $v): mixed
    {
        if (is_array($v)) {
            foreach ($v as $key => $value) {
                $value = $this->filterNull($value);
                if (null === $value || (is_array($value) && empty($value))) {
                    unset($v[$key]);
                } else {
                    $v[$key] = $value;
                }
            }
        }

        return $v;
    }

    /**
     * Filter stream URLs from HTML.
     *
     * @param  string $html         HTML input to be filtered.
     * @return string               Returns modified HTML.
     */
    protected function urlFilter(string $html): string
    {
        // Tokenize all PRE and CODE tags to avoid modifying any src|href|url in them
        $tokens = [];
        $html = preg_replace_callback('#<(pre|code).*?>.*?</\\1>#is', static function(array $matches) use (&$tokens): string {
            $token = uniqid('__genesis_token', false);
            $tokens['#' . $token . '#'] = $matches[0];

            return $token;
        }, $html) ?? $html;

        $html = preg_replace_callback('^(\s)url\((.*?)\)^', [static::class, 'urlHandler'], $html) ?? $html;
        $html = preg_replace_callback('^(\s)(src|href)="(.*?)"^', [static::class, 'linkHandler'], $html) ?? $html;
        $html = \preg_replace(array_keys($tokens), array_values($tokens), $html) ?? $html; // restore tokens

        return $html;
    }

    /**
     * @param array $matches
     * @return string
     * @internal
     */
    public static function linkHandler(array $matches): string
    {
        $url = \trim($matches[3]);
        if (!static::isTwigSafeUrl($url)) {
            return $matches[0];
        }

        return "{$matches[1]}{$matches[2]}=\"{{ url('{$url}') }}\"";
    }

    /**
     * @param array $matches
     * @return string
     * @internal
     */
    public static function urlHandler(array $matches): string
    {
        $url = \trim($matches[2], '"\'');
        if (!static::isTwigSafeUrl($url)) {
            return $matches[0];
        }

        return "{$matches[1]}url({{ url('{$url}') }})";
    }

    /**
     * URLs that can go into a Twig string ('...'): no quotes, braces, backslashes or spaces.
     */
    protected static function isTwigSafeUrl(string $url): bool
    {
        return $url !== '' && (bool) \preg_match('#^[A-Za-z0-9_./:?&=%~+,;@!$*()\[\]\#-]+$#', $url);
    }

    /**
     * A page folder name: letters, digits, '_' and '-' ("item" when nothing is left).
     */
    protected static function slug(string $name): string
    {
        $slug = \trim((string) \preg_replace('/[^a-z0-9_-]+/i', '-', $name), '-');

        return $slug !== '' ? $slug : 'item';
    }

    /**
     * The YAML files of a folder of the archive (not its subfolders), by name.
     *
     * @return string[]
     */
    protected function yamlFiles(string $folder): array
    {
        if (!is_dir($folder) || is_link($folder)) {
            return [];
        }

        $files = [];
        foreach ((array) scandir($folder) as $entry) {
            $path = "{$folder}/{$entry}";
            if (is_string($entry) && \preg_match('/^[A-Za-z0-9_-]+\.yaml$/', $entry) && is_file($path) && !is_link($path)) {
                $files[] = $path;
            }
        }
        sort($files);

        return $files;
    }

    /**
     * A YAML file of the archive: a map (or nothing); anything else is refused.
     *
     * @return array<mixed>
     */
    protected function readYaml(string $file): array
    {
        try {
            $data = Yaml::parse((string) file_get_contents($file));
        } catch (\Exception $e) {
            throw new \RuntimeException('Invalid export file.', 400);
        }

        if ($data !== null && !is_array($data)) {
            throw new \RuntimeException('Invalid export file.', 400);
        }

        return $data ?? [];
    }
}
