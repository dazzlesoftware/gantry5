<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Content;

use Genesis\Component\Content\Block\ContentBlock;
use Genesis\Component\Content\Block\HtmlBlock;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Rendered content blocks (particles, positions, atoms) and their assets: nested
 * blocks, the particle HTML cache format (toArray()/fromArray()) and PHP serialization.
 */
final class ContentBlockTest extends IntegrationTestCase
{
    public function testNestedBlocksReplaceTheirTokens(): void
    {
        $inner = ContentBlock::create('inner')->setContent('<b>inner</b>');
        $outer = ContentBlock::create('outer')->setContent('<div>@@BLOCK-inner@@</div>')->addBlock($inner);

        self::assertSame('@@BLOCK-inner@@', $inner->getToken());
        self::assertSame('<div><b>inner</b></div>', $outer->toString());
        self::assertSame('<div><b>inner</b></div>', (string) $outer);
        self::assertSame('outer', $outer->getId());
    }

    public function testGeneratedIds(): void
    {
        $a = new ContentBlock();
        $b = new ContentBlock('');

        self::assertNotSame('', $a->getId());
        self::assertNotSame($a->getId(), $b->getId());
    }

    public function testArrayRoundTrip(): void
    {
        $block = ContentBlock::create('outer')->setContent('<p>@@BLOCK-inner@@</p>')->addBlock(ContentBlock::create('inner')->setContent('x'));

        $array = $block->toArray();
        self::assertSame([
            '_type' => ContentBlock::class,
            '_version' => 1,
            'id' => 'outer',
            'content' => '<p>@@BLOCK-inner@@</p>',
            'blocks' => ['inner' => ['_type' => ContentBlock::class, '_version' => 1, 'id' => 'inner', 'content' => 'x']],
        ], $array);
        self::assertSame(['_type' => ContentBlock::class, '_version' => 1, 'id' => 'empty'], ContentBlock::create('empty')->toArray());

        $restored = ContentBlock::fromArray($array);
        self::assertInstanceOf(ContentBlock::class, $restored);
        self::assertSame('<p>x</p>', $restored->toString());
        self::assertSame($array, $restored->toArray());
    }

    public function testBuildWithoutAnIdGeneratesOne(): void
    {
        $block = new ContentBlock('old');
        $block->build(['content' => 'x']);

        self::assertNotSame('old', $block->getId());
        self::assertSame('x', $block->toString());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function badCacheData(): array
    {
        return [
            'no type' => [['id' => 'a'], 'Cannot unserialize Block: Bad data'],
            'no id' => [['_type' => ContentBlock::class], 'Cannot unserialize Block: Bad data'],
            'not a block' => [['_type' => \stdClass::class, 'id' => 'a'], 'Cannot unserialize Block: Bad data'],
            'other version' => [['_type' => ContentBlock::class, '_version' => 2, 'id' => 'a'], 'Cannot unserialize Block: Unsupported version 2'],
            'bad child' => [['_type' => ContentBlock::class, 'id' => 'a', 'blocks' => [['id' => 'b']]], 'Cannot unserialize Block: Cannot unserialize Block: Bad data'],
        ];
    }

    /**
     * @dataProvider badCacheData
     * @param array<string, mixed> $data
     */
    public function testBadCacheDataIsRejected(array $data, string $message): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage($message);

        ContentBlock::fromArray($data);
    }

    public function testRenderingErrorsAreShownByToString(): void
    {
        $failing = new class('bad') extends ContentBlock {
            public function toString(): string
            {
                throw new \RuntimeException('broken');
            }
        };

        self::assertSame('Error while rendering block: broken', (string) $failing);
    }

    public function testPhpSerialization(): void
    {
        $block = HtmlBlock::create('outer')->setContent('<p>@@BLOCK-inner@@</p>')->addBlock(HtmlBlock::create('inner')->setContent('x'));
        $block->addScript('a.js');

        $copy = unserialize(serialize($block));
        self::assertInstanceOf(HtmlBlock::class, $copy);
        self::assertSame($block->toArray(), $copy->toArray());

        // The \Serializable methods (final, built on __serialize()/__unserialize()): no objects are unserialized.
        $other = new HtmlBlock('other');
        $other->unserialize($block->serialize());
        self::assertSame($block->toArray(), $other->toArray());
        self::assertSame('<p>x</p>', $other->toString());
    }

    public function testHtmlBlockAssets(): void
    {
        $block = HtmlBlock::create('block');
        self::assertSame($block, $block->addFramework('jquery'));

        self::assertFalse($block->addStyle(''));
        self::assertFalse($block->addStyle(['media' => 'all']));
        self::assertTrue($block->addStyle('a.css'));
        self::assertTrue($block->addStyle(['href' => 'b.css', 'id' => 'b', 'type' => 'text/less', 'media' => 'print', 'tag' => 'link', 'rel' => 'x', 'data-x' => '1'], 10));
        self::assertFalse($block->addInlineStyle(''));
        self::assertTrue($block->addInlineStyle('body{}', 0, 'footer'));
        self::assertTrue($block->addInlineStyle(['content' => 'p{}', 'type' => 'text/x']));
        self::assertFalse($block->addScript(['defer' => true]));
        self::assertTrue($block->addScript(['src' => 'a.js', 'defer' => true, 'async' => true, 'handle' => 'a', 'type' => 'module'], 5));
        self::assertTrue($block->addScript('b.js', 0, 'footer'));
        self::assertFalse($block->addInlineScript(''));
        self::assertTrue($block->addInlineScript('var a;'));
        self::assertTrue($block->addInlineScript(['content' => 'var b;', 'type' => 'module'], 0, 'footer'));
        self::assertFalse($block->addHtml(''));
        self::assertTrue($block->addHtml('<div>a</div>'));
        self::assertTrue($block->addHtml('<div>b</div>', 3));

        $child = HtmlBlock::create('child');
        $child->addFramework('bootstrap');
        $child->addStyle('a.css', 50);
        $child->addStyle('c.css', 0, 'footer');
        $child->addStyle('d.css', 0, 'print');
        $child->addScript('c.js', 0, 'bottom');
        $child->addInlineScript('var c;');
        $child->addHtml('<div>c</div>', 0, 'top');
        $child->addHtml('<div>d</div>');
        $block->addBlock($child)->addBlock(ContentBlock::create('plain'));

        self::assertSame(['jquery', 'bootstrap'], $block->getFrameworks());

        $styles = array_values($block->getStyles());
        // Priority first, then the order of adding; the parent's asset wins over the child's (same URL).
        // Relative URLs become site relative.
        self::assertSame(['/b.css', '/a.css', null], array_map(static fn (array $style) => $style['href'] ?? null, $styles));
        self::assertSame([10, 0, 0], array_column($styles, ':priority'));
        self::assertSame(['b', 'text/less', 'print', ['data-x' => '1']], [$styles[0]['id'], $styles[0]['type'], $styles[0]['media'], $styles[0]['element']]);
        self::assertSame(['text/css', null], [$styles[1]['type'], $styles[1]['media']]);
        self::assertArrayNotHasKey('id', $styles[1]);
        self::assertSame(['inline', 'p{}', 'text/x'], [$styles[2][':type'], $styles[2]['content'], $styles[2]['type']]);
        self::assertSame(['body{}'], array_column($block->getStyles('footer'), 'content'));
        self::assertSame(['/c.css'], array_column($block->getStyles('footer'), 'href'));
        self::assertSame(['/d.css'], array_column($block->getStyles('print'), 'href'));
        self::assertSame([], $block->getStyles('nowhere'));

        $scripts = $block->getScripts();
        self::assertSame(['/a.js'], array_column($scripts, 'src'));
        self::assertSame([true, true, 'a', 'module'], [$scripts[array_key_first($scripts)]['defer'], $scripts[array_key_first($scripts)]['async'], $scripts[array_key_first($scripts)]['handle'], $scripts[array_key_first($scripts)]['type']]);
        self::assertSame(['var a;', 'var c;'], array_column($scripts, 'content'));
        self::assertSame(['/b.js'], array_column($block->getScripts('footer'), 'src'));
        self::assertSame(['/c.js'], array_column($block->getScripts('bottom'), 'src'));
        self::assertSame([], $block->getScripts('nowhere'));

        self::assertSame(['<div>b</div>', '<div>a</div>', '<div>d</div>'], array_column($block->getHtml(), 'html'));
        self::assertSame(['<div>c</div>'], array_column($block->getHtml('top'), 'html'));

        $assets = $block->getAssets();
        self::assertSame(['frameworks', 'styles', 'scripts', 'html'], array_keys($assets));
        self::assertSame(['head', 'footer', 'print'], array_keys($assets['styles']));
        self::assertSame([2, 1, 3], array_column($assets['html']['bottom'], ':order'));

        // The cache keeps every asset.
        $restored = HtmlBlock::fromArray($block->toArray());
        self::assertSame($block->getAssets(), $restored->getAssets());

        // Clearing also clears the child blocks.
        $block->clearStyles();
        $block->clearScripts('footer');
        self::assertSame([], $block->getStyles());
        self::assertSame([], $block->getScripts('footer'));
        self::assertNotSame([], $block->getStyles('footer'));
    }

    public function testEmptyLocationsOfChildBlocks(): void
    {
        $block = HtmlBlock::create('block');
        $block->addStyle('a.css');
        $block->addScript('a.js');
        $block->addHtml('<p>a</p>');

        // A child whose locations were cleared keeps empty lists: nothing to add.
        $child = HtmlBlock::create('child');
        $child->addStyle('b.css');
        $child->addScript('b.js');
        $child->addHtml('<p>b</p>');
        $child = HtmlBlock::fromArray(['styles' => ['head' => []], 'scripts' => ['head' => []], 'html' => ['bottom' => []]] + $child->toArray());
        $block->addBlock($child);

        self::assertSame(['/a.css'], array_column($block->getStyles(), 'href'));
        self::assertSame(['/a.js'], array_column($block->getScripts(), 'src'));
        self::assertSame(['<p>a</p>'], array_column($block->getHtml(), 'html'));
    }

    public function testStreamUrlsOfAssets(): void
    {
        $this->siteFile('media/css/site.css', 'body{}');
        $this->siteFile('media/js/site.js', '');

        $block = HtmlBlock::create('block');
        $block->addStyle('genesis-media://css/site.css');
        $block->addStyle(['href' => 'https://cdn.example.com/a.css']);
        $block->addScript('genesis-media://js/site.js');

        $rel = substr(str_replace('\\', '/', $this->site), strlen(str_replace('\\', '/', GENESIS_ROOT)));
        self::assertSame(["{$rel}/media/css/site.css", 'https://cdn.example.com/a.css'], array_column($block->getStyles(), 'href'));
        self::assertSame(["{$rel}/media/js/site.js"], array_column($block->getScripts(), 'src'));
    }
}
