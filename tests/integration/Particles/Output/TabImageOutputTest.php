<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Tab Image particle: Bootstrap 5 tabs (nav-tabs + tab-content) with an image,
 * text, link and tags per tab.
 */
final class TabImageOutputTest extends ParticleOutputTestCase
{
    use MediaOutputHelpers;

    public const PARTICLES = ['tabimage'];

    public function testWithoutTabsRendersEmptyTabs(): void
    {
        $out = $this->renderParticle('tabimage');

        $root = $out->one("//div[@id='tabimage-1-particle']/div[@id='g-tabimage-tabimage-1']");
        self::assertSame(['g-tabimage'], self::classes($root));
        self::assertSame(['nav', 'nav-tabs', 'g-tabimage-nav'], self::classes($out->one('//ul[@role="tablist"]')));
        self::assertSame(0, $out->count('//li | //div[@role="tabpanel"] | //h2'));
        self::assertContains('bootstrap.5', $out->frameworks());
    }

    public function testTabsAndPanelsAreLinked(): void
    {
        [$image, $imageUrl] = $this->mediaImage();
        $out = $this->renderParticle('tabimage', [
            'title' => 'Our <b>work</b>', 'class' => 'work',
            'tabimages' => [
                ['title' => 'Design', 'image' => $image, 'link' => '/design', 'label' => 'View', 'text' => '<p class="t">Text</p>', 'tag' => 'UI', 'subtag' => '2024'],
                ['title' => 'Code'],
                [],
            ],
        ]);

        self::assertSame('work', $out->text('//h2[@class="g-title"]/b'), 'The title accepts HTML by design.');
        self::assertHasClass('work', $out->one('//div[@id="g-tabimage-tabimage-1"]'));

        $buttons = $out->all('//ul[' . self::hasClass('nav-tabs') . ']/li[@class="nav-item"][@role="presentation"]/button');
        self::assertCount(3, $buttons);
        self::assertSame(['Design', 'Code', 'Tab 3'], array_map(static fn (\DOMElement $b): string => $b->textContent, $buttons));
        $panels = $out->all('//div[' . self::hasClass('tab-content') . ']/div[@role="tabpanel"]');
        self::assertCount(3, $panels);
        foreach ($buttons as $i => $button) {
            self::assertSame('tab', $button->getAttribute('data-bs-toggle'));
            self::assertSame('tab', $button->getAttribute('role'));
            self::assertSame('#' . $panels[$i]->getAttribute('id'), $button->getAttribute('data-bs-target'));
            self::assertSame($panels[$i]->getAttribute('id'), $button->getAttribute('aria-controls'));
            self::assertSame($button->getAttribute('id'), $panels[$i]->getAttribute('aria-labelledby'));
            self::assertSame($i === 0 ? 'true' : 'false', $button->getAttribute('aria-selected'));
            self::assertSame($i === 0, in_array('active', self::classes($button), true));
            self::assertSame($i === 0 ? ['tab-pane', 'fade', 'show', 'active', 'genesis-content'] : ['tab-pane', 'fade', 'genesis-content'], self::classes($panels[$i]));
        }

        $first = '(//div[@role="tabpanel"])[1]';
        self::assertSame([$imageUrl, 'Design'], [$out->attr("{$first}//img", 'src'), $out->attr("{$first}//img", 'alt')]);
        self::assertSame(['/design', 'View'], [$out->attr("{$first}//a[@class='readon']", 'href'), $out->text("{$first}//a[@class='readon']")]);
        self::assertSame('Text', $out->text("{$first}/div[@class='g-title-regular']/p[@class='t']"), 'Text accepts HTML by design.');
        self::assertSame('UI', $out->text("{$first}/a/span[@class='g-tag']"), 'The tag links to the tab link.');
        self::assertSame('2024', $out->text("{$first}/span[@class='g-small']"));
        self::assertSame(0, $out->count('(//div[@role="tabpanel"])[2]/*'), 'Empty tabs have an empty panel.');
    }

    public function testTagWithoutLinkAndImageWithoutLink(): void
    {
        $out = $this->renderParticle('tabimage', ['tabimages' => [['title' => 'A', 'image' => '/a.jpg', 'tag' => 'Tag']]]);

        self::assertSame(0, $out->count('//a'));
        self::assertSame(0, $out->count('//div[@class="g-tab-image-overlay"]'));
        self::assertSame('Tag', $out->text('//div[@role="tabpanel"]/span[@class="g-tag"]'));
    }

    public function testPayloadsAreEscaped(): void
    {
        $out = $this->renderParticle('tabimage', ['class' => self::XSS_ATTR_ONLY, 'tabimages' => [
            ['title' => self::XSS_SCRIPT . self::XSS_ATTR, 'image' => self::XSS_ATTR, 'link' => self::XSS_ATTR, 'label' => self::XSS_SCRIPT, 'tag' => self::XSS_SCRIPT, 'subtag' => self::XSS_ATTR],
        ]]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_SCRIPT . self::XSS_ATTR, $out->text('//button[@role="tab"]'));
        self::assertSame(self::XSS_SCRIPT . self::XSS_ATTR, $out->attr('//div[@role="tabpanel"]//img', 'alt'));
        self::assertSame(self::XSS_ATTR, $out->attr('//a[@class="readon"]', 'href'));
        self::assertSame(self::XSS_SCRIPT, $out->text('//span[@class="g-tag"]'));
        self::assertSame(self::XSS_ATTR, $out->text('//span[@class="g-small"]'));

        $js = $this->renderParticle('tabimage', ['tabimages' => [['image' => '/a.jpg', 'link' => self::XSS_URL, 'label' => 'L']]]);
        self::assertJavascriptUrlKept($js, '//a[@class="readon"]/@href');
    }

    public function testTitleAndTextAcceptHtmlByDesign(): void
    {
        $out = $this->renderParticle('tabimage', ['title' => '<b class="t">T</b>', 'tabimages' => [['title' => 'A', 'text' => self::XSS_SCRIPT]]]);

        self::assertRawHtmlField($out, '//h2/b[@class="t"]');
        self::assertRawHtmlField($out, '//div[@class="g-title-regular"]/script');
    }

    public function testIdsFollowTheParticleId(): void
    {
        $out = $this->renderParticle('tabimage', ['tabimages' => [['title' => 'A']]], 'default', [], 'tabimage-7');

        self::assertSame('#g-tabimage-panel-tabimage-7-1', $out->attr('//button', 'data-bs-target'));
        self::assertSame(1, $out->count('//div[@id="g-tabimage-panel-tabimage-7-1"]'));
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('tabimage', ['title' => 'Default', 'tabimages' => [['title' => 'Inherited tab']]]);
        $this->configureParticle('tabimage', ['title' => 'Outline'], 'home');

        self::assertSame('Default', $this->renderParticle('tabimage')->text('//h2'));
        $outline = $this->renderParticle('tabimage', [], 'home');
        self::assertSame('Outline', $outline->text('//h2'));
        self::assertSame('Inherited tab', $outline->text('//button'));
    }
}
