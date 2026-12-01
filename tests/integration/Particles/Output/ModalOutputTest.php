<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Modal Popup particle: Bootstrap 5 modal markup, its trigger (button, image
 * or icon), dialog options and text / image / video content.
 */
final class ModalOutputTest extends ParticleOutputTestCase
{
    use MediaOutputHelpers;

    public const PARTICLES = ['modal'];

    public function testDefaultsRenderAButtonAndABootstrapModal(): void
    {
        $out = $this->renderParticle('modal');

        $wrap = $out->one("//div[@id='modal-1-particle']/div[" . self::hasClass('g-modal-wrap') . ']');
        self::assertSame(['g-modal-wrap', 'g-modal-align-left'], self::classes($wrap));
        self::assertTrue($wrap->hasAttribute('data-modal-root'));
        self::assertSame('16px', self::cssVars($wrap->getAttribute('style'))['--gmodal-button-size']);

        $button = $out->one('//button[' . self::hasClass('g-modal-trigger') . ']');
        self::assertSame(['g-modal-trigger', 'g-modal-button', 'btn', 'g-modal-custom'], self::classes($button));
        self::assertSame(['button', 'modal', '#g-modal-modal-1'], [$button->getAttribute('type'), $button->getAttribute('data-bs-toggle'), $button->getAttribute('data-bs-target')]);
        self::assertSame('Launch Modal', $out->text('//button[' . self::hasClass('g-modal-trigger') . ']/span'));

        $modal = $out->one('//div[@id="g-modal-modal-1"]');
        self::assertSame(['modal', 'fade'], self::classes($modal));
        self::assertSame(['-1', 'g-modal-modal-1-title', 'true'], [$modal->getAttribute('tabindex'), $modal->getAttribute('aria-labelledby'), $modal->getAttribute('aria-hidden')]);
        self::assertFalse($modal->hasAttribute('aria-describedby'));
        self::assertSame(['modal-dialog'], self::classes($out->one('//div[@id="g-modal-modal-1"]/div')));
        self::assertSame(['modal-content'], self::classes($out->one('//div[@id="g-modal-modal-1"]/div/div')));
        self::assertSame('', $out->attr('//div[@id="g-modal-modal-1"]/div/div', 'style'));

        $title = $out->one('//div[@class="modal-header"]/h1');
        self::assertSame(['modal-title', 'fs-5'], self::classes($title));
        self::assertSame(['g-modal-modal-1-title', 'Modal title'], [$title->getAttribute('id'), $title->textContent], 'aria-labelledby points to the title.');
        $close = $out->one('//div[@class="modal-header"]/button');
        self::assertSame(['btn-close', 'modal', 'Close'], [$close->getAttribute('class'), $close->getAttribute('data-bs-dismiss'), $close->getAttribute('aria-label')]);
        self::assertSame('Add your modal content here.', $out->text('//div[@class="modal-body"]/div[@class="g-modal-text"]/p'));
        self::assertSame(0, $out->count('//div[@class="modal-footer"]'));

        self::assertContains('bootstrap.5', $out->frameworks());
        self::assertSame(['/assets/common/js/modal.js'], $out->scripts('footer'));
    }

    public function testDialogOptions(): void
    {
        $out = $this->renderParticle('modal', ['size' => 'lg', 'scrollable' => 'enable', 'centered' => 'enable', 'fullscreen' => 'md-down', 'modaldescription' => 'Describes the modal', 'background' => '#000000', 'color' => '#ffffff', 'radius' => 8]);

        self::assertSame(['modal-dialog', 'modal-lg', 'modal-dialog-scrollable', 'modal-dialog-centered', 'modal-fullscreen-md-down'], self::classes($out->one('//div[@id="g-modal-modal-1"]/div')));
        $content = $out->one('//div[' . self::hasClass('modal-content') . ']');
        self::assertSame(['modal-content', 'g-modal-bg-custom', 'g-modal-color-custom', 'g-modal-radius-custom'], self::classes($content));
        self::assertSame(['--gmodal-content-bg' => '#000000', '--gmodal-content-color' => '#ffffff', '--gmodal-content-radius' => '8px'], self::cssVars($content->getAttribute('style')));
        self::assertSame('g-modal-modal-1-desc', $out->attr('//div[@id="g-modal-modal-1"]', 'aria-describedby'));
        self::assertSame('Describes the modal', $out->text('//span[@id="g-modal-modal-1-desc"][@class="visually-hidden"]'));

        $always = $this->renderParticle('modal', ['fullscreen' => 'always']);
        self::assertSame(['modal-dialog', 'modal-fullscreen'], self::classes($always->one('//div[@id="g-modal-modal-1"]/div')));
    }

    public function testButtonVariants(): void
    {
        $cases = [
            [['buttonstyle' => 'primary'], ['btn-primary']],
            [['buttonstyle' => 'danger', 'buttonappearance' => 'outline', 'buttonsize' => 'sm'], ['btn-outline-danger', 'btn-sm']],
            [['buttonstyle' => 'link', 'buttonappearance' => 'outline', 'buttonfullwidth' => 'enable', 'ripple' => 'enable'], ['btn-link', 'w-100', 'has-ripple']],
            [['buttonsize' => 'custom'], ['g-modal-custom', 'is-custom-size']],
        ];
        foreach ($cases as [$attributes, $classes]) {
            $out = $this->renderParticle('modal', $attributes + ['label' => 'Open', 'buttonicon' => 'fa fa-eye', 'buttoniconposition' => 'right']);
            $button = $out->one('//button[' . self::hasClass('g-modal-trigger') . ']');
            self::assertSame(array_merge(['g-modal-trigger', 'g-modal-button', 'btn'], $classes), self::classes($button), json_encode($attributes));
            self::assertSame(1, $out->count('//button[' . self::hasClass('g-modal-trigger') . ']/span[.="Open"]/following-sibling::i[@class="fa fa-eye"]'), 'Icon on the right.');
        }
    }

    public function testImageAndIconTriggers(): void
    {
        [$image, $imageUrl] = $this->mediaImage();
        $out = $this->renderParticle('modal', ['trigger' => 'image', 'triggerimage' => $image, 'triggerimagealt' => 'Preview', 'label' => 'Watch', 'ripple' => 'enable']);
        $button = $out->one('//button[' . self::hasClass('g-modal-trigger') . ']');
        self::assertSame(['g-modal-trigger', 'g-modal-image-trigger', 'has-ripple'], self::classes($button));
        self::assertSame('#g-modal-modal-1', $button->getAttribute('data-bs-target'));
        self::assertSame([$imageUrl, 'Preview'], [$out->attr('//button/img', 'src'), $out->attr('//button/img', 'alt')]);
        self::assertSame('Watch', $out->text('//button[' . self::hasClass('g-modal-trigger') . ']/span'));

        $icon = $this->renderParticle('modal', ['trigger' => 'icon']);
        self::assertSame(['g-modal-trigger', 'g-modal-icon-trigger'], self::classes($icon->one('//button[' . self::hasClass('g-modal-trigger') . ']')));
        self::assertSame('fa fa-play', $icon->attr('//span[@class="g-modal-icon"]/i', 'class'));
        self::assertSame('Launch Modal', $icon->text('//button[' . self::hasClass('g-modal-trigger') . ']/span[not(@class)]'), 'Blueprint default label.');
        $noLabel = $this->renderParticle('modal', ['trigger' => 'icon', 'label' => '']);
        self::assertSame(0, $noLabel->count('//button[' . self::hasClass('g-modal-trigger') . ']/span[not(@class)]'), 'An empty label is not shown.');
    }

    public function testImageVideoAndFooterContent(): void
    {
        [$image, $imageUrl] = $this->mediaImage();
        $out = $this->renderParticle('modal', ['contenttype' => 'image', 'image' => $image, 'imagealt' => 'Big', 'showheader' => 'disable', 'showfooter' => 'enable']);
        self::assertHasClass('g-modal-content-image', $out->one('//div[' . self::hasClass('modal-content') . ']'));
        self::assertSame([$imageUrl, 'Big'], [$out->attr('//img[@class="g-modal-popup-image"]', 'src'), $out->attr('//img[@class="g-modal-popup-image"]', 'alt')]);
        self::assertSame(0, $out->count('//div[@class="modal-header"]'));
        self::assertSame('modal', $out->attr('//div[@class="modal-footer"]/button', 'data-bs-dismiss'), 'Blueprint default footer: a close button.');

        $video = $this->renderParticle('modal', ['contenttype' => 'video', 'videourl' => 'https://www.youtube.com/embed/abc', 'verticalvideo' => 'enable']);
        $iframe = $video->one('//div[@class="g-modal-video"]/iframe');
        self::assertSame('https://www.youtube.com/embed/abc', $iframe->getAttribute('data-src'));
        self::assertFalse($iframe->hasAttribute('src'), 'The video loads when the modal opens.');
        self::assertSame('Video', $iframe->getAttribute('title'));
        self::assertHasClass('is-vertical-video', $video->one('//div[' . self::hasClass('modal-body') . ']'));
    }

    public function testUnknownValuesFallBack(): void
    {
        $out = $this->renderParticle('modal', ['trigger' => 'banner', 'contenttype' => 'audio', 'buttonstyle' => '', 'label' => '']);

        self::assertHasClass('g-modal-button', $out->one('//button[' . self::hasClass('g-modal-trigger') . ']'), 'Unknown triggers show the button.');
        self::assertSame('Launch Modal', $out->text('//button[' . self::hasClass('g-modal-trigger') . ']/span'));
        self::assertSame(1, $out->count('//div[@class="g-modal-text"]'), 'Unknown content types show the text.');
    }

    public function testIdsFollowTheParticleId(): void
    {
        $out = $this->renderParticle('modal', ['modaldescription' => 'D'], 'default', [], 'modal-42');

        self::assertSame('#g-modal-modal-42', $out->attr('//button[' . self::hasClass('g-modal-trigger') . ']', 'data-bs-target'));
        self::assertSame(['g-modal-modal-42-title', 'g-modal-modal-42-desc'], [$out->attr('//div[@id="g-modal-modal-42"]', 'aria-labelledby'), $out->attr('//div[@id="g-modal-modal-42"]', 'aria-describedby')]);
        self::assertSame(1, $out->count('//h1[@id="g-modal-modal-42-title"]'));
    }

    public function testPayloadsAreEscaped(): void
    {
        $attributes = ['label' => self::XSS_SCRIPT, 'modaldescription' => self::XSS_ATTR, 'buttonicon' => self::XSS_ATTR_ONLY, 'background' => self::XSS_ATTR_ONLY, 'color' => self::XSS_ATTR, 'radius' => self::XSS_ATTR_ONLY];
        foreach (['class', 'alignment', 'buttonfont', 'buttonpadding', 'buttoncolor', 'triggerimagewidth', 'size', 'fullscreen', 'buttonstyle', 'buttonsize'] as $field) {
            $attributes[$field] = self::XSS_ATTR_ONLY;
        }

        $out = $this->renderParticle('modal', $attributes);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_SCRIPT, $out->text('//button[' . self::hasClass('g-modal-trigger') . ']/span'));
        self::assertSame(self::XSS_ATTR, $out->text('//span[@class="visually-hidden"]'));

        $image = $this->renderParticle('modal', ['trigger' => 'image', 'triggerimage' => self::XSS_ATTR, 'triggerimagealt' => self::XSS_ATTR, 'contenttype' => 'image', 'image' => self::XSS_ATTR_ONLY, 'imagealt' => self::XSS_ATTR]);
        self::assertNoInjectedMarkup($image);
        self::assertSame(self::XSS_ATTR, $image->attr('//button/img', 'alt'));

        $video = $this->renderParticle('modal', ['trigger' => 'icon', 'triggericon' => self::XSS_ATTR_ONLY, 'label' => self::XSS_ATTR, 'contenttype' => 'video', 'videourl' => self::XSS_ATTR, 'videotitle' => self::XSS_ATTR]);
        self::assertNoInjectedMarkup($video);
        self::assertSame([self::XSS_ATTR, self::XSS_ATTR], [$video->attr('//iframe', 'data-src'), $video->attr('//iframe', 'title')]);
    }

    public function testContentFieldsAcceptHtmlByDesign(): void
    {
        $out = $this->renderParticle('modal', ['modaltitle' => '<b class="t">T</b>', 'content' => self::XSS_SCRIPT, 'showfooter' => 'enable', 'footercontent' => '<b class="f">F</b>']);

        self::assertRawHtmlField($out, '//h1/b[@class="t"]');
        self::assertRawHtmlField($out, '//div[@class="g-modal-text"]/script');
        self::assertRawHtmlField($out, '//div[@class="modal-footer"]/b[@class="f"]');
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('modal', ['label' => 'Default label', 'size' => 'xl']);
        $this->configureParticle('modal', ['label' => 'Outline label'], 'home');

        self::assertSame('Default label', $this->renderParticle('modal')->text('//button[' . self::hasClass('g-modal-trigger') . ']/span'));
        $outline = $this->renderParticle('modal', [], 'home');
        self::assertSame('Outline label', $outline->text('//button[' . self::hasClass('g-modal-trigger') . ']/span'));
        self::assertHasClass('modal-xl', $outline->one('//div[@id="g-modal-modal-1"]/div'));
    }
}
