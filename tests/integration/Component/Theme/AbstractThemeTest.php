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
 * The theme's Twig environment: Genesis templates added to the Twig environments of
 * the CMS (Grav, WordPress plugins) and the theme's own renderer.
 */
final class AbstractThemeTest extends IntegrationTestCase
{
    public function testAMissingThemeFolder(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Theme not found!');

        new TestTheme($this->site . '/missing', 'missing');
    }

    public function testTheNameComesFromTheFolder(): void
    {
        self::assertSame('theme', (new TestTheme($this->site . '/theme'))->name);
    }

    public function testExtendingAChainLoader(): void
    {
        $theme = $this->bootTheme();
        $chain = new ChainLoader([new ArrayLoader(['page.html.twig' => 'CMS page'])]);
        $twig = new Environment($chain);

        self::assertSame($twig, $theme->extendTwig($twig));
        self::assertTrue($twig->hasExtension(TwigExtension::class));

        // A filesystem loader with the Genesis namespaces is added to the chain.
        $loaders = $chain->getLoaders();
        self::assertCount(2, $loaders);
        self::assertInstanceOf(FilesystemLoader::class, $loaders[1]);
        self::assertContains('genesis-core', $loaders[1]->getNamespaces());
        self::assertSame('CMS page', $twig->render('page.html.twig'));

        // Extended once.
        self::assertSame($twig, $theme->add_to_twig($twig));
        self::assertCount(2, $chain->getLoaders());
    }

    public function testOtherLoadersGetNoGenesisPaths(): void
    {
        $theme = $this->bootTheme();
        $loader = new ArrayLoader(['page.html.twig' => 'CMS page']);
        $twig = new Environment($loader);

        $theme->extendTwig($twig, $loader);

        self::assertTrue($twig->hasExtension(TwigExtension::class));
        self::assertSame('CMS page', $twig->render('page.html.twig'));
    }

    public function testRendererWithoutTwigCache(): void
    {
        $theme = $this->bootTheme();
        unset($this->genesis['global']);
        $this->genesis['global'] = static fn () => new Config(['debug' => false, 'production' => true, 'compile_twig' => false]);

        $renderer = $theme->renderer();

        self::assertFalse($renderer->getCache());
        self::assertSame($renderer, $theme->renderer());
        self::assertFalse($theme->debug());
    }

    public function testDeprecatedContextHelper(): void
    {
        $theme = $this->bootTheme();

        self::assertSame(['a' => 1, 'theme' => $theme], $theme->add_to_context(['a' => 1]));
    }
}
