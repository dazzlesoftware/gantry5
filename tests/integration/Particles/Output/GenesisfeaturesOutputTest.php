<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

/**
 * Genesis Features: a Bootstrap grid (row / col-12 col-md-N) of cards with icon,
 * linked title and description (HTML by design).
 */
final class GenesisfeaturesOutputTest extends ParticleOutputTestCase
{
    public const PARTICLES = ['genesisfeatures'];

    private const ROOT = "//div[contains(concat(' ', normalize-space(@class), ' '), ' g-genesisfeatures ')]";
    private const COLS = self::ROOT . "/div[@class='row']/div";

    private const ITEMS = [
        ['title' => 'Joomla', 'description' => 'Joomla <strong>5</strong>', 'icon' => 'fab fa-joomla', 'link' => 'https://joomla.example', 'target' => '_blank', 'class' => 'is-joomla'],
        ['title' => 'Hidden', 'disabled' => true],
        ['title' => 'WordPress', 'link' => '/wordpress'],
        ['title' => 'Grav'],
    ];

    public function testDefaultsFromTheBlueprint(): void
    {
        $out = $this->renderParticle('genesisfeatures');

        self::assertSame(['g-genesisfeatures', 'fp-features'], self::classes($out->one(self::ROOT)), 'Default class from the blueprint.');
        self::assertSame(1, $out->count(self::ROOT . "/div[@class='row']"));
        self::assertSame(0, $out->count(self::COLS), 'No items by default.');
        self::assertSame(0, $out->count('//h2'));
    }

    public function testItemsInOrderInBootstrapCards(): void
    {
        $out = $this->renderParticle('genesisfeatures', ['title' => 'Platforms', 'class' => 'platforms', 'items' => self::ITEMS]);

        self::assertSame('Platforms', $out->text("//div[@id='genesisfeatures-1-particle']/h2[@class='g-title']"));
        self::assertSame(['g-genesisfeatures', 'platforms'], self::classes($out->one(self::ROOT)));

        $cols = $out->all(self::COLS);
        self::assertCount(3, $cols, 'Disabled items are skipped.');
        self::assertSame(['col', 'col-12', 'col-md-4', 'is-joomla'], self::classes($cols[0]));
        self::assertSame(['col', 'col-12', 'col-md-4'], self::classes($cols[1]));

        // card-block (Bootstrap 4) has no padding in Bootstrap 5: the body is card-body.
        $bodies = $out->all(self::COLS . "/div[@class='card']/div");
        self::assertCount(3, $bodies);
        self::assertSame(['card-body', 'card-block'], self::classes($bodies[0]));

        self::assertSame(['Joomla', 'WordPress', 'Grav'], array_map(static fn (\DOMElement $h): string => trim($h->textContent), $out->all(self::COLS . "/div/div/h4[@class='card-title']")));

        $icon = $out->one(self::COLS . '[1]/div/div/i');
        self::assertSame(['fab', 'fa-joomla'], self::classes($icon));
        self::assertSame('true', $icon->getAttribute('aria-hidden'));
        self::assertSame(0, $out->count(self::COLS . '[2]/div/div/i'), 'No icon configured.');

        $links = $out->all(self::COLS . '/div/div/h4/a');
        self::assertCount(2, $links);
        self::assertSame(['https://joomla.example', '_blank', 'noopener noreferrer'], [$links[0]->getAttribute('href'), $links[0]->getAttribute('target'), $links[0]->getAttribute('rel')]);
        self::assertSame(['/wordpress', '_self'], [$links[1]->getAttribute('href'), $links[1]->getAttribute('target')]);
        self::assertFalse($links[1]->hasAttribute('rel'));

        self::assertSame('Joomla 5', $out->text(self::COLS . "[1]/div/div/p[@class='card-text']"));
        self::assertSame(1, $out->count('//p[@class="card-text"]'), 'Only items with a description.');
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function columns(): iterable
    {
        yield '2 columns' => [6, 'col-md-6'];
        yield '3 columns' => [4, 'col-md-4'];
        yield '4 columns' => ['3', 'col-md-3'];
        yield 'legacy Gantry one-third token' => ['33-3', 'col-md-4'];
        yield 'empty' => ['', 'col-md-4'];
    }

    /**
     * @dataProvider columns
     */
    public function testColumns(mixed $columns, string $class): void
    {
        $out = $this->renderParticle('genesisfeatures', ['columns' => $columns, 'items' => [['title' => 'A']]]);

        self::assertSame(['col', 'col-12', $class], self::classes($out->one(self::COLS)));
    }

    public function testPayloadsAreEscaped(): void
    {
        $out = $this->renderParticle('genesisfeatures', [
            'class' => self::XSS_ATTR_ONLY,
            'columns' => self::XSS_ATTR,
            'items' => [
                ['title' => self::XSS_SCRIPT, 'icon' => self::XSS_ATTR, 'link' => self::XSS_ATTR, 'target' => self::XSS_ATTR_ONLY, 'class' => self::XSS_ATTR_ONLY],
                ['title' => self::XSS_ATTR],
                ['title' => 'JS', 'link' => self::XSS_URL],
            ],
        ]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_SCRIPT, $out->text('(//h4/a)[1]'));
        self::assertSame(self::XSS_ATTR, $out->attr('(//h4/a)[1]', 'href'));
        self::assertSame(self::XSS_ATTR, $out->text('(//h4)[2]'));
        self::assertJavascriptUrlKept($out, '(//h4/a)[2]/@href');
    }

    public function testTitleAndDescriptionAcceptHtmlByDesign(): void
    {
        $out = $this->renderParticle('genesisfeatures', ['title' => 'All <em class="t">platforms</em>', 'items' => [['title' => 'A', 'description' => '<a class="d" href="/x">More</a>']]]);

        self::assertRawHtmlField($out, "//h2/em[@class='t']");
        self::assertRawHtmlField($out, "//p[@class='card-text']/a[@class='d']");
    }

    public function testInvalidValuesDoNotBreakRendering(): void
    {
        $out = $this->renderParticle('genesisfeatures', ['items' => [[], ['disabled' => false]], 'class' => '']);

        self::assertCount(2, $out->all(self::COLS));
        self::assertSame('', $out->text('(//h4)[1]'));
        self::assertSame(0, $out->count('//a'));
        self::assertSame(['g-genesisfeatures', 'fp-features'], self::classes($out->one(self::ROOT)), 'An empty class uses the default.');

        $none = $this->renderParticle('genesisfeatures', ['items' => null]);
        self::assertSame(0, $none->count(self::COLS));
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('genesisfeatures', ['title' => 'Default title', 'items' => [['title' => 'A'], ['title' => 'B']]]);
        $this->configureParticle('genesisfeatures', ['columns' => 6], 'home');

        self::assertHasClass('col-md-4', $this->renderParticle('genesisfeatures')->first(self::COLS));
        $outline = $this->renderParticle('genesisfeatures', [], 'home');
        self::assertCount(2, $outline->all(self::COLS));
        self::assertHasClass('col-md-6', $outline->first(self::COLS));
        self::assertSame('Default title', $outline->text('//h2'));
    }
}
