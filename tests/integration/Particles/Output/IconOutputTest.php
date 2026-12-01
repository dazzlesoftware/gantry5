<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Icon and Icons Group particles.
 */
final class IconOutputTest extends ParticleOutputTestCase
{
    use ClassXPath;

    public const PARTICLES = ['icon', 'iconsgroup'];

    public function testIconDefaults(): void
    {
        $out = $this->renderParticle('icon');

        $wrap = $out->one("//div[@id='icon-1-particle']/div[" . self::hasClass('g-icon-particle') . ']');
        self::assertSame(['g-icon-particle', 'text-center'], self::classes($wrap));
        foreach (['--gicon-size' => '48px', '--gicon-width' => '80px', '--gicon-height' => '80px', '--gicon-color' => '#3366ff', '--gicon-bg' => 'rgba(0,0,0,0)', '--gicon-border-width' => '0px', '--gicon-radius' => '0px', '--gicon-rotate' => '0deg', '--gicon-hover-scale' => '1', '--gicon-margin' => '0'] as $var => $value) {
            self::assertSame($value, self::cssVar($wrap, $var), $var);
        }

        self::assertSame(0, $out->count('//a'), 'No link by default.');
        $span = $out->one(self::byClass('g-icon-link', 'span'));
        self::assertSame('img', $span->getAttribute('role'));
        self::assertSame('Icon link', $span->getAttribute('aria-label'), 'Blueprint default aria label.');
        self::assertSame('fa fa-star', $out->attr(self::byClass('g-icon-link', 'span') . '/i', 'class'));
        self::assertSame('true', $out->attr('//i', 'aria-hidden'));
        self::assertContains('bootstrap.5', $out->frameworks());
    }

    public function testIconWithLinkTargetAndStyles(): void
    {
        $out = $this->renderParticle('icon', [
            'icon' => 'fa fa-heart', 'link' => 'https://example.com', 'target' => '_blank', 'arialabel' => 'Love',
            'alignment' => 'right', 'class' => 'ico', 'iconsize' => 30, 'rotate' => 45, 'margin' => '0 auto', 'hoverscale' => 1.5,
        ]);

        $wrap = $out->one(self::byClass('g-icon-particle'));
        self::assertSame(['g-icon-particle', 'text-right', 'ico'], self::classes($wrap));
        self::assertSame('30px', self::cssVar($wrap, '--gicon-size'));
        self::assertSame('45deg', self::cssVar($wrap, '--gicon-rotate'));
        self::assertSame('0 auto', self::cssVar($wrap, '--gicon-margin'));
        self::assertSame('1.5', self::cssVar($wrap, '--gicon-hover-scale'));

        $a = $out->one(self::byClass('g-icon-link', 'a'));
        self::assertSame('https://example.com', $a->getAttribute('href'));
        self::assertSame('_blank', $a->getAttribute('target'));
        self::assertSame('noopener noreferrer', $a->getAttribute('rel'));
        self::assertSame('Love', $a->getAttribute('aria-label'));
        self::assertSame('fa fa-heart', $out->attr('//a/i', 'class'));
        self::assertSame(0, $out->count('//span[@role="img"]'));

        $self = $this->renderParticle('icon', ['link' => '/x']);
        self::assertSame('_self', $self->attr('//a', 'target'));
        self::assertFalse($self->one('//a')->hasAttribute('rel'));
    }

    public function testIconEmptyValuesFallBack(): void
    {
        $out = $this->renderParticle('icon', ['icon' => '', 'arialabel' => '', 'alignment' => '', 'iconsize' => '', 'target' => 'unknown', 'link' => '']);

        self::assertSame('fa fa-star', $out->attr('//i', 'class'));
        self::assertSame('Icon', $out->attr('//span[@role="img"]', 'aria-label'), 'Empty aria label: "Icon".');
        self::assertSame(['g-icon-particle', 'text-center'], self::classes($out->one(self::byClass('g-icon-particle'))));
        self::assertSame('48px', self::cssVar($out->one(self::byClass('g-icon-particle')), '--gicon-size'));
    }

    public function testIconPayloadsAreEscaped(): void
    {
        $settings = ['icon' => self::XSS_ATTR, 'link' => self::XSS_ATTR, 'target' => self::XSS_ATTR_ONLY, 'arialabel' => self::XSS_ATTR_ONLY, 'class' => self::XSS_ATTR, 'alignment' => self::XSS_ATTR_ONLY];
        foreach (['iconsize', 'width', 'height', 'color', 'background', 'borderwidth', 'bordercolor', 'radius', 'rotate', 'hovercolor', 'hoverbackground', 'hoverbordercolor', 'hoverscale', 'margin'] as $i => $key) {
            $settings[$key] = $i % 2 ? self::XSS_ATTR : self::XSS_ATTR_ONLY;
        }
        $out = $this->renderParticle('icon', $settings);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_ATTR, $out->attr('//a', 'href'));
        self::assertSame(self::XSS_ATTR_ONLY, $out->attr('//a', 'aria-label'));
        self::assertSame(self::XSS_ATTR, $out->attr('//a/i', 'class'));

        self::assertJavascriptUrlKept($this->renderParticle('icon', ['link' => self::XSS_URL]), '//a/@href');
    }

    public function testIconOutlineInheritance(): void
    {
        $this->configureParticle('icon', ['icon' => 'fa fa-cog', 'color' => '#ff0000']);
        $this->configureParticle('icon', ['icon' => 'fa fa-user'], 'about');

        self::assertSame('fa fa-cog', $this->renderParticle('icon')->attr('//i', 'class'));
        $outline = $this->renderParticle('icon', [], 'about');
        self::assertSame('fa fa-user', $outline->attr('//i', 'class'));
        self::assertSame('#ff0000', self::cssVar($outline->one(self::byClass('g-icon-particle')), '--gicon-color'));
    }

    public function testIconsGroupDefaults(): void
    {
        $out = $this->renderParticle('iconsgroup');

        $group = $out->one("//div[@id='iconsgroup-1-particle']/div[" . self::hasClass('g-icons-group') . ']');
        self::assertSame('12px', self::cssVar($group, '--gig-gap'));
        self::assertSame(0, $out->count(self::byClass('g-title')));
        $list = $out->one(self::byClass('g-icons-group-list'));
        self::assertSame(['g-icons-group-list', 'g-display-inline', 'text-center'], self::classes($list));
        self::assertSame(0, $out->count(self::byClass('g-icons-group-item')), 'No items by default.');
        self::assertContains('bootstrap.5', $out->frameworks());
    }

    public function testIconsGroupItems(): void
    {
        $out = $this->renderParticle('iconsgroup', [
            'title' => 'Follow <em>us</em>', 'heading' => 'h2', 'titlealignment' => 'left', 'alignment' => 'right', 'display' => 'block', 'gap' => 20, 'class' => 'icons',
            'items' => [
                ['title' => 'Facebook', 'icon' => 'fab fa-facebook', 'link' => 'https://facebook.com', 'target' => '_blank', 'label' => 'Facebook', 'labelposition' => 'right', 'size' => 40, 'color' => '#111111'],
                ['title' => 'Off', 'enabled' => false, 'icon' => 'fa fa-ban'],
                ['title' => 'Mail', 'icon' => 'fa fa-envelope', 'link' => 'mailto:info@example.com'],
                ['title' => 'Plain'],
            ],
        ]);

        $title = $out->one('//h2');
        self::assertSame(['g-title', 'text-left'], self::classes($title));
        self::assertSame('us', $out->text('//h2/em'), 'Title accepts HTML by design.');
        self::assertSame(['g-icons-group', 'icons'], self::classes($out->one(self::byClass('g-icons-group'))));
        self::assertSame(['g-icons-group-list', 'g-display-block', 'text-right'], self::classes($out->one(self::byClass('g-icons-group-list'))));

        $items = $out->all(self::byClass('g-icons-group-item'));
        self::assertCount(3, $items, 'Disabled items are skipped.');

        self::assertSame(['g-icons-group-item', 'g-label-right'], self::classes($items[0]));
        self::assertSame('40px', self::cssVar($items[0], '--gig-size'));
        self::assertSame('#111111', self::cssVar($items[0], '--gig-color'));
        $a = $out->one(self::byClass('g-icons-group-item') . '[1]/a');
        self::assertSame('https://facebook.com', $a->getAttribute('href'));
        self::assertSame('noopener noreferrer', $a->getAttribute('rel'));
        self::assertSame('fab fa-facebook', $out->attr(self::byClass('g-icons-group-item') . '[1]/a/span[' . self::hasClass('g-icons-group-icon') . ']/i', 'class'));
        self::assertSame('Facebook', $out->text(self::byClass('g-icons-group-label')));

        $mail = $out->one(self::byClass('g-icons-group-item') . '[2]/a');
        self::assertSame('mailto:info@example.com', $mail->getAttribute('href'));
        self::assertSame('_self', $mail->getAttribute('target'));
        self::assertFalse($mail->hasAttribute('rel'));
        self::assertSame(1, $out->count(self::byClass('g-icons-group-label')), 'Items without label have no label element.');

        // Item without anything: default icon and styles, inside a span.
        self::assertSame(['g-icons-group-item', 'g-label-bottom'], self::classes($items[2]));
        self::assertSame('fa fa-star', $out->attr(self::byClass('g-icons-group-item') . '[3]/span/span/i', 'class'));
        self::assertSame('28px', self::cssVar($items[2], '--gig-size'));
        self::assertSame('56px', self::cssVar($items[2], '--gig-width'));
    }

    public function testIconsGroupLabelIsTextAndPayloadsAreEscaped(): void
    {
        $out = $this->renderParticle('iconsgroup', [
            'title' => 'T', 'heading' => self::XSS_ATTR_ONLY, 'titlealignment' => self::XSS_ATTR_ONLY, 'alignment' => self::XSS_ATTR, 'display' => self::XSS_ATTR_ONLY, 'gap' => self::XSS_ATTR, 'class' => self::XSS_ATTR,
            'items' => [
                ['label' => self::XSS_SCRIPT, 'icon' => self::XSS_ATTR, 'link' => self::XSS_ATTR, 'target' => self::XSS_ATTR_ONLY, 'labelposition' => self::XSS_ATTR_ONLY, 'size' => self::XSS_ATTR, 'color' => self::XSS_ATTR_ONLY, 'radius' => self::XSS_ATTR],
                ['link' => self::XSS_URL],
            ],
        ]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_SCRIPT, $out->text(self::byClass('g-icons-group-label')), 'Labels are plain text.');
        self::assertSame('T', $out->text('//h3'), 'Unknown title element: h3.');
        self::assertSame(self::XSS_ATTR, $out->attr(self::byClass('g-icons-group-item') . '[1]/a', 'href'));
        self::assertJavascriptUrlKept($out, self::byClass('g-icons-group-item') . '[2]/a/@href');
    }

    public function testIconsGroupOutlineInheritance(): void
    {
        $this->configureParticle('iconsgroup', ['title' => 'Default', 'items' => [['icon' => 'fa fa-a'], ['icon' => 'fa fa-b']]]);
        $this->configureParticle('iconsgroup', ['title' => 'Outline'], 'about');

        $outline = $this->renderParticle('iconsgroup', [], 'about');
        self::assertSame('Outline', $outline->text('//h3'));
        self::assertSame(['fa fa-a', 'fa fa-b'], array_map(static fn (\DOMElement $i): string => $i->getAttribute('class'), $outline->all('//i')), 'Items inherited.');
    }
}
