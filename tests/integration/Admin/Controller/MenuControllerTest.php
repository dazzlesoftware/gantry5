<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller;

use Genesis\Admin\Events\MenuEvent;
use Genesis\Component\Response\HtmlResponse;
use Genesis\Component\Response\JsonResponse;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;
use Symfony\Component\Yaml\Yaml;

/**
 * The menu editor (Genesis\Admin\Controller\Html\Menu) driven through the admin router:
 * menu and item pages, saving the menu (genesis-config://menu/<menu>.yaml) with the save
 * event, menu and item settings, particles in menus and the pickers.
 *
 * The test platform menu (tests/integration/Support/Menu.php) has one menu, "mainmenu":
 * Home, About, About / Team and Contact.
 */
final class MenuControllerTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootTheme();
        $this->adminTheme();
    }

    private function menuFile(): string
    {
        return $this->site . '/theme/config/menu/mainmenu.yaml';
    }

    public function testMenuEditorShowsTheDefaultMenuWithItsItems(): void
    {
        $response = $this->adminRequest('GET', 'menu');

        self::assertInstanceOf(HtmlResponse::class, $response);
        self::assertSame(200, $response->getStatusCode());
        $html = $response->getContent();
        $xpath = self::xpath($html);

        // The first menu is used when the platform has no default menu.
        self::assertSame('mainmenu', $xpath->query("//select[contains(@class, 'menu-select-wrap')]/option[@selected]/@value")->item(0)?->nodeValue);
        self::assertSame(['home', 'about', 'contact'], self::topLevel($xpath), 'Top level items in the CMS order.');

        // The editor gets the menu data for the admin script.
        $editor = $xpath->query("//*[@id='menu-editor']")->item(0);
        self::assertInstanceOf(\DOMElement::class, $editor);
        $items = json_decode($editor->getAttribute('data-menu-items'), true);
        self::assertSame(['home', 'about', 'about/team', 'contact'], array_keys($items));
        self::assertSame('Team', $items['about/team']['title']);
        self::assertSame(['title' => 'Mainmenu'], json_decode($editor->getAttribute('data-menu-settings'), true), 'Default title from the menu name.');
    }

    /**
     * @return list<string> data-mm-id of the top level items
     */
    private static function topLevel(\DOMXPath $xpath): array
    {
        $ids = [];
        foreach ($xpath->query("//ul[contains(@class, 'g-toplevel')]/li[@data-mm-level='1']") as $li) {
            $ids[] = $li->getAttribute('data-mm-id');
        }

        return $ids;
    }

    public function testItemPagesShowTheSubmenuColumns(): void
    {
        $html = $this->adminRequest('GET', 'menu/mainmenu/about')->getContent();
        self::assertStringContainsString('Team', $html, 'The About column lists its children.');

        // Inline AJAX requests return only the requested level: columns, then a list.
        $this->nextRequest();
        $columns = $this->adminRequest('GET', 'menu/mainmenu/about', [], 'html', ['inline' => '1']);
        $this->nextRequest();
        $inline = $this->adminJsonInline('menu/mainmenu/about');
        self::assertStringContainsString('Team', $inline);
        self::assertStringNotContainsString('<html', $inline);
        self::assertGreaterThan(strlen($inline), strlen($columns->getContent()), 'Without the AJAX flag the whole editor is rendered.');

        $this->nextRequest();
        $list = $this->adminJsonInline('menu/mainmenu/about/team');
        self::assertNotSame('', trim($list));

        // A group column of the item.
        $this->nextRequest();
        self::assertNotSame('', trim($this->adminJsonInline('menu/mainmenu/about', ['group' => '0'])));
    }

    public function testTheEditorCanOpenASubmenuItemAndTheInlineMenuRoot(): void
    {
        // The editor opened at a second level item: its column group is shown.
        $html = $this->adminRequest('GET', 'menu/mainmenu/about/team')->getContent();
        self::assertStringContainsString('id="menu-editor"', $html);
        self::assertStringContainsString('Team', $html);

        // The inline root of the menu: the top level items.
        $this->nextRequest();
        $base = $this->adminJsonInline('menu/mainmenu');
        self::assertStringContainsString('Home', $base);
        self::assertStringContainsString('Contact', $base);
        self::assertStringNotContainsString('id="menu-editor"', $base);
    }

    public function testChangingTheMenuNeedsTheMenuPermissions(): void
    {
        // Menu editors (menu.edit) may save the items but not change the menu settings.
        $this->setPermissions(['menu.edit']);
        $json = $this->adminJson('POST', 'menu/mainmenu', ['settings' => '{"title":"Edited"}']);
        self::assertTrue($json['success']);

        $this->nextRequest();
        $this->setPermissions(['menu.edit']);
        $this->assertAdminError(403, 'GET', 'menu/edit/mainmenu', [], 'html', 'Forbidden');
        $this->nextRequest();
        $this->setPermissions(['menu.edit']);
        $this->assertAdminError(403, 'GET', 'menu/edit/mainmenu/about', [], 'html', 'Forbidden');

        // Neither.
        $this->nextRequest();
        $this->setPermissions([]);
        file_exists($this->menuFile()) && unlink($this->menuFile());
        $this->assertAdminError(403, 'POST', 'menu/mainmenu', ['settings' => '{"title":"Denied"}'], 'json', 'Forbidden');
        self::assertFileDoesNotExist($this->menuFile());
    }

    /**
     * @param list<string> $allowed the menu permissions of the user
     */
    private function setPermissions(array $allowed): void
    {
        unset($this->genesis['platform']);
        $this->genesis['platform'] = static fn ($c) => new class($c, $allowed) extends \Genesis\Framework\Platform {
            /** @param list<string> $allowed */
            public function __construct(\Pimple\Container $container, private array $allowed)
            {
                parent::__construct($container);
            }

            public function authorize(string $action, string|int|null $id = null): bool
            {
                return !str_starts_with($action, 'menu.') || in_array($action, $this->allowed, true);
            }
        };
    }

    private function adminJsonInline(string $view, array $get = []): string
    {
        $json = $this->adminJson('GET', $view, [], $get + ['inline' => '1']);
        self::assertTrue($json['success']);

        return (string) $json['html'];
    }

    public function testUnknownMenuShowsTheErrorInTheEditorAndUnknownItemIs404(): void
    {
        $html = $this->adminRequest('GET', 'menu/nosuchmenu')->getContent();
        self::assertStringContainsString('Menu not found', $html, 'The editor shows why the menu cannot be edited.');
        self::assertStringContainsString('Main Menu', $html, 'Other menus can still be selected.');

        $this->nextRequest();
        $this->assertAdminError(404, 'GET', 'menu/mainmenu/nosuchitem', [], 'html', 'Menu item not found');
    }

    public function testSavingTheMenuWritesTheMenuFileAndFiresTheSaveEvent(): void
    {
        $events = [];
        $this->genesis['events']->addListener('admin.menus.save', static function (MenuEvent $event) use (&$events): void {
            $events[] = [$event->resource, $event->menu->toArray()];
        });

        $items = [
            'about' => ['title' => 'About us & more', 'dropdown' => 'fullwidth'],
            'contact' => ['enabled' => false],
            'about/particle-xyz' => ['type' => 'particle', 'particle' => 'copyright', 'title' => 'Copyright', 'options' => ['particle' => ['enabled' => '1', 'owner' => 'ACME']]],
        ];
        $ordering = ['' => [['contact', 'about', 'home']], 'about' => [['about/team', 'about/particle-xyz'], []]];
        $json = $this->adminJson('POST', 'menu/mainmenu', [
            'items' => json_encode($items),
            'ordering' => json_encode($ordering),
            'settings' => json_encode(['title' => 'Primary']),
        ]);

        self::assertSame(['code' => 200, 'success' => true, 'html' => ''], $json);
        self::assertCount(1, $events, 'The save event is fired once.');
        self::assertSame('mainmenu', $events[0][0]);

        $saved = Yaml::parseFile($this->menuFile());
        self::assertSame(['title' => 'Primary'], $saved['settings']);
        self::assertSame('About us & more', $saved['items']['about']['title']);
        self::assertFalse($saved['items']['contact']['enabled']);
        // Ordering by item name, nested under the parent (the admin posts full paths per column).
        self::assertSame(['contact' => '', 'about' => ['team' => '', 'particle-xyz' => ''], 'home' => ''], self::stripColumns($saved['ordering']));
        self::assertSame('copyright', $saved['items']['about/particle-xyz']['particle']);

        // The next request uses the saved menu.
        $this->nextRequest();
        $html = $this->adminRequest('GET', 'menu')->getContent();
        self::assertStringContainsString('About us &amp; more', $html, 'Saved titles are shown, escaped.');
        self::assertStringNotContainsString('About us & more', $html);
        $xpath = self::xpath($html);
        self::assertSame(['contact', 'about', 'home'], self::topLevel($xpath), 'The saved ordering is used.');
        self::assertSame(1, $xpath->query("//li[@data-mm-id='contact'][contains(@class, 'g-menu-item-disabled')]")->length, 'Hidden items are marked.');
        $items = json_decode($xpath->query("//*[@id='menu-editor']/@data-menu-items")->item(0)->nodeValue, true);
        self::assertSame('particle', $items['about/particle-xyz']['type'] ?? null, 'The particle is a menu item.');
    }

    /**
     * Ordering values are '' for leaves and nested arrays for parents; the parent's ordering may keep its single column.
     */
    private static function stripColumns(array $ordering): array
    {
        foreach ($ordering as $key => $value) {
            if (is_array($value)) {
                $ordering[$key] = self::stripColumns(isset($value[0]) && is_array($value[0]) ? $value[0] : $value);
            }
        }

        return $ordering;
    }

    public function testMenuItemsCanBePostedBase64Encoded(): void
    {
        // The admin posts large menus base64 encoded (urlencoded first) to get past WAF filters.
        $items = base64_encode(rawurlencode((string) json_encode(['home' => ['title' => 'Start <b>here</b>']])));
        $this->adminJson('POST', 'menu/mainmenu', ['items' => $items, 'settings' => '{}', 'ordering' => '{}']);

        self::assertSame('Start <b>here</b>', Yaml::parseFile($this->menuFile())['items']['home']['title']);
    }

    public function testSaveEventCanDeleteOrSkipTheMenuFileAndReturnDebugData(): void
    {
        $this->siteFile('theme/config/menu/mainmenu.yaml', "settings:\n  title: Old\n");
        $this->genesis['events']->addListener('admin.menus.save', static function (MenuEvent $event): void {
            $event->delete = true;
            $event->debug = ['platform' => 'deleted'];
        });

        $json = $this->adminJson('POST', 'menu/mainmenu', ['settings' => '{"title":"x"}']);

        self::assertFileDoesNotExist($this->menuFile(), 'The listener asked to reset the menu.');
        self::assertSame(['platform' => 'deleted'], $json['debug'], 'Debug data is returned outside production.');

        // A platform that stores the menu itself skips the file; production hides debug data.
        $this->nextRequest();
        $global = $this->genesis['global'];
        $global->set('production', true);
        $this->genesis['events']->addListener('admin.menus.save', static function (MenuEvent $event): void {
            $event->save = false;
            $event->debug = ['secret' => 'x'];
        });
        $json = $this->adminJson('POST', 'menu/mainmenu', ['settings' => '{"title":"x"}']);
        self::assertFileDoesNotExist($this->menuFile());
        self::assertArrayNotHasKey('debug', $json);
    }

    public function testInvalidMenuStructureIsRejected(): void
    {
        $this->assertAdminError(400, 'POST', 'menu/mainmenu', ['settings' => '{not json'], 'json', 'Invalid menu structure');
        self::assertFileDoesNotExist($this->menuFile());

        $this->nextRequest();
        $this->assertAdminError(404, 'POST', 'menu/nosuchmenu', ['settings' => '{}'], 'json', 'Menu not found');
    }

    public function testMenuSettingsFormAndValidation(): void
    {
        $this->siteFile('theme/config/menu/mainmenu.yaml', "settings:\n  title: Saved Title\n");
        $html = $this->adminRequest('GET', 'menu/edit/mainmenu')->getContent();
        $form = self::xpath($html);
        self::assertSame('Saved Title', self::editableTitle($form));
        self::assertSame('/', self::fieldValue($form, 'settings[base]'), 'Other settings are form fields with their defaults.');
        self::assertStringContainsString('menu/edit/mainmenu/validate', $html, 'The form is validated before it is applied.');

        // Unsaved settings posted back to the form are shown instead.
        $this->nextRequest();
        $html = $this->adminRequest('POST', 'menu/edit/mainmenu', ['settings' => '{"title":"Edited <i>"}'])->getContent();
        self::assertSame('Edited <i>', self::editableTitle(self::xpath($html)));
        self::assertStringNotContainsString('Edited <i>', $html, 'Values are escaped.');

        $this->nextRequest();
        $json = $this->adminJson('POST', 'menu/edit/mainmenu/validate', ['settings' => ['title' => 'Valid']]);
        self::assertSame(['title' => 'Valid'], $json['settings']);

        // Validation is only for AJAX requests.
        $this->nextRequest();
        $this->assertAdminError(405, 'POST', 'menu/edit/mainmenu/validate', ['settings' => ['title' => 'Valid']]);
    }

    public function testMenuItemFormAndValidation(): void
    {
        $html = $this->adminRequest('GET', 'menu/edit/mainmenu/about')->getContent();
        self::assertSame('About', self::editableTitle(self::xpath($html)));

        // Unsaved changes of the item are shown in the form.
        $this->nextRequest();
        $html = $this->adminRequest('POST', 'menu/edit/mainmenu/about/team', ['item' => json_encode(['title' => 'Our "Team"'])])->getContent();
        self::assertSame('Our "Team"', self::editableTitle(self::xpath($html)));
        self::assertStringNotContainsString('Our "Team"', $html, 'The title is escaped.');

        $this->nextRequest();
        $this->assertAdminError(404, 'GET', 'menu/edit/mainmenu/nosuchitem', [], 'html', 'Menu item not found');

        // Validating an item returns its data and the rendered menu item.
        $this->nextRequest();
        $json = $this->adminJson('POST', 'menu/edit/mainmenu/about/team/validate', ['title' => 'Crew <b>', 'target' => '_blank']);
        self::assertTrue($json['success']);
        self::assertSame('about/team', $json['path']);
        self::assertSame('Crew <b>', $json['item']['title']);
        self::assertStringContainsString('Crew &lt;b&gt;', $json['html']);
        self::assertStringNotContainsString('Crew <b>', $json['html']);

        $this->nextRequest();
        $this->assertAdminError(400, 'POST', 'menu/edit/mainmenu/about/validate', ['title' => ''], 'json', 'should not be empty');

        $this->nextRequest();
        $this->assertAdminError(404, 'POST', 'menu/edit/mainmenu/nosuchitem/validate', ['title' => 'x'], 'json', 'Menu item not found');

        $this->nextRequest();
        $this->assertAdminError(405, 'POST', 'menu/edit/mainmenu/about/validate', ['title' => 'x']);
    }

    public function testParticleItemsFormAndValidation(): void
    {
        $html = $this->adminRequest('POST', 'menu/particle', ['item' => json_encode(['particle' => 'copyright', 'options' => ['particle' => ['owner' => 'Menu Owner']]])])->getContent();
        $form = self::xpath($html);
        self::assertSame('Menu Owner', self::fieldValue($form, 'particles[copyright][owner]'), 'The particle settings are in the form.');
        self::assertStringContainsString('menu/particle/copyright', $html, 'The form validates through the particle route.');

        // Without the item JSON the form posts the fields directly.
        $this->nextRequest();
        $html = $this->adminRequest('POST', 'menu/particle', ['particle' => 'copyright', 'title' => 'Posted Title'])->getContent();
        self::assertSame('Posted Title', self::editableTitle(self::xpath($html)));

        $this->nextRequest();
        $this->assertAdminError(400, 'POST', 'menu/particle', ['item' => '{"title":"no type"}'], 'html', 'Particle type was not provided');

        // Validating the particle item.
        $this->nextRequest();
        $json = $this->adminJson('POST', 'menu/particle/copyright', [
            'id' => 'particle-abc',
            'title' => 'My <Copyright>',
            'particles' => ['copyright' => ['owner' => 'ACME']],
            'block' => ['size' => '50', 'class' => ''],
        ]);
        self::assertSame('particle-abc', $json['item']['id']);
        self::assertSame('particle', $json['item']['type']);
        self::assertSame('copyright', $json['item']['particle']);
        self::assertSame('My <Copyright>', $json['item']['title']);
        self::assertSame('ACME', $json['item']['options']['particle']['owner']);
        self::assertSame(1, $json['item']['options']['particle']['enabled'], 'Particles are enabled by default.');
        self::assertSame(1, $json['item']['enabled']);
        self::assertSame(['size' => '50'], $json['item']['options']['block'], 'Empty block values are removed.');
        self::assertStringContainsString('My &lt;Copyright&gt;', $json['html']);

        $this->nextRequest();
        $this->assertAdminError(405, 'POST', 'menu/particle/copyright', ['title' => 'x']);
    }

    /**
     * Regression: validating a particle without a title used the particle name from
     * "$blueprints->post['name']" (no such property): PHP warned and the title was empty.
     */
    public function testParticleItemWithoutTitleUsesTheParticleName(): void
    {
        $json = $this->adminJson('POST', 'menu/particle/copyright', ['particles' => ['copyright' => ['enabled' => '0']]]);

        self::assertSame('Copyright', $json['item']['title']);
        self::assertSame('0', (string) $json['item']['enabled'], 'A disabled particle is a disabled menu item.');
    }

    public function testPickers(): void
    {
        $html = $this->adminRequest('GET', 'menu/select/particle')->getContent();
        $xpath = self::xpath($html);
        self::assertSame('/admin/index.php?option=com_genesis&view=menu/particle&theme=test', $xpath->query('//*[@data-mm-particle-stepone]/@data-mm-particle-stepone')->item(0)?->nodeValue, 'Particles are added through the particle route.');
        $subtypes = [];
        foreach ($xpath->query('//*[@data-mm-type="particle"]') as $node) {
            $subtypes[$node->getAttribute('data-lm-subtype')] = $node->getAttribute('data-lm-blocktype');
        }
        self::assertSame('particle', $subtypes['copyright'] ?? null, 'Engine particles can be added.');
        self::assertArrayNotHasKey('position', $subtypes, 'Positions cannot be added to menus.');
        self::assertNotContains('atom', $subtypes, 'Atoms cannot be added to menus.');

        $this->nextRequest();
        self::assertNotSame('', trim($this->adminRequest('GET', 'menu/select/module')->getContent()));
        // The widget picker template is WordPress-only (platforms/wordpress/genesis/admin/templates/modals): tests/e2e covers it in WordPress.

        $this->nextRequest();
        $this->assertAdminError(400, 'POST', 'menu/widget', ['item' => '{}'], 'html', 'Widget was not provided');
        // Widgets are a WordPress feature: the test platform has no widget controller.
        $this->nextRequest();
        $this->assertAdminError(404, 'POST', 'menu/widget', ['item' => '{"widget":"text"}'], 'html', 'Page not found');
    }

    /**
     * A particle blueprint without name, icon or type is a particle named after its file.
     */
    public function testParticlePickerOffersParticlesWithoutDetails(): void
    {
        $this->siteFile('theme/blueprints/particles/bare.yaml', "form:\n  fields: {}\n");
        $this->nextRequest();

        $html = $this->adminRequest('GET', 'menu/select/particle')->getContent();

        $node = self::xpath($html)->query("//*[@data-mm-type='particle'][@data-lm-subtype='bare']")->item(0);
        self::assertInstanceOf(\DOMElement::class, $node);
        self::assertSame('particle', $node->getAttribute('data-lm-blocktype'));
    }

    /**
     * The page of a second level item shows its column group in the whole editor.
     */
    public function testSecondLevelItemPage(): void
    {
        $html = $this->adminRequest('GET', 'menu/mainmenu/about/team')->getContent();

        self::assertStringContainsString('id="menu-editor"', $html, 'The whole editor.');
        self::assertStringContainsString('Team', $html);
    }

    /**
     * Editing the menu settings and items needs menu.manage; saving needs menu.manage or menu.edit.
     */
    public function testMenuPermissions(): void
    {
        $this->allowOnly([]);
        $this->assertAdminError(403, 'GET', 'menu/edit/mainmenu');
        $this->assertAdminError(403, 'GET', 'menu/edit/mainmenu/about');
        $this->assertAdminError(403, 'POST', 'menu/mainmenu', ['settings' => '{"title":"x"}'], 'json');
        self::assertFileDoesNotExist($this->menuFile());

        // menu.edit is enough to save.
        $this->nextRequest();
        $this->allowOnly(['menu.edit']);
        $json = $this->adminJson('POST', 'menu/mainmenu', ['settings' => '{"title":"Edited"}']);
        self::assertTrue($json['success']);
        self::assertSame(['title' => 'Edited'], Yaml::parseFile($this->menuFile())['settings']);
    }

    /**
     * @param list<string> $actions the only menu permissions the user has
     */
    private function allowOnly(array $actions): void
    {
        unset($this->genesis['platform']);
        $this->genesis['platform'] = static fn ($c) => new class($c, $actions) extends \Genesis\Framework\Platform {
            /** @param list<string> $actions */
            public function __construct(\Pimple\Container $container, private array $actions)
            {
                parent::__construct($container);
            }

            public function authorize(string $action, string|int|null $id = null): bool
            {
                return !str_starts_with($action, 'menu.') || in_array($action, $this->actions, true);
            }
        };
    }

    public function testHtmlPagesAreReturnedAsJsonAndChangesNeedAValidToken(): void
    {
        $json = $this->adminJson('GET', 'menu/select/module');
        self::assertTrue($json['success']);
        self::assertArrayHasKey('html', $json);

        $this->nextRequest();
        $this->router = new \Genesis\Tests\Integration\Support\TestAdminRouter($this->genesis);
        $this->router->validToken = false;
        $this->assertAdminError(403, 'POST', 'menu/mainmenu', ['settings' => '{}'], 'json', 'Invalid security token');
        self::assertFileDoesNotExist($this->menuFile());
    }

    private static function xpath(string $html): \DOMXPath
    {
        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>', LIBXML_NOERROR);
        libxml_clear_errors();

        return new \DOMXPath($document);
    }

    private static function editableTitle(\DOMXPath $xpath): ?string
    {
        // The editable title of the form (the page chrome has the outline title first).
        $title = $xpath->query('//form//span[@data-title-editable]')->item(0);

        return $title instanceof \DOMElement ? $title->getAttribute('data-title-editable') : null;
    }

    private static function fieldValue(\DOMXPath $xpath, string $name): ?string
    {
        $field = $xpath->query("//input[@name='{$name}'] | //textarea[@name='{$name}'] | //select[@name='{$name}']")->item(0);
        if (!$field instanceof \DOMElement) {
            return null;
        }

        return $field->tagName === 'textarea' ? $field->textContent : $field->getAttribute('value');
    }
}
