<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller;

use Genesis\Framework\Importer;
use Genesis\Tests\Integration\Support\AdminRequest;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\OutlineSite;
use Genesis\Tests\Integration\Support\RendersAdmin;
use Genesis\Tests\Integration\Support\UploadedArchiveImport;
use Symfony\Component\Yaml\Yaml;

/**
 * The Grav outline import (src/platforms/grav/.../Framework/Importer.php): like the shared
 * Importer, with the positions of Grav archives (genesis-positions://, user://data/genesis/positions
 * on Grav), and with the "pages" option of the Import page the conversion of the menus and articles
 * of Joomla archives to Grav pages (page://, as the Gantry 5 Grav import always did). The Grav
 * class replaces the shared Importer (same class name): each test runs in its own PHP process,
 * which loads the Grav class first. It needs no Grav class.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class GravImportTest extends IntegrationTestCase
{
    use OutlineSite;
    use RendersAdmin;

    protected function setUp(): void
    {
        require_once GENESIS_ROOT . '/src/platforms/grav/classes/Genesis/Framework/Importer.php';
        self::assertStringContainsString('platforms/grav', str_replace('\\', '/', (string) (new \ReflectionClass(Importer::class))->getFileName()));

        parent::setUp();
        $this->bootTheme();
        $this->positionsStream();

        // Grav's page:// stream (user://pages), which may not exist yet.
        $root = str_replace('\\', '/', GENESIS_ROOT);
        $path = ltrim(substr(str_replace('\\', '/', $this->site . '/pages'), strlen($root)), '/');
        $this->genesis['streams']->add(['page' => ['type' => 'ReadOnlyStream', 'force' => true, 'prefixes' => ['' => [$path]]]]);
    }

    public function testGravArchivesReplaceTheOutlinesMenusAndPositions(): void
    {
        $this->siteFile('theme/config/old/index.yaml', "name: old\n");
        $this->siteFile('positions/old.yaml', "title: Old\n");
        $folder = $this->extracted('grav');

        $result = (new Importer($folder))->all();

        self::assertSame(['platform' => 'grav', 'outlines' => ['default', 'blog'], 'menus' => ['mainmenu'], 'files' => 1, 'pages' => false], $result);
        self::assertDirectoryDoesNotExist($this->site . '/theme/config/old');
        self::assertSame(['page' => [['blog' => true]]], Yaml::parseFile($this->site . '/theme/config/blog/assignments.yaml'));
        self::assertSame(['settings' => ['title' => 'Main']], Yaml::parseFile($this->site . '/theme/config/menu/mainmenu.yaml'));
        self::assertSame(['title' => 'Header', 'ordering' => ['logo']], Yaml::parseFile($this->site . '/positions/header.yaml'));
        self::assertSame(['title' => 'Logo', 'type' => 'particle'], Yaml::parseFile($this->site . '/positions/header/logo.yaml'));
        self::assertFileDoesNotExist($this->site . '/positions/old.yaml');
        self::assertStringEqualsFile($this->site . '/media/images/logo.png', static::png());
    }

    public function testArchivesOfOtherPlatformsKeepTheMenusAndPositions(): void
    {
        $this->siteFile('positions/old.yaml', "title: Old\n");

        $result = (new Importer($this->extracted('joomla')))->all();

        self::assertSame(['default', 'blog'], $result['outlines']);
        self::assertFileDoesNotExist($this->site . '/theme/config/blog/assignments.yaml');
        self::assertDirectoryDoesNotExist($this->site . '/theme/config/menu');
        self::assertFileExists($this->site . '/positions/old.yaml');
        self::assertDirectoryDoesNotExist($this->site . '/positions/header');
    }

    public function testTheLegacyOutlineImportSkipsFilesOtherThanYaml(): void
    {
        $folder = $this->extracted('joomla', ['outlines/blog/evil.php' => '<?php']);

        (new Importer($folder))->outlines();

        self::assertFileExists($this->site . '/theme/config/blog/index.yaml');
        self::assertFileDoesNotExist($this->site . '/theme/config/blog/evil.php');
        self::assertFileDoesNotExist($this->site . '/theme/config/blog/assignments.yaml');
    }

    public function testTheImportPageConvertsTheMenusAndArticlesOfJoomlaArchivesToPages(): void
    {
        $this->adminTheme();
        $this->siteFile('pages/01.old/default.md', "---\ntitle: Old\n---\n");
        $_FILES = ['file' => ['name' => 'export.zip', 'tmp_name' => $this->zipFile($this->joomlaPages()), 'error' => UPLOAD_ERR_OK]];
        unset($this->genesis['request']);
        $this->genesis['request'] = new AdminRequest('POST', [], ['pages' => '1']);

        $html = (string) (new UploadedArchiveImport($this->genesis))->execute('POST', [], ['ajax' => false, 'location' => 'import', 'format' => 'html']);

        self::assertStringContainsString('alert-success', $html);
        $pages = $this->site . '/pages';
        self::assertDirectoryDoesNotExist("{$pages}/01.old", 'The pages are replaced.');
        self::assertFileExists($this->site . '/theme/config/blog/index.yaml', 'The outlines are imported too.');

        self::assertSame(
            ['content' => ['items' => [], 'limit' => 5, 'order' => ['by' => 'date', 'dir' => 'desc'], 'pagination' => true, 'url_taxonomy_filters' => true], 'pagination' => 1, 'title' => 'Home'],
            $this->pageHeader("{$pages}/01.home/blog_list.md"),
            'Featured articles: a blog list.'
        );
        self::assertSame(['@taxonomy.category' => 'News'], $this->pageHeader("{$pages}/02.blog/blog_list.md")['content']['items']);

        // A menu item of an article: the article, with its links through url().
        $article = (string) file_get_contents("{$pages}/02.blog/01.hello/default.md");
        $header = $this->pageHeader("{$pages}/02.blog/01.hello/default.md");
        self::assertSame('Hello', $header['title']);
        self::assertSame(['username' => 'admin', 'alias' => 'Super User'], $header['author']);
        self::assertSame('2026-01-02 03:04:05', $header['date']);
        self::assertTrue($header['published']);
        self::assertSame(['category' => 'News'], $header['taxonomy']);
        self::assertSame(['markdown' => false, 'twig' => true], $header['process']);
        self::assertStringContainsString(" src=\"{{ url('genesis-media://images/logo.png') }}\"", $article);
        self::assertStringContainsString(" href=\"it's\"", $article, 'URLs that cannot be in a Twig string stay as they are.');
        self::assertStringContainsString("\n\n===\n\n<p>More</p>", $article);

        self::assertSame(['menu' => 'Visit us', 'external_url' => 'https://example.com'], $this->pageHeader("{$pages}/03.visit-us/default.md"));
        self::assertSame(['title' => 'Search'], $this->pageHeader("{$pages}/04.search/default.md"), 'Other components: an empty page.');
        self::assertSame(['menu' => 'Escape', 'routable' => false], $this->pageHeader("{$pages}/01.outside/default.md"), 'Folders of the aliases only.');
        self::assertDirectoryDoesNotExist($this->site . '/outside');

        // The other articles: blog items of their category, without Twig of their own.
        $other = (string) file_get_contents("{$pages}/category/news/02.twig/blog_item.md");
        self::assertSame(['markdown' => false, 'twig' => false], $this->pageHeader("{$pages}/category/news/02.twig/blog_item.md")['process']);
        self::assertStringContainsString('<p>{{ 7*7 }} <img src="images/a.png"></p>', $other, 'Articles with Twig syntax are not changed.');
        self::assertFileDoesNotExist("{$pages}/category/news/01.hello/blog_item.md", 'Articles of menu items are pages once.');
    }

    public function testPagesComeOnlyFromJoomlaArchivesWithTheOption(): void
    {
        $this->siteFile('pages/01.old/default.md', "---\ntitle: Old\n---\n");

        $result = (new Importer($this->extracted('joomla', $this->joomlaPages())))->all();
        self::assertFalse($result['pages']);
        self::assertFileExists($this->site . '/pages/01.old/default.md', 'Without the option.');
        $this->removeSitePath('cache/import');

        $result = (new Importer($this->extracted('grav', $this->joomlaPages('grav')), ['pages' => true]))->all();
        self::assertFalse($result['pages']);
        self::assertFileExists($this->site . '/pages/01.old/default.md', 'Archives of other platforms.');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidPageFiles(): array
    {
        return [
            'invalid menu' => ['menus/mainmenu.yaml', "items: [\n"],
            'invalid article' => ['content/1-hello.yaml', "title: [\n"],
            'article not a map' => ['content/1-hello.yaml', "just text\n"],
            'invalid categories' => ['content/categories.yaml', "8: [\n"],
        ];
    }

    /**
     * @dataProvider invalidPageFiles
     */
    public function testInvalidMenusAndArticlesAreRefusedBeforeAnythingIsWritten(string $file, string $contents): void
    {
        $this->siteFile('pages/01.old/default.md', "---\ntitle: Old\n---\n");
        $this->siteFile('theme/config/old/index.yaml', "name: old\n");
        $entries = $this->joomlaPages();
        $entries[$file] = $contents;

        try {
            (new Importer($this->extracted('joomla', $entries), ['pages' => true]))->all();
            self::fail('The archive is refused.');
        } catch (\RuntimeException $e) {
            self::assertSame(400, $e->getCode());
            self::assertSame('Invalid export file.', $e->getMessage());
        }

        self::assertFileExists($this->site . '/pages/01.old/default.md');
        self::assertFileExists($this->site . '/theme/config/old/index.yaml');
    }

    /**
     * An archive of the Joomla Exporter with menus, categories and articles.
     *
     * @return array<string, string>
     */
    private function joomlaPages(string $platform = 'joomla'): array
    {
        $article = static fn (array $data): string => Yaml::dump($data + [
            'introtext' => '', 'fulltext' => '', 'catid' => 8, 'category' => ['alias' => 'news', 'title' => 'News'],
            'author' => ['username' => 'admin', 'realname' => 'Super User'], 'created_by_alias' => '', 'state' => 1,
            'created' => '2026-01-02 03:04:05', 'modified' => '0000-00-00 00:00:00', 'publish_up' => '2026-01-02 03:04:05',
            'publish_down' => '0000-00-00 00:00:00', 'metakey' => '', 'metadesc' => '',
        ], 10, 2);

        return [
            'export.yaml' => Yaml::dump(['genesis' => ['version' => '1', 'format' => 1], 'platform' => ['name' => $platform]]),
            'outlines/default/styles.yaml' => "base: {}\n",
            'outlines/blog/index.yaml' => "name: blog\n",
            'menus/mainmenu.yaml' => Yaml::dump(['id' => 1, 'title' => 'Main Menu', 'items' => [
                'home' => ['type' => 'joomla.component', 'title' => 'Home', 'link' => 'index.php?option=com_content&view=featured'],
                'blog' => ['type' => 'joomla.component', 'title' => 'Blog', 'link' => 'index.php?option=com_content&view=category&layout=blog&id=8'],
                'blog/hello' => ['type' => 'joomla.component', 'title' => 'Hello', 'link' => 'index.php?option=com_content&view=article&id=1'],
                'visit' => ['type' => 'url', 'title' => 'Visit us', 'link' => 'https://example.com'],
                'search' => ['type' => 'joomla.component', 'title' => 'Search', 'link' => 'index.php?option=com_search&view=search'],
                '../outside' => ['type' => 'separator', 'title' => 'Escape'],
            ]], 10, 2),
            'content/categories.yaml' => Yaml::dump([8 => ['alias' => 'news', 'title' => 'News']]),
            'content/1-hello.yaml' => $article([
                'title' => 'Hello', 'alias' => 'hello',
                'introtext' => '<p><img src="genesis-media://images/logo.png"> <a href="it\'s">x</a></p>',
                'fulltext' => '<p>More</p>',
            ]),
            'content/2-twig.yaml' => $article(['title' => 'Twig', 'alias' => 'twig', 'introtext' => '<p>{{ 7*7 }} <img src="images/a.png"></p>']),
        ];
    }

    /**
     * The header of a page file (YAML between "---" lines).
     *
     * @return array<string, mixed>
     */
    private function pageHeader(string $file): array
    {
        self::assertFileExists($file);
        self::assertSame(1, preg_match('/^---\R(.*?)\R---/s', (string) file_get_contents($file), $match), "{$file} has a header.");

        return (array) Yaml::parse($match[1]);
    }

    /**
     * An extracted archive of the given platform.
     *
     * @param array<string, string> $extra
     */
    private function extracted(string $platform, array $extra = []): string
    {
        $entries = $extra + [
            'export.yaml' => Yaml::dump(['genesis' => ['version' => '1', 'format' => 1], 'platform' => ['name' => $platform]]),
            'outlines/default/styles.yaml' => "base: {}\n",
            'outlines/blog/index.yaml' => "name: blog\n",
            'outlines/blog/assignments.yaml' => Yaml::dump(['page' => [['blog' => true]]]),
            'menus/mainmenu.yaml' => Yaml::dump(['config' => ['settings' => ['title' => 'Main']]]),
            'positions/header.yaml' => Yaml::dump(['title' => 'Header', 'ordering' => ['logo']]),
            'positions/header/logo.yaml' => Yaml::dump(['title' => 'Logo', 'type' => 'particle']),
            'files/genesis-media/images/logo.png' => static::png(),
        ];
        $folder = $this->site . '/cache/import';
        foreach ($entries as $name => $contents) {
            $this->siteFile('cache/import/' . $name, $contents);
        }

        return $folder;
    }
}
