<?php

namespace Genesis\Tests\PHP83;

use PHPUnit\Framework\TestCase;

/**
 * Argon for phpBB: the white text of phpBB's buttons (Post a reply, form buttons, the current page of the
 * pagination) on Argon's accent colour was 2.5:1 (WCAG 2.1 AA needs 4.5:1; found by the phpBB end-to-end
 * accessibility scan). The compiled stylesheet (the SCSS compiles to the same colours) must reach 4.5:1.
 */
final class PhpbbArgonButtonContrastTest extends TestCase
{
    // The rules are scoped to phpBB's page (#phpbb, overall_header.html); the main toolbar action is a link button.
    private const SELECTORS = [
        '#phpbb a.button1',
        '#phpbb a.button1:hover',
        '#phpbb .pagination li.active span',
        '#phpbb .pagination li a:hover',
        '#phpbb .action-bar a.button:not(.button-icon-only):not(.button-search-end)',
        '#phpbb .action-bar a.button:not(.button-icon-only):not(.button-search-end):hover',
    ];

    public function testWhiteButtonTextReachesAa(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/themes/argon/phpbb/css-compiled/argon-phpbb.css');
        preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER);

        foreach (self::SELECTORS as $selector) {
            $found = false;
            foreach ($rules as [, $selectors, $body]) {
                $list = array_map('trim', explode(',', $selectors));
                if (!in_array($selector, $list, true)) {
                    continue;
                }
                $found = true;
                self::assertMatchesRegularExpression('/(?<![-\w])color:\s*#fff(fff)?;/i', $body, $selector);
                self::assertMatchesRegularExpression('/(?<![-\w])background:\s*(#[0-9a-f]{6})/i', $body, $selector);
                preg_match('/(?<![-\w])background:\s*(#[0-9a-f]{6})/i', $body, $match);
                $contrast = $this->contrastWithWhite($match[1]);
                self::assertGreaterThanOrEqual(4.5, $contrast, "{$selector}: white on {$match[1]}");
            }
            self::assertTrue($found, "rule {$selector}");
        }
    }

    public function testTheScssUsesTheDarkenedButtonBackground(): void
    {
        $scss = (string) file_get_contents(dirname(__DIR__, 2) . '/themes/argon/phpbb/scss/_phpbb.scss');

        self::assertStringContainsString('$phpbb-button-background: phpbb-readable-background($accent-color-1, 16%);', $scss);
        self::assertSame(3, substr_count($scss, 'background: $phpbb-button-background;'));
    }

    /**
     * The accent is an outline setting compiled at run time (scssphp): white button text stays at
     * 4.5:1 or more for light accents too, and the default accent keeps its colour.
     */
    public function testWhiteButtonTextReachesAaForAnyAccent(): void
    {
        $root = dirname(__DIR__, 2);
        $autoload = $root . '/platforms/phpbb/genesis/vendor/autoload.php';
        if (!is_file($autoload)) {
            self::markTestSkipped('The phpBB extension dependencies (scssphp) are installed by bin/composer-install.');
        }
        require_once $autoload;

        $compiler = new \ScssPhp\ScssPhp\Compiler();
        $compiler->setImportPaths([$root . '/themes/argon/phpbb/scss', $root . '/engines/common/genesis-core/scss', $root . '/themes/argon/common/scss']);
        $colours = [];
        foreach (['#4db2b3', '#a8e6e6', '#ffd400', '#f0f0f0', '#ffffff', '#ff7f50'] as $accent) {
            $css = $compiler->compileString("\$accent-color-1: {$accent};\n@import 'argon-phpbb';")->getCss();
            self::assertSame(1, preg_match('/#phpbb input\[type=submit\], #phpbb input\[type=button\], #phpbb input\[type=reset\] \{[^}]*?background: (#[0-9a-f]{6})/i', $css, $match), $accent);
            self::assertGreaterThanOrEqual(4.5, $this->contrastWithWhite($match[1]), "accent {$accent}: white on {$match[1]}");
            $colours[$accent] = strtolower($match[1]);
        }
        self::assertSame('#347a7a', $colours['#4db2b3'], 'The default accent keeps its button colour (16% darker).');
    }

    private function contrastWithWhite(string $hex): float
    {
        $channel = static function (int $value): float {
            $c = $value / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        [$r, $g, $b] = array_map('hexdec', str_split(ltrim($hex, '#'), 2));
        $luminance = 0.2126 * $channel($r) + 0.7152 * $channel($g) + 0.0722 * $channel($b);

        return 1.05 / ($luminance + 0.05);
    }
}
