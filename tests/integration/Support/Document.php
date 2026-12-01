<?php

declare(strict_types=1);

namespace Genesis\Framework;

use Genesis\Component\Content\Document\HtmlDocument;

/**
 * Test platform document: the shared HTML document with site-relative URLs.
 */
class Document extends HtmlDocument
{
    public static function domain(?bool $addDomain = null): string
    {
        return $addDomain ? 'http://genesis.test' : '';
    }

    public static function rootUri(): string
    {
        return '';
    }
}
