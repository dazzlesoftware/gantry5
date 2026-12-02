<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Framework\Base;

use Genesis\Component\Config\Config;
use Genesis\Framework\Page;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Page settings of the outline: doctype and the attributes of <html> and <body>.
 */
final class PageTest extends IntegrationTestCase
{
    public function testDefaults(): void
    {
        $page = $this->page([]);

        self::assertSame('html', $page->doctype());
        self::assertSame('', $page->htmlAttributes());
        self::assertSame('', $page->bodyAttributes());
    }

    public function testAttributes(): void
    {
        $page = $this->page([
            'doctype' => 'xhtml',
            'html' => ['lang' => 'fr', 'class' => ['a', 'a', 'b', ''], 'empty' => ''],
            'body' => ['attribs' => [
                'class' => 'site "dark"',
                // Nested lists (e.g. data attributes) become one attribute per key.
                'data' => [['data-one' => '1'], ['data-two' => 'y']],
            ]],
        ]);

        self::assertSame('xhtml', $page->doctype());
        self::assertSame(' lang="fr" class="a b"', $page->htmlAttributes());
        self::assertSame(
            ' class="site &quot;dark&quot; extra" data-one="1" data-two="y"',
            $page->bodyAttributes(['class' => 'extra'])
        );
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function page(array $settings): Page
    {
        $this->genesis['config'] = new Config(['page' => $settings]);

        return new Page($this->genesis);
    }
}
