<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Content;

use Genesis\Component\Content\Block\ContentBlock;
use Genesis\Component\Content\Block\HtmlBlock;
use Genesis\Framework\Document;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Content blocks (Genesis\Component\Content\Block): the rendered HTML of particles with
 * nested blocks (tokens replaced by their content), the array form stored in the particle
 * cache (versions, invalid data), serialization, and the assets of HTML blocks (merged from
 * nested blocks, cleared per location, stream and SCSS URLs).
 */
final class ContentBlockBranchesTest extends IntegrationTestCase
{
    /**
     * Nested blocks replace their tokens in the content.
     */
    public function testNestedBlocksRenderIntoTheirTokens(): void
    {
        $inner = ContentBlock::create('inner')->setContent('<b>inner</b>');
        $outer = ContentBlock::create('outer')->setContent('<div>@@BLOCK-inner@@</div>')->addBlock($inner);

        self::assertSame('inner', $inner->getId());
        self::assertSame('@@BLOCK-inner@@', $inner->getToken());
        self::assertSame('<div><b>inner</b></div>', $outer->toString());
        self::assertSame('<div><b>inner</b></div>', (string) $outer);
        self::assertSame('', (new ContentBlock())->toString(), 'An empty block.');
        self::assertNotSame((new ContentBlock())->getId(), (new ContentBlock())->getId(), 'Generated ids are unique.');

        $failing = new ContentBlockTestFailingBlock('failing');
        self::assertSame('Error while rendering block: Cannot render', (string) ContentBlock::create('x')->setContent('@@BLOCK-failing@@')->addBlock($failing));
    }

    /**
     * The array form (particle cache) and serialization keep the content and nested blocks.
     */
    public function testArrayFormAndSerialization(): void
    {
        $outer = ContentBlock::create('outer')->setContent('<p>@@BLOCK-inner@@</p>')->addBlock(ContentBlock::create('inner')->setContent('in'));

        $array = $outer->toArray();
        self::assertSame([
            '_type' => ContentBlock::class,
            '_version' => 1,
            'id' => 'outer',
            'content' => '<p>@@BLOCK-inner@@</p>',
            'blocks' => ['inner' => ['_type' => ContentBlock::class, '_version' => 1, 'id' => 'inner', 'content' => 'in']],
        ], $array);
        self::assertSame(['_type' => ContentBlock::class, '_version' => 1, 'id' => 'empty'], ContentBlock::create('empty')->toArray(), 'No content, no blocks.');

        $copy = ContentBlock::fromArray($array);
        self::assertInstanceOf(ContentBlock::class, $copy);
        self::assertSame('<p>in</p>', $copy->toString());

        $restored = unserialize(serialize($outer));
        self::assertInstanceOf(ContentBlock::class, $restored);
        self::assertSame('<p>in</p>', $restored->toString());
        self::assertSame($array, $restored->toArray());

        // build() without an id generates one.
        $block = new ContentBlock('given');
        $block->build(['content' => 'x']);
        self::assertNotSame('given', $block->getId());
        self::assertSame('x', $block->toString());
    }

    /**
     * Invalid cached data is refused.
     */
    public function testInvalidArrayFormIsRefused(): void
    {
        $cases = [
            'no type' => ['id' => 'a'],
            'no id' => ['_type' => ContentBlock::class],
            'not a block' => ['_type' => \stdClass::class, 'id' => 'a'],
            'other version' => ['_type' => ContentBlock::class, '_version' => 2, 'id' => 'a'],
            'invalid nested block' => ['_type' => ContentBlock::class, 'id' => 'a', 'blocks' => [['id' => 'b']]],
        ];

        foreach ($cases as $case => $data) {
            try {
                ContentBlock::fromArray($data);
                self::fail("{$case}: refused.");
            } catch (\RuntimeException $e) {
                self::assertStringStartsWith('Cannot unserialize Block: ', $e->getMessage(), $case);
            }
        }

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Unsupported version 3');
        (new ContentBlock())->build(['_version' => 3]);
    }

    /**
     * The array form of HTML blocks keeps every kind of asset; empty assets are refused.
     */
    public function testHtmlBlockArrayForm(): void
    {
        $block = HtmlBlock::create('html');
        $block->addFramework('jquery');
        self::assertTrue($block->addStyle(['href' => 'a.css', 'id' => 'main-css', 'type' => 'text/less', 'media' => 'print', 'rel' => 'x', 'data-x' => '1']));
        self::assertTrue($block->addScript(['src' => 'a.js', 'type' => 'module', 'defer' => true, 'async' => true, 'handle' => 'main']));
        self::assertTrue($block->addHtml('<i>x</i>', 0, 'top'));
        self::assertFalse($block->addStyle(['id' => 'x']));
        self::assertFalse($block->addScript(['handle' => 'x']));
        self::assertFalse($block->addInlineStyle(['type' => 'text/css']));
        self::assertFalse($block->addInlineScript(''));
        self::assertFalse($block->addHtml(''));

        $array = $block->toArray();
        self::assertSame(['jquery' => 1], $array['frameworks']);
        $style = array_values($array['styles']['head'])[0];
        self::assertSame(['main-css', 'a.css', 'text/less', 'print', ['data-x' => '1']], [$style['id'], $style['href'], $style['type'], $style['media'], $style['element']]);
        $script = array_values($array['scripts']['head'])[0];
        self::assertSame(['module', true, true, 'main'], [$script['type'], $script['defer'], $script['async'], $script['handle']]);
        self::assertSame('<i>x</i>', array_values($array['html']['top'])[0]['html']);

        $copy = HtmlBlock::fromArray($array);
        self::assertInstanceOf(HtmlBlock::class, $copy);
        self::assertSame($array, $copy->toArray());
        self::assertSame(['jquery'], $copy->getFrameworks());

        self::assertSame(['_type' => HtmlBlock::class, '_version' => 1, 'id' => 'empty'], HtmlBlock::create('empty')->toArray());
        $empty = HtmlBlock::fromArray(['_type' => HtmlBlock::class, 'id' => 'empty']);
        self::assertSame(['_type' => HtmlBlock::class, '_version' => 1, 'id' => 'empty'], $empty->toArray(), 'Cached without assets.');
        self::assertSame(['frameworks' => [], 'styles' => [], 'scripts' => [], 'html' => []], $empty->getAssets());
    }

    /**
     * Assets of nested blocks are merged into the page by location; clearing a location
     * clears it in the nested blocks too.
     */
    public function testNestedHtmlBlockAssetsAndClearing(): void
    {
        $this->bootTheme();
        $this->genesis['document'];
        new Document();

        $page = HtmlBlock::create('page');
        $page->addScript('https://example.com/page.js', 0, 'footer');
        $page->addHtml('<p>page</p>');
        $page->addInlineStyle('.page{}', 0, 'footer');

        $particle = HtmlBlock::create('particle');
        $particle->addScript('https://example.com/particle.js', 5, 'footer');
        $particle->addScript('https://example.com/head.js');
        $particle->addHtml('<p>particle</p>', 5);
        $particle->addHtml('<p>top</p>', 0, 'top');
        $particle->addInlineStyle('.particle{}', 0, 'footer');
        $particle->addInlineStyle('.head{}');

        $page->addBlock($particle);
        // A plain content block has no assets.
        $page->addBlock(ContentBlock::create('plain')->setContent('text'));

        self::assertSame(['https://example.com/particle.js', 'https://example.com/page.js'], array_column($page->getScripts('footer'), 'src'), 'By priority.');
        self::assertSame(['https://example.com/head.js'], array_column($page->getScripts(), 'src'));
        self::assertSame(['<p>particle</p>', '<p>page</p>'], array_column($page->getHtml(), 'html'));
        self::assertSame(['<p>top</p>'], array_column($page->getHtml('top'), 'html'));
        self::assertSame(['.page{}', '.particle{}'], array_column($page->getStyles('footer'), 'content'));
        self::assertSame([], $page->getScripts('none'));

        $page->clearStyles('footer');
        self::assertSame(['.head{}'], array_column($page->getStyles(), 'content'));
        self::assertSame([], $page->getStyles('footer'), 'Cleared in the nested blocks too.');

        $page->clearScripts('footer');
        self::assertSame([], $page->getScripts('footer'));
        self::assertSame(['https://example.com/head.js'], array_column($page->getScripts(), 'src'), 'Other locations are kept.');
    }

    /**
     * Style URLs: SCSS files are compiled by the theme, without a theme they are only located.
     */
    public function testStyleUrlsOfScssFiles(): void
    {
        $block = HtmlBlock::create('styles');
        $block->addStyle('https://example.com/a.css');
        $block->addStyle('genesis-theme://scss/custom.scss');
        $block->addInlineStyle('.x{}');

        // No theme (e.g. an error page before the theme loads).
        unset($this->genesis['theme']);
        $hrefs = array_values(array_map(static fn (array $s): ?string => $s['href'] ?? null, $block->getStyles()));
        self::assertSame('https://example.com/a.css', $hrefs[0]);
        self::assertStringEndsWith('/theme/scss/custom.scss', (string) $hrefs[1], 'Located (where the file would be), not compiled.');
        self::assertNull($hrefs[2], 'Inline styles have no URL.');

        $theme = new class () {
            /** @var list<string> */
            public array $compiled = [];

            public function css(string $name): string
            {
                $this->compiled[] = $name;

                return "https://cdn.example.com/{$name}.css";
            }
        };
        $this->genesis['theme'] = $theme;
        self::assertSame(['https://example.com/a.css', 'https://cdn.example.com/custom.css', null], array_values(array_map(static fn (array $s): ?string => $s['href'] ?? null, $block->getStyles())));
        self::assertSame(['custom'], $theme->compiled);
    }
}

/**
 * A nested block that fails to render.
 */
final class ContentBlockTestFailingBlock extends ContentBlock
{
    public function toString(): string
    {
        throw new \RuntimeException('Cannot render');
    }
}
