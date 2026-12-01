<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

use Genesis\Framework\Platform;

/**
 * Layout particles without settings of their own: Page Content and System Messages
 * (system), Spacer and Module Position.
 *
 * Positions and messages come from the CMS (Joomla modules, ...). The test platform has
 * neither: they render nothing, and no CMS code is reached. A platform that implements
 * displayModules() / displaySystemMessages() is simulated to check the wrappers.
 */
final class SystemParticlesOutputTest extends ParticleOutputTestCase
{
    public const PARTICLES = ['content', 'messages', 'spacer', 'position'];

    public function testContentShowsThePageContentInItsWrapper(): void
    {
        $out = $this->renderParticle('content', [], 'default', ['content' => '<article class="page"><h1>Page</h1></article>']);

        $wrapper = $out->one('/html/body/div');
        self::assertSame(['genesis-content'], self::classes($wrapper));
        self::assertSame('Page', $out->text('//div[@class="genesis-content"]/article[@class="page"]/h1'), 'Page content is HTML (raw by design).');
    }

    public function testContentWithoutPageContentRendersNothing(): void
    {
        self::assertTrue($this->renderParticle('content')->isEmpty());
        self::assertTrue($this->renderParticle('content', [], 'default', ['content' => '   '])->isEmpty());
    }

    public function testContentDisabledInTheOutline(): void
    {
        $this->configureParticle('content', ['enabled' => false], 'home');

        self::assertFalse($this->renderParticle('content', [], 'default', ['content' => '<p>Page</p>'])->isEmpty());
        self::assertTrue($this->renderParticle('content', [], 'home', ['content' => '<p>Page</p>'])->isEmpty(), 'Disabled for one outline (e.g. a front page).');
    }

    public function testContentWrapperClassesFromAttributes(): void
    {
        $out = $this->renderParticle('content', ['class' => ['main', self::XSS_ATTR_ONLY]], 'default', ['content' => '<p>Page</p>']);

        self::assertNoInjectedMarkup($out);
        $wrapper = $out->one('/html/body/div');
        self::assertHasClass('genesis-content', $wrapper);
        self::assertHasClass('main', $wrapper);
    }

    public function testMessagesOnThePlatformWithoutMessagesRenderNothing(): void
    {
        self::assertTrue($this->renderParticle('messages')->isEmpty(), 'The test platform has no system messages (no CMS code reached).');
    }

    public function testMessagesShowThePlatformMessages(): void
    {
        $this->usePlatform(new class ($this->genesis) extends Platform {
            public function displaySystemMessages(): string
            {
                return '<div class="alert alert-success" role="alert">Saved</div>';
            }
        });

        $out = $this->renderParticle('messages');
        self::assertSame('Saved', $out->text('//div[@class="g-system-messages"]/div[@class="alert alert-success"][@role="alert"]'));
    }

    public function testSpacer(): void
    {
        $out = $this->renderParticle('spacer');
        self::assertSame(['spacer'], self::classes($out->one('/html/body/div')));
        self::assertSame('', $out->text('//div[@class="spacer"]'), 'A spacer is empty.');

        $this->configureParticle('spacer', ['enabled' => false], 'home');
        self::assertTrue($this->renderParticle('spacer', [], 'home')->isEmpty(), 'Disabled in the outline.');
        self::assertTrue($this->renderParticle('spacer', ['enabled' => 0])->isEmpty(), 'Disabled in the layout.');
    }

    public function testPositionOnThePlatformWithoutModulesRendersNothing(): void
    {
        $out = $this->renderParticle('position', ['key' => 'sidebar']);

        self::assertTrue($out->isEmpty(), 'The test platform has no modules (no CMS code reached).');
    }

    public function testPositionShowsThePlatformModules(): void
    {
        $platform = new class ($this->genesis) extends Platform {
            /** @var list<array{mixed, mixed}> */
            public array $calls = [];

            public function displayModules(mixed $position, mixed $attribs = []): string
            {
                $this->calls[] = [$position, $attribs];

                return '<div class="module">Module</div>';
            }
        };
        $this->usePlatform($platform);

        $out = $this->renderParticle('position', ['key' => 'sidebar', 'chrome' => 'card']);

        self::assertSame('Module', $out->text('/html/body/div[@class="genesis-content"]/div[@class="module"]'), 'Modules inside the position wrapper.');
        self::assertSame('sidebar', $platform->calls[0][0]);
        self::assertSame('card', $platform->calls[0][1]['style']);
        self::assertSame('sidebar', $platform->calls[0][1]['position']['key']);
    }

    public function testPositionDefaultChromeAndDisabledPosition(): void
    {
        $platform = new class ($this->genesis) extends Platform {
            /** @var list<array{mixed, mixed}> */
            public array $calls = [];

            public function displayModules(mixed $position, mixed $attribs = []): string
            {
                $this->calls[] = [$position, $attribs];

                return '';
            }
        };
        $this->usePlatform($platform);

        $out = $this->renderParticle('position', ['key' => 'footer']);
        self::assertSame('genesis', $platform->calls[0][1]['style'], 'Default module chrome.');
        self::assertTrue($out->isEmpty(), 'A position without modules leaves no empty wrapper.');
    }

    /**
     * Replaces the platform of the current container (before the next render).
     */
    private function usePlatform(Platform $platform): void
    {
        $this->genesis->offsetUnset('platform');
        $this->genesis['platform'] = $platform;
    }
}
