<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

use Genesis\Component\Content\Block\ContentBlockInterface;
use Genesis\Component\Content\Block\HtmlBlock;
use PHPUnit\Framework\Assert;

/**
 * A rendered particle: its HTML, parsed into a DOM, and the assets it added
 * to the document (the content block ThemeTrait::getContent() returns).
 */
final class RenderedParticle
{
    public readonly \DOMDocument $dom;
    public readonly \DOMXPath $xpath;

    public function __construct(
        public readonly string $html,
        public readonly ContentBlockInterface $block,
        public readonly string $id
    ) {
        $this->dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        // HTML5 elements (template, svg, ...) are unknown to libxml's HTML 4 parser: ignore its warnings.
        $this->dom->loadHTML('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>', LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $this->xpath = new \DOMXPath($this->dom);
    }

    public function isEmpty(): bool
    {
        return trim($this->html) === '';
    }

    public function count(string $xpath): int
    {
        $result = $this->xpath->query($xpath);

        return $result === false ? 0 : $result->length;
    }

    /**
     * @return list<\DOMElement>
     */
    public function all(string $xpath): array
    {
        $result = $this->xpath->query($xpath);
        $nodes = [];
        foreach ($result ?: [] as $node) {
            if ($node instanceof \DOMElement) {
                $nodes[] = $node;
            }
        }

        return $nodes;
    }

    /**
     * The only element matching the expression (fails otherwise).
     */
    public function one(string $xpath): \DOMElement
    {
        $nodes = $this->all($xpath);
        Assert::assertCount(1, $nodes, "Expected exactly one element at {$xpath}.\n{$this->html}");

        return $nodes[0];
    }

    public function first(string $xpath): \DOMElement
    {
        $nodes = $this->all($xpath);
        Assert::assertNotEmpty($nodes, "Expected an element at {$xpath}.\n{$this->html}");

        return $nodes[0];
    }

    public function attr(string $xpath, string $attribute): string
    {
        return $this->one($xpath)->getAttribute($attribute);
    }

    /**
     * Text of the matched element with collapsed whitespace.
     */
    public function text(string $xpath = '//body'): string
    {
        return self::normalize($this->first($xpath)->textContent);
    }

    /**
     * The particle wrapper (<div id="<id>-particle" class="g-particle">).
     */
    public function wrapper(): \DOMElement
    {
        return $this->one("//div[@id='{$this->id}-particle']");
    }

    /**
     * Inner HTML of an element.
     */
    public function innerHtml(\DOMNode $node): string
    {
        $html = '';
        foreach ($node->childNodes as $child) {
            $html .= $this->dom->saveHTML($child);
        }

        return $html;
    }

    public static function normalize(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * URLs (src) of the scripts the particle added to the document in a location.
     *
     * @return list<string>
     */
    public function scripts(string $location = 'footer'): array
    {
        return $this->urls('scripts', 'src', $location);
    }

    /**
     * URLs (href) of the stylesheets the particle added to the document in a location.
     *
     * @return list<string>
     */
    public function styles(string $location = 'head'): array
    {
        return $this->urls('styles', 'href', $location);
    }

    /**
     * Inline scripts (content) the particle added in a location.
     *
     * @return list<string>
     */
    public function inlineScripts(string $location = 'footer'): array
    {
        return $this->inline('scripts', $location);
    }

    /**
     * Inline styles (content) the particle added in a location.
     *
     * @return list<string>
     */
    public function inlineStyles(string $location = 'head'): array
    {
        return $this->inline('styles', $location);
    }

    /**
     * Every asset the particle added, by kind and location (raw block data).
     *
     * @return array<string, mixed>
     */
    public function assets(): array
    {
        return $this->block instanceof HtmlBlock ? $this->block->getAssets() : [];
    }

    /**
     * Frameworks the particle loaded (genesis.load(), e.g. "bootstrap.5").
     *
     * @return list<string>
     */
    public function frameworks(): array
    {
        return $this->block instanceof HtmlBlock ? $this->block->getFrameworks() : [];
    }

    /**
     * @return list<string>
     */
    private function urls(string $kind, string $key, string $location): array
    {
        if (!$this->block instanceof HtmlBlock) {
            return [];
        }

        // getScripts() / getStyles() resolve stream URLs (genesis-assets://...) as the document does.
        $assets = $kind === 'scripts' ? $this->block->getScripts($location) : $this->block->getStyles($location);
        $urls = [];
        foreach ($assets as $asset) {
            if (isset($asset[$key])) {
                $urls[] = (string) $asset[$key];
            }
        }

        return $urls;
    }

    /**
     * @return list<string>
     */
    private function inline(string $kind, string $location): array
    {
        $contents = [];
        foreach ($this->assets()[$kind][$location] ?? [] as $asset) {
            if (isset($asset['content'])) {
                $contents[] = (string) $asset['content'];
            }
        }

        return $contents;
    }
}
