<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller\Json;

use Genesis\Component\Layout\Layout;
use Genesis\Tests\Integration\Fields\Support\FormSubmission;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;

/**
 * The layout inheritance panels (Admin\Controller\Json\Layouts) driven through the admin router
 * ("layouts", "layouts/list", "layouts/particle"): the settings of a layout item of an outline,
 * the particle instances an outline can inherit from, and the particle preview. A real theme
 * (nectarion, read-only) gives the layout of the base outline.
 */
final class LayoutsTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->nextRequest('default', 'nectarion');
    }

    public function testTheSettingsOfAParticle(): void
    {
        $id = $this->firstId('logo');

        $json = $this->adminJson('POST', 'layouts', ['outline' => 'default', 'type' => 'particle', 'subtype' => 'logo', 'id' => $id]);

        self::assertTrue($json['success']);
        self::assertSame($id, $json['json']['id']);
        self::assertSame('logo', $json['json']['subtype']);
        self::assertArrayHasKey('enabled', $json['json']['attributes'], 'The particle defaults are merged into the attributes.');
        self::assertSame(['g-settings-particle', 'g-settings-block-attributes'], array_keys($json['html']));

        $particle = (new FormSubmission($json['html']['g-settings-particle']))->pairs();
        self::assertNotEmpty(array_filter(array_keys($particle), static fn ($name) => str_starts_with($name, 'particles[logo]')), 'The logo settings.');
        $block = (new FormSubmission($json['html']['g-settings-block-attributes']))->pairs();
        self::assertNotEmpty(array_filter(array_keys($block), static fn ($name) => str_starts_with($name, 'block[')), 'The block settings.');
    }

    public function testTheSettingsOfASection(): void
    {
        $id = $this->firstId('section');

        $json = $this->adminJson('POST', 'layouts', ['outline' => 'default', 'type' => 'section', 'id' => $id, 'inherit' => '1']);

        self::assertTrue($json['success']);
        self::assertSame('section', $json['json']['type']);
        self::assertStringContainsString('particles[section]', $json['html']['g-settings-particle']);
    }

    public function testTheParticleInstancesOfAnOutline(): void
    {
        $ids = $this->ids('logo');

        $json = $this->adminJson('POST', 'layouts/list', ['outline' => 'default', 'type' => 'particle', 'subtype' => 'logo', 'inherit' => '1', 'selected' => $ids[0]]);

        self::assertTrue($json['success']);
        self::assertSame($ids[0], $json['json']['id'], 'The first instance is selected.');
        self::assertArrayHasKey('g-inherit-particle', $json['html']);
        foreach ($ids as $id) {
            self::assertStringContainsString($id, $json['html']['g-inherit-particle'], "Instance {$id} is offered.");
        }

        // Without inheritance or clone mode no instances are listed.
        $this->nextRequest('default', 'nectarion');
        $json = $this->adminJson('POST', 'layouts/list', ['outline' => 'default', 'type' => 'particle', 'subtype' => 'logo']);
        self::assertStringNotContainsString($ids[0] . '"', $json['html']['g-inherit-particle']);
    }

    public function testTheParticlePreview(): void
    {
        $id = $this->firstId('copyright');

        $json = $this->adminJson('POST', 'layouts/particle', ['outline' => 'default', 'id' => $id]);

        self::assertTrue($json['success']);
        self::assertStringContainsString('g-particle-preview', $json['html']);
        self::assertStringContainsString('particles[copyright]', $json['html'], 'The particle settings.');
        self::assertStringContainsString('id="g-settings-block"', $json['html'], 'The block settings.');
    }

    public function testUnknownParticlesAreNotFound(): void
    {
        $this->assertAdminError(404, 'POST', 'layouts/particle', ['outline' => 'default', 'id' => 'missing-1'], 'json', 'Particle was not found');
    }

    /**
     * Regression: a request without an outline failed with "Layout needs to have a name"
     * (code 0), and an unknown outline was used as a configuration folder.
     */
    public function testMissingOrUnknownOutlinesAndItemsAreRejected(): void
    {
        foreach (['layouts', 'layouts/list', 'layouts/particle'] as $view) {
            $this->assertAdminError(400, 'POST', $view, ['type' => 'particle', 'subtype' => 'logo', 'id' => 'logo-1'], 'json', 'Outline');
            $this->nextRequest('default', 'nectarion');
            $this->assertAdminError(404, 'POST', $view, ['outline' => '../missing', 'type' => 'particle', 'subtype' => 'logo', 'id' => 'logo-1'], 'json', 'Outline not found');
            $this->nextRequest('default', 'nectarion');
        }
    }

    /**
     * A particle added in the layout manager and not saved yet: its settings are the defaults.
     */
    public function testAnUnsavedParticleHasTheDefaults(): void
    {
        $json = $this->adminJson('POST', 'layouts', ['outline' => 'default', 'type' => 'particle', 'subtype' => 'copyright', 'id' => 'copyright-unsaved']);

        self::assertTrue($json['success']);
        self::assertSame('copyright-unsaved', $json['json']['id']);
        self::assertArrayHasKey('enabled', $json['json']['attributes']);
        self::assertStringContainsString('particles[copyright]', $json['html']['g-settings-particle']);
    }

    private function firstId(string $typeOrSubtype): string
    {
        return $this->ids($typeOrSubtype)[0];
    }

    /**
     * @return list<string>
     */
    private function ids(string $typeOrSubtype): array
    {
        $layout = json_decode(Layout::instance('default')->prepareColumns()->toJson(), true);
        $ids = [];
        $walk = static function (array $items) use (&$walk, &$ids, $typeOrSubtype): void {
            foreach ($items as $item) {
                if (($item['type'] ?? null) === $typeOrSubtype || ($item['subtype'] ?? null) === $typeOrSubtype) {
                    $ids[] = $item['id'];
                }
                $walk($item['children'] ?? []);
            }
        };
        $walk($layout);
        self::assertNotEmpty($ids, "The layout has {$typeOrSubtype}.");

        return $ids;
    }
}
