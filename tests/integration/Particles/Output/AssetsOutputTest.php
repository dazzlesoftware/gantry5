<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

use Genesis\Framework\Document;

/**
 * Custom CSS / JS atom: adds stylesheets, inline styles, scripts and inline scripts to
 * the document. Inline CSS and JavaScript are code by design (raw, like Custom HTML).
 */
final class AssetsOutputTest extends ParticleOutputTestCase
{
    public const PARTICLES = ['assets'];

    public function testDefaultsAddNothing(): void
    {
        $out = $this->renderParticle('assets');

        self::assertTrue($out->isEmpty(), 'Atoms render no HTML.');
        self::assertSame(['frameworks' => [], 'styles' => [], 'scripts' => [], 'html' => []], $out->assets());
    }

    public function testStylesheetsAndInlineStyles(): void
    {
        $out = $this->renderParticle('assets', ['css' => [
            ['name' => 'Lightcase', 'location' => 'genesis-assets://css/lightcase.css', 'extra' => [['media' => 'print']]],
            ['name' => 'Inline', 'inline' => '.x { color: red; }'],
            ['name' => 'External', 'location' => 'https://cdn.example/x.css'],
        ]]);

        self::assertTrue($out->isEmpty());
        self::assertSame(['/assets/common/css/lightcase.css', 'https://cdn.example/x.css'], $out->styles('head'), 'Stream URLs are resolved, external URLs kept.');
        self::assertSame(['.x { color: red; }'], $out->inlineStyles('head'));

        $html = $this->documentHtml($out, 'styles', 'head');
        self::assertStringContainsString('<link rel="stylesheet" href="/assets/common/css/lightcase.css" type="text/css" media="print" />', $html, 'Extra attributes (media) reach the document.');
        self::assertStringContainsString('<style>.x { color: red; }</style>', $html);
    }

    public function testScriptsHeadFooterAndPriority(): void
    {
        $out = $this->renderParticle('assets', ['javascript' => [
            ['name' => 'Low', 'location' => 'https://cdn.example/low.js', 'priority' => -5],
            ['name' => 'High', 'location' => 'genesis-assets://js/heading.js', 'priority' => 5, 'extra' => [['defer' => 'defer']]],
            ['name' => 'Footer', 'location' => 'https://cdn.example/footer.js', 'in_footer' => true],
            ['name' => 'Inline', 'inline' => 'window.x = 1;', 'in_footer' => true],
        ]]);

        self::assertSame(['/assets/common/js/heading.js', 'https://cdn.example/low.js'], $out->scripts('head'), 'Higher priority first.');
        self::assertSame(['https://cdn.example/footer.js'], $out->scripts('footer'));
        self::assertSame(['window.x = 1;'], $out->inlineScripts('footer'));
        self::assertSame([], $out->inlineScripts('head'));

        $html = $this->documentHtml($out, 'scripts', 'head');
        self::assertStringContainsString('<script type="text/javascript" defer="defer" src="/assets/common/js/heading.js"></script>', $html);
    }

    public function testEntriesWithoutLocationOrInlineCodeAddNothing(): void
    {
        $out = $this->renderParticle('assets', [
            'css' => [['name' => 'Empty'], ['name' => 'Blank', 'location' => '', 'inline' => '']],
            'javascript' => [['name' => 'Empty', 'priority' => 'not a number']],
        ]);

        self::assertSame([], $out->styles('head'));
        self::assertSame([], $out->inlineStyles('head'));
        self::assertSame([], $out->scripts('head'));
        self::assertSame([], $out->inlineScripts('head'));
    }

    public function testUrlsAreEscapedInTheDocument(): void
    {
        $out = $this->renderParticle('assets', [
            'css' => [['name' => 'x', 'location' => 'https://cdn.example/a.css' . self::XSS_ATTR, 'extra' => [['media' => self::XSS_ATTR]]]],
            'javascript' => [['name' => 'y', 'location' => 'https://cdn.example/a.js' . self::XSS_ATTR]],
        ]);

        $html = $this->documentHtml($out, 'styles', 'head') . $this->documentHtml($out, 'scripts', 'head');
        $rendered = new RenderedParticle($html, $out->block, 'assets');
        self::assertNoInjectedMarkup($rendered);
        self::assertSame(1, $rendered->count('//link[@rel="stylesheet"]'));
        self::assertSame(self::XSS_ATTR, $rendered->attr('//link', 'media'));
        self::assertStringEndsWith(str_replace(' ', '%20', self::XSS_ATTR), $rendered->attr('//script', 'src'), 'Document::url() encodes spaces; the rest stays inside the attribute.');
    }

    public function testInlineCodeIsRawByDesign(): void
    {
        $out = $this->renderParticle('assets', ['javascript' => [['name' => 'x', 'inline' => 'if (a < b && c > d) { run(); }']]]);

        self::assertSame(['if (a < b && c > d) { run(); }'], $out->inlineScripts('head'), 'Code is added as entered (not HTML-escaped).');
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('assets', ['javascript' => [['name' => 'Default', 'location' => 'https://cdn.example/default.js']]]);
        $this->configureParticle('assets', ['css' => [['name' => 'Outline', 'location' => 'https://cdn.example/outline.css']]], 'home');

        self::assertSame(['https://cdn.example/default.js'], $this->renderParticle('assets')->scripts('head'));

        $outline = $this->renderParticle('assets', [], 'home');
        self::assertSame(['https://cdn.example/outline.css'], $outline->styles('head'));
        self::assertSame(['https://cdn.example/default.js'], $outline->scripts('head'), 'Inherited from the default outline.');
    }

    public function testDisabledAddsNothing(): void
    {
        $out = $this->renderParticle('assets', ['enabled' => 0, 'css' => [['name' => 'x', 'location' => 'https://cdn.example/a.css']]]);

        self::assertSame([], $out->styles('head'));
    }

    /**
     * The tags the document prints for the particle's assets.
     */
    private function documentHtml(RenderedParticle $out, string $kind, string $location): string
    {
        Document::push();
        try {
            $this->genesis['document']->addBlock($out->block);

            return implode("\n", $kind === 'styles' ? Document::getStyles($location) : Document::getScripts($location));
        } finally {
            Document::pop();
        }
    }
}
