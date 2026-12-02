<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller;

use Genesis\Component\Response\HtmlResponse;
use Genesis\Component\Response\RedirectResponse;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;
use Symfony\Component\Yaml\Yaml;

/**
 * The outlines page (Admin\Controller\Html\Configurations) driven through the admin router:
 * listing, create, duplicate, rename and delete outlines, the deletion confirmation, and
 * forwarding "configurations/<outline>/<page>" to the outline's page controllers. A real
 * theme (nectarion, read-only) gives the layout presets; outlines go to the temporary site.
 */
final class ConfigurationsControllerTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    private string $config;

    protected function setUp(): void
    {
        parent::setUp();
        $this->config = $this->site . '/theme/config';
        $this->nextRequest('default', 'nectarion');
    }

    public function testTheOutlinesPageListsTheOutlines(): void
    {
        $this->adminJson('POST', 'configurations/create/new', ['title' => 'Blog', 'preset' => 'home']);
        $this->nextRequest('default', 'nectarion');
        $this->adminJson('POST', 'configurations/create/new', ['title' => 'My Outline', 'preset' => 'home']);
        $this->nextRequest('default', 'nectarion');

        $response = $this->adminRequest('GET', 'configurations');

        self::assertInstanceOf(HtmlResponse::class, $response);
        self::assertSame(200, $response->getStatusCode());
        $xpath = $this->xpath($response->getContent());
        foreach (['blog', 'my_outline'] as $outline) {
            self::assertGreaterThan(0, $xpath->query("//*[@data-g-outline-id='{$outline}' or @id='outline-{$outline}']")->length, "Outline {$outline} is listed.");
        }
    }

    public function testCreateFormListsThePresets(): void
    {
        $json = $this->adminJson('POST', 'configurations/create');

        self::assertTrue($json['success']);
        $xpath = $this->xpath($json['html']);
        self::assertGreaterThan(0, $xpath->query("//select[@name='preset']/option | //*[@name='preset']")->length, 'The form has a preset choice.');
        self::assertStringContainsString('home', $json['html'], 'The theme presets are offered.');
    }

    public function testCreateSavesANewOutlineFromAPreset(): void
    {
        $json = $this->adminJson('POST', 'configurations/create/new', ['title' => 'Landing <Page>', 'preset' => 'home']);

        self::assertTrue($json['success']);
        self::assertSame('Outline created.', $json['html']);
        self::assertSame('outline-landing__page_', $json['id']);
        $id = 'landing__page_';

        $index = Yaml::parseFile("{$this->config}/{$id}/index.yaml");
        self::assertSame('home', $index['preset']['name']);
        self::assertFileExists("{$this->config}/{$id}/layout.yaml");

        // The returned list item is escaped HTML (the title came from the administrator).
        self::assertStringNotContainsString('<Page>', $json['outline']);
        self::assertStringContainsString('Landing', $json['outline']);
    }

    public function testCreateWithoutAPresetUsesTheDefaultPreset(): void
    {
        $json = $this->adminJson('POST', 'configurations/create/new', ['title' => 'Plain', 'preset' => ['invalid']]);

        self::assertTrue($json['success']);
        self::assertSame('outline-plain', $json['id']);
        self::assertFileExists("{$this->config}/plain/layout.yaml");
    }

    public function testCreateFromAnOutlineDuplicatesIt(): void
    {
        $this->adminJson('POST', 'configurations/create/new', ['title' => 'Source', 'preset' => 'home']);
        $this->siteFile('theme/config/source/particles/copyright.yaml', "owner: Source Owner\n");
        $this->siteFile('theme/config/source/assignments.yaml', "page:\n  - home: true\n");

        $this->nextRequest('default', 'nectarion');
        $json = $this->adminJson('POST', 'configurations/create/new', ['from' => 'outline', 'outline' => 'source', 'title' => 'Copy']);

        self::assertTrue($json['success']);
        self::assertSame('Outline duplicated.', $json['html']);
        self::assertSame('copy', $json['id']);
        self::assertSame(['owner' => 'Source Owner'], Yaml::parseFile("{$this->config}/copy/particles/copyright.yaml"), 'Settings are copied.');
        self::assertFileDoesNotExist("{$this->config}/copy/assignments.yaml", 'Assignments are not copied.');
    }

    public function testDuplicateFormAndDuplicateWithInheritance(): void
    {
        $this->adminJson('POST', 'configurations/create/new', ['title' => 'Base Copy', 'preset' => 'home']);

        $this->nextRequest('default', 'nectarion');
        $form = $this->adminJson('POST', 'configurations/base_copy/duplicate');
        self::assertTrue($form['success']);
        self::assertStringContainsString('base_copy', $form['html'], 'The form duplicates the selected outline.');

        $this->nextRequest('default', 'nectarion');
        $json = $this->adminJson('POST', 'configurations/base_copy/duplicate/new', ['title' => 'Inheriting', 'inherit' => '1']);
        self::assertSame('Outline duplicated.', $json['html']);
        self::assertSame('inheriting', $json['id']);

        $layout = Yaml::parseFile("{$this->config}/inheriting/layout.yaml");
        self::assertStringContainsString('base_copy', Yaml::dump($layout, 20), 'The duplicate inherits from the original outline.');
    }

    /**
     * Renaming moves the outline folder to the new name and keeps its settings; the response
     * names the old list item (the page replaces it) and returns the new one.
     */
    public function testRenameMovesTheOutlineAndKeepsItsSettings(): void
    {
        $this->adminJson('POST', 'configurations/create/new', ['title' => 'Old Name', 'preset' => 'home']);
        $this->siteFile('theme/config/old_name/particles/copyright.yaml', "owner: Kept
");

        $this->nextRequest('default', 'nectarion');
        $json = $this->adminJson('POST', 'configurations/old_name/rename', ['title' => 'New <b>Name</b>']);

        self::assertTrue($json['success']);
        self::assertSame('Outline renamed.', $json['html']);
        self::assertSame('outline-old_name', $json['id']);
        self::assertDirectoryDoesNotExist("{$this->config}/old_name");
        self::assertSame(['owner' => 'Kept'], Yaml::parseFile("{$this->config}/new__b_name__b_/particles/copyright.yaml"));
        self::assertStringNotContainsString('<b>', $json['outline'], 'The title is escaped in the returned HTML.');
        self::assertStringContainsString('new__b_name__b_', $json['outline']);
    }

    /**
     * Regression: the card returned for a new, duplicated or renamed outline had no Duplicate
     * button until the page was reloaded. The template asked genesis.outlines, a copy of the
     * collection loaded before the change (the 'outlines' service is a factory of copies).
     */
    public function testReturnedOutlineCardsOfferTheDuplicateAndDeleteActions(): void
    {
        $cards = [];
        $cards['created'] = $this->adminJson('POST', 'configurations/create/new', ['title' => 'Fresh', 'preset' => 'home']);
        $this->nextRequest('default', 'nectarion');
        $cards['duplicated'] = $this->adminJson('POST', 'configurations/fresh/duplicate/new', ['title' => 'Twin']);
        $this->nextRequest('default', 'nectarion');
        $cards['created from an outline'] = $this->adminJson('POST', 'configurations/create/new', ['from' => 'outline', 'outline' => 'fresh', 'title' => 'Triplet']);
        $this->nextRequest('default', 'nectarion');
        $cards['renamed'] = $this->adminJson('POST', 'configurations/twin/rename', ['title' => 'Renamed Twin']);

        $ids = ['created' => 'fresh', 'duplicated' => 'twin', 'created from an outline' => 'triplet', 'renamed' => 'renamed_twin'];
        foreach ($cards as $action => $json) {
            self::assertTrue($json['success'], "The {$action} outline is saved.");
            $xpath = $this->xpath($json['outline']);
            $id = $ids[$action];
            self::assertSame(1, $xpath->query("//*[@id='outline-{$id}']")->length, "The {$action} card is returned.");
            self::assertSame(1, $xpath->query("//a[@data-genesis-outline-duplicate and contains(@href, '{$id}')]")->length, "The {$action} card has a Duplicate button.");
            self::assertSame(1, $xpath->query("//button[@data-g-config='delete' and contains(@data-g-config-href, '{$id}')]")->length, "The {$action} card has a Delete button.");
        }
    }

    public function testRenameRejectsReservedAndEmptyNames(): void
    {
        $this->adminJson('POST', 'configurations/create/new', ['title' => 'Keep', 'preset' => 'home']);

        foreach (['Default', '!!!', ''] as $title) {
            $this->nextRequest('default', 'nectarion');
            $this->assertAdminError(400, 'POST', 'configurations/keep/rename', ['title' => $title], 'json');
        }
        $this->nextRequest('default', 'nectarion');
        $this->assertAdminError(400, 'POST', 'configurations/default/rename', ['title' => 'Other'], 'json');
        self::assertDirectoryExists("{$this->config}/keep");
    }

    public function testConfirmDeletionNamesTheOutlineAndItsInheritingOutlines(): void
    {
        $this->adminJson('POST', 'configurations/create/new', ['title' => 'Parent', 'preset' => 'home']);
        $this->nextRequest('default', 'nectarion');
        $this->adminJson('POST', 'configurations/parent/duplicate/new', ['title' => 'Child', 'inherit' => '1']);

        $this->nextRequest('default', 'nectarion');
        $json = $this->adminJson('GET', 'configurations/parent/delete');

        self::assertTrue($json['success']);
        self::assertStringContainsString('Parent', $json['html']);
        self::assertStringContainsString('Child', $json['html'], 'Outlines that inherit from it are listed.');
    }

    public function testDeleteRemovesAUserOutline(): void
    {
        $this->adminJson('POST', 'configurations/create/new', ['title' => 'Doomed', 'preset' => 'home']);
        self::assertDirectoryExists("{$this->config}/doomed");

        $this->nextRequest('default', 'nectarion');
        $json = $this->adminJson('POST', 'configurations/doomed/delete/confirm');

        self::assertTrue($json['success']);
        self::assertSame(['code' => 200, 'success' => true, 'html' => 'Outline deleted.', 'outline' => 'doomed'], $json);
        self::assertDirectoryDoesNotExist("{$this->config}/doomed");
    }

    public function testTheBaseOutlineAndUnknownOutlinesCannotBeDeleted(): void
    {
        $this->assertAdminError(403, 'POST', 'configurations/default/delete/confirm', [], 'json');
        $this->nextRequest('default', 'nectarion');
        $this->assertAdminError(403, 'POST', 'configurations/missing/delete/confirm', [], 'json');
        self::assertDirectoryExists($this->config . '/default');
    }

    /**
     * Creating, duplicating, renaming and deleting outlines need the outline permissions.
     */
    public function testOutlineChangesNeedThePermissions(): void
    {
        $this->adminJson('POST', 'configurations/create/new', ['title' => 'Kept', 'preset' => 'home']);

        $requests = [
            ['configurations/create', []],
            ['configurations/create/new', ['title' => 'Denied', 'preset' => 'home']],
            ['configurations/create/new', ['from' => 'outline', 'outline' => 'kept', 'title' => 'Denied']],
            ['configurations/kept/rename', ['title' => 'Denied']],
            ['configurations/kept/duplicate', []],
            ['configurations/kept/duplicate/new', ['title' => 'Denied']],
            ['configurations/kept/delete/confirm', []],
        ];
        foreach ($requests as [$view, $post]) {
            $this->nextRequest('default', 'nectarion');
            unset($this->genesis['platform']);
            $this->genesis['platform'] = static fn ($c) => new class($c) extends \Genesis\Framework\Platform {
                public function authorize(string $action, string|int|null $id = null): bool
                {
                    return !str_starts_with($action, 'outline.');
                }
            };
            $this->assertAdminError(403, 'POST', $view, $post, 'json');
        }

        self::assertDirectoryExists("{$this->config}/kept");
        self::assertDirectoryDoesNotExist("{$this->config}/denied");
    }

    public function testChangesNeedAValidSecurityToken(): void
    {
        $this->router = new \Genesis\Tests\Integration\Support\TestAdminRouter($this->genesis);
        $this->router->validToken = false;

        $this->assertAdminError(403, 'POST', 'configurations/create/new', ['title' => 'Csrf', 'preset' => 'home'], 'json', 'security token');
        self::assertDirectoryDoesNotExist("{$this->config}/csrf");
    }

    public function testForwardingToAnUnknownOutlineOrPageFails(): void
    {
        $this->assertAdminError(404, 'GET', 'configurations/missing/layout', [], 'html', 'Outline not found');
        $this->nextRequest('default', 'nectarion');
        $this->assertAdminError(404, 'GET', 'configurations/default/nothing', [], 'html', 'Page not found');
    }

    public function testAnOutlineWithoutAPageRedirectsToItsLayout(): void
    {
        $response = $this->adminRequest('GET', 'configurations/default');

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertStringContainsString('configurations/default/layout', implode(' ', array_merge(...array_values($response->getHeaders()))));
    }

    public function testAJsonRequestWithoutAPageShowsThePageOfTheBaseOutline(): void
    {
        $json = $this->adminJson('GET', 'configurations/styles');

        self::assertTrue($json['success']);
        self::assertSame('default', $this->genesis['configuration']);
        self::assertStringContainsString('styles', $json['html']);
    }

    public function testUnknownActionsAreRejected(): void
    {
        $this->assertAdminError(405, 'POST', 'configurations', [], 'json', 'Invalid Action');
        $this->nextRequest('default', 'nectarion');
        $this->assertAdminError(404, 'GET', 'nothing', [], 'html', 'Page Not Found');
        $this->nextRequest('default', 'nectarion');
        $this->assertAdminError(405, 'DELETE', 'configurations/default', [], 'json');
    }

    /**
     * @return array<string, array{string, string, array<string, string>}>
     */
    public static function outlineActions(): array
    {
        return [
            'create form' => ['outline.create', 'configurations/create', []],
            'create' => ['outline.create', 'configurations/create/new', ['title' => 'Denied', 'preset' => 'home']],
            'create from an outline' => ['outline.create', 'configurations/create/new', ['from' => 'outline', 'outline' => 'keep', 'title' => 'Denied']],
            'duplicate form' => ['outline.create', 'configurations/keep/duplicate', []],
            'duplicate' => ['outline.create', 'configurations/keep/duplicate/new', ['title' => 'Denied']],
            'rename' => ['outline.rename', 'configurations/keep/rename', ['title' => 'Denied']],
            'delete' => ['outline.delete', 'configurations/keep/delete/confirm', []],
        ];
    }

    /**
     * @dataProvider outlineActions
     * @param array<string, string> $post
     */
    public function testOutlineActionsNeedTheirPermission(string $permission, string $view, array $post): void
    {
        $this->adminJson('POST', 'configurations/create/new', ['title' => 'Keep', 'preset' => 'home']);
        $this->nextRequest('default', 'nectarion');

        unset($this->genesis['platform']);
        $this->genesis['platform'] = static fn ($c) => new class($c, $permission) extends \Genesis\Framework\Platform {
            public function __construct(\Pimple\Container $container, private string $denied)
            {
                parent::__construct($container);
            }

            public function authorize(string $action, string|int|null $id = null): bool
            {
                return $action !== $this->denied;
            }
        };

        $this->assertAdminError(403, 'POST', $view, $post, 'json', 'Forbidden');

        $outlines = array_values(array_filter((array) scandir($this->config), static fn ($name) => !in_array($name, ['.', '..'], true)));
        sort($outlines);
        self::assertSame(['default', 'keep'], $outlines, 'No outline was created, renamed or deleted.');
    }

    private function xpath(string $html): \DOMXPath
    {
        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>', LIBXML_NOERROR);
        libxml_clear_errors();

        return new \DOMXPath($document);
    }
}
