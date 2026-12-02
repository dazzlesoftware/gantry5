<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller\Json;

use Genesis\Tests\Integration\Fields\Support\FormSubmission;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;

/**
 * The particle picker and particle modal used outside the layout manager (Joomla module and
 * WordPress widget editors, menu items) (Admin\Controller\Json\Particle), driven through the
 * admin router ("particle", "particle/module", "particle/<name>", "particle/<name>/validate").
 */
final class ParticleTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->nextRequest();
    }

    public function testThePickerListsParticlesByCategory(): void
    {
        $json = $this->adminJson('GET', 'particle');

        self::assertTrue($json['success']);
        $xpath = (new FormSubmission($json['html']))->xpath();
        foreach (['logo', 'copyright', 'menu', 'social'] as $particle) {
            self::assertSame(1, $xpath->query("//*[@data-lm-subtype='{$particle}']")->length, "Picker offers {$particle}.");
        }
        self::assertStringNotContainsString('data-lm-subtype="position"', $json['html'], 'No module positions.');
        self::assertStringNotContainsString('data-lm-subtype="analytics"', $json['html'], 'No atoms.');
    }

    /**
     * A particle blueprint without name, icon or type is a particle named after its file.
     */
    public function testParticlesWithoutDetailsAreOffered(): void
    {
        $this->siteFile('theme/blueprints/particles/bare.yaml', "form:\n  fields: {}\n");
        $this->nextRequest();

        $json = $this->adminJson('GET', 'particle');

        $node = (new FormSubmission($json['html']))->xpath()->query("//*[@data-lm-subtype='bare']")->item(0);
        self::assertInstanceOf(\DOMElement::class, $node);
        self::assertSame('particle', $node->getAttribute('data-lm-blocktype'));
        self::assertStringContainsString('bare', $node->textContent, 'Named after its file.');
    }

    public function testTheModulePicker(): void
    {
        $json = $this->adminJson('GET', 'particle/module');

        self::assertTrue($json['success']);
        self::assertNotSame('', trim($json['html']));
    }

    public function testTheParticleModalUsesThePostedItem(): void
    {
        $json = $this->adminJson('POST', 'particle/copyright', ['item' => json_encode(['title' => 'My <Copyright>', 'options' => ['particle' => ['owner' => 'Item Owner']]])]);

        self::assertTrue($json['success']);
        $pairs = (new FormSubmission($json['html']))->pairs();
        self::assertSame('Item Owner', $pairs['particles[copyright][owner]'] ?? null);
        self::assertStringContainsString('particle/copyright/validate', $json['html']);
        self::assertStringNotContainsString('My <Copyright>', $json['html'], 'The title is escaped.');
    }

    public function testTheParticleModalHasDefaultsForANewItem(): void
    {
        foreach ([[], ['item' => 'not json'], ['item' => json_encode('a string')]] as $post) {
            $json = $this->adminJson('POST', 'particle/copyright', $post);
            self::assertTrue($json['success']);
            self::assertStringContainsString('particles[copyright]', $json['html'], 'The copyright settings.');
            self::assertStringContainsString('Copyright', $json['html'], 'The particle name is the default title.');
            $this->nextRequest();
        }
    }

    public function testValidateReturnsTheItem(): void
    {
        $json = $this->adminJson('POST', 'particle/copyright/validate', [
            'title' => 'Footer Copyright',
            'particles' => ['copyright' => ['owner' => 'Me']],
            'block' => ['class' => 'my-block', 'variations' => ''],
        ]);

        self::assertTrue($json['success']);
        self::assertSame([
            'type' => 'particle',
            'particle' => 'copyright',
            'title' => 'Footer Copyright',
            'options' => ['particle' => ['owner' => 'Me', 'enabled' => 1], 'block' => ['class' => 'my-block']],
        ], $json['item']);

        $this->nextRequest();
        $json = $this->adminJson('POST', 'particle/copyright/validate');
        self::assertSame('Copyright', $json['item']['title'], 'The particle name is the default title.');
        self::assertArrayNotHasKey('block', $json['item']['options'], 'No block without block settings.');
    }

    public function testUnknownParticlesAndActionsAreRejected(): void
    {
        $this->assertAdminError(404, 'POST', 'particle/missing/validate', [], 'json', 'Settings not found');
        $this->nextRequest();
        $this->assertAdminError(405, 'POST', 'particle', [], 'json');
        $this->nextRequest();
        $this->assertAdminError(405, 'DELETE', 'particle/copyright', [], 'json');
        $this->nextRequest();
        $this->assertAdminError(404, 'GET', 'particle/copyright/validate', [], 'json');
    }
}
