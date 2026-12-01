<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * XPath helpers for class tokens: //div[@class contains token "g-alert"].
 */
trait ClassXPath
{
    /**
     * XPath predicate body: the element has the class token.
     */
    protected static function hasClass(string $class): string
    {
        return "contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')";
    }

    /**
     * XPath: any element with the class token (//tag[class]).
     */
    protected static function byClass(string $class, string $tag = '*'): string
    {
        return "//{$tag}[" . self::hasClass($class) . ']';
    }

    /**
     * Value of a CSS custom property in an element's style attribute.
     */
    protected static function cssVar(\DOMElement $element, string $name): ?string
    {
        foreach (explode(';', $element->getAttribute('style')) as $declaration) {
            $parts = explode(':', $declaration, 2);
            if (count($parts) === 2 && trim($parts[0]) === $name) {
                return trim($parts[1]);
            }
        }

        return null;
    }
}
