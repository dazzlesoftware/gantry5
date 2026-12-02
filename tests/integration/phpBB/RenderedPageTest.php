<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\phpBB;

use Genesis\phpBB\RenderedPage;
use PHPUnit\Framework\TestCase;

require_once GENESIS_ROOT . '/src/platforms/phpbb/classes/Genesis/phpBB/RenderedPage.php';

/**
 * phpBB: the page phpBB rendered with a Genesis style is split at the head marker of overall_header.html.
 *
 * The styles write `<!-- GENESIS:HEAD_END -->`, the listener looked for `<!-- Genesis:HEAD_END -->`: every
 * <meta>, <title> and phpBB stylesheet ended up inside the Genesis page body instead of <head>.
 */
final class RenderedPageTest extends TestCase
{
    public function testTheMarkerOfTheShippedStylesSplitsTheirPage(): void
    {
        $header = (string) file_get_contents(GENESIS_ROOT . '/themes/argon/phpbb/template/overall_header.html');
        self::assertStringContainsString(RenderedPage::MARKER, $header, 'marker of Argon overall_header.html');

        $rendered = "<meta charset=\"utf-8\" />\n<title>Board</title>\n" . RenderedPage::MARKER
            . "\n<div id=\"wrap\">Forum</div>";
        $page = RenderedPage::split($rendered);

        self::assertSame("<meta charset=\"utf-8\" />\n<title>Board</title>\n", $page['head']);
        self::assertSame("\n<div id=\"wrap\">Forum</div>", $page['body']);
    }

    public function testEveryGenesisStyleHasTheMarker(): void
    {
        $files = glob(GENESIS_ROOT . '/themes/*/phpbb/template/overall_header.html') ?: [];
        self::assertNotSame([], $files);
        foreach ($files as $file) {
            self::assertNotSame('', RenderedPage::split((string) file_get_contents($file))['head'], $file);
        }
    }

    public function testTheMarkerIsMatchedWithoutRegardToCase(): void
    {
        $page = RenderedPage::split('<title>Board</title><!-- Genesis:HEAD_END --><p>Body</p>');

        self::assertSame('<title>Board</title>', $page['head']);
        self::assertSame('<p>Body</p>', $page['body']);
    }

    public function testWithoutMarkerEverythingIsBody(): void
    {
        self::assertSame(['head' => '', 'body' => '<p>Body</p>'], RenderedPage::split('<p>Body</p>'));
    }

    public function testOnlyTheFirstMarkerSplits(): void
    {
        $page = RenderedPage::split('h' . RenderedPage::MARKER . 'b' . RenderedPage::MARKER . 'c');

        self::assertSame('h', $page['head']);
        self::assertSame('b' . RenderedPage::MARKER . 'c', $page['body']);
    }
}
