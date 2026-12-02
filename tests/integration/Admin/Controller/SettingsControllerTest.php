<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller;

use Genesis\Admin\Events\SettingsEvent;
use Genesis\Tests\Integration\Fields\Support\FormSubmission;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;
use Symfony\Component\Yaml\Yaml;

/**
 * The particle defaults (Admin\Controller\Html\Configurations\Settings) driven through the admin
 * router ("configurations/<outline>/settings/..."): the settings page, one particle, collection
 * item modals and their validation, saving all particles or one particle, resetting one.
 * tests/integration/Fields/FieldPersistenceTest covers the form round trip of the saved values.
 */
final class SettingsControllerTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    private string $config;

    protected function setUp(): void
    {
        parent::setUp();
        $this->config = $this->site . '/theme/config';
        $this->nextRequest();
    }

    public function testTheSettingsPageListsTheParticles(): void
    {
        $this->siteFile('theme/config/default/particles/copyright.yaml', Yaml::dump(['owner' => 'Saved Owner']));
        $this->nextRequest();

        $html = $this->adminRequest('GET', 'configurations/default/settings')->getContent();
        $pairs = (new FormSubmission($html))->pairs();

        self::assertSame('Saved Owner', $pairs['particles[copyright][owner]'] ?? null);
        self::assertArrayHasKey('particles[logo][enabled]', $pairs, 'Every particle can be disabled.');
        self::assertArrayNotHasKey('particles[analytics][enabled]', $pairs, 'Atoms are not listed.');
    }

    public function testOneParticle(): void
    {
        $html = $this->adminRequest('GET', 'configurations/default/settings/particles/copyright')->getContent();
        $pairs = (new FormSubmission($html))->pairs();

        self::assertArrayHasKey('particle[owner]', $pairs, 'One particle is edited in the "particle" scope.');

        // Regression: an unknown particle showed an empty settings page.
        $this->nextRequest();
        $this->assertAdminError(404, 'GET', 'configurations/default/settings/particles/missing', [], 'html', 'Settings not found');
    }

    public function testAnOutlineShowsInheritedValuesWithOverrideToggles(): void
    {
        $this->siteFile('theme/config/default/particles/copyright.yaml', Yaml::dump(['owner' => 'Base Owner']));
        $this->siteFile('theme/config/blog/index.yaml', "name: blog\n");
        $this->nextRequest();

        $html = $this->adminRequest('GET', 'configurations/blog/settings/particles/copyright')->getContent();
        $form = new FormSubmission($html);

        // Regression: the inherited values were read at the wrong place and not shown.
        self::assertStringContainsString('Base Owner', $html);
        self::assertArrayNotHasKey('particle[owner]', $form->pairs(), 'Inherited values are not posted.');
        self::assertGreaterThan(0, $form->xpath()->query("//input[@type='checkbox'][contains(@id, 'particle.owner')]")->length, 'An override toggle.');
    }

    public function testSaveWritesOneFilePerParticleAndFiresTheEvent(): void
    {
        $events = [];
        $this->genesis['events']->addListener('admin.settings.save', static function (SettingsEvent $event) use (&$events) {
            $events[] = $event->data;
        });

        $response = $this->adminRequest('POST', 'configurations/default/settings', [
            'particles' => ['copyright' => ['owner' => 'New Owner', 'enabled' => '1'], 'logo' => ['enabled' => '0']],
            '_end' => '1',
        ]);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('New Owner', $response->getContent(), 'The settings page is shown again.');
        self::assertSame([['copyright' => ['owner' => 'New Owner', 'enabled' => '1'], 'logo' => ['enabled' => '0']]], $events);
        self::assertSame('New Owner', Yaml::parseFile("{$this->config}/default/particles/copyright.yaml")['owner']);
        self::assertSame(['enabled' => '0'], Yaml::parseFile("{$this->config}/default/particles/logo.yaml"));
    }

    public function testSaveOneParticle(): void
    {
        $file = $this->siteFile('theme/config/default/particles/logo.yaml', Yaml::dump(['enabled' => '0']));
        $this->nextRequest();

        $response = $this->adminRequest('POST', 'configurations/default/settings/particles/copyright', ['particle' => ['owner' => 'Only Me'], '_end' => '1']);

        self::assertStringContainsString('Only Me', $response->getContent(), 'The particle page is shown again.');
        self::assertSame(['owner' => 'Only Me'], Yaml::parseFile("{$this->config}/default/particles/copyright.yaml"));
        self::assertFileExists($file, 'Other particles are kept.');
    }

    public function testIncompleteDataIsRejected(): void
    {
        $e = $this->assertAdminError(400, 'POST', 'configurations/default/settings', ['particles' => ['copyright' => ['owner' => 'X']]]);

        self::assertInstanceOf(\OverflowException::class, $e);
        self::assertStringContainsString('max_input_vars', $e->getMessage());
        self::assertDirectoryDoesNotExist("{$this->config}/default/particles");
    }

    /**
     * Regression: particle names come from the posted keys, and "../name" saved or deleted
     * YAML files outside the outline's particle folder.
     */
    public function testParticleNamesCannotLeaveTheParticleFolder(): void
    {
        $outside = $this->siteFile('theme/config/default/evil.yaml', "keep: me
");
        $this->nextRequest();
        foreach (['../evil', '../../evil', 'sub/evil', '..\evil'] as $name) {
            foreach ([['x' => 'y'], ''] as $value) {
                $this->assertAdminError(400, 'POST', 'configurations/default/settings', ['particles' => [$name => $value], '_end' => '1'], 'html', 'Invalid particle name');
                $this->nextRequest();
            }
        }
        $this->assertAdminError(400, 'POST', 'configurations/default/page', ['page' => ['../evil' => '']], 'html', 'Invalid page settings name');

        self::assertSame("keep: me
", file_get_contents($outside), 'Nothing was deleted.');
        unlink($outside);

        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->site, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (str_contains($file->getFilename(), 'evil')) {
                $files[] = $file->getPathname();
            }
        }
        self::assertSame([], $files, 'Nothing was written.');
    }

    public function testResetShowsTheDefaults(): void
    {
        $this->siteFile('theme/config/default/particles/copyright.yaml', Yaml::dump(['owner' => 'Saved Owner']));
        $this->nextRequest();

        // DELETE "particles/<id>" (the outline pages have no DELETE route in the router, the admin does not use it).
        $controller = new \Genesis\Admin\Controller\Html\Configurations\Settings($this->genesis);
        unset($this->genesis['request']);
        $this->genesis['request'] = new \Genesis\Tests\Integration\Support\AdminRequest('DELETE');
        $this->genesis['configuration'] = 'default';
        $html = $controller->execute('DELETE', ['particles', 'copyright'], ['outline' => 'default', 'ajax' => false, 'location' => 'configurations/settings'])->getContent();

        self::assertStringNotContainsString('Saved Owner', $html, 'The form shows the defaults.');
        self::assertFileExists("{$this->config}/default/particles/copyright.yaml", 'Nothing is saved before the form is.');
    }

    public function testCollectionItemModalAndValidation(): void
    {
        $this->siteFile('theme/config/default/particles/social.yaml', Yaml::dump(['items' => [['icon' => 'fa fa-x', 'text' => 'Saved Network', 'link' => 'https://example.com', 'name' => 'Saved']]], 10));
        $this->nextRequest();

        $html = $this->adminRequest('POST', 'configurations/default/settings/particles/social/items/0')->getContent();
        self::assertStringContainsString('Saved Network', $html);

        $this->nextRequest();
        $json = $this->adminJson('POST', 'configurations/default/settings/particles/social/items/0/validate', ['data' => ['text' => 'Valid', 'name' => 'V']]);
        self::assertTrue($json['success']);
        self::assertSame(['text' => 'Valid', 'name' => 'V'], $json['data']);

        $this->nextRequest();
        $this->assertAdminError(405, 'POST', 'configurations/default/settings/particles/social/items/0/validate', ['data' => []]);
        $this->nextRequest();
        $this->assertAdminError(404, 'POST', 'configurations/default/settings/particles/social/missing');
    }

    /**
     * The particle defaults page of an outline other than the base outline.
     */
    public function testTheSettingsPageOfAnOutline(): void
    {
        $this->siteFile('theme/config/default/particles/copyright.yaml', Yaml::dump(['owner' => 'Base Owner']));
        $this->siteFile('theme/config/blog/index.yaml', "name: blog
");
        $this->nextRequest();

        $html = $this->adminRequest('GET', 'configurations/blog/settings')->getContent();

        // The particle defaults of an outline are hidden (advanced usage): the page links to the base outline.
        self::assertStringContainsString('view=configurations/default/settings&', $html);
        self::assertArrayNotHasKey('particles[copyright][owner]', (new FormSubmission($html))->pairs());
    }

    public function testCollectionModals(): void
    {
        $this->siteFile('theme/particles/linklist.yaml', Yaml::dump(['name' => 'Link List', 'type' => 'particle', 'form' => ['fields' => [
            'enabled' => ['type' => 'input.checkbox', 'label' => 'Enabled', 'default' => true],
            'links' => ['type' => 'collection.list', 'array' => true, 'label' => 'Links', 'value' => 'name', 'key' => 'name', 'ajax' => true, 'fields' => [
                '.name' => ['type' => 'input.text', 'label' => 'Link Name'],
            ]],
            'group.items' => ['type' => 'collection.list', 'array' => true, 'label' => 'Grouped Items', 'value' => 'name', 'ajax' => true, 'fields' => [
                '.name' => ['type' => 'input.text', 'label' => 'Grouped Name'],
            ]],
        ]]], 10));
        $this->siteFile('theme/config/default/particles/linklist.yaml', Yaml::dump(['links' => [['name' => 'Saved Link']], 'group' => ['items' => [['name' => 'Saved Grouped']]]], 10));
        $this->nextRequest();

        // One item of a collection with a key: its title (the "name" field) is editable.
        $html = $this->adminRequest('POST', 'configurations/default/settings/particles/linklist/links/0')->getContent();
        self::assertStringContainsString('data-title-editable="Saved Link"', $html);
        self::assertStringContainsString('configurations/default/settings/particles/linklist/links/0/validate', $html);

        // A field with a dotted name: back to its parent.
        $this->nextRequest();
        $html = $this->adminRequest('POST', 'configurations/default/settings/particles/linklist/group/items/0')->getContent();
        self::assertStringContainsString('Saved Grouped', $html);

        // The whole collection; the platform routers may pass the trailing slash of the URL.
        $this->nextRequest();
        unset($this->genesis['request']);
        $this->genesis['request'] = new \Genesis\Tests\Integration\Support\AdminRequest('POST');
        $controller = new \Genesis\Admin\Controller\Html\Configurations\Settings($this->genesis);
        $controller->setParams(['outline' => 'default', 'ajax' => false, 'location' => 'configurations/settings']);
        $html = (string) $controller->formfield('linklist', 'links', '');
        self::assertStringContainsString('view=configurations/default/settings/particles/linklist/links/validate&amp;', $html);
        self::assertStringContainsString('data-collection-key="data[0][name]"', $html, 'The saved item.');
    }

    public function testSavingAnEmptyParticleRemovesItsFile(): void
    {
        $file = $this->siteFile('theme/config/default/particles/copyright.yaml', Yaml::dump(['owner' => 'Saved Owner']));
        $this->nextRequest();

        // A particle without values (all inherited) has no file.
        $this->adminRequest('POST', 'configurations/default/settings', ['particles' => ['copyright' => '', 'logo' => ''], '_end' => '1']);

        self::assertFileDoesNotExist($file);
        self::assertFileDoesNotExist("{$this->config}/default/particles/logo.yaml");
    }

    public function testListAndRootActionsAreForbidden(): void
    {
        $this->assertAdminError(403, 'POST', 'configurations/default/settings/particles', ['_end' => '1']);
        $this->nextRequest();
        $this->assertAdminError(404, 'GET', 'configurations/default/settings/particles');
    }
}
