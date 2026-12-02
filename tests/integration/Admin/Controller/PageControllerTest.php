<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller;

use Genesis\Admin\Events\PageEvent;
use Genesis\Tests\Integration\Fields\Support\FormSubmission;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;
use Symfony\Component\Yaml\Yaml;

/**
 * The page settings (Admin\Controller\Html\Configurations\Page) driven through the admin router
 * ("configurations/<outline>/page/..."): the settings page, saving the page settings of an
 * outline (one file per blueprint, atoms with ids), collection item modals and their
 * validation, and the atom modal and validation.
 */
final class PageControllerTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    private string $config;

    protected function setUp(): void
    {
        parent::setUp();
        $this->config = $this->site . '/theme/config';
        $this->siteFile('theme/config/default/layout.yaml', Yaml::dump(['version' => 3, 'preset' => ['name' => 'test'], 'layout' => ['/header/' => []]], 10));
        $this->nextRequest();
    }

    public function testTheSettingsPageShowsThePageBlueprintsAndAtoms(): void
    {
        $this->siteFile('theme/config/default/page/body.yaml', Yaml::dump(['attribs' => ['class' => 'saved-body-class']]));
        $this->nextRequest();

        $html = $this->adminRequest('GET', 'configurations/default/page')->getContent();
        $form = new FormSubmission($html);
        $pairs = $form->pairs();

        self::assertSame('saved-body-class', $pairs['page[body][attribs][class]'] ?? null, 'Saved values are shown.');
        self::assertArrayHasKey('page[head][head_bottom]', $pairs);
        self::assertArrayHasKey('page[assets][favicon]', $pairs);
        // Atoms picker: the engine atoms.
        foreach (['analytics', 'assets', 'frameworks'] as $atom) {
            self::assertGreaterThan(0, $form->xpath()->query("//*[@data-atom-picked or @data-atom-type or @data-lm-subtype][@data-atom-type='{$atom}' or @data-lm-subtype='{$atom}']")->length, "Atom {$atom} is offered.");
        }
    }

    public function testAnOutlineShowsInheritedValuesWithOverrideToggles(): void
    {
        $this->siteFile('theme/config/default/page/body.yaml', Yaml::dump(['attribs' => ['class' => 'base-class']]));
        $this->siteFile('theme/config/blog/index.yaml', "name: blog\n");
        $this->siteFile('theme/config/blog/layout.yaml', Yaml::dump(['version' => 3, 'preset' => ['name' => 'test'], 'layout' => ['/header/' => []]], 10));
        $this->nextRequest();

        $html = $this->adminRequest('GET', 'configurations/blog/page')->getContent();
        $form = new FormSubmission($html);

        self::assertArrayNotHasKey('page[body][attribs][class]', $form->pairs(), 'Inherited values are not posted.');
        self::assertStringContainsString('base-class', $html, 'The inherited value is shown.');
        self::assertGreaterThan(0, $form->xpath()->query("//input[@type='checkbox'][contains(@id, 'page.body.attribs.class')]")->length, 'An override toggle.');
    }

    public function testSaveWritesOneFilePerBlueprintAndFiresTheEvent(): void
    {
        $events = [];
        $this->genesis['events']->addListener('admin.page.save', static function (PageEvent $event) use (&$events) {
            $events[] = $event->data;
        });

        $response = $this->adminRequest('POST', 'configurations/default/page', ['page' => [
            'body' => ['attribs' => ['class' => 'my-body', 'id' => 'top'], 'body_top' => '<b>Top</b>'],
            'head' => ['meta' => [['key' => 'og:title', 'value' => 'Site']], 'head_bottom' => '<meta name="x">', 'atoms' => [['type' => 'analytics', 'title' => 'Google Analytics', 'attributes' => ['enabled' => '1', 'ua' => ['code' => 'UA-1']]]]],
        ]]);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('my-body', $response->getContent(), 'The settings page is shown again.');
        self::assertCount(1, $events);
        self::assertSame(['body', 'head'], array_keys($events[0]));

        $body = Yaml::parseFile("{$this->config}/default/page/body.yaml");
        self::assertSame(['class' => 'my-body', 'id' => 'top'], $body['attribs']);
        self::assertSame('<b>Top</b>', $body['body_top']);

        $head = Yaml::parseFile("{$this->config}/default/page/head.yaml");
        self::assertSame('<meta name="x">', $head['head_bottom']);
        self::assertSame('analytics', $head['atoms'][0]['type']);
        self::assertMatchesRegularExpression('/^analytics-\d+$/', $head['atoms'][0]['id'], 'New atoms get an id.');
        self::assertSame('UA-1', $head['atoms'][0]['attributes']['ua']['code']);

        // The next request uses the saved settings.
        $this->nextRequest();
        self::assertSame('my-body', $this->genesis['config']->get('page.body.attribs.class'));
    }

    public function testSavingNothingForABlueprintRemovesItsFile(): void
    {
        $file = $this->siteFile('theme/config/default/page/body.yaml', Yaml::dump(['attribs' => ['class' => 'gone']]));
        $this->nextRequest();

        $this->adminRequest('POST', 'configurations/default/page', ['page' => ['body' => '']]);

        self::assertFileDoesNotExist($file);
    }

    /**
     * Regression: saving one blueprint ("configurations/<outline>/page/<id>") saved and then
     * failed with "Invalid Action" (405): the page has no display action for one blueprint.
     */
    public function testSavingOneBlueprintShowsTheSettingsPage(): void
    {
        $response = $this->adminRequest('POST', 'configurations/default/page/body', ['attribs' => ['class' => 'only-body']]);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('only-body', $response->getContent());
        self::assertSame(['attribs' => ['class' => 'only-body']], Yaml::parseFile("{$this->config}/default/page/body.yaml"));
    }

    public function testCollectionItemModal(): void
    {
        $this->siteFile('theme/config/default/page/assets.yaml', Yaml::dump(['css' => [['name' => 'Saved Sheet', 'location' => 'genesis-assets://css/x.css']]], 10));
        $this->nextRequest();

        $html = $this->adminRequest('POST', 'configurations/default/page/assets/css/0')->getContent();
        self::assertStringContainsString('Saved Sheet', $html, 'The saved item is edited.');
        self::assertStringContainsString('configurations/default/page/assets/css/0', str_replace('.', '/', $html));

        // Posted data replaces the saved data.
        $this->nextRequest();
        $html = $this->adminRequest('POST', 'configurations/default/page/assets/css/0', ['data' => json_encode(['name' => 'Posted <Sheet>'])])->getContent();
        self::assertStringContainsString('Posted &lt;Sheet&gt;', $html);

        $this->nextRequest();
        $this->assertAdminError(404, 'POST', 'configurations/default/page/assets/missing');
    }

    /**
     * Regression: validating a collection item read the blueprint of the particle with the
     * name of the page blueprint, so only "assets" (also a particle) worked.
     */
    public function testCollectionItemValidation(): void
    {
        $this->siteFile('theme/blueprints/page/sitelinks.yaml', Yaml::dump(['name' => 'Site Links', 'type' => 'global', 'form' => ['fields' => [
            'links' => ['type' => 'collection.list', 'array' => true, 'label' => 'Links', 'value' => 'name', 'ajax' => true, 'fields' => ['.name' => ['type' => 'input.text']]],
        ]]], 10));
        $this->nextRequest();

        foreach (['assets/css/0', 'sitelinks/links/0'] as $path) {
            $json = $this->adminJson('POST', "configurations/default/page/{$path}/validate", ['data' => ['name' => 'Valid']]);
            self::assertTrue($json['success'], $path);
            self::assertSame(['name' => 'Valid'], $json['data'], $path);
            $this->nextRequest();
        }

        $this->assertAdminError(405, 'POST', 'configurations/default/page/assets/css/0/validate', ['data' => ['name' => 'Valid']], 'html');
    }

    public function testAtomModal(): void
    {
        $json = $this->adminJson('POST', 'configurations/default/page/atoms/analytics', ['data' => json_encode(['id' => 'analytics-1', 'title' => 'My <Analytics>', 'attributes' => ['ua' => ['code' => 'UA-9']]])]);

        self::assertTrue($json['success']);
        $form = new FormSubmission($json['html']);
        self::assertSame('UA-9', $form->pairs()['particles[analytics][ua][code]'] ?? null);
        self::assertStringContainsString('configurations/default/page/atoms/analytics/validate', $json['html']);
        self::assertStringNotContainsString('My <Analytics>', $json['html']);
    }

    public function testAtomValidation(): void
    {
        $json = $this->adminJson('POST', 'configurations/default/page/atoms/analytics/validate', [
            'id' => 'analytics-1',
            'particles' => ['analytics' => ['ua' => ['code' => 'UA-9']]],
            'block' => ['class' => ''],
            'inherit' => ['outline' => 'default', 'include' => 'attributes', 'mode' => 'inherit'],
        ]);

        self::assertTrue($json['success']);
        self::assertSame('analytics-1', $json['item']['id']);
        self::assertSame('analytics', $json['item']['type']);
        self::assertSame('Google Analytics', $json['item']['title'], 'The atom name is the default title.');
        self::assertSame(['ua' => ['code' => 'UA-9'], 'enabled' => 1], $json['item']['attributes']);
        self::assertSame(['outline' => 'default', 'include' => ['attributes']], $json['item']['inherit']);

        // Clone mode: no inheritance.
        $this->nextRequest();
        $json = $this->adminJson('POST', 'configurations/default/page/atoms/analytics/validate', ['title' => 'Mine', 'inherit' => ['outline' => 'default', 'include' => 'attributes', 'mode' => 'clone']]);
        self::assertSame('Mine', $json['item']['title']);
        self::assertArrayNotHasKey('inherit', $json['item']);
    }

    /**
     * Old layouts kept the atoms in an "atoms" section of the layout: the page settings show them
     * and saving the head settings moves them out of the layout.
     */
    public function testAtomsOfOldLayoutsAreMovedToThePageSettings(): void
    {
        $this->siteFile('theme/config/default/layout.yaml', Yaml::dump([
            'version' => 3,
            'preset' => ['name' => 'test'],
            'layout' => ['/header/' => [], '/atoms/' => [['analytics-4321']]],
            'structure' => ['atoms' => ['type' => 'atoms']],
            'content' => ['analytics-4321' => ['title' => 'Old Analytics', 'attributes' => ['ua' => ['code' => 'UA-OLD']]]],
        ], 10));
        $this->nextRequest();

        $html = $this->adminRequest('GET', 'configurations/default/page')->getContent();
        self::assertStringContainsString('UA-OLD', $html, 'The atoms of the layout are shown.');

        $this->nextRequest();
        $this->adminRequest('POST', 'configurations/default/page', ['page' => ['head' => ['atoms' => [['type' => 'analytics', 'title' => 'Old Analytics', 'attributes' => ['enabled' => '1', 'ua' => ['code' => 'UA-OLD']]]]]]]);

        $layout = Yaml::parseFile("{$this->config}/default/layout.yaml");
        self::assertArrayNotHasKey('/atoms/', $layout['layout'], 'The atoms were moved out of the layout.');
        $head = Yaml::parseFile("{$this->config}/default/page/head.yaml");
        self::assertSame('UA-OLD', $head['atoms'][0]['attributes']['ua']['code']);
    }

    public function testCollectionModalsOfThePageSettings(): void
    {
        $this->siteFile('theme/blueprints/page/sitelinks.yaml', Yaml::dump(['name' => 'Site Links', 'type' => 'global', 'form' => ['fields' => [
            'links' => ['type' => 'collection.list', 'array' => true, 'label' => 'Links', 'value' => 'name', 'key' => 'name', 'ajax' => true, 'fields' => ['.name' => ['type' => 'input.text']]],
            'group.items' => ['type' => 'collection.list', 'array' => true, 'label' => 'Grouped', 'value' => 'name', 'ajax' => true, 'fields' => ['.name' => ['type' => 'input.text']]],
        ]]], 10));
        $this->siteFile('theme/config/default/page/sitelinks.yaml', Yaml::dump(['links' => [['name' => 'Saved Link']], 'group' => ['items' => [['name' => 'Saved Grouped']]]], 10));
        $this->nextRequest();

        // An item of a collection with a key.
        $html = $this->adminRequest('POST', 'configurations/default/page/sitelinks/links/0')->getContent();
        self::assertStringContainsString('data-title-editable="Saved Link"', $html);

        // A field with a dotted name.
        $this->nextRequest();
        $html = $this->adminRequest('POST', 'configurations/default/page/sitelinks/group/items/0')->getContent();
        self::assertStringContainsString('data-title-editable="Saved Grouped"', $html);

        // The whole collection, with the trailing slash of the URL.
        $this->nextRequest();
        unset($this->genesis['request']);
        $this->genesis['request'] = new \Genesis\Tests\Integration\Support\AdminRequest('POST');
        $controller = new \Genesis\Admin\Controller\Html\Configurations\Page($this->genesis);
        $controller->setParams(['outline' => 'default', 'ajax' => false, 'location' => 'configurations/page']);
        $html = (string) $controller->formfield('sitelinks', 'links', '');
        self::assertStringContainsString('view=configurations/default/page/sitelinks/links/validate&amp;', $html);
        self::assertStringContainsString('data-collection-key="data[0][name]"', $html, 'The saved item.');
    }

    public function testTheAtomModalReadsThePostedFields(): void
    {
        // Without the JSON "data" field: the posted fields are the atom.
        $json = $this->adminJson('POST', 'configurations/default/page/atoms/analytics', ['id' => 'analytics-2', 'title' => 'Posted <Analytics>', 'attributes' => ['ua' => ['code' => 'UA-POSTED']]]);

        self::assertTrue($json['success']);
        self::assertSame('UA-POSTED', (new FormSubmission($json['html']))->pairs()['particles[analytics][ua][code]'] ?? null);
        self::assertStringNotContainsString('Posted <Analytics>', $json['html']);
    }

    public function testThePageSettingsCannotBeDeleted(): void
    {
        // The outline pages accept no DELETE requests (Configurations has no DELETE route).
        $this->assertAdminError(405, 'DELETE', 'configurations/default/page');
        self::assertDirectoryExists($this->config . '/default');
    }
}
