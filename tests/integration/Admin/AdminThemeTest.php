<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin;

use Genesis\Admin\Theme as AdminTheme;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Twig\Loader\ArrayLoader;
use Twig\Loader\FilesystemLoader;

/**
 * The administration theme (Admin\Theme): its folder can be a stream, its templates come
 * from the genesis-admin stream and the folder's own templates, and an administration without
 * templates fails with a message naming the folder.
 */
final class AdminThemeTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->bootTheme();
    }

    public function testTheAdministrationFolderCanBeAStream(): void
    {
        new AdminTheme('genesis-engine://admin');

        // The stream is used as it is in the genesis-admin stream (not made relative).
        $prefixes = $this->genesis['platform']->get('streams.genesis-admin.prefixes');
        self::assertContains('genesis-engine://admin', $prefixes['']);
        self::assertContains('genesis-engine://admin/common', $prefixes['']);
        self::assertContains('genesis-engine://admin', $prefixes['assets/']);
    }

    public function testAnAdministrationWithoutTemplatesFails(): void
    {
        // The engine's admin folder has blueprints only.
        $theme = new AdminTheme('genesis-engine://admin');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Genesis admin templates were not found under "genesis-engine://admin".');
        $theme->render('@genesis-admin/partials/base.html.twig');
    }

    public function testTheTemplatesOfTheAdministrationFolder(): void
    {
        $folder = $this->site . '/admin';
        $this->siteFile('admin/templates/hello.html.twig', 'Hello {{ name }}');
        $theme = new AdminTheme($folder);

        self::assertSame('Hello Admin', $theme->render('hello.html.twig', ['name' => 'Admin']));
        self::assertSame('Hello Admin', $theme->render('@genesis-admin/hello.html.twig', ['name' => 'Admin']), 'Also in the genesis-admin namespace.');
    }

    public function testOnlyFilesystemLoadersGetTheTemplatePaths(): void
    {
        $theme = new class($this->site . '/theme') extends AdminTheme {
            public function loaderPaths(\Twig\Loader\LoaderInterface $loader): ?FilesystemLoader
            {
                return $this->setTwigLoaderPaths($loader);
            }
        };

        self::assertNull($theme->loaderPaths(new ArrayLoader(['x' => 'y'])));
    }
}
