<?php

namespace Genesis\Tests\PHP83;

use PHPUnit\Framework\TestCase;

/**
 * Every Joomla template installs as templates/tpl_<theme>, which the deploy
 * tooling, update servers and package installer all rely on.
 */
final class JoomlaTemplateIdentityTest extends TestCase
{
    public function testEveryJoomlaTemplateUsesTheTplThemeIdentity(): void
    {
        $root = dirname(__DIR__, 2);
        $manifests = glob($root . '/themes/*/joomla/templateDetails.xml') ?: [];
        self::assertNotEmpty($manifests);

        foreach ($manifests as $manifest) {
            $theme = basename(dirname($manifest, 2));
            // Skeletons such as themes/base are not built as Joomla templates.
            if (!is_file(dirname($manifest) . '/genesis/theme.yaml')) {
                continue;
            }

            $xml = simplexml_load_file($manifest);
            self::assertNotFalse($xml, $manifest);

            self::assertSame('tpl_' . $theme, (string) $xml->name, $manifest);

            $yaml = (string) file_get_contents(dirname($manifest) . '/genesis/theme.yaml');
            self::assertMatchesRegularExpression('/^\s+parent: tpl_' . preg_quote($theme, '/') . '\s*$/m', $yaml, $theme);

            foreach (glob(dirname($manifest) . '/language/*/*.ini') ?: [] as $language) {
                self::assertStringNotContainsString('tmpl_', basename($language), $language);
            }
        }
    }
}
