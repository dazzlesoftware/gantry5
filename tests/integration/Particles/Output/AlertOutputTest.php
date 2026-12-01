<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Alert particle: Bootstrap alert with type, dismiss button, icon and title.
 */
final class AlertOutputTest extends ParticleOutputTestCase
{
    use ClassXPath;

    public const PARTICLES = ['alert'];

    public function testDefaults(): void
    {
        $out = $this->renderParticle('alert');

        $wrap = $out->one("//div[@id='alert-1-particle']/div[" . self::hasClass('g-alert') . ']');
        self::assertSame('16px', self::cssVar($wrap, '--galert-size'));
        self::assertSame('16px', self::cssVar($wrap, '--galert-padding'));
        self::assertSame('4px', self::cssVar($wrap, '--galert-radius'));

        $alert = $out->one(self::byClass('alert', 'div'));
        self::assertSame(['alert', 'alert-info', 'alert-dismissible'], self::classes($alert));
        self::assertSame('alert', $alert->getAttribute('role'));
        self::assertSame('This is an alert message.', $out->text(self::byClass('g-alert-content')));

        $close = $out->one(self::byClass('btn-close', 'button'));
        self::assertSame('button', $close->getAttribute('type'));
        self::assertSame('Close', $close->getAttribute('aria-label'));
        self::assertTrue($close->hasAttribute('data-alert-close'));

        self::assertSame(0, $out->count(self::byClass('g-title')), 'No title by default.');
        self::assertSame(0, $out->count('//i'), 'No icon by default.');

        self::assertContains('bootstrap.5', $out->frameworks());
        self::assertCount(1, array_filter($out->scripts('footer'), static fn (string $src): bool => str_ends_with($src, '/assets/common/js/alert.js')));
    }

    public function testConfiguredAlert(): void
    {
        $out = $this->renderParticle('alert', [
            'title' => 'Heads up',
            'heading' => 'h5',
            'text' => '<p>Read <a href="/docs">the docs</a>.</p>',
            'type' => 'danger',
            'dismissible' => 'disable',
            'icon' => 'fa fa-bolt',
            'class' => 'mine',
            'fontsize' => 20,
            'padding' => '1rem 2rem',
            'radius' => 0,
        ]);

        $wrap = $out->one(self::byClass('g-alert'));
        self::assertHasClass('mine', $wrap);
        self::assertSame('20px', self::cssVar($wrap, '--galert-size'));
        self::assertSame('1rem 2rem', self::cssVar($wrap, '--galert-padding'));
        self::assertSame('0px', self::cssVar($wrap, '--galert-radius'));

        $title = $out->one('//h5');
        self::assertHasClass('g-title', $title);
        self::assertSame('Heads up', RenderedParticle::normalize($title->textContent));
        self::assertSame($wrap, $title->parentNode, 'The title is outside the alert box.');

        $alert = $out->one(self::byClass('alert', 'div'));
        self::assertSame(['alert', 'alert-danger'], self::classes($alert));
        self::assertSame(0, $out->count('//button'), 'Not dismissible: no close button.');

        $icon = $out->one('//div[' . self::hasClass('alert') . ']/i');
        self::assertSame('fa fa-bolt g-alert-icon', $icon->getAttribute('class'));
        self::assertSame('true', $icon->getAttribute('aria-hidden'));

        self::assertSame('/docs', $out->attr(self::byClass('g-alert-content') . '/p/a', 'href'), 'Alert content is HTML.');
    }

    public function testEveryAlertTypeMapsToItsBootstrapClass(): void
    {
        foreach (['primary', 'secondary', 'success', 'info', 'warning', 'danger', 'light', 'dark'] as $type) {
            $out = $this->renderParticle('alert', ['type' => $type, 'dismissible' => 'disable']);
            self::assertSame(['alert', "alert-{$type}"], self::classes($out->one(self::byClass('alert', 'div'))), $type);
        }
    }

    public function testEmptyTextStillRendersTheAlertBox(): void
    {
        $out = $this->renderParticle('alert', ['text' => '', 'type' => '', 'dismissible' => 'unknown', 'fontsize' => 'abc']);

        $alert = $out->one(self::byClass('alert', 'div'));
        self::assertSame(['alert', 'alert-info'], self::classes($alert), 'An empty type falls back to info; an unknown dismissible value is not dismissible.');
        self::assertSame('', $out->text(self::byClass('g-alert-content')));
        self::assertSame(0, $out->count('//button'));
    }

    public function testTitleAndTextAcceptHtmlByDesign(): void
    {
        $out = $this->renderParticle('alert', ['title' => self::XSS_SCRIPT . '<b class="t">T</b>', 'text' => '<em class="x">X</em>']);

        self::assertRawHtmlField($out, '//h3/b[@class="t"]');
        self::assertRawHtmlField($out, self::byClass('g-alert-content') . '/em[@class="x"]');
    }

    public function testPayloadsInAttributeOptionsAreEscaped(): void
    {
        $out = $this->renderParticle('alert', [
            'title' => 'T',
            'class' => self::XSS_ATTR_ONLY,
            'type' => self::XSS_ATTR,
            'icon' => self::XSS_ATTR,
            'fontsize' => self::XSS_ATTR_ONLY,
            'padding' => self::XSS_ATTR,
            'radius' => self::XSS_SCRIPT,
        ]);

        self::assertNoInjectedMarkup($out);
        self::assertSame('alert alert-' . self::XSS_ATTR . ' alert-dismissible', $out->first('//div[@role="alert"]')->getAttribute('class'));
        self::assertSame(self::XSS_ATTR . ' g-alert-icon', $out->attr('//div[@role="alert"]/i', 'class'));
    }

    public function testUnknownTitleElementFallsBackToAHeading(): void
    {
        foreach (['h3 onmouseover=alert(1)', self::XSS_ATTR_ONLY, 'script', 'div'] as $heading) {
            $out = $this->renderParticle('alert', ['title' => 'Title', 'heading' => $heading]);

            self::assertNoInjectedMarkup($out, $heading);
            self::assertSame(0, $out->count('//script'), $heading);
            self::assertSame('Title', $out->text('//h3[' . self::hasClass('g-title') . ']'), "{$heading}: an element name outside h1-h6 is not used.");
        }
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('alert', ['type' => 'warning', 'text' => 'Default text']);
        $this->configureParticle('alert', ['text' => 'Outline text', 'dismissible' => 'disable'], 'about');

        $default = $this->renderParticle('alert');
        self::assertSame(['alert', 'alert-warning', 'alert-dismissible'], self::classes($default->one(self::byClass('alert', 'div'))));
        self::assertSame('Default text', $default->text(self::byClass('g-alert-content')));

        $outline = $this->renderParticle('alert', [], 'about');
        self::assertSame(['alert', 'alert-warning'], self::classes($outline->one(self::byClass('alert', 'div'))), 'Type inherited, dismissible overridden.');
        self::assertSame('Outline text', $outline->text(self::byClass('g-alert-content')));
    }
}
