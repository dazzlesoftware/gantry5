<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * The logo link always has an accessible name, taken from the logo itself where it has one
 * (found by the end-to-end accessibility scans):
 *
 * - `aria-label=""` left image and SVG logos without text nameless;
 * - a fixed "Home" label on a logo with visible text ("ARGON" in Argon's SVG) did not match
 *   that text (axe label-content-name-mismatch).
 */
final class LogoAccessibleNameTest extends IntegrationTestCase
{
    public static function logos(): iterable
    {
        // [settings, link aria-label (null: none), image alt (null: no image)]
        yield 'text' => [['text' => 'ACME'], 'ACME', null];
        yield 'SVG without a name, home link' => [['text' => '', 'svg' => '<svg viewBox="0 0 1 1"></svg>'], 'Home', null];
        yield 'SVG with its own aria-label' => [['text' => '', 'svg' => '<svg role="img" aria-label="Argon" viewBox="0 0 1 1"><text>ARGON</text></svg>'], null, null];
        yield 'SVG with a title' => [['text' => '', 'svg' => '<svg role="img" viewBox="0 0 1 1"><title>Brand</title></svg>'], null, null];
        yield 'SVG with a tagline' => [['text' => '', 'svg' => '<svg viewBox="0 0 1 1"></svg>', 'tagline' => 'Since 1999'], null, null];
        yield 'image without text, other link' => [['text' => '', 'image' => 'https://example.com/logo.png', 'url' => 'https://example.com/about'], null, 'Logo'];
        yield 'image with text' => [['text' => 'ACME', 'image' => 'https://example.com/logo.png'], 'ACME', 'ACME'];
    }

    /**
     * @dataProvider logos
     */
    public function testTheLogoLinkHasAName(array $attributes, ?string $label, ?string $alt): void
    {
        $html = $this->bootTheme()->getContent(['type' => 'particle', 'subtype' => 'logo', 'id' => 'logo-1', 'attributes' => ['link' => true] + $attributes])->toString();

        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><div>' . $html . '</div>');
        libxml_clear_errors();
        $xpath = new \DOMXPath($document);
        $link = $xpath->query('//a')->item(0);

        self::assertInstanceOf(\DOMElement::class, $link);
        self::assertSame($label, $link->hasAttribute('aria-label') ? $link->getAttribute('aria-label') : null, 'Link aria-label.');
        $image = $xpath->query('//a//img')->item(0);
        self::assertSame($alt, $image instanceof \DOMElement ? $image->getAttribute('alt') : null, 'Image alt.');
        self::assertSame($attributes['text'] !== '', $link->hasAttribute('title'), 'A title only for a text logo.');

        // Every link has a name from one of these sources.
        $named = $label !== null || $alt !== null || trim($link->textContent) !== ''
            || $xpath->query('.//*[@aria-label] | .//*[local-name()="title"]', $link)->length > 0;
        self::assertTrue($named, 'The link has an accessible name.');
    }
}
