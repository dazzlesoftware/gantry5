<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Security;

use Genesis\Component\Admin\ModuleEditorAccess;
use Genesis\Component\Router\Router;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Restricted admin access for module managers (ported from the Gantry 5.6.6 security fixes,
 * upstream 10906f2a9). Joomla users who may only manage modules open the Genesis admin from the
 * particle module editor: they reach the few JSON views it needs, nothing else, and HTML pages are
 * not returned as JSON for them. The Joomla entry point (com_genesis/admin/genesis.php) applies the
 * gate: tests/php83/SecurityHardeningSourceTest checks it, tests/e2e exercises it in Joomla.
 */
final class RestrictedAdminAccessTest extends IntegrationTestCase
{
    /**
     * @return array<string,array{string,string,string}>
     */
    public static function allowedRequests(): array
    {
        return [
            'particle list' => ['particle', 'json', 'GET'],
            'particle render' => ['particle/logo', 'json', 'POST'],
            'particle validate' => ['particle/logo/validate', 'json', 'POST'],
            'font picker' => ['fontpicker', 'json', 'GET'],
            'icons' => ['icons', 'json', 'GET'],
            'file picker' => ['filepicker', 'json', 'POST'],
            'file picker upload' => ['filepicker/upload/abc', 'json', 'POST'],
            'file picker display' => ['filepicker/display/images/a.png', 'json', 'GET'],
            'format case' => ['icons', 'JSON', 'post'],
        ];
    }

    /**
     * @dataProvider allowedRequests
     */
    public function testModuleEditorViewsAreAllowed(string $view, string $format, string $method): void
    {
        self::assertTrue(ModuleEditorAccess::isAllowed($view, $format, $method));
    }

    /**
     * @return array<string,array{string,string,string}>
     */
    public static function deniedRequests(): array
    {
        return [
            'html format' => ['particle', 'html', 'GET'],
            'configurations' => ['configurations', 'json', 'GET'],
            'configurations save' => ['configurations/default/styles', 'json', 'POST'],
            'layouts' => ['layouts', 'json', 'GET'],
            'menu' => ['menu', 'json', 'GET'],
            'themes' => ['themes', 'json', 'GET'],
            'import' => ['import', 'json', 'POST'],
            'devprod' => ['devprod', 'json', 'POST'],
            'particle delete' => ['particle/foo', 'json', 'DELETE'],
            'particle put' => ['particle/foo', 'json', 'PUT'],
            'particle deep' => ['particle/a/b/c', 'json', 'POST'],
            'file picker delete' => ['filepicker/abc', 'json', 'DELETE'],
            'file picker patch' => ['filepicker/x', 'json', 'PATCH'],
            'traversal' => ['particle/../configurations', 'json', 'GET'],
            'encoded traversal' => ['filepicker/display/%2e%2e/configuration.php', 'json', 'GET'],
            'dot traversal' => ['filepicker/display/....//configuration.php', 'json', 'GET'],
            'backslash' => ['particle\\foo', 'json', 'GET'],
            'nul' => ["particle\0", 'json', 'GET'],
            'empty' => ['', 'json', 'GET'],
            'slashes only' => ['//', 'json', 'GET'],
        ];
    }

    /**
     * @dataProvider deniedRequests
     */
    public function testEverythingElseIsDenied(string $view, string $format, string $method): void
    {
        self::assertFalse(ModuleEditorAccess::isAllowed($view, $format, $method));
    }

    public function testRestrictedAccessGetsNoHtmlPagesAsJson(): void
    {
        $router = new TestRouter($this->genesis);

        // Without a JSON controller, JSON requests fall back to the HTML controller ...
        try {
            $router->execute('about', 'GET', [], [], 'json');
        } catch (\Throwable $e) {
            self::assertNotSame('Page Not Found', $e->getMessage(), 'Unrestricted JSON requests fall back to the HTML page.');
        }

        // ... but not for restricted (module manager) access.
        $this->genesis['admin.restricted'] = true;
        try {
            $router->execute('about', 'GET', [], [], 'json');
            self::fail('HTML page returned as JSON for restricted access.');
        } catch (\RuntimeException $e) {
            self::assertSame(404, $e->getCode());
            self::assertSame('Page Not Found', $e->getMessage());
        }
    }
}

/**
 * Admin router without a CMS.
 */
final class TestRouter extends Router
{
    protected function boot(): mixed
    {
        return $this;
    }

    protected function checkSecurityToken(): bool
    {
        return true;
    }
}
