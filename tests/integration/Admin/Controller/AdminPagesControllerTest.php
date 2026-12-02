<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller;

use Genesis\Admin\Events\AssigmentsEvent;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;
use Symfony\Component\Yaml\Yaml;

/**
 * Smaller administration pages driven through the admin router: outline assignments
 * ("configurations/<outline>/assignments"), clearing the cache ("cache") and the about page
 * ("about"). The test platform has no assignment types (its assignments come from the
 * outline's assignments.yaml); tests/integration/Component/Assignments covers the rules.
 *
 * Export ("export") streams a zip file and ends the PHP process (exit): the e2e suite
 * (tests/e2e) covers it in each CMS; tests/integration/Security/ImportSecurityTest the import.
 */
final class AdminPagesControllerTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siteFile('theme/config/blog/index.yaml', "name: blog\n");
        $this->nextRequest();
    }

    public function testTheAssignmentsPageOfAnOutline(): void
    {
        $html = $this->adminRequest('GET', 'configurations/blog/assignments')->getContent();

        // The test platform has no assignment types (the e2e suite covers the CMS assignment lists).
        self::assertStringContainsString('id="assignments"', $html);
        self::assertStringContainsString('configurations/blog/assignments', $html, 'The outline navigation.');
    }

    public function testTheBaseOutlineHasNoAssignments(): void
    {
        $html = $this->adminRequest('GET', 'configurations/default/assignments')->getContent();
        self::assertStringContainsString('id="assignments"', $html);

        $this->nextRequest();
        $this->assertAdminError(405, 'POST', 'configurations/default/assignments', ['_end' => '1']);
        $this->nextRequest();
        $this->assertAdminError(405, 'POST', 'configurations/_error/assignments', ['_end' => '1']);
    }

    public function testSaveAssignmentsAndFireTheEvent(): void
    {
        $events = [];
        $this->genesis['events']->addListener('admin.assignments.save', static function (AssigmentsEvent $event) use (&$events) {
            $events[] = $event->assignments;
        });

        $response = $this->adminRequest('POST', 'configurations/blog/assignments', ['assignments' => ['page' => [['home' => '1', 'about' => '0']]], '_end' => '1']);

        self::assertSame('', $response->getContent());
        self::assertCount(1, $events);
        $saved = Yaml::parseFile($this->site . '/theme/config/blog/assignments.yaml');
        self::assertSame(['home' => true], $saved['page'][0] ?? null, 'Only enabled assignments are saved.');
    }

    public function testSavingAssignmentsNeedsThePermission(): void
    {
        unset($this->genesis['platform']);
        $this->genesis['platform'] = static fn ($c) => new class($c) extends \Genesis\Framework\Platform {
            public function authorize(string $action, string|int|null $id = null): bool
            {
                return $action !== 'outline.assign';
            }
        };

        $this->assertAdminError(403, 'POST', 'configurations/blog/assignments', ['assignments' => ['page' => [['home' => '1']]], '_end' => '1'], 'html', 'Forbidden');
        self::assertFileDoesNotExist($this->site . '/theme/config/blog/assignments.yaml');
    }

    public function testIncompleteAssignmentsAreRejected(): void
    {
        $e = $this->assertAdminError(400, 'POST', 'configurations/blog/assignments', ['assignments' => ['page' => [['home' => '1']]]]);

        self::assertInstanceOf(\OverflowException::class, $e);
        self::assertFileDoesNotExist($this->site . '/theme/config/blog/assignments.yaml');
    }

    public function testClearingTheCache(): void
    {
        // genesis-cache://theme is the cache folder of the theme ("test").
        $theme = $this->siteFile('cache/test/compiled/yaml/x.php', '<?php');
        $admin = $this->siteFile('cache/admin/twig/y.php', '<?php');
        $other = $this->siteFile('cache/other/z.txt', 'z');

        $json = $this->adminJson('GET', 'cache');

        self::assertSame(['code' => 200, 'success' => true, 'html' => 'Cache was successfully cleared', 'title' => 'Cache Cleared'], $json);
        self::assertFileDoesNotExist($theme);
        self::assertFileDoesNotExist($admin);
        self::assertDirectoryExists($this->site . '/cache/test', 'The folders are emptied, not removed.');
        self::assertFileExists($other, 'Other caches are kept.');
    }

    public function testTheAboutPage(): void
    {
        $this->siteFile('themes/test/genesis/theme.yaml', Yaml::dump(['details' => ['name' => 'Test <Theme>', 'version' => '1.2.3', 'author' => ['name' => 'Someone']]], 10));
        // A new request (Genesis::restart()) reads the themes again.
        $this->nextRequest();

        $html = $this->adminRequest('GET', 'about')->getContent();

        self::assertStringContainsString('1.2.3', $html);
        self::assertStringContainsString('Test &lt;Theme&gt;', $html, 'The theme details are escaped.');
        self::assertStringNotContainsString('Test <Theme>', $html);
    }

    public function testHtmlPagesAreReturnedAsJson(): void
    {
        // "about" has no JSON controller: the router returns the HTML page in a JSON response.
        $json = $this->adminJson('GET', 'about');

        self::assertTrue($json['success']);
        self::assertStringContainsString('1.0.0', $json['html'], 'The version of the test theme.');
    }
}
