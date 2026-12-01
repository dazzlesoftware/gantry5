<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller\Json;

use Genesis\Framework\Atoms;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;
use Symfony\Component\Yaml\Yaml;

/**
 * Atoms (page.head.atoms of an outline): the atom settings and preview the layout
 * manager loads (Json\Atoms, POST atoms[/list], POST atoms/instance), and
 * Genesis\Framework\Atoms: inheritance between outlines, ids, saving.
 *
 *   default   analytics-1001 (code UA-BASE), analytics-1002 (code UA-OTHER), assets-1003
 *   46        analytics-2001 inheriting analytics-1001 of default, its own assets-2002
 */
final class AtomsTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->siteFile('theme/config/default/page/head.yaml', Yaml::dump(['meta' => [['name' => 'x', 'content' => 'y']], 'atoms' => [
            ['id' => 'analytics-1001', 'type' => 'analytics', 'title' => 'Base Analytics', 'attributes' => ['enabled' => '1', 'ua' => ['code' => 'UA-BASE']]],
            ['id' => 'analytics-1002', 'type' => 'analytics', 'title' => 'Other <Analytics>', 'attributes' => ['ua' => ['code' => 'UA-OTHER']]],
            ['id' => 'assets-1003', 'type' => 'assets', 'title' => 'Assets', 'attributes' => []],
        ]], 5));
        $this->siteFile('theme/config/46/index.yaml', "name: '46'\n");
        $this->siteFile('theme/config/46/page/head.yaml', Yaml::dump(['atoms' => [
            ['id' => 'analytics-2001', 'type' => 'analytics', 'title' => 'Inherited', 'inherit' => ['outline' => 'default', 'atom' => 'analytics-1001', 'include' => ['attributes']]],
            ['id' => 'assets-2002', 'type' => 'assets', 'title' => 'Own Assets', 'attributes' => ['enabled' => '1']],
        ]], 5));
    }

    // Json\Atoms --------------------------------------------------------------------

    public function testAtomSettingsOfAnOutline(): void
    {
        $this->bootTheme();

        $json = $this->adminJson('POST', 'atoms', ['outline' => 'default', 'id' => 'analytics-1001', 'subtype' => 'analytics']);
        self::assertTrue($json['success']);
        self::assertSame(['code', 'success', 'json', 'html'], array_keys($json));

        $item = (array) $json['json'];
        self::assertSame('analytics-1001', $item['id']);
        self::assertSame('analytics', $item['type']);
        self::assertSame(['enabled' => '1', 'ua' => ['code' => 'UA-BASE']], $item['attributes']);
        self::assertSame(['g-settings-atom'], array_keys($json['html']), 'No instance list without "list".');

        $xpath = $this->xpath($json['html']['g-settings-atom']);
        self::assertSame('UA-BASE', $xpath->evaluate('string(//input[@name="particles[analytics][ua][code]"]/@value)'), 'The form shows the atom settings.');
        self::assertSame(0, $xpath->query('//div[@class="inner-params"]//input[@name="particles[analytics][enabled]"]')->length, '"enabled" is not a field of the form...');
        self::assertSame(1, $xpath->query('//h4//input[@name="particles[analytics][enabled]"]')->length, '...but the toggle of the card.');
        self::assertSame('Base Analytics', trim($xpath->evaluate('string(//h4/span[@data-title-editable])')), 'Editable title.');
        self::assertSame('default', $this->genesis['configuration'], 'The outline of the request is the current outline.');
    }

    public function testInstanceListSelectsTheFirstAtomOfTheType(): void
    {
        $this->bootTheme();

        // No id (new atom of the inheritance tab): the first atom of the type.
        $json = $this->adminJson('POST', 'atoms/list', ['outline' => 'default', 'subtype' => 'analytics', 'inherit' => '1']);
        $item = (array) $json['json'];
        self::assertSame('analytics-1001', $item['id']);
        self::assertSame(['outline' => 'default', 'atom' => 'analytics-1001', 'include' => ['attributes']], (array) $item['inherit'], 'Inheriting the outline of the request.');
        self::assertSame(['g-settings-atom', 'g-inherit-atom'], array_keys($json['html']));

        $xpath = $this->xpath($json['html']['g-inherit-atom']);
        $radios = $xpath->query('//input[@type="radio"][@name="inherit[atom]"]');
        self::assertSame(2, $radios->length, 'Both analytics atoms of the outline.');
        self::assertSame('analytics-1001', $xpath->evaluate('string(//input[@checked]/@value)'));
        self::assertStringContainsString('Other &lt;Analytics&gt;', $json['html']['g-inherit-atom'], 'Titles are escaped.');

        // A given id is selected.
        $this->nextRequest();
        $json = $this->adminJson('POST', 'atoms/list', ['outline' => 'default', 'subtype' => 'analytics', 'id' => 'analytics-1002']);
        self::assertSame('analytics-1002', ((array) $json['json'])['id']);
        self::assertSame('analytics-1002', $this->xpath($json['html']['g-inherit-atom'])->evaluate('string(//input[@checked]/@value)'));
        self::assertSame('UA-OTHER', $this->xpath($json['html']['g-settings-atom'])->evaluate('string(//input[@name="particles[analytics][ua][code]"]/@value)'));
    }

    public function testAtomPreview(): void
    {
        $this->bootTheme();

        $json = $this->adminJson('POST', 'atoms/instance', ['outline' => 'default', 'id' => 'analytics-1002']);
        self::assertSame(['code', 'success', 'html'], array_keys($json));
        self::assertStringContainsString('UA-OTHER', $json['html']);
        self::assertStringContainsString('Other &lt;Analytics&gt;', $json['html']);
        self::assertStringNotContainsString('Other <Analytics>', $json['html']);
    }

    public function testErrors(): void
    {
        $this->bootTheme();
        $this->assertAdminError(400, 'POST', 'atoms', ['id' => 'analytics-1001', 'subtype' => 'analytics'], 'json', 'Outline not given');
        $this->nextRequest();
        $this->assertAdminError(400, 'POST', 'atoms/instance', ['id' => 'analytics-1001'], 'json', 'Outline not given');
        $this->nextRequest();
        $this->assertAdminError(404, 'POST', 'atoms/instance', ['outline' => 'default', 'id' => 'analytics-9999'], 'json', 'Atom was not found');
        $this->nextRequest();
        $this->assertAdminError(405, 'DELETE', 'atoms/analytics-1001', [], 'json');
    }

    // Genesis\Framework\Atoms ----------------------------------------------------------

    public function testInstancesResolveInheritedAttributes(): void
    {
        $this->bootTheme('46');
        $this->adminTheme();

        $atoms = Atoms::instance(46);
        self::assertSame($atoms, Atoms::instance('46'), 'Numeric outline ids are the same instance.');

        $items = $atoms->toArray();
        self::assertSame(['enabled' => '1', 'ua' => ['code' => 'UA-BASE']], $items[0]['attributes'], 'Attributes come from the inherited atom.');
        self::assertSame('default', $items[0]['inherit']['outline']);
        self::assertSame(['enabled' => '1'], $items[1]['attributes']);

        self::assertSame('Own Assets', $atoms->id('assets-2002')['title']);
        self::assertSame([], $atoms->id('missing'));
        self::assertSame(['analytics-2001'], array_column($atoms->type('analytics'), 'id'));
        self::assertSame([], $atoms->type('frameworks'));

        // The configuration of the outline has the inherited attributes too.
        $config = $this->genesis['config']->get('page.head.atoms');
        self::assertSame('UA-BASE', $config[0]['attributes']['ua']['code']);
    }

    public function testInheritingFromAMissingAtomDropsTheInheritance(): void
    {
        $this->siteFile('theme/config/46/page/head.yaml', Yaml::dump(['atoms' => [
            ['id' => 'analytics-2001', 'type' => 'analytics', 'title' => 'Inherited', 'attributes' => ['ua' => ['code' => 'OWN']], 'inherit' => ['outline' => 'default', 'atom' => 'analytics-9999']],
        ]], 5));
        $this->bootTheme('46');
        $this->adminTheme();

        $item = Atoms::instance('46')->toArray()[0];
        self::assertArrayNotHasKey('inherit', $item);
        self::assertSame(['ua' => ['code' => 'OWN']], $item['attributes']);
    }

    public function testSaveGivesIdsAndKeepsOnlyTheInheritanceOfInheritingAtoms(): void
    {
        $this->siteFile('theme/config/46/page/head.yaml', Yaml::dump(['meta' => [['name' => 'keep']], 'atoms' => [
            ['id' => 'analytics-2001', 'type' => 'analytics', 'title' => 'Inherited', 'inherit' => ['outline' => 'default', 'atom' => 'analytics-1001', 'include' => ['attributes']]],
            ['type' => 'assets', 'title' => 'New', 'attributes' => ['enabled' => '1'], 'inherit' => ['outline' => '']],
        ]], 5));
        $this->bootTheme('46');
        $this->adminTheme();

        Atoms::instance('46')->save();

        $saved = Yaml::parseFile($this->site . '/theme/config/46/page/head.yaml');
        self::assertSame([['name' => 'keep']], $saved['meta'], 'Other head settings are kept.');
        [$inherited, $new] = $saved['atoms'];
        self::assertArrayNotHasKey('attributes', $inherited, 'Inherited attributes are not saved.');
        self::assertSame('analytics-1001', $inherited['inherit']['atom']);
        self::assertMatchesRegularExpression('/^assets-\d{4}$/', $new['id'], 'New atoms get an id.');
        self::assertArrayNotHasKey('inherit', $new, 'An empty inheritance is removed.');
        self::assertSame(['enabled' => '1'], $new['attributes']);

        // An outline without page settings has nothing to save into.
        $atoms = new Atoms([['type' => 'assets']], '47');
        $atoms->save();
        self::assertDirectoryDoesNotExist($this->site . '/theme/config/47');
        // Nor an atom list without an outline.
        (new Atoms([['type' => 'assets']]))->save();
    }

    public function testUpdateInheritanceRenamesOrRemovesTheInheritedOutline(): void
    {
        $this->bootTheme('46');
        $this->adminTheme();

        // Renamed outline: the inheritance follows.
        $atoms = new Atoms(Yaml::parseFile($this->site . '/theme/config/46/page/head.yaml')['atoms'], '46');
        self::assertSame('renamed', $atoms->updateInheritance('default', 'renamed')->toArray()[0]['inherit']['outline']);

        // Only the given atoms.
        $atoms = new Atoms(Yaml::parseFile($this->site . '/theme/config/46/page/head.yaml')['atoms'], '46');
        self::assertArrayNotHasKey('inherit', $atoms->updateInheritance('default', 'renamed', ['analytics-5555' => true])->toArray()[0]);

        // Deleted outline: the inheritance is removed, the inherited attributes are kept.
        $atoms = new Atoms(Yaml::parseFile($this->site . '/theme/config/46/page/head.yaml')['atoms'], '46');
        $item = $atoms->updateInheritance('default')->toArray()[0];
        self::assertArrayNotHasKey('inherit', $item);
        self::assertSame('UA-BASE', $item['attributes']['ua']['code']);

        // Other outlines are not touched.
        $atoms = new Atoms(Yaml::parseFile($this->site . '/theme/config/46/page/head.yaml')['atoms'], '46');
        self::assertSame('default', $atoms->updateInheritance('other', 'x')->toArray()[0]['inherit']['outline']);
    }

    public function testInheritAllAndNewAtoms(): void
    {
        $this->bootTheme();
        $this->adminTheme();

        $atoms = new Atoms([['id' => 'analytics-1', 'type' => 'analytics'], [], ['type' => 'assets']], 'default');
        $items = $atoms->inheritAll('base')->toArray();
        self::assertCount(2, $items, 'Empty atoms are dropped.');
        self::assertSame(['outline' => 'base', 'atom' => 'analytics-1', 'include' => ['attributes']], $items[0]['inherit']);
        self::assertArrayNotHasKey('inherit', $items[2], 'Atoms without an id cannot be inherited.');

        // A new atom: defaults from its blueprint.
        $atom = $atoms->createAtom('analytics');
        self::assertNull($atom->get('id'));
        self::assertSame('analytics', $atom->get('type'));
        self::assertSame('Google Analytics', $atom->get('title'), 'The title is the blueprint name.');
        self::assertSame([], $atom->get('attributes'));
        self::assertSame('Mine', $atoms->createAtom('analytics', ['title' => 'Mine'])->get('title'));
        self::assertSame(['type' => 'genesis.inherit'], $atoms->getBlueprint('analytics')->get('form/fields/_inherit'), 'Inheritance tab of the atom form.');
    }

    public function testInheritanceTabOfTheAtomForm(): void
    {
        $this->bootTheme();
        $this->adminTheme();

        // Base outline: nothing to inherit from.
        $default = Atoms::instance('default');
        self::assertSame('inherited.inheritance', $default->getInheritanceBlueprint('analytics', 'analytics-1001')->get('type'), 'analytics-1001 is inherited by 46.');
        self::assertStringContainsString('<li>46</li>', $default->getInheritanceBlueprint('analytics', 'analytics-1001')->get('form/fields/_note/content'));
        self::assertSame(['46' => '46'], $default->getInheritingOutlines('analytics-1001'));
        self::assertSame([], $default->getInheritingOutlines('analytics-1002'));
        self::assertSame('empty.inheritance', $default->getInheritanceBlueprint('analytics', 'analytics-1002')->get('type'));
        self::assertSame('You can inherit sections and particles from Base Outline.', $default->getInheritanceBlueprint('analytics', 'analytics-1002')->get('form/fields/_note/content'), 'Base outline message.');
        self::assertSame([], $default->getOutlines('analytics'), 'The base outline does not inherit.');

        // Outline 46: may inherit analytics from the base outline (its own inherited atom does not count).
        $outline = Atoms::instance('46');
        self::assertSame(['default' => 'Base Outline'], $outline->getOutlines('analytics', false));
        $inheritance = $outline->getInheritanceBlueprint('analytics', 'analytics-2001');
        self::assertSame('atom.inheritance', $inheritance->get('type'));
        self::assertSame(['default'], $inheritance->get('form/fields/outline/filter'));
        self::assertSame('analytics', $inheritance->get('form/fields/atom/atom'));
        // Nothing to inherit: frameworks exists in no other outline.
        self::assertSame('This item does not exist in any other Outline and cannot be inherited because of that.', $outline->getInheritanceBlueprint('frameworks')->get('form/fields/_note/content'));
        self::assertSame('atom.inheritance', $outline->getInheritanceBlueprint('frameworks', null, true)->get('type'), 'Forced.');
    }

    private function xpath(string $html): \DOMXPath
    {
        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>');
        libxml_clear_errors();

        return new \DOMXPath($document);
    }
}
