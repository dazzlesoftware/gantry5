<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Outline;

use Genesis\Component\Outline\OutlineArchive;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The outline export and import (Genesis\Component\Outline\OutlineArchive) on folders, without
 * the admin pages around them (ImportControllerTest, ExportControllerTest): which outlines, menus,
 * positions and media files are collected for an export and which are written by an import when
 * several configuration folders, invalid names or unusable files are involved.
 */
final class OutlineArchiveTest extends IntegrationTestCase
{
    private OutlineArchive $archive;

    protected function setUp(): void
    {
        parent::setUp();
        $this->archive = new OutlineArchive();
    }

    /**
     * export.yaml must exist, parse and be a Genesis manifest.
     */
    public function testTheManifestIsChecked(): void
    {
        foreach ([null, "genesis: [unclosed\n", "other:\n  version: 1\n"] as $i => $manifest) {
            $folder = $this->site . "/import{$i}";
            mkdir($folder);
            if ($manifest !== null) {
                file_put_contents($folder . '/export.yaml', $manifest);
            }
            try {
                $this->archive->readManifest($folder);
                self::fail('An invalid manifest is refused: ' . var_export($manifest, true));
            } catch (\RuntimeException $e) {
                self::assertSame(400, $e->getCode());
                self::assertSame('Invalid export file.', $e->getMessage());
            }
        }

        file_put_contents($this->site . '/import0/export.yaml', "Genesis:\n  version: 1\n");
        self::assertSame(['Genesis' => ['version' => 1]], $this->archive->readManifest($this->site . '/import0'), 'Exports of earlier versions.');
    }

    /**
     * The outlines of several configuration folders (the theme's and the site's): an outline is
     * read from the folders that have it, the first folder wins, and the base outline comes first
     * also when another name sorts before it.
     */
    public function testOutlinesOfSeveralFolders(): void
    {
        $this->siteFile('site/about/index.yaml', "name: about\n");
        $this->siteFile('site/default/styles.yaml', "accent:\n  color: red\n");
        $this->siteFile('theme/default/styles.yaml', "accent:\n  color: blue\n");
        $this->siteFile('theme/default/layout.yaml', "preset:\n  name: home\n");
        $this->siteFile('theme/default/particles/logo.yaml', "enabled: true\n");
        // "particles" and "page" are exported as one file per particle or page section.
        $this->siteFile('theme/default/particles.yaml', "logo:\n  enabled: false\n");
        $this->siteFile('theme/default/notes.txt', 'not configuration');

        $outlines = $this->archive->collectOutlines([$this->site . '/site', $this->site . '/theme']);

        self::assertSame(['default', 'about'], array_keys($outlines));
        self::assertSame('Default', $outlines['default']['title']);
        self::assertSame('home', $outlines['default']['preset']);
        self::assertSame(['layout', 'particles/logo', 'styles'], array_keys($outlines['default']['config']));
        self::assertSame(['accent' => ['color' => 'red']], $outlines['default']['config']['styles'], 'The first folder wins.');
        self::assertSame(['enabled' => true], $outlines['default']['config']['particles/logo']);
        self::assertSame('About', $outlines['about']['title']);
        self::assertNull($outlines['about']['preset']);
    }

    /**
     * Menu settings: menu/<name>.yaml of each folder, the first folder wins; other names,
     * folders and other files are not menus.
     */
    public function testMenusOfSeveralFolders(): void
    {
        $this->siteFile('site/menu/main.yaml', "items:\n  home:\n    title: Home\n");
        $this->siteFile('theme/menu/main.yaml', "items:\n  home:\n    title: Theme\n");
        $this->siteFile('theme/menu/footer.yml', "items: {}\n");
        $this->siteFile('theme/menu/not a menu.yaml', "items: {}\n");
        $this->siteFile('theme/menu/readme.txt', 'text');
        mkdir($this->site . '/theme/menu/folder.yaml');

        $menus = $this->archive->collectMenus([$this->site . '/site', $this->site . '/theme', $this->site . '/missing']);

        self::assertSame(['footer', 'main'], array_keys($menus));
        self::assertSame(['items' => ['home' => ['title' => 'Home']]], $menus['main']['config']);
    }

    /**
     * Positions: the first folder wins; empty position files are skipped (as Positions::load()
     * does); modules follow the position's ordering, the others by name, also when the ordering
     * is not a list.
     */
    public function testPositionsOfSeveralFolders(): void
    {
        $this->siteFile('site/header.yaml', "title: Site header\nordering: [b, a]\n");
        $this->siteFile('site/header/a.yaml', "type: custom\n");
        $this->siteFile('site/header/b.yaml', "type: logo\n");
        $this->siteFile('theme/header.yaml', "title: Theme header\n");
        $this->siteFile('theme/empty.yaml', '');
        $this->siteFile('theme/footer.yaml', "title: Footer\nordering: broken\n");
        $this->siteFile('theme/footer/z.yaml', "type: custom\n");
        $this->siteFile('theme/footer/m.yaml', "type: custom\n");

        $positions = $this->archive->collectPositions([$this->site . '/site', $this->site . '/theme']);

        self::assertSame(['footer', 'header'], array_keys($positions));
        self::assertSame('Site header', $positions['header']['title']);
        self::assertSame(['b', 'a'], array_keys($positions['header']['items']));
        self::assertSame(['m', 'z'], array_keys($positions['footer']['items']));
        self::assertArrayNotHasKey('ordering', $positions['footer']);
    }

    /**
     * WordPress widget areas as positions: invalid area names and widgets that are not arrays
     * are left out; a widget without a type is an "item".
     */
    public function testWidgetAreasAsPositions(): void
    {
        $positions = $this->archive->positionsForExport([
            'sidebar-1' => [['type' => 'text.widget', 'title' => 'A'], 'broken', ['title' => 'No type'], ['type' => ['x']]],
            'bad name!' => [['type' => 'text']],
            0 => [['type' => 'text']],
            'footer' => [],
        ], ['sidebar-1' => 'Main Sidebar']);

        self::assertSame(['sidebar-1', 'footer'], array_keys($positions));
        self::assertSame('Main Sidebar', $positions['sidebar-1']['title']);
        self::assertSame(['01-text-widget', '02-item', '03-item'], array_keys($positions['sidebar-1']['items']));
        self::assertSame(['title' => 'footer', 'items' => []], $positions['footer']);
    }

    /**
     * An archive without positions, outlines or menus leaves the existing ones alone.
     */
    public function testEmptySectionsDoNotReplaceAnything(): void
    {
        $this->siteFile('target/positions/header.yaml', "title: Header\n");
        $this->siteFile('target/config/default/styles.yaml', "accent: {}\n");
        mkdir($this->site . '/archive/positions', 0777, true);
        $this->siteFile('archive/outlines/readme.txt', 'no outline here');
        $this->siteFile('archive/menus/not a menu.yaml', "config: {}\n");
        $this->siteFile('archive/menus/settings.yaml', "other: {}\n");

        self::assertSame([], $this->archive->importPositions($this->site . '/archive/positions', $this->site . '/target/positions'));
        self::assertSame([], $this->archive->importOutlines($this->site . '/archive/outlines', $this->site . '/target/config'));
        self::assertSame([], $this->archive->importMenus($this->site . '/archive/menus', $this->site . '/target/config'));

        self::assertFileExists($this->site . '/target/positions/header.yaml');
        self::assertFileExists($this->site . '/target/config/default/styles.yaml');
        self::assertDirectoryDoesNotExist($this->site . '/target/config/menu');
    }

    /**
     * Importing outlines replaces the outline folders of the target, but keeps the menu settings.
     */
    public function testImportedOutlinesReplaceTheOutlineFolders(): void
    {
        $this->siteFile('target/default/styles.yaml', "accent: {}\n");
        $this->siteFile('target/old/index.yaml', "name: old\n");
        $this->siteFile('target/menu/main.yaml', "items: {}\n");
        $this->siteFile('target/notes.txt', 'kept');
        $this->siteFile('archive/default/styles.yaml', "accent:\n  color: green\n");

        self::assertSame(['default'], $this->archive->importOutlines($this->site . '/archive', $this->site . '/target'));

        self::assertDirectoryDoesNotExist($this->site . '/target/old');
        self::assertFileExists($this->site . '/target/menu/main.yaml');
        self::assertFileExists($this->site . '/target/notes.txt');
        self::assertSame(['accent' => ['color' => 'green']], Yaml::parseFile($this->site . '/target/default/styles.yaml'));
    }

    /**
     * Layouts must be in layout format 3: an older layout (version 2, or format 3 without its layout map) is
     * refused before anything is written, instead of becoming an outline that cannot be loaded.
     */
    public function testLayoutsOfAnOlderFormatAreRefused(): void
    {
        $this->siteFile('target/default/styles.yaml', "accent: {}
");
        $layouts = [
            "version: 2
preset:
  name: default
layout:
  /header/: []
",
            "version: 3
preset:
  name: default
",
            "preset:
  name: default
layout:
  /header/: []
",
        ];
        foreach ($layouts as $layout) {
            $this->siteFile('archive/default/layout.yaml', $layout);
            try {
                $this->archive->importOutlines($this->site . '/archive', $this->site . '/target');
                self::fail('A layout that is not format 3 is refused: ' . $layout);
            } catch (\RuntimeException $e) {
                self::assertSame(400, $e->getCode());
                self::assertStringContainsString('"default" is not in layout format 3', $e->getMessage());
            }
            self::assertSame(['accent' => []], Yaml::parseFile($this->site . '/target/default/styles.yaml'), 'Nothing was replaced.');
        }

        $this->siteFile('archive/default/layout.yaml', "version: 3
preset:
  name: default
layout:
  /header/: []
");
        self::assertSame(['default'], $this->archive->importOutlines($this->site . '/archive', $this->site . '/target'));
    }

    /**
     * Media files of an archive: only allowed types with safe names are copied; theme files only
     * from images/; SVG files with scripts and files without a target are skipped.
     */
    public function testOnlySafeMediaFilesAreImported(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $this->siteFile('archive/genesis-media/ok.png', $png);
        $this->siteFile('archive/genesis-media/sub/also ok.png', $png);
        $this->siteFile('archive/genesis-media/bad#name.png', $png);
        $this->siteFile('archive/genesis-media/script.php', '<?php');
        $this->siteFile('archive/genesis-media/clean.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
        $this->siteFile('archive/genesis-media/evil.svg', '<svg onload="alert(1)"></svg>');
        $this->siteFile('archive/genesis-media/lost.png', $png);
        $this->siteFile('archive/genesis-theme/images/logo.png', $png);
        $this->siteFile('archive/genesis-theme/css/logo.png', $png);

        $targets = [];
        $copied = $this->archive->importFiles($this->site . '/archive', function (string $uri) use (&$targets): string|false {
            $targets[] = $uri;

            return $uri === 'genesis-media://lost.png' ? false : $this->site . '/out/' . str_replace('://', '/', $uri);
        });

        self::assertSame(4, $copied);
        sort($targets);
        self::assertSame([
            'genesis-media://clean.svg',
            'genesis-media://lost.png',
            'genesis-media://ok.png',
            'genesis-media://sub/also ok.png',
            'genesis-theme://images/logo.png',
        ], $targets);
        self::assertFileExists($this->site . '/out/genesis-media/sub/also ok.png');
        self::assertFileExists($this->site . '/out/genesis-theme/images/logo.png');
        self::assertFileDoesNotExist($this->site . '/out/genesis-media/evil.svg');
    }

    /**
     * Media references of the configuration: absolute, hidden or parent paths, other streams and
     * theme files outside images/ are not exported.
     */
    public function testOnlySafeMediaReferencesAreExported(): void
    {
        $outlines = ['default' => ['config' => ['styles' => [
            'logo' => 'genesis-media://logo.png',
            'abs' => 'genesis-media:///etc/logo.png',
            'hidden' => 'genesis-media://.hidden/logo.png',
            'up' => 'genesis-media://a/../logo.png',
            'theme' => 'genesis-theme://images/bg.jpg',
            'theme-css' => 'genesis-theme://css/bg.jpg',
            'type' => 'genesis-media://notes.txt',
            'other' => 'genesis-engine://images/x.png',
            'missing' => 'genesis-media://missing.png',
        ]]]];

        $files = $this->archive->collectFileRefs($outlines, [], static fn (string $uri): bool => $uri !== 'genesis-media://missing.png');

        self::assertSame([
            'genesis-media' => ['logo.png' => 'genesis-media://logo.png'],
            'genesis-theme' => ['images/bg.jpg' => 'genesis-theme://images/bg.jpg'],
        ], $files);
    }

    /**
     * The CSS of the imported outlines is compiled when the theme can; a failure does not stop
     * the import.
     */
    public function testCssOfImportedOutlines(): void
    {
        OutlineArchive::updateCss(new \stdClass(), ['default']);

        $theme = new class () {
            /** @var array<string, string> */
            public array $compiled = [];

            /**
             * @param array<string, string> $outlines
             */
            public function updateCss(array $outlines): void
            {
                $this->compiled = $outlines;

                throw new \RuntimeException('SCSS error');
            }
        };
        OutlineArchive::updateCss($theme, ['default', 'blog_page']);

        self::assertSame(['default' => 'Default', 'blog_page' => 'Blog Page'], $theme->compiled);
    }
}
