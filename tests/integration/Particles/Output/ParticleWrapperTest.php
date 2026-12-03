<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

use Genesis\Component\Config\Config;
use Genesis\Framework\Genesis;
use Symfony\Component\Yaml\Yaml;

/**
 * The content templates every particle is rendered through
 * (engines/common/genesis-core/templates/content/*.html.twig and
 * templates/partials/particle.html.twig): particle wrapper, atoms, positions, spacers,
 * system particles, missing particles and unknown content types.
 */
final class ParticleWrapperTest extends ParticleOutputTestCase
{
    private bool $started = false;

    public function testParticleWrapperIdClassesAndDebugComments(): void
    {
        $out = $this->content(['type' => 'particle', 'subtype' => 'date', 'id' => 'date-7', 'classes' => ['g-hidden-small', 'custom-class'], 'attributes' => []]);

        $wrapper = $out->one('/html/body/div');
        self::assertSame('date-7-particle', $wrapper->getAttribute('id'));
        self::assertSame(['genesis-content', 'g-particle', 'g-hidden-small', 'custom-class'], self::classes($wrapper));
        self::assertStringContainsString('<!-- START PARTICLE date-7 -->', $out->html, 'Debug mode marks particles.');
        self::assertStringContainsString('<!-- END PARTICLE date-7 -->', $out->html);
    }

    public function testParticleInsideContentHasNoGenesisContentClass(): void
    {
        $out = $this->content(['type' => 'particle', 'subtype' => 'date', 'id' => 'date-1', 'attributes' => []], ['inContent' => true]);

        self::assertSame(['g-particle'], self::classes($out->one('/html/body/div')));
    }

    public function testAjaxRenderingHasNoWrapper(): void
    {
        $out = $this->content(['type' => 'particle', 'subtype' => 'date', 'id' => 'date-1', 'attributes' => ['css' => ['class' => 'd']]], ['ajax' => true]);

        self::assertSame(0, $out->count('//div[@id="date-1-particle"]'));
        self::assertSame(1, $out->count('/html/body/div[@class="d"]/span'));
    }

    public function testNoDebugCommentsOutsideDebugMode(): void
    {
        $this->useGlobal(['debug' => false]);

        $out = $this->content(['type' => 'particle', 'subtype' => 'date', 'id' => 'date-1', 'attributes' => []]);

        self::assertStringNotContainsString('<!--', $out->html);
        self::assertSame(1, $out->count('//div[@id="date-1-particle"]'));
    }

    public function testSegmentIdAndClassesAreEscaped(): void
    {
        $out = $this->content(['type' => 'particle', 'subtype' => 'date', 'id' => self::XSS_ATTR, 'classes' => [self::XSS_ATTR_ONLY, self::XSS_ATTR], 'attributes' => []]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_ATTR . '-particle', $out->one('/html/body/div')->getAttribute('id'));

        foreach (['position' => 'position', 'spacer' => 'spacer'] as $type => $subtype) {
            $out = $this->content(['type' => $type, 'subtype' => $subtype, 'id' => 'x', 'classes' => [self::XSS_ATTR_ONLY, self::XSS_ATTR], 'attributes' => ['key' => 'x']]);
            self::assertNoInjectedMarkup($out, $type);
        }

        $out = $this->content(['type' => 'system', 'subtype' => 'content', 'id' => 'x', 'attributes' => ['class' => [self::XSS_ATTR_ONLY, self::XSS_ATTR]]], ['content' => '<p>Page</p>']);
        self::assertNoInjectedMarkup($out, 'system');
    }

    public function testSpacerClasses(): void
    {
        $out = $this->content(['type' => 'spacer', 'subtype' => 'spacer', 'id' => 's', 'classes' => ['one', 'two'], 'attributes' => []]);

        self::assertSame(['spacer', 'one', 'two'], self::classes($out->one('/html/body/div')));
    }

    public function testDisabledViaOutlineOrLayoutAttributes(): void
    {
        $this->configureParticle('date', ['enabled' => false], 'home');

        self::assertFalse($this->content(['type' => 'particle', 'subtype' => 'date', 'id' => 'd', 'attributes' => []])->isEmpty());
        self::assertTrue($this->content(['type' => 'particle', 'subtype' => 'date', 'id' => 'd', 'attributes' => []], [], 'home')->isEmpty(), 'Disabled in the outline.');
        self::assertTrue($this->content(['type' => 'particle', 'subtype' => 'date', 'id' => 'd', 'attributes' => ['enabled' => 0]])->isEmpty(), 'Disabled on the layout instance.');
        self::assertFalse($this->content(['type' => 'particle', 'subtype' => 'date', 'id' => 'd', 'attributes' => ['enabled' => 1]])->isEmpty());
    }

    public function testParticleStylesOfTheOutlineAreTheDefault(): void
    {
        $this->siteFile('theme/config/default/styles.yaml', Yaml::dump(['particle-heading' => ['color' => '#ff0000', 'fontsize' => 40]]));

        $default = $this->content(['type' => 'particle', 'subtype' => 'heading', 'id' => 'h', 'attributes' => []]);
        $style = $default->attr('//div[contains(@class, "g-heading-wrap")]', 'style');
        self::assertStringContainsString('--gheading-color:#ff0000;', $style, 'Particle Styles of the outline replace the particle defaults.');
        self::assertStringContainsString('--gheading-size:40px;', $style);

        // Style Source not stored on the particle (particles saved before the field existed):
        // the values stored on it stay, the Particle Styles fill the rest.
        $legacy = $this->content(['type' => 'particle', 'subtype' => 'heading', 'id' => 'h', 'attributes' => ['color' => '#00ff00']]);
        $style = $legacy->attr('//div[contains(@class, "g-heading-wrap")]', 'style');
        self::assertStringContainsString('--gheading-color:#00ff00;', $style, 'A value set on the particle is kept.');
        self::assertStringContainsString('--gheading-size:40px;', $style);

        $inherit = $this->content(['type' => 'particle', 'subtype' => 'heading', 'id' => 'h', 'attributes' => ['color' => '#00ff00', 'stylesource' => 'inherit']]);
        $style = $inherit->attr('//div[contains(@class, "g-heading-wrap")]', 'style');
        self::assertStringContainsString('--gheading-color:#ff0000;', $style, 'Inherit from Particle Styles chosen on the particle: the outline wins over the instance.');
        self::assertStringContainsString('--gheading-size:40px;', $style);

        $override = $this->content(['type' => 'particle', 'subtype' => 'heading', 'id' => 'h', 'attributes' => ['color' => '#00ff00', 'stylesource' => 'override']]);
        $style = $override->attr('//div[contains(@class, "g-heading-wrap")]', 'style');
        self::assertStringContainsString('--gheading-color:#00ff00;', $style, 'Override in This Particle.');
        self::assertStringContainsString('--gheading-size:32px;', $style);
    }

    public function testNoConfigUsesOnlyTheSegmentAttributes(): void
    {
        $this->configureParticle('date', ['css' => ['class' => 'from-outline']]);

        $out = $this->content(['type' => 'particle', 'subtype' => 'date', 'id' => 'd', 'attributes' => ['css' => ['class' => 'from-segment']]], ['noConfig' => true]);
        self::assertSame(['from-segment'], self::classes($out->one('//div[@id="d-particle"]/div')));
    }

    public function testAtomsRenderNoWrapper(): void
    {
        $out = $this->content(['type' => 'atom', 'subtype' => 'analytics', 'id' => 'a', 'attributes' => ['ua' => ['code' => 'G-1']]]);

        self::assertTrue($out->isEmpty());
        self::assertNotEmpty($out->inlineScripts('head'));
    }

    public function testMissingParticleShowsAMessage(): void
    {
        $out = $this->content(['type' => 'particle', 'subtype' => 'no-such-particle<b>', 'id' => 'm', 'attributes' => []]);

        $alert = $out->one('//div[@id="m-particle"]/div');
        self::assertSame(['alert', 'alert-error'], self::classes($alert));
        self::assertSame("Missing content: 'no-such-particle<b>' particle cannot be found.", RenderedParticle::normalize($alert->textContent), 'The name is escaped.');
    }

    public function testUnknownContentTypeShowsAWarningOutsideProduction(): void
    {
        $theme = $this->start('default');
        $html = $theme->render('@genesis-core/content/unknown.html.twig', ['segment' => ['type' => 'gizmo<b>', 'options' => ['type' => 'x']]]);
        $out = new RenderedParticle($html, new \Genesis\Component\Content\Block\HtmlBlock(), 'u');
        self::assertSame('Warning: Content type gizmo<b> x is not supported.', $out->text('//div[contains(@class, "alert")]'));

        $this->useGlobal(['debug' => false, 'production' => true]);
        $theme = $this->start('default');
        self::assertSame('', trim($theme->render('@genesis-core/content/unknown.html.twig', ['segment' => ['type' => 'gizmo']])));
    }

    public function testRenderingErrorsShowAMessageOutsideDebugMode(): void
    {
        $this->useGlobal(['debug' => false]);

        // Custom HTML compiled as Twig with a syntax error.
        $out = $this->content(['type' => 'particle', 'subtype' => 'custom', 'id' => 'c', 'attributes' => ['html' => '{{ broken', 'twig' => '1']]);

        self::assertSame('Error while rendering custom particle.', $out->text('//div[contains(@class, "alert")]'));
        self::assertSame(0, $out->count('//div[@id="c-particle"]'));
    }

    /**
     * Renders a content item (getContent()) with full control over the segment.
     *
     * @param array<string, mixed> $item
     * @param array<string, mixed> $options
     */
    private function content(array $item, array $options = [], string $outline = 'default'): RenderedParticle
    {
        $theme = $this->start($outline);
        $block = $theme->getContent($item, $options);

        return new RenderedParticle($block->toString(), $block, (string) $item['id']);
    }

    private function start(string $outline): \Genesis\Tests\Integration\Support\TestTheme
    {
        if ($this->started) {
            $global = $this->genesis['global'];
            $this->genesis = Genesis::restart();
            $this->genesis['global'] = static fn () => $global;
            $this->genesis['streams']->register();
        }
        $this->started = true;

        return $this->bootTheme($outline);
    }

    /**
     * @param array<string, mixed> $values global configuration values replacing the test defaults
     */
    private function useGlobal(array $values): void
    {
        $config = new Config($values + [
            'debug' => true, 'production' => false, 'use_media_folder' => false, 'asset_timestamps' => false,
            'compile_yaml' => true, 'compile_twig' => true, 'offline_message' => '',
        ]);
        $this->genesis->offsetUnset('global');
        $this->genesis['global'] = static fn () => $config;
    }
}
