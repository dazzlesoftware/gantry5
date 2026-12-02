<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller;

use Genesis\Tests\Integration\Fields\Support\FormSubmission;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;
use Symfony\Component\Yaml\Yaml;

/**
 * The icon font settings the administration itself reads (page.lucide.enable, page.tabler.enable,
 * page.fontawesome.version: partials/base.html.twig, layout.html.twig and the icon picker) have a
 * form in the page settings (engines/common/genesis-core/blueprints/page/lucide.yaml, tabler.yaml,
 * fontawesome.yaml): the form shows them with the defaults the administration uses when they are
 * not set, saves them, rejects values the form does not offer, and the administration follows
 * the saved values.
 */
final class PageIconSettingsTest extends IntegrationTestCase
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

    public function testTheFormShowsTheIconSettingsWithTheDefaultsTheAdministrationUses(): void
    {
        $html = $this->adminRequest('GET', 'configurations/default/page')->getContent();
        $pairs = (new FormSubmission($html))->pairs();

        // Not set anywhere: the administration loads Lucide, Tabler and Font Awesome 7 (CSS).
        self::assertSame('1', $pairs['page[lucide][enable]'] ?? null, 'Lucide is enabled by default.');
        self::assertSame('1', $pairs['page[tabler][enable]'] ?? null, 'Tabler is enabled by default.');
        self::assertSame('1', $pairs['page[fontawesome][enable]'] ?? null);
        self::assertSame('fa7css', $pairs['page[fontawesome][version]'] ?? null, 'Font Awesome 7 (CSS) by default.');

        foreach (['Lucide Settings', 'Tabler Icons Settings', 'Font Awesome Settings'] as $card) {
            self::assertStringContainsString($card, $html);
        }
        // Every version the administration can load is offered.
        $options = [];
        foreach ((new FormSubmission($html))->xpath()->query("//select[@name='page[fontawesome][version]']/option/@value") as $value) {
            $options[] = $value->nodeValue;
        }
        self::assertSame(['fa5css', 'fa5js', 'fa6css', 'fa6js', 'fa7css', 'fa7js'], $options);
    }

    public function testSavedValuesAreShownAndUsedByTheAdministration(): void
    {
        $html = $this->adminRequest('GET', 'configurations/default/page')->getContent();
        $post = (new FormSubmission($html))->posted();
        $post['page']['lucide']['enable'] = '0';
        $post['page']['fontawesome']['version'] = 'fa5css';
        // Only the icon settings: the other blueprints are saved as posted by the form.
        $post = ['page' => array_intersect_key($post['page'], ['lucide' => 1, 'tabler' => 1, 'fontawesome' => 1])];

        $this->nextRequest();
        $response = $this->adminRequest('POST', 'configurations/default/page', $post);
        self::assertSame(200, $response->getStatusCode());

        self::assertSame(0, (int) Yaml::parseFile("{$this->config}/default/page/lucide.yaml")['enable']);
        self::assertSame(1, (int) Yaml::parseFile("{$this->config}/default/page/tabler.yaml")['enable']);
        self::assertSame('fa5css', Yaml::parseFile("{$this->config}/default/page/fontawesome.yaml")['version']);

        $this->nextRequest();
        $html = $this->adminRequest('GET', 'configurations/default/page')->getContent();
        $pairs = (new FormSubmission($html))->pairs();
        self::assertSame('0', $pairs['page[lucide][enable]'] ?? null, 'The saved value is shown.');
        self::assertSame('fa5css', $pairs['page[fontawesome][version]'] ?? null);

        // The administration chrome follows the saved settings.
        self::assertStringNotContainsString('lucide-icons.css', $html, 'Lucide is not loaded.');
        self::assertStringContainsString('tabler-icons.css', $html);
        self::assertStringContainsString('font-awesome5-all.min.css', $html);
        self::assertStringNotContainsString('font-awesome7-all.min.css', $html);
    }

    public function testAVersionTheFormDoesNotOfferIsRejected(): void
    {
        $this->assertAdminError(400, 'POST', 'configurations/default/page', ['page' => ['fontawesome' => ['version' => 'fa9']]], 'html', 'Version');
        self::assertFileDoesNotExist("{$this->config}/default/page/fontawesome.yaml", 'Nothing is saved.');
    }
}
