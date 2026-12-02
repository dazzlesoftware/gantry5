<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Theme;

use Genesis\Component\Theme\ThemeDetails;
use Genesis\Framework\Platform;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Theme details (genesis/theme.yaml of the installed themes): the theme streams,
 * parent themes and theme folder prefixes of the platforms.
 */
final class ThemeDetailsTest extends IntegrationTestCase
{
    public function testMissingTheme(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(404);
        $this->expectExceptionMessage('Theme not found.');

        new ThemeDetails('missing');
    }

    public function testDetailsOfATheme(): void
    {
        $details = new ThemeDetails('test');

        self::assertSame('test', $details['name']);
        self::assertSame('Test Theme', $details['details.title']);
        self::assertNull($details->getParent());
        self::assertNull($details->parent());
        self::assertSame(
            ['genesis-themes://test/custom', 'genesis-themes://test/', 'genesis-themes://test/common'],
            $details->getPaths()
        );
        self::assertSame(['genesis-themes://test/', 'genesis-themes://test/common'], $details->getPaths(false));
    }

    public function testCustomThemeFileWins(): void
    {
        $this->siteFile('themes/test/custom/genesis/theme.yaml', "details:\n  title: Custom Title\n");

        self::assertSame('Custom Title', (new ThemeDetails('test'))['details.title']);
    }

    public function testConfiguredPaths(): void
    {
        $this->theme('paths', "configuration:\n  theme:\n    overrides: [genesis-theme://my-custom, 'https://cdn.example.com/x']\n    base: [genesis-theme://base, 'plain']\n");

        self::assertSame(
            ['genesis-themes://paths/my-custom', 'https://cdn.example.com/x', 'genesis-themes://paths/', 'genesis-themes://paths/base', 'genesis-themes://paths/plain'],
            (new ThemeDetails('paths'))->getPaths()
        );
    }

    public function testUrls(): void
    {
        $this->theme('urls', "details:\n  icon: genesis-theme://images/icon.png\n  logo: images/logo.png\n  remote: https://cdn.example.com/logo.png\n");
        $details = new ThemeDetails('urls');

        self::assertSame('genesis-themes-urls://images/icon.png', $details->getUrl('details.icon'));
        self::assertSame('genesis-themes-urls://images/logo.png', $details->getUrl('details.logo'));
        self::assertSame('https://cdn.example.com/logo.png', $details->getUrl('details.remote'));
    }

    public function testChildTheme(): void
    {
        $this->theme('base', "details:\n  title: Base\n");
        $this->siteFile('themes/base/common/base.txt', 'from base');
        $this->theme('child.theme', "details:\n  title: Child\nconfiguration:\n  theme:\n    parent: base\n");
        $this->siteFile('themes/child.theme/common/child.txt', 'from child');

        $details = new ThemeDetails('child.theme');

        self::assertSame('base', $details->getParent());
        $parent = $details->parent();
        self::assertInstanceOf(ThemeDetails::class, $parent);
        self::assertSame('Base', $parent['details.title']);
        self::assertSame($parent, $details->parent());
        self::assertSame('genesis-themes-base://', $details->getPaths()[3]);

        // Streams of the theme and its parent.
        self::assertSame('genesis-themes-child.theme', $details->addStreams());
        $locator = $this->genesis['locator'];
        self::assertTrue($locator->schemeExists('genesis-themes-child.theme'));
        self::assertTrue($locator->schemeExists('genesis-themes-base'));
        self::assertSame('from base', file_get_contents((string) $locator->findResource('genesis-themes-child.theme://base.txt')));
        self::assertSame('from child', file_get_contents((string) $locator->findResource('genesis-themes-child.theme://child.txt')));

        // Streams are only added once.
        self::assertSame('genesis-themes-child.theme', $details->addStreams());
    }

    public function testParentLoopsStop(): void
    {
        $this->theme('one', "configuration:\n  theme:\n    parent: two\n");
        $this->theme('two', "configuration:\n  theme:\n    parent: one\n");

        $details = new ThemeDetails('one');

        self::assertSame('genesis-themes-one', $details->addStreams());
        self::assertSame('one', $details->parent()->getParent());
        self::assertTrue($this->genesis['locator']->schemeExists('genesis-themes-two'));
    }

    public function testMissingParent(): void
    {
        $this->theme('orphan', "configuration:\n  theme:\n    parent: gone\n");
        $details = new ThemeDetails('orphan');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(404);
        $this->expectExceptionMessage('Parent theme not found.');
        $details->parent();
    }

    /**
     * WordPress installs themes in prefixed folders ("g5_<theme>"); the parent setting
     * keeps the theme's own name.
     */
    public function testPrefixedThemeFolders(): void
    {
        $this->prefix('g5_');
        $this->theme('g5_helium', "configuration:\n  theme:\n    parent: helium\n");
        $this->theme('g5_base', "details:\n  title: Prefixed base\n");
        $this->theme('g5_kid', "configuration:\n  theme:\n    parent: base\n");
        $this->theme('plain', "details:\n  title: Unprefixed\n");
        $this->theme('g5_other', "configuration:\n  theme:\n    parent: plain\n");
        $this->theme('g5_third', "configuration:\n  theme:\n    parent: g5_base\n");
        $this->theme('g5_lost', "configuration:\n  theme:\n    parent: nothing\n");

        // Self reference under the installed name: no parent.
        self::assertNull((new ThemeDetails('g5_helium'))->getParent());
        // Only the prefixed parent is installed.
        self::assertSame('g5_base', (new ThemeDetails('g5_kid'))->getParent());
        // The unprefixed parent is installed.
        self::assertSame('plain', (new ThemeDetails('g5_other'))->getParent());
        // Already prefixed.
        self::assertSame('g5_base', (new ThemeDetails('g5_third'))->getParent());
        // Not installed at all: kept (parent() reports it).
        self::assertSame('nothing', (new ThemeDetails('g5_lost'))->getParent());
    }

    private function theme(string $name, string $yaml): void
    {
        $this->siteFile("themes/{$name}/genesis/theme.yaml", $yaml);
    }

    private function prefix(string $prefix): void
    {
        // The platform service is already used (streams): replace it.
        unset($this->genesis['platform']);
        $this->genesis['platform'] = static fn ($c) => new class($c, $prefix) extends Platform {
            public function __construct(\Pimple\Container $container, private string $prefix)
            {
                parent::__construct($container);
            }

            public function getThemeFolderPrefix(): string
            {
                return $this->prefix;
            }
        };
    }
}
