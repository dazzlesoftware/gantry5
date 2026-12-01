<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * XPath helpers shared by the media particle output tests.
 */
trait MediaOutputHelpers
{
    /**
     * XPath predicate: the element has the class.
     */
    protected static function hasClass(string $class): string
    {
        return "contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')";
    }

    /**
     * Inline CSS custom properties of a style attribute.
     *
     * @return array<string, string>
     */
    protected static function cssVars(string $style): array
    {
        $vars = [];
        foreach (explode(';', $style) as $declaration) {
            if (str_contains($declaration, ':')) {
                [$name, $value] = explode(':', $declaration, 2);
                $vars[trim($name)] = trim($value);
            }
        }

        return $vars;
    }

    /**
     * Creates an image in the site's media folder (genesis-media://).
     *
     * @return array{string, string} stream URL and the URL the page shows
     */
    protected function mediaImage(string $name = 'photo.jpg'): array
    {
        $file = $this->siteFile('media/' . $name, 'image');
        // Files changed in the last week get a cache-busting "?<hash>" (Document::url()).
        touch($file, time() - 30 * 86400);
        $root = strtr(GENESIS_ROOT, '\\', '/');

        return ['genesis-media://' . $name, substr(strtr($file, '\\', '/'), strlen($root))];
    }

    /**
     * Query parameters of a URL.
     *
     * @return array<string, string>
     */
    protected static function query(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $query;
    }
}
