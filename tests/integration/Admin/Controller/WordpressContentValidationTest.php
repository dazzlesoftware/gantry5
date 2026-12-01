<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller;

use Genesis\Tests\Integration\Support\AdminRequest;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;
use Symfony\Component\Yaml\Yaml;

/**
 * Server-side validation of the WordPress content settings (Content::save() and
 * Content::validate() of src/platforms/wordpress/.../Configurations/Content.php), as
 * ServerValidationTest does for the shared controllers. The WordPress classes are not on the
 * test platform's autoloader: they are loaded from their files, and the controller is called
 * directly (the WordPress admin router routes "configurations/<outline>/content" to it).
 */
final class WordpressContentValidationTest extends IntegrationTestCase
{
    use RendersAdmin;

    private const CLASSES = '/src/platforms/wordpress/classes/Genesis/Admin';

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        require_once GENESIS_ROOT . self::CLASSES . '/Content.php';
        require_once GENESIS_ROOT . self::CLASSES . '/Controller/Html/Configurations/Content.php';

        $this->siteFile('theme/blueprints/content/blog/check.yaml', Yaml::dump(['name' => 'Check', 'form' => ['fields' => [
            'title' => ['type' => 'input.text', 'label' => 'Title', 'required' => true, 'default' => 'Hello'],
            'code' => ['type' => 'input.text', 'label' => 'Code', 'pattern' => '[a-z]+'],
            'count' => ['type' => 'input.number', 'label' => 'Count', 'min' => 1, 'max' => 10],
            'mode' => ['type' => 'select.select', 'label' => 'Mode', 'options' => ['a' => 'Mode A', 'b' => 'Mode B']],
            'items' => ['type' => 'collection.list', 'label' => 'Items', 'array' => true, 'fields' => [
                '.name' => ['type' => 'input.text', 'label' => 'Item Name', 'pattern' => '[a-z]+'],
            ]],
        ]]], 10));
        $this->file = $this->site . '/theme/config/default/content/blog/check.yaml';

        $this->bootTheme();
        $this->adminTheme();
        // The WordPress administration templates (the content settings pages), then the shared ones.
        $this->genesis['locator']->addPath('genesis-admin', '', ['platforms/wordpress/genesis/admin', 'platforms/common']);
        $this->genesis['admin_content'] = new \Genesis\Admin\Content($this->genesis);
    }

    public function testValidContentSettingsAreSaved(): void
    {
        $this->content('POST', ['blog', 'check'], ['title' => 'My Title', 'code' => 'abc', 'count' => '5', 'mode' => 'b']);

        self::assertSame('My Title', Yaml::parseFile($this->file)['title']);
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function invalidValues(): iterable
    {
        yield 'required empty' => [['title' => ''], 'Title'];
        yield 'pattern mismatch' => [['code' => 'ABC'], 'Code'];
        yield 'number out of range' => [['count' => '0'], 'Count'];
        yield 'wrong option' => [['mode' => 'z'], 'Mode'];
    }

    /**
     * @dataProvider invalidValues
     */
    public function testInvalidContentSettingsAreRejected(array $invalid, string $label): void
    {
        foreach ([[['blog', 'check'], $invalid], [[], ['content' => ['blog' => ['check' => $invalid]]]]] as [$path, $post]) {
            try {
                $this->content('POST', $path, $post);
                self::fail('Invalid content settings were saved: ' . json_encode($post));
            } catch (\RuntimeException $e) {
                self::assertSame(400, $e->getCode(), $e->getMessage());
                self::assertStringStartsWith('Invalid settings for content settings "Check": ', $e->getMessage());
                self::assertStringContainsString($label, $e->getMessage());
            }
            self::assertFileDoesNotExist($this->file, 'Nothing is saved.');
        }
    }

    public function testCollectionItems(): void
    {
        $json = $this->content('POST', ['blog', 'check', 'items', '0', 'validate'], ['data' => ['name' => 'valid']], true);
        self::assertInstanceOf(\Genesis\Component\Response\JsonResponse::class, $json);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessage('Item Name');
        $this->content('POST', ['blog', 'check', 'items', '0', 'validate'], ['data' => ['name' => 'Not Valid']], true);
    }

    /**
     * @param string[] $path
     * @param array<string, mixed> $post
     */
    private function content(string $method, array $path, array $post, bool $ajax = false): mixed
    {
        unset($this->genesis['request']);
        $this->genesis['request'] = new AdminRequest($method, [], $post);
        $controller = new \Genesis\Admin\Controller\Html\Configurations\Content($this->genesis);

        return $controller->execute($method, $path, ['outline' => 'default', 'ajax' => $ajax, 'location' => 'configurations/content']);
    }
}
