<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Url;

use Genesis\Component\Url\Url;
use PHPUnit\Framework\TestCase;

/**
 * Url: parsing URLs (also with non-ASCII characters and query variables) and building them back.
 */
final class UrlBranchesTest extends TestCase
{
    /**
     * Every part of a URL, decoded; the port stays an integer.
     */
    public function testParse(): void
    {
        self::assertSame([
            'scheme' => 'https',
            'host' => 'example.com',
            'port' => 8080,
            'user' => 'user',
            'pass' => 'pa ss',
            'path' => '/päth/to page',
            'query' => 'a=1&b=x y',
            'fragment' => 'top',
        ], Url::parse('https://user:pa ss@example.com:8080/päth/to page?a=1&b=x y#top'));
    }

    /**
     * Query variables on request, an empty list without a query.
     */
    public function testParseWithQueryVariables(): void
    {
        $parts = Url::parse('/index.php?option=com_genesis&list[]=1&list[]=2', true);
        self::assertSame('/index.php', $parts['path']);
        self::assertSame(['option' => 'com_genesis', 'list' => ['1', '2']], $parts['vars']);

        self::assertSame(['path' => '/index.php', 'vars' => []], Url::parse('/index.php', true));
        self::assertSame(['a' => ['b' => 'c']], Url::parseQuery('a[b]=c'));
    }

    public function testParseOfAnInvalidUrl(): void
    {
        self::assertFalse(Url::parse('http:///example.com'));
    }

    /**
     * Building a URL from its parts; query variables replace the query string.
     */
    public function testBuild(): void
    {
        $url = 'https://user:pass@example.com:8080/path?a=1#top';
        self::assertSame($url, Url::build(Url::parse($url)));

        self::assertSame('//example.com/path', Url::build(['host' => 'example.com', 'path' => '/path']));
        self::assertSame('http://user@example.com', Url::build(['scheme' => 'http', 'host' => 'example.com', 'user' => 'user']));
        self::assertSame('//:secret@example.com', Url::build(['host' => 'example.com', 'pass' => 'secret']));
        self::assertSame('/path?a=1&b=x%20y', Url::build(['path' => '/path', 'query' => 'ignored', 'vars' => ['a' => 1, 'b' => 'x y']]));
        self::assertSame('/path', Url::build(['path' => '/path', 'vars' => []]));
        self::assertSame('', Url::build([]));
    }

    public function testBuildQuery(): void
    {
        self::assertSame('a=1&b=%26', Url::buildQuery(['a' => 1, 'b' => '&']));
        self::assertNull(Url::buildQuery([]));
    }
}
