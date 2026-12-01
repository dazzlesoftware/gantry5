<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use Genesis\Tests\Integration\Particles\Output\RenderedParticle;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * {% assets %}, {% scripts %} and {% styles %} blocks of particles are parsed with
 * DOMDocument (TwigExtension::parseAssetsFunc()). Without a declared encoding libxml
 * read them as ISO-8859-1: every non-ASCII character of an inline script or style
 * became mojibake ("—" turned into "â€”").
 */
final class ParticleAssetsCharsetTest extends IntegrationTestCase
{
    public function testInlineScriptsAndStylesKeepNonAsciiCharacters(): void
    {
        $theme = $this->bootTheme();
        $html = '{% assets in "footer" %}<script>var label = "Café — Grüße ✓";</script>{% endassets %}'
            . '{% assets %}<style>.x::before { content: "→ é"; }</style>{% endassets %}<p>Body</p>';

        $block = $theme->getContent(['type' => 'particle', 'subtype' => 'custom', 'id' => 'custom-1', 'attributes' => ['html' => $html, 'twig' => 1]]);
        $out = new RenderedParticle($block->toString(), $block, 'custom-1');

        self::assertSame(['var label = "Café — Grüße ✓";'], array_map('trim', $out->inlineScripts('footer')));
        self::assertSame(['.x::before { content: "→ é"; }'], array_map('trim', $out->inlineStyles('head')));
        self::assertSame('Body', $out->text('//p'));
    }
}
