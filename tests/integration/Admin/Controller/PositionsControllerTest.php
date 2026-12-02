<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller;

use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;
use Symfony\Component\Yaml\Yaml;

/**
 * The module positions manager (Genesis\Admin\Controller\Html\Positions) driven through the
 * admin router: positions are stored in genesis-positions://<position>.yaml (title, ordering)
 * and their modules in genesis-positions://<position>/<module>.yaml.
 *
 * The test platform has no positions stream (Grav and phpBB have one): the tests add it,
 * pointing at the temporary site's "positions" folder, as those platforms do.
 */
final class PositionsControllerTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    private string $positions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->positions = $this->site . '/positions';
        mkdir($this->positions);

        // Two positions: "header" with two modules, "footer" with one.
        $this->siteFile('positions/header.yaml', Yaml::dump(['name' => 'header', 'title' => 'Header <b>Area</b>', 'ordering' => ['logo', 'copyright']]));
        $this->siteFile('positions/header/logo.yaml', Yaml::dump(['type' => 'particle', 'title' => 'Site Logo', 'chrome' => ['class' => 'logo-box'], 'options' => ['type' => 'logo', 'attributes' => ['enabled' => 1, 'text' => 'ACME']], 'assignments' => 'all']));
        $this->siteFile('positions/header/copyright.yaml', Yaml::dump(['type' => 'particle', 'title' => 'Copyright', 'options' => ['type' => 'copyright', 'attributes' => ['enabled' => 1, 'owner' => 'ACME']], 'assignments' => 'none']));
        $this->siteFile('positions/footer.yaml', Yaml::dump(['name' => 'footer', 'title' => 'Footer', 'ordering' => ['date']]));
        $this->siteFile('positions/footer/date.yaml', Yaml::dump(['type' => 'particle', 'title' => 'Date', 'options' => ['type' => 'date', 'attributes' => ['enabled' => 1]]]));

        $this->request();
    }

    /**
     * A new administration request (fresh container) with the positions stream.
     */
    private function request(): void
    {
        $this->nextRequest();
        $root = str_replace('\\', '/', GENESIS_ROOT);
        $relative = ltrim(substr(str_replace('\\', '/', $this->positions), strlen($root)), '/');
        $this->genesis['streams']->add(['genesis-positions' => ['type' => 'ReadOnlyStream', 'prefixes' => ['' => [$relative]]]]);
    }

    private function position(string $name): ?array
    {
        $file = "{$this->positions}/{$name}.yaml";

        return is_file($file) ? Yaml::parseFile($file) : null;
    }

    private function module(string $position, string $name): ?array
    {
        $file = "{$this->positions}/{$position}/{$name}.yaml";

        return is_file($file) ? Yaml::parseFile($file) : null;
    }

    public function testPositionsPageListsPositionsWithTheirModulesEscaped(): void
    {
        $html = $this->adminRequest('GET', 'positions')->getContent();
        $xpath = self::xpath($html);

        $names = [];
        foreach ($xpath->query('//*[@data-genesis-position-name]') as $node) {
            $names[] = $node->getAttribute('data-genesis-position-name');
        }
        self::assertSame(['footer', 'header'], $names, 'Positions sorted by name.');

        self::assertSame('Header <b>Area</b>', $xpath->query("//*[@id='position-header']//span[@data-title-editable-type='title']/@data-title-editable")->item(0)?->nodeValue);
        self::assertStringNotContainsString('<b>Area</b>', $html, 'Position titles are escaped.');

        $data = json_decode($xpath->query("//*[@data-genesis-position-name='header']/@data-genesis-position")->item(0)->nodeValue, true);
        self::assertSame('Header <b>Area</b>', $data['title']);
        self::assertSame(['logo', 'copyright'], array_column($data['modules'], 'id'), 'Modules in their saved order.');
        self::assertSame('ACME', $data['modules'][0]['options']['attributes']['text']);
        self::assertStringContainsString('Site Logo', $html);
    }

    public function testCreatePositionSavesItWithAFreeKey(): void
    {
        $json = $this->adminJson('POST', 'positions/create', ['title' => 'Side <bar>']);
        self::assertTrue($json['success']);
        self::assertSame('side__bar_', $json['key'], 'The key is made from the title.');
        self::assertSame('position-side__bar_', $json['id']);
        self::assertSame("Position 'side__bar_' created.", $json['html']);
        self::assertSame(['name' => 'side__bar_', 'title' => 'Side <bar>', 'ordering' => []], $this->position('side__bar_'));
        self::assertStringContainsString('Side &lt;bar&gt;', $json['position'], 'The new position is rendered, escaped.');
        self::assertStringNotContainsString('Side <bar>', $json['position']);

        // An existing key gets a number.
        $this->request();
        $json = $this->adminJson('POST', 'positions/create', ['title' => 'Another Header', 'key' => 'header']);
        self::assertSame('header_2', $json['key']);
        self::assertSame('Another Header', $this->position('header_2')['title']);
        self::assertSame('Header <b>Area</b>', $this->position('header')['title'], 'The existing position is unchanged.');

        $this->request();
        $this->assertAdminError(405, 'POST', 'positions/create', ['title' => 'x']);
    }

    /**
     * Regression: renaming a position (its key) lost its modules.
     */
    public function testRenameKeepsTheTitleAndModules(): void
    {
        $json = $this->adminJson('POST', 'positions/header/rename', ['key' => 'top']);

        self::assertSame('top', $json['key']);
        self::assertSame('position-top', $json['id']);
        self::assertNull($this->position('header'), 'The old position is removed.');
        self::assertDirectoryDoesNotExist("{$this->positions}/header");
        self::assertSame(['name' => 'top', 'title' => 'Header <b>Area</b>', 'ordering' => ['logo', 'copyright']], $this->position('top'));
        self::assertSame('ACME', $this->module('top', 'logo')['options']['attributes']['text']);
        self::assertSame(['class' => 'logo-box'], $this->module('top', 'logo')['chrome']);
        self::assertSame('none', $this->module('top', 'copyright')['assignments']);
        self::assertStringNotContainsString('<b>Area</b>', $json['position'], 'The title is escaped.');
        self::assertStringContainsString('Site Logo', $json['position'], 'The renamed position is rendered with its modules.');

        // The next request lists the modules under the new key.
        $this->request();
        $html = $this->adminRequest('GET', 'positions')->getContent();
        $data = json_decode(self::xpath($html)->query("//*[@data-genesis-position-name='top']/@data-genesis-position")->item(0)->nodeValue, true);
        self::assertSame(['logo', 'copyright'], array_column($data['modules'], 'id'));
    }

    public function testRenameTitleOnly(): void
    {
        $json = $this->adminJson('POST', 'positions/footer/rename', ['title' => 'Bottom & Co']);

        self::assertSame('footer', $json['key']);
        self::assertSame(['name' => 'footer', 'title' => 'Bottom & Co', 'ordering' => ['date']], $this->position('footer'));
        self::assertSame('Date', $this->module('footer', 'date')['title'], 'Modules are kept.');
        self::assertStringContainsString('Bottom &amp; Co', $json['position']);
    }

    public function testRenameUnsavedPositionSavesItWithThePostedModules(): void
    {
        // A position that exists only in the browser (not saved yet).
        $this->assertAdminError(404, 'POST', 'positions/nosuch/rename', ['title' => 'x'], 'json', 'Position not found');

        $this->request();
        $modules = [['id' => 'logo', 'position' => 'sidebar', 'type' => 'particle', 'title' => 'Unsaved <Logo>', 'options' => ['type' => 'logo', 'attributes' => []]]];
        $json = $this->adminJson('POST', 'positions/nosuch/rename', ['title' => 'Sidebar', 'key' => 'sidebar', 'data' => json_encode(['modules' => $modules])]);

        self::assertSame('sidebar', $json['key']);
        self::assertSame('Sidebar', $this->position('sidebar')['title']);
        self::assertStringContainsString('Unsaved &lt;Logo&gt;', $json['position'], 'The posted modules are shown.');

        $this->request();
        $this->assertAdminError(405, 'POST', 'positions/header/rename', ['title' => 'x']);
    }

    public function testDuplicateCopiesTheModules(): void
    {
        $json = $this->adminJson('POST', 'positions/header/duplicate');

        self::assertSame("Position duplicated as 'header_2'.", $json['html']);
        self::assertSame(['name' => 'header_2', 'title' => 'Header <b>Area</b>', 'ordering' => ['logo', 'copyright']], $this->position('header_2'));
        self::assertSame($this->module('header', 'logo'), $this->module('header_2', 'logo'));
        self::assertSame($this->module('header', 'copyright'), $this->module('header_2', 'copyright'));
        self::assertNotNull($this->position('header'), 'The original is kept.');

        $this->request();
        $this->assertAdminError(400, 'POST', 'positions/nosuch/duplicate', [], 'json', "'nosuch' not found");

        $this->request();
        $this->assertAdminError(405, 'POST', 'positions/header/duplicate');
    }

    public function testDeleteRemovesThePositionAndItsModules(): void
    {
        $json = $this->adminJson('POST', 'positions/header/delete');

        self::assertSame(['code' => 200, 'success' => true, 'html' => "Position 'header' deleted.", 'position' => 'header'], $json);
        self::assertNull($this->position('header'));
        self::assertDirectoryDoesNotExist("{$this->positions}/header");
        self::assertNotNull($this->position('footer'), 'Other positions are kept.');

        $this->request();
        $this->assertAdminError(400, 'POST', 'positions/header/delete', [], 'json', "'header' not found");

        $this->request();
        $this->assertAdminError(405, 'POST', 'positions/footer/delete');
    }

    public function testSaveStoresOrderingAndMovesModulesBetweenPositions(): void
    {
        $positions = [
            [
                'name' => 'header',
                'modules' => [
                    ['id' => 'date', 'position' => 'footer', 'type' => 'particle', 'title' => 'Moved Date', 'options' => ['type' => 'date', 'attributes' => ['enabled' => 1]]],
                    ['id' => 'logo', 'position' => 'header', 'type' => 'particle', 'title' => 'Site Logo', 'options' => ['type' => 'logo', 'attributes' => ['enabled' => 1, 'text' => 'ACME']]],
                    // A new module: its name comes from the particle type.
                    ['id' => '', 'position' => '', 'type' => 'particle', 'title' => 'New Copyright', 'options' => ['type' => 'copyright', 'attributes' => ['enabled' => 1]]],
                ],
            ],
            ['name' => 'footer', 'modules' => []],
        ];
        $json = $this->adminJson('POST', 'positions', ['positions' => json_encode($positions)]);

        self::assertSame('Positions saved.', $json['html']);
        self::assertSame(['date', 'logo', 'copyright_2'], $this->position('header')['ordering'], 'The new module gets a free name.');
        self::assertSame('Moved Date', $this->module('header', 'date')['title']);
        self::assertNull($this->module('footer', 'date'), 'The moved module is removed from its old position.');
        self::assertSame([], $this->position('footer')['ordering']);
        self::assertSame('New Copyright', $this->module('header', 'copyright_2')['title']);
        self::assertNull($this->module('header', 'copyright'), 'Modules left out of the position are deleted.');
        self::assertArrayNotHasKey('id', $this->module('header', 'logo'), 'The module file does not repeat its id and position.');
        self::assertArrayNotHasKey('position', $this->module('header', 'logo'));

        $this->request();
        $this->assertAdminError(405, 'POST', 'positions', ['positions' => '[]']);
    }

    public function testParticleModuleFormAndValidation(): void
    {
        $item = ['title' => 'Edit <Me>', 'options' => ['type' => 'copyright', 'attributes' => ['owner' => 'Form Owner']], 'chrome' => ['class' => 'boxed'], 'assignments' => 'none'];
        $html = $this->adminRequest('POST', 'positions/header/edit/particle', ['item' => json_encode($item)])->getContent();
        $xpath = self::xpath($html);
        self::assertSame('Form Owner', $xpath->query("//input[@name='particles[copyright][owner]']/@value")->item(0)?->nodeValue);
        self::assertStringContainsString('positions/header/edit/particle/copyright', $html, 'The form validates through the position route.');
        self::assertStringNotContainsString('Edit <Me>', $html, 'The title is escaped.');

        // The position can also be posted (module editor of a new position).
        $this->request();
        $html = $this->adminRequest('POST', 'positions/edit/particle', ['position' => 'footer', 'particle' => 'date'])->getContent();
        self::assertStringContainsString('positions/footer/edit/particle/date', $html);

        $this->request();
        $this->assertAdminError(400, 'POST', 'positions/header/edit/particle', ['item' => '{"title":"x"}'], 'html', 'Particle type was not provided');

        // Validation returns the module and its rendered item.
        $this->request();
        $json = $this->adminJson('POST', 'positions/header/edit/particle/copyright', [
            'id' => 'copyright',
            'title' => 'Valid <Title>',
            'chrome' => ['class' => 'boxed'],
            'particles' => ['copyright' => ['owner' => 'Valid Owner']],
            'assignments' => [],
            '_end' => '1',
        ]);
        self::assertSame('header', $json['position']);
        self::assertSame('header', $json['item']['position']);
        self::assertSame('copyright', $json['item']['id']);
        self::assertSame('particle', $json['item']['type']);
        self::assertSame('Valid <Title>', $json['item']['title']);
        self::assertSame('copyright', $json['item']['options']['type']);
        self::assertSame('Valid Owner', $json['item']['options']['attributes']['owner']);
        self::assertSame(1, $json['item']['options']['attributes']['enabled']);
        self::assertSame('none', $json['item']['assignments'], 'No assignments: the module is shown nowhere.');
        self::assertStringContainsString('Valid &lt;Title&gt;', $json['html']);

        // Assigned to every page: the short form; other assignments are kept.
        foreach ([[['page' => ['1']], 'all'], [['page' => ['1'], 'language' => [['en' => '1', 'fr' => '0']]], ['page' => [true], 'language' => [['en' => true]]]]] as [$posted, $saved]) {
            $this->request();
            $json = $this->adminJson('POST', 'positions/header/edit/particle/copyright', ['id' => 'copyright', 'assignments' => $posted, '_end' => '1']);
            self::assertSame($saved, $json['item']['assignments']);
        }

        // Too many inputs for max_input_vars: the request is cut and refused.
        $this->request();
        $this->assertAdminError(400, 'POST', 'positions/header/edit/particle/copyright', ['title' => 'x'], 'json', 'max_input_vars');

        $this->request();
        $this->assertAdminError(405, 'POST', 'positions/header/edit/particle/copyright', ['_end' => '1']);
    }

    /**
     * Regression: validating a module without a title used "$blueprints->post['name']" (no such
     * property): the request failed instead of using the particle name.
     */
    public function testParticleModuleWithoutTitleUsesTheParticleName(): void
    {
        $json = $this->adminJson('POST', 'positions/header/edit/particle/copyright', ['_end' => '1', 'particles' => ['copyright' => ['owner' => 'x']]]);

        self::assertSame('Copyright', $json['item']['title']);
    }

    public function testParticlePicker(): void
    {
        $html = $this->adminRequest('GET', 'positions/header/add')->getContent();
        $xpath = self::xpath($html);

        self::assertSame('/admin/index.php?option=com_genesis&view=positions/header/edit/particle&theme=test', $xpath->query('//*[@data-mm-particle-stepone]/@data-mm-particle-stepone')->item(0)?->nodeValue);
        $subtypes = [];
        foreach ($xpath->query('//*[@data-mm-type="particle"]') as $node) {
            $subtypes[] = $node->getAttribute('data-lm-subtype');
        }
        self::assertContains('copyright', $subtypes);
        self::assertNotContains('position', $subtypes, 'Positions cannot be put in positions.');

        $this->request();
        $this->assertAdminError(404, 'GET', 'positions/header');
    }

    /**
     * A particle blueprint without name, icon or type is a particle named after its file.
     */
    public function testParticlePickerOffersParticlesWithoutDetails(): void
    {
        $this->siteFile('theme/blueprints/particles/bare.yaml', "form:\n  fields: {}\n");
        $this->request();

        $html = $this->adminRequest('GET', 'positions/header/add')->getContent();

        $node = self::xpath($html)->query("//*[@data-mm-type='particle'][@data-lm-subtype='bare']")->item(0);
        self::assertInstanceOf(\DOMElement::class, $node);
        self::assertStringContainsString('bare', $node->textContent, 'Named after its file.');
    }

    private static function xpath(string $html): \DOMXPath
    {
        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>', LIBXML_NOERROR);
        libxml_clear_errors();

        return new \DOMXPath($document);
    }
}
