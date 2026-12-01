<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Support;

use Genesis\Admin\Theme as AdminTheme;

/**
 * Renders administration templates (platforms/common/templates) the way the
 * platform admin routers set them up. For IntegrationTestCase subclasses,
 * after bootTheme().
 */
trait RendersAdmin
{
    protected function adminTheme(): AdminTheme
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

    /**
     * Renders blueprint fields as the settings pages do (forms/fields.html.twig):
     * values are read from $data and $defaults at "<prefix><field name>".
     *
     * @param array<string, array> $fields   blueprint fields by name
     * @param array                $data     saved configuration (full tree, e.g. ['particles' => ['test' => [...]]])
     * @param array                $defaults default configuration (full tree)
     * @param array                $context  other template variables (overrideable, skip, ...)
     */
    protected function renderFields(array $fields, array $data = [], array $defaults = [], array $context = [], string $prefix = 'particles.test.'): string
    {
        if (!isset($this->genesis['admin.theme'])) {
            $this->adminTheme();
        }

        return $this->genesis['admin.theme']->render('@genesis-admin/forms/fields.html.twig', $context + [
            'blueprints' => ['fields' => $fields],
            'data' => $data,
            'defaults' => $defaults,
            'prefix' => $prefix,
            'scope' => $prefix,
            'overrideable' => false,
            'skip' => [],
            'route' => 'configurations.default.settings',
        ]);
    }
}
