<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Button and Button Group particles: Bootstrap buttons (btn-*, btn-outline-*,
 * btn-link, sizes, shapes), links, targets, icons and custom colours.
 */
final class ButtonOutputTest extends ParticleOutputTestCase
{
    use ClassXPath;

    public const PARTICLES = ['button', 'buttongroup'];

    public function testButtonDefaults(): void
    {
        $out = $this->renderParticle('button');

        $wrap = $out->one("//div[@id='button-1-particle']/div[" . self::hasClass('g-button-wrap') . ']');
        self::assertHasClass('text-left', $wrap);
        self::assertSame('', $wrap->getAttribute('data-button-font'));
        foreach (['--gbtn-size' => '16px', '--gbtn-weight' => '400', '--gbtn-padding' => '8px 22px', '--gbtn-gap' => '8px', '--gbtn-color' => '#ffffff', '--gbtn-bg' => '#3366ff', '--gbtn-border' => '#3366ff', '--gbtn-hover-color' => '#ffffff', '--gbtn-hover-bg' => '#0037dd', '--gbtn-hover-border' => '#0037dd'] as $var => $value) {
            self::assertSame($value, self::cssVar($wrap, $var), $var);
        }

        $a = $out->one('//a');
        self::assertSame(['g-button', 'btn', 'btn-primary'], self::classes($a));
        self::assertSame('#', $a->getAttribute('href'));
        self::assertSame('_self', $a->getAttribute('target'));
        self::assertFalse($a->hasAttribute('rel'));
        self::assertFalse($a->hasAttribute('download'));
        self::assertSame('Button', $a->getAttribute('aria-label'));
        self::assertSame('Button', $out->text('//a/span'));
        self::assertSame(0, $out->count('//i'));

        self::assertContains('bootstrap.5', $out->frameworks());
        self::assertNotEmpty(array_filter($out->scripts('footer'), static fn (string $src): bool => str_ends_with($src, '/assets/common/js/button.js')));
    }

    public function testButtonVariantsSizesShapesAndWidth(): void
    {
        $cases = [
            [['style' => 'success'], ['g-button', 'btn', 'btn-success']],
            [['style' => 'danger', 'appearance' => 'outline'], ['g-button', 'btn', 'btn-outline-danger']],
            [['style' => 'link', 'appearance' => 'outline'], ['g-button', 'btn', 'btn-link']],
            [['style' => 'custom'], ['g-button', 'btn', 'g-button-custom']],
            [['size' => 'sm', 'shape' => 'square'], ['g-button', 'btn', 'btn-primary', 'btn-sm', 'rounded-0']],
            [['size' => 'lg', 'shape' => 'pill', 'fullwidth' => 'enable'], ['g-button', 'btn', 'btn-primary', 'btn-lg', 'rounded-pill', 'w-100']],
            [['size' => 'custom', 'shape' => 'rounded', 'fullwidth' => 'disable'], ['g-button', 'btn', 'btn-primary', 'is-custom-size']],
            // Unknown or empty values: no stray classes.
            [['style' => '', 'size' => 'huge', 'shape' => 'blob', 'fullwidth' => 'yes'], ['g-button', 'btn', 'btn-primary']],
        ];
        foreach ($cases as [$settings, $classes]) {
            $out = $this->renderParticle('button', $settings);
            self::assertSame($classes, self::classes($out->one('//a')), json_encode($settings));
        }
    }

    public function testButtonLinkTargetRelDownloadAndIcon(): void
    {
        $out = $this->renderParticle('button', [
            'text' => 'Get <strong>it</strong>',
            'link' => 'https://example.com/file.zip',
            'target' => '_blank',
            'nofollow' => true,
            'download' => 'enable',
            'filename' => 'my file.zip',
            'icon' => 'fa fa-download',
            'iconposition' => 'right',
            'alignment' => 'center',
            'class' => 'extra',
            'font' => 'family=Roboto:400',
            'fontsize' => 18,
            'color' => '#000000',
        ]);

        $wrap = $out->one(self::byClass('g-button-wrap'));
        self::assertSame(['g-button-wrap', 'text-center', 'extra'], self::classes($wrap));
        self::assertSame('family=Roboto:400', $wrap->getAttribute('data-button-font'));
        self::assertSame('18px', self::cssVar($wrap, '--gbtn-size'));
        self::assertSame('#000000', self::cssVar($wrap, '--gbtn-color'));

        $a = $out->one('//a');
        self::assertSame('https://example.com/file.zip', $a->getAttribute('href'));
        self::assertSame('_blank', $a->getAttribute('target'));
        self::assertSame(['noopener', 'noreferrer', 'nofollow'], preg_split('/\s+/', trim($a->getAttribute('rel'))));
        self::assertSame('my file.zip', $a->getAttribute('download'));
        self::assertSame('Get it', $a->getAttribute('aria-label'), 'The default aria-label is the text without its HTML.');
        self::assertSame('it', $out->text('//a/span/strong'), 'Button text accepts HTML by design.');

        // Icon after the text.
        self::assertSame(['span', 'i'], array_map(static fn (\DOMElement $e): string => $e->tagName, $out->all('//a/*')));
        self::assertSame('fa fa-download', $out->attr('//a/i', 'class'));
        self::assertSame('true', $out->attr('//a/i', 'aria-hidden'));
    }

    public function testButtonNofollowOnlyAndIconLeft(): void
    {
        $out = $this->renderParticle('button', ['nofollow' => true, 'icon' => 'fa fa-star', 'arialabel' => 'Custom label']);

        $a = $out->one('//a');
        self::assertSame('nofollow', trim($a->getAttribute('rel')));
        self::assertSame('Custom label', $a->getAttribute('aria-label'));
        self::assertSame(['i', 'span'], array_map(static fn (\DOMElement $e): string => $e->tagName, $out->all('//a/*')), 'Icon before the text by default.');
    }

    public function testButtonPayloadsAreEscaped(): void
    {
        $settings = ['text' => 'Text', 'link' => self::XSS_ATTR, 'target' => self::XSS_ATTR_ONLY, 'download' => 'enable', 'filename' => self::XSS_ATTR, 'arialabel' => self::XSS_ATTR_ONLY,
            'style' => self::XSS_ATTR_ONLY, 'size' => self::XSS_ATTR, 'alignment' => self::XSS_ATTR_ONLY, 'class' => self::XSS_ATTR, 'font' => self::XSS_ATTR, 'icon' => self::XSS_ATTR_ONLY,
            'padding' => self::XSS_ATTR, 'color' => self::XSS_ATTR_ONLY, 'background' => self::XSS_SCRIPT, 'fontsize' => self::XSS_ATTR, 'weight' => self::XSS_ATTR, 'icongap' => self::XSS_ATTR];
        foreach (['bordercolor', 'hovercolor', 'hoverbackground', 'hoverbordercolor'] as $key) {
            $settings[$key] = self::XSS_ATTR_ONLY;
        }
        $out = $this->renderParticle('button', $settings);

        self::assertNoInjectedMarkup($out);
        $a = $out->one('//a');
        self::assertSame(self::XSS_ATTR, $a->getAttribute('href'));
        self::assertSame(self::XSS_ATTR_ONLY, $a->getAttribute('target'));
        self::assertSame(self::XSS_ATTR, $a->getAttribute('download'));
        self::assertSame(self::XSS_ATTR_ONLY, $a->getAttribute('aria-label'));
        self::assertSame(self::XSS_ATTR, $out->attr(self::byClass('g-button-wrap'), 'data-button-font'));

        $js = $this->renderParticle('button', ['link' => self::XSS_URL]);
        self::assertJavascriptUrlKept($js, '//a/@href');
    }

    public function testButtonTextAcceptsHtmlByDesign(): void
    {
        $out = $this->renderParticle('button', ['text' => '<em class="raw">Go</em>']);

        self::assertRawHtmlField($out, '//a/span/em[@class="raw"]');
    }

    public function testButtonOutlineInheritance(): void
    {
        $this->configureParticle('button', ['text' => 'Default', 'style' => 'dark', 'link' => '/default']);
        $this->configureParticle('button', ['text' => 'Outline', 'appearance' => 'outline'], 'about');

        $default = $this->renderParticle('button');
        self::assertSame(['g-button', 'btn', 'btn-dark'], self::classes($default->one('//a')));
        self::assertSame('Default', $default->text('//a'));

        $outline = $this->renderParticle('button', [], 'about');
        self::assertSame(['g-button', 'btn', 'btn-outline-dark'], self::classes($outline->one('//a')));
        self::assertSame('/default', $outline->attr('//a', 'href'), 'Link inherited from the default outline.');
        self::assertSame('Outline', $outline->text('//a'));
    }

    public function testButtonGroupDefaultsHaveNoButtons(): void
    {
        $out = $this->renderParticle('buttongroup');

        $group = $out->one("//div[@id='buttongroup-1-particle']/div[" . self::hasClass('g-button-group') . ']');
        self::assertSame(['g-button-group', 'g-button-group-left'], self::classes($group));
        self::assertSame('10px', self::cssVar($group, '--gbtn-group-gap'));
        self::assertSame(0, $out->count('//a'));
        self::assertContains('bootstrap.5', $out->frameworks());
        self::assertNotEmpty(array_filter($out->scripts('footer'), static fn (string $src): bool => str_ends_with($src, '/assets/common/js/button.js')));
    }

    public function testButtonGroupRendersEnabledButtonsInOrder(): void
    {
        $out = $this->renderParticle('buttongroup', [
            'alignment' => 'right',
            'wrap' => 'disable',
            'gap' => 4,
            'class' => 'grp',
            'buttons' => [
                ['text' => 'One', 'link' => '/one', 'style' => 'secondary', 'size' => 'sm', 'shape' => 'pill'],
                ['text' => 'Hidden', 'link' => '/hidden', 'disable' => true],
                ['text' => 'Two', 'link' => 'https://two.example', 'target' => '_blank', 'nofollow' => true, 'appearance' => 'outline', 'style' => 'warning', 'fullwidth' => true, 'icon' => 'fa fa-arrow-right', 'iconposition' => 'right', 'fontsize' => 12, 'weight' => 700],
                ['text' => 'Three', 'style' => 'custom', 'background' => '#123456'],
            ],
        ]);

        $group = $out->one(self::byClass('g-button-group'));
        self::assertSame(['g-button-group', 'g-button-group-right', 'flex-nowrap', 'grp'], self::classes($group));
        self::assertSame('4px', self::cssVar($group, '--gbtn-group-gap'));

        $buttons = $out->all(self::byClass('g-button-group') . '/a');
        self::assertCount(3, $buttons, 'Disabled buttons are not shown.');
        self::assertSame(['One', 'Two', 'Three'], array_map(static fn (\DOMElement $a): string => RenderedParticle::normalize($a->textContent), $buttons));

        self::assertSame(['g-button', 'btn', 'btn-secondary', 'btn-sm', 'rounded-pill'], self::classes($buttons[0]));
        self::assertSame('/one', $buttons[0]->getAttribute('href'));
        self::assertSame('_self', $buttons[0]->getAttribute('target'));
        self::assertFalse($buttons[0]->hasAttribute('rel'));

        self::assertSame(['g-button', 'btn', 'btn-outline-warning', 'w-100'], self::classes($buttons[1]));
        self::assertSame(['noopener', 'noreferrer', 'nofollow'], preg_split('/\s+/', trim($buttons[1]->getAttribute('rel'))));
        self::assertSame('12px', self::cssVar($buttons[1], '--gbtn-size'));
        self::assertSame('700', self::cssVar($buttons[1], '--gbtn-weight'));
        self::assertSame(['span', 'i'], array_map(static fn (\DOMElement $e): string => $e->tagName, $out->all(self::byClass('g-button-group') . '/a[2]/*')));

        self::assertSame(['g-button', 'btn', 'g-button-custom'], self::classes($buttons[2]));
        self::assertSame('#123456', self::cssVar($buttons[2], '--gbtn-bg'));
        self::assertSame('#', $buttons[2]->getAttribute('href'), 'Missing link: #.');
    }

    public function testButtonGroupItemsWithMissingKeysUseTheDefaults(): void
    {
        $out = $this->renderParticle('buttongroup', ['buttons' => [['text' => 'Only text'], []]]);

        $buttons = $out->all(self::byClass('g-button-group') . '/a');
        self::assertCount(2, $buttons);
        foreach ($buttons as $button) {
            self::assertSame(['g-button', 'btn', 'btn-primary'], self::classes($button), 'Items saved without a style are primary buttons.');
            self::assertSame('#', $button->getAttribute('href'));
            self::assertSame('16px', self::cssVar($button, '--gbtn-size'));
            self::assertSame('400', self::cssVar($button, '--gbtn-weight'));
        }
    }

    public function testButtonGroupPayloadsAreEscaped(): void
    {
        $out = $this->renderParticle('buttongroup', [
            'class' => self::XSS_ATTR, 'alignment' => self::XSS_ATTR_ONLY, 'gap' => self::XSS_ATTR,
            'buttons' => [
                ['text' => 'A', 'link' => self::XSS_ATTR, 'target' => self::XSS_ATTR_ONLY, 'font' => self::XSS_ATTR, 'style' => self::XSS_ATTR_ONLY, 'size' => self::XSS_ATTR, 'icon' => self::XSS_ATTR, 'padding' => self::XSS_ATTR_ONLY, 'color' => self::XSS_ATTR, 'fontsize' => self::XSS_SCRIPT],
                ['text' => 'B', 'link' => self::XSS_URL],
            ],
        ]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_ATTR, $out->attr(self::byClass('g-button-group') . '/a[1]', 'href'));
        self::assertSame(self::XSS_ATTR_ONLY, $out->attr(self::byClass('g-button-group') . '/a[1]', 'target'));
        self::assertJavascriptUrlKept($out, self::byClass('g-button-group') . '/a[2]/@href');

        $raw = $this->renderParticle('buttongroup', ['buttons' => [['text' => '<b class="raw">B</b>']]]);
        self::assertRawHtmlField($raw, '//a/span/b[@class="raw"]', 'Button text accepts HTML by design.');
    }

    public function testButtonGroupOutlineInheritance(): void
    {
        $this->configureParticle('buttongroup', ['alignment' => 'center', 'buttons' => [['text' => 'Default', 'link' => '/d']]]);
        $this->configureParticle('buttongroup', ['buttons' => [['text' => 'Outline A'], ['text' => 'Outline B']]], 'about');

        $default = $this->renderParticle('buttongroup');
        self::assertSame(['Default'], array_map(static fn (\DOMElement $a): string => RenderedParticle::normalize($a->textContent), $default->all('//a')));

        $outline = $this->renderParticle('buttongroup', [], 'about');
        self::assertSame(['Outline A', 'Outline B'], array_map(static fn (\DOMElement $a): string => RenderedParticle::normalize($a->textContent), $outline->all('//a')), 'Collections are replaced, not merged.');
        self::assertHasClass('g-button-group-center', $outline->one(self::byClass('g-button-group')), 'Alignment inherited.');
    }
}
