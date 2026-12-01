<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Framework;

use Genesis\Admin\ThemeList;
use Genesis\Component\Content\Document\HtmlDocument;
use Genesis\Framework\Genesis;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Genesis::restart() creates a new container (another request, site or theme): nothing kept in
 * static state may still point to the old one.
 */
final class RestartTest extends IntegrationTestCase
{
    /**
     * Regression: the admin theme list was loaded once per process (static) and a restarted
     * container still listed the themes of the previous site.
     */
    public function testTheThemeListIsReadAgain(): void
    {
        self::assertSame(['test'], array_keys(ThemeList::getThemes()));

        $this->siteFile('themes/other/genesis/theme.yaml', "details:\n  name: Other\n  version: 2.0.0\n");
        $this->restart();

        self::assertSame(['other', 'test'], array_keys(ThemeList::getThemes()));
        self::assertSame('2.0.0', ThemeList::getTheme('other')['details.version']);
    }

    /**
     * Regression: the static document helpers kept the document of the first container.
     */
    public function testStaticDocumentCallsUseTheCurrentDocument(): void
    {
        $getObject = new \ReflectionMethod(HtmlDocument::class, 'getObject');
        self::assertSame($this->genesis['document'], $getObject->invoke(null));

        $before = $this->genesis['document'];
        $this->restart();

        self::assertNotSame($before, $this->genesis['document']);
        self::assertSame($this->genesis['document'], $getObject->invoke(null));
    }

    private function restart(): void
    {
        $global = $this->genesis['global'];
        $this->genesis = Genesis::restart();
        $this->genesis['global'] = static fn () => $global;
        $this->genesis['streams']->register();
    }
}
