<?php

namespace Genesis\Tests\PHP83;

use PHPUnit\Framework\TestCase;

/**
 * The administration's themes list shows each theme's thumbnail (details.images.thumbnail of theme.yaml).
 *
 * Argon for phpBB had none, and the themes list then loaded http://www.placehold.it/206x150/f4f4f4: a request
 * to another site (plain HTTP, a service that no longer answers) from the administration, which the browser
 * blocked (found by the phpBB end-to-end tests).
 */
final class ThemeThumbnailTest extends TestCase
{
    public function testThemesListLoadsNoImageFromAnotherSite(): void
    {
        $root = dirname(__DIR__, 2);
        $templates = [
            'platforms/common/templates/pages/themes/themes.html.twig',
            'platforms/phpbb/genesis/admin/common/templates/pages/themes/themes.html.twig',
            'platforms/phpbb/genesis/admin/templates/pages/themes/themes.html.twig',
        ];

        foreach ($templates as $template) {
            $source = (string) file_get_contents($root . '/' . $template);
            self::assertStringContainsString('theme.thumbnail', $source, $template);
            self::assertDoesNotMatchRegularExpression('#(?:https?:)?//[a-z0-9.-]+\.[a-z]{2,}/#i', $source, $template);
        }
    }

    public function testEveryPlatformThemeHasAThumbnailThatExists(): void
    {
        $root = dirname(__DIR__, 2);
        $missing = [];
        foreach (glob($root . '/themes/*/*/genesis/theme.yaml') ?: [] as $file) {
            $platformDir = dirname($file, 2);
            $theme = basename(dirname($platformDir));
            $platform = basename($platformDir);
            if ($platform === 'common' || str_ends_with($theme, '-child')) {
                continue;
            }
            $relative = $theme . '/' . $platform;
            if (!preg_match('/^\s+thumbnail:\s*[\'"]?([^\'"\r\n]+)/m', (string) file_get_contents($file), $match)) {
                $missing[] = "{$relative}: no details.images.thumbnail";
                continue;
            }
            $image = trim($match[1]);
            if (!is_file($platformDir . '/' . $image) && !is_file(dirname($platformDir) . '/common/' . $image)) {
                $missing[] = "{$relative}: {$image} does not exist";
            }
        }

        self::assertSame([], $missing);
    }
}
