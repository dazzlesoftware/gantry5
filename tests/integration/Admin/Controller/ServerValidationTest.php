<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller;

use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;
use Symfony\Component\Yaml\Yaml;

/**
 * Server-side validation of the administration saves (Genesis\Admin\Validator): every place the
 * administration posts settings validates them against the blueprint of the form, and rejects
 * an invalid value with HTTP 400 and a message naming the field, before anything is written.
 *
 * The test particle "check" (theme/particles/check.yaml) has one field per kind of constraint,
 * given as the HTML attributes the blueprints use (enforced by the browser too): a required
 * title, a pattern, a number range and options. Each save point gets a valid post and one
 * invalid post per constraint.
 */
final class ServerValidationTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    /** The fields of the test blueprints (particle, atom, page settings and style block). */
    private const FIELDS = [
        'enabled' => ['type' => 'input.checkbox', 'label' => 'Enabled', 'default' => true],
        'title' => ['type' => 'input.text', 'label' => 'Title', 'required' => true, 'default' => 'Hello'],
        'code' => ['type' => 'input.text', 'label' => 'Code', 'pattern' => '[a-z]+'],
        'count' => ['type' => 'input.number', 'label' => 'Count', 'min' => 1, 'max' => 10],
        'mode' => ['type' => 'select.select', 'label' => 'Mode', 'default' => 'a', 'options' => ['a' => 'Mode A', 'b' => 'Mode B']],
        'items' => ['type' => 'collection.list', 'label' => 'Items', 'array' => true, 'value' => 'name', 'ajax' => true, 'fields' => [
            '.name' => ['type' => 'input.text', 'label' => 'Item Name', 'pattern' => '[a-z]+'],
        ]],
    ];

    /** A valid post. */
    private const VALID = ['title' => 'My Title', 'code' => 'abc', 'count' => '5', 'mode' => 'b'];

    /**
     * [invalid values, the field label in the message]: required empty, pattern mismatch,
     * number out of range, not an option.
     */
    private const INVALID = [
        'required empty' => [['title' => ''], 'Title'],
        'pattern mismatch' => [['code' => 'ABC1'], 'Code'],
        'number out of range' => [['count' => '11'], 'Count'],
        'not a number' => [['count' => 'many'], 'Count'],
        'wrong option' => [['mode' => 'z'], 'Mode'],
    ];

    private string $config;

    protected function setUp(): void
    {
        parent::setUp();
        $this->config = $this->site . '/theme/config';

        $blueprint = ['name' => 'Check', 'description' => 'Validation test particle.', 'type' => 'particle', 'form' => ['fields' => self::FIELDS]];
        $this->siteFile('theme/particles/check.yaml', Yaml::dump($blueprint, 10));
        $this->siteFile('theme/blueprints/page/check.yaml', Yaml::dump(['type' => 'global'] + $blueprint, 10));
        // Style values become SCSS variables: no checkbox (boolean default) or collection.
        $styleFields = array_diff_key(self::FIELDS, ['enabled' => true, 'items' => true]);
        $this->siteFile('theme/blueprints/styles/check.yaml', Yaml::dump(['type' => 'core', 'form' => ['fields' => $styleFields]] + $blueprint, 10));
        $this->siteFile('theme/config/blog/index.yaml', "name: blog\n");
        // The page settings show the atoms of the outline layout after a save.
        $this->siteFile('theme/config/default/layout.yaml', Yaml::dump(['version' => 3, 'preset' => ['name' => 'test'], 'layout' => ['/header/' => []]], 10));
        $this->nextRequest();
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function invalidValues(): iterable
    {
        foreach (self::INVALID as $name => [$values, $label]) {
            yield $name => [$values, $label];
        }
    }

    // Particle defaults (Settings::save()) -------------------------------------------------

    public function testSettingsSaveAcceptsValidValues(): void
    {
        $json = $this->adminJson('POST', 'configurations/default/settings', ['_end' => '1', 'particles' => ['check' => self::VALID + ['enabled' => '1']]]);

        self::assertTrue($json['success']);
        self::assertSame('My Title', Yaml::parseFile("{$this->config}/default/particles/check.yaml")['title']);

        // One particle ("particle" scope).
        $this->nextRequest();
        $this->adminJson('POST', 'configurations/default/settings/particles/check', ['_end' => '1', 'particle' => ['title' => 'Other', 'count' => '10']]);
        self::assertSame('Other', Yaml::parseFile("{$this->config}/default/particles/check.yaml")['title']);
    }

    /**
     * @dataProvider invalidValues
     */
    public function testSettingsSaveRejectsInvalidValues(array $invalid, string $label): void
    {
        $this->assertRejected('POST', 'configurations/default/settings', ['_end' => '1', 'particles' => ['check' => $invalid + self::VALID]], $label, 'particle "Check"');
        self::assertFileDoesNotExist("{$this->config}/default/particles/check.yaml", 'Nothing is saved.');

        $this->nextRequest();
        $this->assertRejected('POST', 'configurations/default/settings/particles/check', ['_end' => '1', 'particle' => $invalid + self::VALID], $label);
        self::assertFileDoesNotExist("{$this->config}/default/particles/check.yaml", 'Nothing is saved.');
    }

    /**
     * Every posted particle is validated before any is saved.
     */
    public function testSettingsSaveWritesNothingWhenOneParticleIsInvalid(): void
    {
        $this->assertRejected('POST', 'configurations/default/settings', ['_end' => '1', 'particles' => [
            'copyright' => ['owner' => 'Valid Owner'],
            'check' => ['count' => '0'] + self::VALID,
        ]], 'Count');

        self::assertFileDoesNotExist("{$this->config}/default/particles/copyright.yaml", 'The valid particle is not saved either.');
    }

    /**
     * An outline posts only the fields it overrides: a required field that is not posted is
     * inherited, not missing. An overridden one must still be valid.
     */
    public function testAnOutlineInheritsTheFieldsItDoesNotPost(): void
    {
        $json = $this->adminJson('POST', 'configurations/blog/settings', ['_end' => '1', 'particles' => ['check' => ['count' => '3']]]);
        self::assertTrue($json['success']);
        self::assertSame(['count' => '3'], Yaml::parseFile("{$this->config}/blog/particles/check.yaml"));

        $this->nextRequest('blog');
        $this->assertRejected('POST', 'configurations/blog/settings', ['_end' => '1', 'particles' => ['check' => ['title' => '']]], 'Title');
    }

    /**
     * A required field without any value (posted, inherited or default) is missing.
     */
    public function testARequiredFieldWithoutAnyValueIsMissing(): void
    {
        $fields = self::FIELDS;
        unset($fields['title']['default']);
        $this->siteFile('theme/particles/check.yaml', Yaml::dump(['name' => 'Check', 'type' => 'particle', 'form' => ['fields' => $fields]], 10));
        $this->nextRequest();

        $this->assertRejected('POST', 'configurations/default/settings', ['_end' => '1', 'particles' => ['check' => ['count' => '3']]], "Please fill up required field 'Title'");
    }

    /**
     * Keys that are not in the blueprint are saved as before (the forms post keys of their own).
     */
    public function testUnknownKeysAreAccepted(): void
    {
        $json = $this->adminJson('POST', 'configurations/default/settings', ['_end' => '1', 'particles' => ['check' => self::VALID + ['legacy' => 'kept']]]);

        self::assertTrue($json['success']);
        self::assertSame('kept', Yaml::parseFile("{$this->config}/default/particles/check.yaml")['legacy']);
    }

    /**
     * Collection items are validated in their own form (Settings::validate()), and again when
     * the particle form posts them back as JSON (Settings::save()): a list posted by other
     * means cannot hold an item the item form rejects. Keys not in the blueprint are kept.
     */
    public function testSettingsCollectionItems(): void
    {
        $json = $this->adminJson('POST', 'configurations/default/settings/particles/check/items/0/validate', ['data' => ['name' => 'valid']]);
        self::assertTrue($json['success']);
        self::assertSame(['name' => 'valid'], $json['data']);

        $this->nextRequest();
        $this->assertRejected('POST', 'configurations/default/settings/particles/check/items/0/validate', ['data' => ['name' => 'Not Valid']], 'Item Name');

        $this->nextRequest();
        $items = [['name' => 'ok'], ['name' => 'Not Valid']];
        $this->assertRejected('POST', 'configurations/default/settings', ['_end' => '1', 'particles' => ['check' => self::VALID + ['items' => ['_json' => json_encode($items)]]]], 'Item Name', 'particle "Check"');
        self::assertFileDoesNotExist("{$this->config}/default/particles/check.yaml", 'Nothing is saved.');

        $this->nextRequest();
        $items = [['name' => 'ok'], ['name' => 'fine', 'legacy' => 'Kept As It Is']];
        $json = $this->adminJson('POST', 'configurations/default/settings', ['_end' => '1', 'particles' => ['check' => self::VALID + ['items' => ['_json' => json_encode($items)]]]]);
        self::assertTrue($json['success']);
        self::assertSame($items, Yaml::parseFile("{$this->config}/default/particles/check.yaml")['items']);
        unlink("{$this->config}/default/particles/check.yaml");

        $this->nextRequest();
        $this->assertRejected('POST', 'configurations/default/settings', ['_end' => '1', 'particles' => ['check' => self::VALID + ['items' => 'not a list']]], 'Items');
        self::assertFileDoesNotExist("{$this->config}/default/particles/check.yaml");
    }

    /**
     * The fields of the tabs of a collection item (as Article Tabs: a collection of tabs, each
     * with a collection of items in one tab and settings in another) are fields of the item:
     * validated in the form of the tab, in the form of the item of the tab, and when the
     * particle form posts the tabs back.
     */
    public function testCollectionsInsideTheTabsOfACollectionItem(): void
    {
        $this->siteFile('theme/particles/tabbed.yaml', Yaml::dump(['name' => 'Tabbed', 'type' => 'particle', 'form' => ['fields' => [
            'enabled' => ['type' => 'input.checkbox', 'label' => 'Enabled', 'default' => true],
            'tabs' => ['type' => 'collection.list', 'label' => 'Tabs', 'array' => true, 'value' => 'title', 'ajax' => true, 'fields' => [
                '.title' => ['type' => 'input.text', 'label' => 'Tab Title'],
                '_tabs' => ['type' => 'container.tabs', 'fields' => [
                    '_tab_items' => ['label' => 'Items', 'fields' => [
                        '.items' => ['type' => 'collection.list', 'label' => 'Tab Items', 'array' => true, 'value' => 'name', 'ajax' => true, 'fields' => [
                            '.name' => ['type' => 'input.text', 'label' => 'Item Name', 'pattern' => '[a-z]+'],
                        ]],
                    ]],
                    '_tab_options' => ['label' => 'Options', 'fields' => [
                        '.options.mode' => ['type' => 'select.select', 'label' => 'Tab Mode', 'options' => ['a' => 'A', 'b' => 'B']],
                        '.options.limit' => ['type' => 'input.text', 'label' => 'Tab Limit', 'pattern' => '\d+'],
                    ]],
                ]],
            ]],
        ]]], 10));
        $file = "{$this->config}/default/particles/tabbed.yaml";
        $tab = ['title' => 'One', 'items' => [['name' => 'ok']], 'options' => ['mode' => 'a', 'limit' => '3']];

        // The form of one tab.
        $this->nextRequest();
        $json = $this->adminJson('POST', 'configurations/default/settings/particles/tabbed/tabs/0/validate', ['data' => ['items' => ['_json' => json_encode($tab['items'])]] + $tab]);
        self::assertSame(['items' => $tab['items']] + $tab, $json['data']);
        foreach ([
            [['items' => [['name' => 'Not Valid']]], 'Item Name'],
            [['items' => 'not a list'], 'Tab Items'],
            [['options' => ['mode' => 'z', 'limit' => '3']], 'Tab Mode'],
            [['options' => ['mode' => 'a', 'limit' => 'many']], 'Tab Limit'],
        ] as [$invalid, $label]) {
            $this->nextRequest();
            $this->assertRejected('POST', 'configurations/default/settings/particles/tabbed/tabs/0/validate', ['data' => $invalid + $tab], $label, 'particle "Tabbed"');
        }

        // The form of one item of a tab.
        $this->nextRequest();
        $json = $this->adminJson('POST', 'configurations/default/settings/particles/tabbed/tabs/0/items/1/validate', ['data' => ['name' => 'valid']]);
        self::assertSame(['name' => 'valid'], $json['data']);
        $this->nextRequest();
        $this->assertRejected('POST', 'configurations/default/settings/particles/tabbed/tabs/0/items/1/validate', ['data' => ['name' => 'Not Valid']], 'Item Name');

        // The particle form posts the tabs back as JSON.
        foreach ([
            [['items' => [['name' => 'ok'], ['name' => 'Not Valid']]], 'Item Name'],
            [['items' => 'not a list'], 'Tab Items'],
            [['options' => ['mode' => 'z']], 'Tab Mode'],
        ] as [$invalid, $label]) {
            $this->nextRequest();
            $this->assertRejected('POST', 'configurations/default/settings', ['_end' => '1', 'particles' => ['tabbed' => ['tabs' => ['_json' => json_encode([$tab, $invalid + $tab])]]]], $label, 'particle "Tabbed"');
            self::assertFileDoesNotExist($file, 'Nothing is saved.');
        }

        $this->nextRequest();
        $json = $this->adminJson('POST', 'configurations/default/settings', ['_end' => '1', 'particles' => ['tabbed' => ['tabs' => ['_json' => json_encode([$tab, ['title' => 'Two'] + $tab])]]]]);
        self::assertTrue($json['success']);
        self::assertSame([$tab, ['title' => 'Two'] + $tab], Yaml::parseFile($file)['tabs']);
    }

    // Page settings (Page::save(), Page::validate(), Page::atomValidate()) --------------------

    public function testPageSaveAcceptsValidValues(): void
    {
        $json = $this->adminJson('POST', 'configurations/default/page', ['page' => ['check' => self::VALID]]);

        self::assertTrue($json['success']);
        self::assertSame('My Title', Yaml::parseFile("{$this->config}/default/page/check.yaml")['title']);
    }

    /**
     * @dataProvider invalidValues
     */
    public function testPageSaveRejectsInvalidValues(array $invalid, string $label): void
    {
        $this->assertRejected('POST', 'configurations/default/page', ['page' => ['check' => $invalid + self::VALID]], $label, 'page settings "Check"');
        self::assertFileDoesNotExist("{$this->config}/default/page/check.yaml", 'Nothing is saved.');
    }

    public function testPageCollectionItems(): void
    {
        $json = $this->adminJson('POST', 'configurations/default/page/check/items/0/validate', ['data' => ['name' => 'valid']]);
        self::assertSame(['name' => 'valid'], $json['data']);

        $this->nextRequest();
        $this->assertRejected('POST', 'configurations/default/page/check/items/0/validate', ['data' => ['name' => 'Not Valid']], 'Item Name');
    }

    /**
     * @dataProvider invalidValues
     */
    public function testAtomValidation(array $invalid, string $label): void
    {
        $json = $this->adminJson('POST', 'configurations/default/page/atoms/check/validate', ['id' => 'check-1', 'particles' => ['check' => self::VALID]]);
        self::assertSame('My Title', $json['item']['attributes']['title']);

        $this->nextRequest();
        $this->assertRejected('POST', 'configurations/default/page/atoms/check/validate', ['id' => 'check-1', 'particles' => ['check' => $invalid + self::VALID]], $label, 'atom "Check"');
    }

    // Styles (Styles::save()) ------------------------------------------------------------------

    /**
     * @dataProvider invalidValues
     */
    public function testStylesSave(array $invalid, string $label): void
    {
        $json = $this->adminJson('POST', 'configurations/default/styles', ['styles' => ['check' => self::VALID]]);
        self::assertTrue($json['success']);
        self::assertSame('My Title', Yaml::parseFile("{$this->config}/default/styles.yaml")['check']['title']);
        unlink("{$this->config}/default/styles.yaml");

        $this->nextRequest();
        $this->assertRejected('POST', 'configurations/default/styles', ['styles' => ['check' => $invalid + self::VALID]], $label, 'style "Check"');
        self::assertFileDoesNotExist("{$this->config}/default/styles.yaml", 'Nothing is saved.');

        $this->nextRequest();
        $this->assertRejected('POST', 'configurations/default/styles/blocks/check', $invalid + self::VALID, $label);
        self::assertFileDoesNotExist("{$this->config}/default/styles.yaml", 'Nothing is saved.');
    }

    // Layout (Layout::validate(): particle, section and block settings) ----------------------

    /**
     * @dataProvider invalidValues
     */
    public function testLayoutParticle(array $invalid, string $label): void
    {
        $json = $this->adminJson('POST', 'configurations/default/layout/particles/check/validate', ['particles' => ['check' => self::VALID], 'block' => ['id' => 'my-block']]);
        self::assertTrue($json['success']);
        self::assertSame('My Title', $json['data']['options']['title']);

        $this->nextRequest();
        $this->assertRejected('POST', 'configurations/default/layout/particles/check/validate', ['particles' => ['check' => $invalid + self::VALID]], $label, 'particle "Check"');
    }

    public function testLayoutBlockAndSection(): void
    {
        // A layout item overrides some fields: the others (and the required title) are the particle defaults.
        $json = $this->adminJson('POST', 'configurations/default/layout/particles/check/validate', ['particles' => ['check' => ['count' => '2']]]);
        self::assertTrue($json['success']);

        $this->nextRequest();
        $this->assertRejected('POST', 'configurations/default/layout/particles/check/validate', ['particles' => ['check' => self::VALID], 'block' => ['id' => "two\nlines"]], 'CSS ID', 'the block');

        $this->nextRequest();
        $json = $this->adminJson('POST', 'configurations/default/layout/particles/section/validate', ['particles' => ['section' => ['boxed' => '1']]]);
        self::assertTrue($json['success']);

        $this->nextRequest();
        $this->assertRejected('POST', 'configurations/default/layout/particles/section/validate', ['particles' => ['section' => ['boxed' => '7']]], 'Layout', 'section');
    }

    // Menu (Menu::validateParticle(), Menu::validate(), Menu::validateitem()) -----------------

    /**
     * @dataProvider invalidValues
     */
    public function testMenuParticle(array $invalid, string $label): void
    {
        $json = $this->adminJson('POST', 'menu/particle/check', ['particles' => ['check' => self::VALID]]);
        self::assertTrue($json['success']);
        self::assertSame('My Title', $json['item']['options']['particle']['title']);

        $this->nextRequest();
        $this->assertRejected('POST', 'menu/particle/check', ['particles' => ['check' => $invalid + self::VALID]], $label, 'particle "Check"');
    }

    public function testMenuSettingsAndItems(): void
    {
        $json = $this->adminJson('POST', 'menu/edit/mainmenu/validate', ['settings' => ['title' => 'Valid']]);
        self::assertSame(['title' => 'Valid'], $json['settings']);

        $this->nextRequest();
        $this->assertRejected('POST', 'menu/edit/mainmenu/validate', ['settings' => ['title' => "two\nlines"]], 'Title', 'the menu');

        // Menu items: "width" has a pattern, "target" options.
        $this->nextRequest();
        $json = $this->adminJson('POST', 'menu/edit/mainmenu/about/validate', ['title' => 'About', 'width' => '20rem', 'target' => '_blank']);
        self::assertTrue($json['success']);

        foreach ([['width' => 'wide', 'Dropdown Width'], ['target' => '_top', 'Link Target']] as $case) {
            $label = array_pop($case);
            $this->nextRequest();
            $this->assertRejected('POST', 'menu/edit/mainmenu/about/validate', ['title' => 'About'] + $case, $label, 'menu item "About"');
        }
    }

    // Positions (Positions::validateParticle()) ------------------------------------------------

    /**
     * @dataProvider invalidValues
     */
    public function testPositionModule(array $invalid, string $label): void
    {
        $json = $this->adminJson('POST', 'positions/header/edit/particle/check', ['_end' => '1', 'particles' => ['check' => self::VALID], 'chrome' => ['display_title' => '1']]);
        self::assertTrue($json['success']);
        self::assertSame('My Title', $json['item']['options']['attributes']['title']);

        $this->nextRequest();
        $this->assertRejected('POST', 'positions/header/edit/particle/check', ['_end' => '1', 'particles' => ['check' => $invalid + self::VALID]], $label, 'particle "Check"');
    }

    public function testPositionModuleChrome(): void
    {
        $this->assertRejected('POST', 'positions/header/edit/particle/check', ['_end' => '1', 'particles' => ['check' => self::VALID], 'chrome' => ['class' => ['not', 'text']]], 'CSS Classes', 'the module chrome');
    }

    // Particle picker (Json\Particle::validate()) ----------------------------------------------

    /**
     * @dataProvider invalidValues
     */
    public function testParticleModal(array $invalid, string $label): void
    {
        $json = $this->adminJson('POST', 'particle/check/validate', ['particles' => ['check' => self::VALID]]);
        self::assertTrue($json['success']);

        $this->nextRequest();
        $this->assertRejected('POST', 'particle/check/validate', ['particles' => ['check' => $invalid + self::VALID]], $label, 'particle "Check"');
    }

    // ---------------------------------------------------------------------------------------

    /**
     * The request fails with 400 and a message naming the field, as the other admin errors
     * (RuntimeException with the HTTP status as code; the router renders its message).
     *
     * @param array<string, mixed> $post
     */
    private function assertRejected(string $method, string $view, array $post, string $label, ?string $context = null): void
    {
        $e = $this->assertAdminError(400, $method, $view, $post, 'json', $label);
        self::assertInstanceOf(\RuntimeException::class, $e);
        self::assertStringStartsWith($context !== null ? "Invalid settings for {$context}: " : 'Invalid settings for ', $e->getMessage());
        self::assertStringNotContainsString('<br', $e->getMessage(), 'Plain text (the error page escapes it).');
    }
}
