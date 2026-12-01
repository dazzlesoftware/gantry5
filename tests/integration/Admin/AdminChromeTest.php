<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin;

use Genesis\Admin\Theme as AdminTheme;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * The administration page chrome loads the icon fonts chosen in the outline's
 * page settings. Admin pages outside an outline (themes, about, menu editor)
 * have no current outline: reading genesis.config there failed with
 * "Please set current configuration before using $genesis["config"]".
 */
final class AdminChromeTest extends IntegrationTestCase
{
    public function testPagesWithoutAnOutlineUseTheDefaultOutlineSettings(): void
    {
        $this->bootTheme();
        unset($this->genesis['configuration']);

        $html = $this->adminTheme()->render('@genesis-admin/partials/base.html.twig', ['location' => 'themes']);

        self::assertStringContainsString('lucide-icons.css', $html, 'Icon fonts are enabled by default.');
        self::assertFalse(isset($this->genesis['configuration']), 'No outline was selected implicitly.');
    }

    public function testOutlinePagesUseTheirOutlineSettings(): void
    {
        $this->siteFile('theme/config/46/page/lucide.yaml', "enable: false\n");
        $this->siteFile('theme/config/46/index.yaml', "name: '46'\n");
        $this->bootTheme('46');

        $html = $this->adminTheme()->render('@genesis-admin/partials/base.html.twig', ['location' => 'configurations']);

        self::assertStringNotContainsString('lucide-icons.css', $html, 'The outline disabled Lucide icons.');
        self::assertStringContainsString('tabler-icons.css', $html);
    }

    private function adminTheme(): AdminTheme
    {
        // Test platform admin (its partials/page.html.twig), then the shared administration.
        $theme = new AdminTheme(GENESIS_ROOT . '/tests/integration/Support/admin');
        $this->genesis['locator']->addPath('genesis-admin', '', ['platforms/common']);
        $this->genesis['admin.theme'] = $theme;

        // Set by the platform admin routers (e.g. src/platforms/joomla/classes/Genesis/Admin/Router.php).
        $this->genesis['base_url'] = '/admin/index.php?option=com_genesis';
        $this->genesis['ajax_suffix'] = '&format=json';
        $this->genesis['ajax_nonce'] = 'test-nonce';
        $this->genesis['routes'] = ['1' => '&view=%s&theme=test', 'themes' => '&view=themes', 'picker/layouts' => '&view=layouts&theme=test'];

        return $theme;
    }
}
