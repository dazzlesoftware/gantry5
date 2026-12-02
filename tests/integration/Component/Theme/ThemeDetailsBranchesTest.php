<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Theme;

use Genesis\Component\Theme\ThemeDetails;
use Genesis\Framework\Platform;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * The details of an installed theme (genesis/theme.yaml in the site's themes folder): the
 * custom override of the file, parent themes (also under the platform's theme folder prefix),
 * the theme streams and the conversion of theme paths and URLs to streams.
 */
final class ThemeDetailsBranchesTest extends IntegrationTestCase
{
    private function theme(string $name, string $yaml): void
    {
        $this->siteFile("themes/{$name}/genesis/theme.yaml", $yaml);
    }

    public function testThemeNotFound(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(404);
        $this->expectExceptionMessage('Theme not found.');

        new ThemeDetails('missing');
    }

    public function testCustomDetailsReplaceTheThemeFile(): void
    {
        $this->siteFile('themes/test/custom/genesis/theme.yaml', "details:\n  title: Custom Title\n");

        $details = new ThemeDetails('test');

        self::assertSame('Custom Title', $details->get('details.title'));
        self::assertSame('test', $details->get('name'));
        self::assertNull($details->parent(), 'No parent theme.');
        self::assertNull($details->getParent());
        self::assertSame(['genesis-themes://test/custom', 'genesis-themes://test/', 'genesis-themes://test/common'], $details->getPaths());
        self::assertSame(['genesis-themes://test/', 'genesis-themes://test/common'], $details->getPaths(false), 'Without the overrides.');
    }

    public function testParentThemeAndStreams(): void
    {
        $this->theme('child', "details:\n  name: Child\n  images:\n    thumbnail: 'genesis-theme://images/thumb.png'\n    preview: 'images/preview.png'\n    external: 'https://example.com/x.png'\nconfiguration:\n  theme:\n    parent: test\n    base: [common, 'genesis-engine://']\n");

        $details = new ThemeDetails('child');

        self::assertSame('test', $details->getParent());
        $parent = $details->parent();
        self::assertInstanceOf(ThemeDetails::class, $parent);
        self::assertSame('Test Theme', $parent->get('details.title'));
        self::assertSame($parent, $details->parent(), 'Loaded once.');
        self::assertSame([
            'genesis-themes://child/custom', 'genesis-themes://child/', 'genesis-themes://child/common', 'genesis-engine://', 'genesis-themes-test://',
        ], $details->getPaths(), 'The parent theme stream comes last.');

        self::assertSame('genesis-themes-child', $details->addStreams());
        $locator = $this->genesis['locator'];
        self::assertTrue($locator->schemeExists('genesis-themes-child'));
        self::assertTrue($locator->schemeExists('genesis-themes-test'));
        self::assertSame('genesis-themes-child', $details->addStreams(), 'Streams are added once.');

        self::assertSame('genesis-themes-child://images/thumb.png', $details->getUrl('details.images.thumbnail'));
        self::assertSame('genesis-themes-child://images/preview.png', $details->getUrl('details.images.preview'));
        self::assertSame('https://example.com/x.png', $details->getUrl('details.images.external'));
    }

    public function testParentThemeNotFound(): void
    {
        $this->theme('orphan', "configuration:\n  theme:\n    parent: missing\n");
        $details = new ThemeDetails('orphan');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(404);
        $this->expectExceptionMessage('Parent theme not found.');
        $details->parent();
    }

    /**
     * Themes that are each other's parent: the streams are added once each.
     */
    public function testParentLoop(): void
    {
        $this->theme('one', "configuration:\n  theme:\n    parent: two\n");
        $this->theme('two', "configuration:\n  theme:\n    parent: one\n");

        self::assertSame('genesis-themes-one', (new ThemeDetails('one'))->addStreams());
        self::assertTrue($this->genesis['locator']->schemeExists('genesis-themes-two'));
    }

    /**
     * Platforms installing themes under a prefixed folder (WordPress): the parent is the theme's
     * own name, found with or without the prefix.
     */
    public function testParentUnderThePlatformPrefix(): void
    {
        unset($this->genesis['platform']);
        $this->genesis['platform'] = static fn ($c) => new class ($c) extends Platform {
            public function getThemeFolderPrefix(): string
            {
                return 'g5_';
            }
        };
        $this->theme('g5_base', "details:\n  name: Base\n");
        $this->theme('g5_self', "configuration:\n  theme:\n    parent: self\n");
        $this->theme('g5_child', "configuration:\n  theme:\n    parent: base\n");
        $this->theme('g5_other', "configuration:\n  theme:\n    parent: test\n");
        $this->theme('g5_prefixed', "configuration:\n  theme:\n    parent: g5_base\n");

        self::assertNull((new ThemeDetails('g5_self'))->getParent(), 'The theme itself.');
        self::assertSame('g5_base', (new ThemeDetails('g5_child'))->getParent(), 'Installed with the prefix.');
        self::assertSame('test', (new ThemeDetails('g5_other'))->getParent(), 'Installed without the prefix.');
        self::assertSame('g5_base', (new ThemeDetails('g5_prefixed'))->getParent());
    }

    public function testParsePaths(): void
    {
        $details = new ThemeDetails('test');

        self::assertSame([
            'genesis-themes://test/common',
            'genesis-themes://test/custom',
            'genesis-engine://templates',
        ], $details->parsePaths(['genesis-theme://common', 'custom', 'genesis-engine://templates']));
    }
}
