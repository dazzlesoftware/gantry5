<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Theme;

use Genesis\Component\Config\Config;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\TestTheme;
use Symfony\Component\Yaml\Yaml;

/**
 * The shared theme runtime (ThemeTrait): theme details as properties, outlines and
 * layouts, style presets, atoms and the preparation of the layout.
 */
final class ThemeTraitTest extends IntegrationTestCase
{
    public function testDetailsAsProperties(): void
    {
        $this->siteFile('themes/test/genesis/theme.yaml', "details:\n  name: Test\n  version: 5\n  author: Me\nconfiguration:\n  dir: ltr\n");
        $theme = $this->bootTheme();

        // "title" is the name of the theme.
        self::assertSame('Test', $theme->title);
        self::assertTrue(isset($theme->title));
        self::assertTrue(isset($theme->author));
        self::assertFalse(isset($theme->missing));
        // Integer versions get a minor version.
        self::assertSame('5.0', $theme->version);
        self::assertSame(['dir' => 'ltr'], $theme->configuration());

        $theme->title = 'Renamed';
        $theme->author = 'You';
        self::assertSame('Renamed', $theme->details()['details.name']);
        self::assertSame('You', $theme->author);

        unset($theme->title, $theme->author);
        self::assertFalse(isset($theme->title));
        self::assertNull($theme->author);
    }

    public function testTypeNeedsALayout(): void
    {
        $theme = $this->bootTheme();

        try {
            $theme->type();
            self::fail('type() needs the layout.');
        } catch (\RuntimeException $e) {
            self::assertSame('Function called too early', $e->getMessage());
        }

        $this->layout('default', ['version' => 3, 'preset' => ['name' => 'my-preset'], 'layout' => []]);
        $theme->loadLayout();
        self::assertSame('my-preset', $theme->type());
    }

    public function testLayoutWithoutAnOutline(): void
    {
        $theme = $this->bootTheme();
        unset($this->genesis['configuration']);

        $this->expectException(\LogicException::class);
        $this->expectExceptionCode(500);
        $this->expectExceptionMessage('Genesis: Outline has not been defined yet');
        $theme->loadLayout();
    }

    public function testTheLoadedLayoutIsKept(): void
    {
        $this->layout('default', ['version' => 3, 'preset' => ['name' => 'base'], 'layout' => []]);
        $this->layout('other', ['version' => 3, 'preset' => ['name' => 'other'], 'layout' => []]);
        $theme = $this->bootTheme();

        $layout = $theme->loadLayout();
        self::assertSame('default', $layout->name);
        self::assertSame($layout, $theme->loadLayout('default'));
        self::assertSame('other', $theme->loadLayout('other')->name);
        self::assertSame('other', $theme->type());
    }

    public function testHasContent(): void
    {
        $this->layout('default', ['version' => 3, 'preset' => ['name' => 'base'], 'layout' => ['/mainbar/' => [['system-content-1234']]]]);
        $this->layout('nocontent', ['version' => 3, 'preset' => ['name' => 'base'], 'layout' => ['/mainbar/' => [['position-1234']]]]);

        self::assertTrue($this->bootTheme()->hasContent());
        self::assertFalse($this->bootTheme('nocontent')->hasContent());
    }

    public function testSetLayout(): void
    {
        $this->siteFile('theme/config/other/styles.yaml', "preset: other\n");
        $theme = $this->bootTheme();
        unset($this->genesis['configuration']);

        // Without an outline: the default outline.
        $theme->setLayout();
        self::assertSame('default', $this->genesis['configuration']);

        $theme->setLayout('other');
        self::assertSame('other', $this->genesis['configuration']);
        self::assertSame('other', $this->genesis['config']->get('styles.preset'));

        // The current outline is kept unless forced.
        $theme->setLayout();
        self::assertSame('other', $this->genesis['configuration']);
        $theme->setLayout(null, true);
        self::assertSame('default', $this->genesis['configuration']);
    }

    public function testStylePresets(): void
    {
        $this->siteFile('theme/genesis/presets.yaml', Yaml::dump([
            'dark' => ['title' => 'Dark', 'styles' => ['base' => ['background' => '#000', 'text' => '#fff']]],
            'light' => ['title' => 'Light', 'styles' => ['base' => ['background' => '#fff']]],
        ]));
        $this->siteFile('theme/config/default/styles.yaml', "preset: light\nbase:\n  background: '#eee'\n");
        $theme = $this->bootTheme();

        self::assertSame(['dark', 'light'], array_keys($theme->presets()->toArray()));
        // The preset of the outline, unless forced to the selected one.
        self::assertSame('light', $theme->preset());
        self::assertNull($theme->preset(true));
        self::assertSame(['base-background' => '#eee'], array_intersect_key($theme->getCssVariables(), ['base-background' => 1]));

        // Unknown presets are ignored.
        $theme->setPreset();
        $theme->setPreset('dark');
        self::assertSame('dark', $theme->preset(true));
        self::assertSame(['base-background' => '#000', 'base-text' => '#fff'], $theme->getCssVariables());
        $theme->setPreset('missing');
        self::assertNull($theme->preset());
    }

    public function testThemesWithoutPresets(): void
    {
        $theme = $this->bootTheme();

        self::assertSame([], $theme->presets()->toArray());
        self::assertNull($theme->preset());
    }

    public function testMissingCssCompiler(): void
    {
        $this->siteFile('themes/test/genesis/theme.yaml', "details:\n  name: Test\nconfiguration:\n  css:\n    compiler: Missing\\Compiler\n");
        $theme = $this->bootTheme();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('CSS compiler used by the theme not found');
        $theme->compiler();
    }

    public function testCompilerUsesThePresetOrTheOutline(): void
    {
        $this->siteFile('theme/genesis/presets.yaml', Yaml::dump(['dark' => ['styles' => []]]));
        $theme = $this->bootTheme('other');

        // The compiled CSS file names: <name>_<outline or preset>.css (no suffix for "default").
        self::assertStringEndsWith('/main_other.css', $theme->compiler()->getCssUrl('main'));
        $theme->setPreset('dark');
        self::assertStringEndsWith('/main_dark.css', $theme->compiler()->getCssUrl('main'));

        unset($this->genesis['configuration']);
        $theme = new TestTheme($this->site . '/theme', 'test');
        self::assertStringEndsWith('/main.css', $theme->compiler()->getCssUrl('main'));
    }

    public function testAtomsAndPageAssetsAreAddedToTheDocument(): void
    {
        $theme = $this->bootTheme();
        $this->genesis['config'] = new Config([
            'page' => [
                'head' => ['atoms' => [['id' => 'custom-1', 'type' => 'custom', 'title' => 'Custom', 'attributes' => ['enabled' => 1, 'html' => '<meta name="atom">']]]],
                'assets' => ['css' => [['location' => 'https://cdn.example.com/page.css', 'priority' => 0, 'name' => 'Page']]],
            ],
        ]);

        $theme->loadAtoms();
        // Only once.
        $theme->loadAtoms();

        $document = $this->genesis['document'];
        self::assertStringContainsString('https://cdn.example.com/page.css', implode("
", $document::getStyles()));
        self::assertCount(1, $document::getStyles());
    }

    public function testFailingAtomsStopTheRenderingInDebugMode(): void
    {
        $theme = $this->bootTheme();
        $this->siteFile('theme/twig/particles/broken.html.twig', "{% throw 500 'Broken atom' %}");
        $this->genesis['config'] = new Config(['page' => ['head' => ['atoms' => [['id' => 'broken-1', 'type' => 'broken', 'title' => 'Broken', 'attributes' => ['enabled' => 1]]]]]]);

        try {
            $theme->loadAtoms();
            self::fail('A failing atom should stop the rendering in debug mode.');
        } catch (\RuntimeException $e) {
            self::assertSame('Rendering atom failed.', $e->getMessage());
            self::assertSame(500, $e->getCode());
        }
    }

    public function testFailingPageAssetsStopTheRenderingInDebugMode(): void
    {
        $theme = $this->bootTheme();
        $this->siteFile('theme/twig/particles/assets.html.twig', "{% throw 500 'Broken assets' %}");
        $this->genesis['config'] = new Config(['page' => ['assets' => ['css' => [['location' => 'a.css']]]]]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Rendering CSS/JS assets failed.');
        $theme->loadAtoms();
    }

    public function testFailingAtomsAreSkippedInProduction(): void
    {
        $theme = $this->bootTheme();
        unset($this->genesis['global']);
        $this->genesis['global'] = static fn () => new Config(['debug' => false, 'production' => false, 'compile_yaml' => true, 'compile_twig' => true]);
        $this->siteFile('theme/twig/particles/broken.html.twig', "{% throw 500 'Broken atom' %}");
        $this->siteFile('theme/twig/particles/assets.html.twig', "{% throw 500 'Broken assets' %}");
        $this->genesis['config'] = new Config(['page' => [
            'head' => ['atoms' => [['id' => 'broken-1', 'type' => 'broken', 'title' => 'Broken', 'attributes' => ['enabled' => 1]]]],
            'assets' => ['css' => [['location' => 'a.css']]],
        ]]);

        $theme->loadAtoms();

        $document = $this->genesis['document'];
        self::assertSame([], $document::getStyles());
    }

    /**
     * @param array<string, mixed> $layout
     */
    private function layout(string $outline, array $layout): void
    {
        $this->siteFile("theme/config/{$outline}/layout.yaml", Yaml::dump($layout, 6));
    }
}
