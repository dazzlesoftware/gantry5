<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Theme;

use Genesis\Component\Config\Config;
use Genesis\Component\Twig\TwigExtension;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\TestTheme;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;

/**
 * The Twig environment of a theme (Component\Theme\AbstractTheme): adding the Genesis
 * extension and template paths to other Twig environments (platforms rendering with their
 * own Twig), the renderer without the template cache, and the deprecated aliases.
 */
final class AbstractThemeBranchesTest extends IntegrationTestCase
{
    public function testThemeFolderMustExist(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Theme not found!');

        new TestTheme($this->site . '/missing', 'missing');
    }

    public function testExtendTwigWithAChainLoader(): void
    {
        $theme = $this->bootTheme();
        $chain = new ChainLoader([new ArrayLoader(['page.html.twig' => '{{ "a.b"|fieldName }}'])]);
        $twig = new Environment($chain);

        self::assertSame($twig, $theme->extendTwig($twig));
        self::assertTrue($twig->hasExtension(TwigExtension::class));
        self::assertSame('a[b]', $twig->render('page.html.twig'));

        // The Genesis template namespaces are added in a filesystem loader of the chain.
        self::assertTrue($chain->exists('@genesis-core/page.html.twig'));
        self::assertSame($twig, $theme->add_to_twig($twig), 'Extended once.');
    }

    public function testExtendTwigWithAnotherLoader(): void
    {
        $theme = $this->bootTheme();
        $loader = new ArrayLoader(['page.html.twig' => '{{ "x"|trans }}']);
        $twig = new Environment($loader);

        $theme->extendTwig($twig, $loader);

        self::assertTrue($twig->hasExtension(TwigExtension::class), 'The extension is added, the loader left as it is.');
        self::assertFalse($loader->exists('@genesis-core/page.html.twig'));
        self::assertSame('x', $twig->render('page.html.twig'));
    }

    public function testRendererWithoutTemplateCache(): void
    {
        $global = $this->genesis['global']->toArray();
        unset($this->genesis['global']);
        $this->genesis['global'] = static fn () => new Config(['compile_twig' => false] + $global);
        $theme = $this->bootTheme();

        $renderer = $theme->renderer();

        self::assertFalse($renderer->getCache());
        self::assertSame($renderer, $theme->renderer());
        self::assertInstanceOf(FilesystemLoader::class, $renderer->getLoader());
        self::assertSame('ok', $theme->compile('{{ "ok" }}'));
        self::assertDirectoryDoesNotExist($this->site . '/cache/test/twig');
    }

    public function testDeprecatedAliases(): void
    {
        $theme = $this->bootTheme();

        self::assertTrue($theme->debug(), 'The tests run in debug mode.');
        self::assertSame(['a' => 1, 'theme' => $theme], $theme->add_to_context(['a' => 1]));
    }
}
