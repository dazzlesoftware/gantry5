<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Tabbed Cards: Bootstrap 5 tabs (nav-tabs, data-bs-toggle="tab", tab-pane) whose
 * panels hold cards. Tab and panel ids must reference each other.
 */
final class TabbedcardsOutputTest extends ParticleOutputTestCase
{
    public const PARTICLES = ['tabbedcards'];

    private const ROOT = "//section[contains(concat(' ', normalize-space(@class), ' '), ' g-tabbedcards ')]";
    private const NAV = self::ROOT . "/div[@class='g-tabbedcards-layout']/ul";
    private const PANES = self::ROOT . "/div[@class='g-tabbedcards-layout']/div[@class='tab-content g-tabbedcards-panels']/div";

    private const TABS = [
        ['title' => 'Design', 'class' => 'tab-design', 'cards' => [
            ['title' => 'Logo', 'image' => 'genesis-assets://images/genesis-logo.png', 'description' => '<p>Logo work</p>', 'tag' => 'Brand', 'subtag' => '2026', 'link' => '/work/logo', 'linklabel' => 'View', 'target' => '_blank', 'class' => 'featured'],
            ['title' => 'Poster', 'link' => '/work/poster'],
        ]],
        ['title' => 'Code', 'cards' => [
            ['title' => 'Plain card'],
        ]],
        ['title' => 'Empty'],
    ];

    public function testDefaultsFromTheBlueprint(): void
    {
        $out = $this->renderParticle('tabbedcards');

        $root = $out->one(self::ROOT);
        self::assertSame('g-tabbedcards-tabbedcards-1', $root->getAttribute('id'));
        self::assertSame(['g-tabbedcards', 'g-tabbedcards-tabs-top'], self::classes($root));
        self::assertSame(0, $out->count(self::ROOT . '/h2'));

        $nav = $out->one(self::NAV);
        self::assertSame(['nav', 'nav-tabs', 'g-tabbedcards-tabs'], self::classes($nav));
        self::assertSame('tablist', $nav->getAttribute('role'));
        self::assertSame('g-tabbedcards-nav-tabbedcards-1', $nav->getAttribute('id'));
        self::assertSame('Tabbed cards', $nav->getAttribute('aria-label'));
        self::assertSame(0, $out->count(self::NAV . '/li'), 'No tabs by default.');
        self::assertSame(0, $out->count(self::PANES));
        self::assertContains('bootstrap.5', $out->frameworks());
    }

    public function testTabsAndPanelsReferenceEachOther(): void
    {
        $out = $this->renderParticle('tabbedcards', ['title' => 'Portfolio', 'description' => '<p>Our work</p>', 'tabs' => self::TABS]);

        self::assertSame('Portfolio', $out->text(self::ROOT . "/h2[@class='g-title']"));
        self::assertSame('Our work', $out->text(self::ROOT . '/div/p'));
        self::assertSame('Portfolio', $out->attr(self::NAV, 'aria-label'));

        $buttons = $out->all(self::NAV . "/li[@class='nav-item'][@role='presentation']/button");
        $panes = $out->all(self::PANES);
        self::assertCount(3, $buttons);
        self::assertCount(3, $panes);
        self::assertSame(['Design', 'Code', 'Empty'], array_map(static fn (\DOMElement $b): string => trim($b->textContent), $buttons));

        foreach ($buttons as $i => $button) {
            $n = $i + 1;
            $pane = $panes[$i];
            self::assertSame('button', $button->getAttribute('type'));
            self::assertSame('tab', $button->getAttribute('role'));
            self::assertSame('tab', $button->getAttribute('data-bs-toggle'));
            self::assertSame("g-tabbedcards-tab-tabbedcards-1-{$n}", $button->getAttribute('id'));
            self::assertSame('#' . $pane->getAttribute('id'), $button->getAttribute('data-bs-target'));
            self::assertSame($pane->getAttribute('id'), $button->getAttribute('aria-controls'));
            self::assertSame($button->getAttribute('id'), $pane->getAttribute('aria-labelledby'));
            self::assertSame('tabpanel', $pane->getAttribute('role'));
            self::assertSame('0', $pane->getAttribute('tabindex'));
            self::assertSame($i === 0 ? 'true' : 'false', $button->getAttribute('aria-selected'));
            self::assertSame($i === 0, in_array('active', self::classes($button), true), 'Only the first tab is active.');
            self::assertSame($i === 0, in_array('show', self::classes($pane), true));
            self::assertSame($i === 0, in_array('active', self::classes($pane), true));
            self::assertHasClass('tab-pane', $pane);
            self::assertHasClass('fade', $pane);
        }
        self::assertHasClass('tab-design', $panes[0]);

        $grid = $out->one('(' . self::PANES . ')[1]/div');
        self::assertSame(['g-tabbedcards-grid', 'g-tabbedcards-columns-3'], self::classes($grid));
        $cards = $out->all('(' . self::PANES . ')[1]/div/article');
        self::assertCount(2, $cards);
        self::assertSame(['g-tabbedcards-card', 'featured'], self::classes($cards[0]));

        $img = $out->one('(' . self::PANES . ")[1]/div/article[1]/div[@class='g-tabbedcards-card-image']/img");
        self::assertSame('/assets/common/images/genesis-logo.png', $img->getAttribute('src'));
        self::assertSame('Logo', $img->getAttribute('alt'));
        $overlay = $out->one('(' . self::PANES . ")[1]/div/article[1]/div/a[@class='g-tabbedcards-card-overlay']");
        self::assertSame(['/work/logo', '_blank', 'noopener noreferrer', 'View'], [$overlay->getAttribute('href'), $overlay->getAttribute('target'), $overlay->getAttribute('rel'), $overlay->textContent]);
        $title = $out->one('(' . self::PANES . ")[1]/div/article[1]/h3[@class='g-tabbedcards-card-title']/a");
        self::assertSame(['/work/logo', '_blank', 'noopener noreferrer', 'Logo'], [$title->getAttribute('href'), $title->getAttribute('target'), $title->getAttribute('rel'), $title->textContent]);
        self::assertSame('Logo work', $out->text('(' . self::PANES . ")[1]/div/article[1]/div[@class='g-tabbedcards-card-description']/p"));
        self::assertSame('Brand', $out->text("//span[@class='g-tabbedcards-card-tag']"));
        self::assertSame('2026', $out->text("//span[@class='g-tabbedcards-card-subtag']"));

        $poster = $out->one('(' . self::PANES . ")[1]/div/article[2]/h3/a");
        self::assertSame(['/work/poster', '_self'], [$poster->getAttribute('href'), $poster->getAttribute('target')]);
        self::assertFalse($poster->hasAttribute('rel'));
        self::assertSame(0, $out->count('(' . self::PANES . ")[1]/div/article[2]/div"), 'No image, description or tags.');

        self::assertSame('Plain card', $out->text('(' . self::PANES . ')[2]//h3'));
        self::assertSame(0, $out->count('(' . self::PANES . ')[2]//a'));
        self::assertSame(0, $out->count('(' . self::PANES . ')[3]//article'), 'A tab without cards has an empty panel.');
    }

    public function testTabPositionAndColumns(): void
    {
        $out = $this->renderParticle('tabbedcards', ['tab_position' => 'left', 'columns' => 2, 'class' => 'work', 'tabs' => [['title' => 'A', 'cards' => [['title' => 'X']]]]]);

        self::assertSame(['g-tabbedcards', 'g-tabbedcards-tabs-left', 'work'], self::classes($out->one(self::ROOT)));
        self::assertHasClass('g-tabbedcards-columns-2', $out->one("//div[contains(@class, 'g-tabbedcards-grid')]"));
    }

    public function testPayloadsAreEscaped(): void
    {
        $out = $this->renderParticle('tabbedcards', [
            'tab_position' => self::XSS_ATTR,
            'columns' => self::XSS_ATTR_ONLY,
            'class' => self::XSS_ATTR_ONLY,
            'title' => 'T',
            'tabs' => [[
                'title' => self::XSS_SCRIPT,
                'class' => self::XSS_ATTR,
                'cards' => [
                    ['title' => self::XSS_ATTR, 'image' => self::XSS_ATTR_ONLY, 'tag' => self::XSS_SCRIPT, 'subtag' => self::XSS_ATTR, 'link' => self::XSS_ATTR, 'linklabel' => self::XSS_SCRIPT, 'target' => self::XSS_ATTR_ONLY, 'class' => self::XSS_ATTR],
                    ['title' => 'JS', 'link' => self::XSS_URL],
                ],
            ]],
        ]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_SCRIPT, trim($out->one(self::NAV . '/li/button')->textContent));
        self::assertSame(self::XSS_ATTR, $out->text("//article[1]/h3/a"));
        self::assertSame(self::XSS_ATTR, $out->attr("//article[1]//img", 'alt'));
        self::assertSame(self::XSS_SCRIPT, $out->text("//a[@class='g-tabbedcards-card-overlay']"));
        self::assertSame(self::XSS_SCRIPT, $out->text("//span[@class='g-tabbedcards-card-tag']"));
        self::assertJavascriptUrlKept($out, "//article[2]/h3/a/@href");
    }

    public function testTitleAndDescriptionsAcceptHtmlByDesign(): void
    {
        $out = $this->renderParticle('tabbedcards', [
            'title' => 'Our <em class="t">work</em>',
            'description' => '<strong class="d">Intro</strong>',
            'tabs' => [['title' => 'A', 'cards' => [['title' => 'C', 'description' => '<ul class="c"><li>x</li></ul>']]]],
        ]);

        self::assertRawHtmlField($out, "//h2/em[@class='t']");
        self::assertRawHtmlField($out, "//strong[@class='d']");
        self::assertRawHtmlField($out, "//div[@class='g-tabbedcards-card-description']/ul[@class='c']");
        // The tab list label is plain text: markup of the title is not shown as text.
        self::assertSame('Our work', $out->attr(self::NAV, 'aria-label'));
    }

    public function testInvalidValuesDoNotBreakRendering(): void
    {
        $out = $this->renderParticle('tabbedcards', ['tab_position' => '', 'columns' => '', 'tabs' => [[], ['cards' => [[], ['link' => '/x']]]]]);

        self::assertHasClass('g-tabbedcards-tabs-top', $out->one(self::ROOT));
        self::assertCount(2, $out->all(self::NAV . '/li'));
        self::assertSame('', trim($out->first(self::NAV . '/li/button')->textContent));
        self::assertHasClass('g-tabbedcards-columns-3', $out->first("//div[contains(@class, 'g-tabbedcards-grid')]"));
        self::assertSame(2, $out->count('//article'));
        self::assertSame(0, $out->count('//article//a'), 'A card without title or image shows no link.');
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('tabbedcards', ['title' => 'Default title', 'tabs' => [['title' => 'One']]]);
        $this->configureParticle('tabbedcards', ['tab_position' => 'right'], 'home');

        self::assertHasClass('g-tabbedcards-tabs-top', $this->renderParticle('tabbedcards')->one(self::ROOT));
        $outline = $this->renderParticle('tabbedcards', [], 'home');
        self::assertHasClass('g-tabbedcards-tabs-right', $outline->one(self::ROOT));
        self::assertSame('One', trim($outline->one(self::NAV . '/li/button')->textContent));
        self::assertSame('Default title', $outline->text('//h2'));
    }
}
