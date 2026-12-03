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

        self::assertStringContainsString('$phpbb-button-background: darken($accent-color-1, 16%);', $scss);
        self::assertSame(3, substr_count($scss, 'background: $phpbb-button-background;'));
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
