<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Content;

use DazzleSoftware\Toolbox\ResourceLocator\UniformResourceLocator;
use Genesis\Framework\Document;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * The stream-only URL filter of the platform output filters without Genesis streams.
 */
final class HtmlDocumentStreamsTest extends IntegrationTestCase
{
    public function testWithoutGenesisStreamsTheHtmlIsKept(): void
    {
        // A locator without any genesis-* scheme (nothing registered yet).
        unset($this->genesis['locator']);
        $this->genesis['locator'] = static fn () => new UniformResourceLocator(GENESIS_ROOT);

        $html = '<img src="genesis-media://logo.png"><code>src="images/a.png"</code><script>var a = "b.js";</script>';

        self::assertSame($html, Document::urlFilter($html, false, 0, true));
    }
}
