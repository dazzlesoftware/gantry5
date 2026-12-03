<?php

namespace Genesis\Tests\PHP83;

use PHPUnit\Framework\TestCase;

/**
 * The submenu indicator of a parent item inside a desktop dropdown.
 *
 * Genesis' menu (engines/common/genesis-core/particles/menu.html.twig) renders the submenu toggle of a link item
 * as a <button class="g-menu-parent-indicator dropdown-toggle"> next to the link; Gantry had the indicator inside
 * the link. The themes colour the links of their dropdowns, not the dropdown, so the toggle inherited the dropdown's
 * colour: Bootstrap's dark body text (.dropdown-menu), dark on the dark dropdowns of these themes (1.1:1 to 2.8:1,
 * measured with each theme's default colours). Each now gives the toggle the colour of its link, also on hover and
 * for the active item. Themes whose dropdowns are light are unchanged.
 */
final class ThemeSubmenuIndicatorColourTest extends TestCase
{
    private const THEMES = __DIR__ . '/../../themes';

    /** Theme => [file, link colour, hover/active colour]. */
    private const FIXED = [
        'argon' => ['sections/_navigation.scss', '$navigation-text-color', '$accent-color-1'],
        'carmine' => ['sections/_navigation.scss', '$navigation-text-color', '$white'],
        'mosaic' => ['sections/_navigation.scss', '$white', 'lighten($accent-color-1, 25%)'],
        'quark' => ['sections/_navigation.scss', 'textcolor-tint($navigation-background, 50%)', '$accent-color-2'],
        'valora' => ['sections/_navigation.scss', 'darken($navigation-text-color, 45%)', '$white'],
        'celestia' => ['sections/_navigation.scss', '$navigation-text-color', null],
        'apex' => ['styles/_menu.scss', '$menustyle-sublevel-text-color', '$menustyle-sublevel-text-color-active'],
        'cadence' => ['styles/_menu.scss', '$menustyle-sublevel-text-color', '$menustyle-sublevel-text-color-active'],
        'summit' => ['styles/_menu.scss', '$menustyle-sublevel-text-color', '$menustyle-sublevel-text-color-active'],
    ];

    public function testTheSubmenuToggleHasTheColourOfItsLink(): void
    {
        foreach (self::FIXED as $theme => [$file, $color, $hover]) {
            $scss = (string) file_get_contents(self::THEMES . "/{$theme}/common/scss/{$theme}/{$file}");
            $sublevel = substr($scss, (int) strpos($scss, '.g-sublevel {'));
            $indicator = '> \.g-menu-parent-indicator(\.dropdown-toggle)? \{\s*color: ' . preg_quote($color, '/') . ';';
            self::assertMatchesRegularExpression("/{$indicator}/", $sublevel, "{$theme}: the toggle in the link colour");
            if ($hover !== null) {
                $hoverRule = '> \.g-menu-parent-indicator(\.dropdown-toggle)? \{\s*color: ' . preg_quote($hover, '/') . ';';
                self::assertMatchesRegularExpression("/{$hoverRule}/", $sublevel, "{$theme}: hover/active");
            }
        }
    }

    /**
     * Argon draws its top-level indicator as a rotated border chevron; a descendant selector drew that box around
     * the caret of every parent item in the dropdowns too (a shapeless mark next to "Genesis Test Category").
     */
    public function testArgonsTopLevelChevronIsNotDrawnInTheDropdowns(): void
    {
        $scss = (string) file_get_contents(self::THEMES . '/argon/common/scss/argon/sections/_mainnav.scss');
        self::assertStringNotContainsString('&.g-parent .g-menu-parent-indicator:after', $scss);
        self::assertStringContainsString("&.g-parent > .g-menu-parent-indicator:after,\n            &.g-parent > .g-menu-item-container > .g-menu-parent-indicator:after {", str_replace("\r\n", "\n", $scss));

        $css = (string) file_get_contents(self::THEMES . '/argon/common/css-compiled/argon.css');
        self::assertStringNotContainsString('.g-main-nav .g-toplevel > li.g-parent .g-menu-parent-indicator:after', $css);
        self::assertStringContainsString('.g-main-nav .g-toplevel > li.g-parent > .g-menu-parent-indicator:after, .g-main-nav .g-toplevel > li.g-parent > .g-menu-item-container > .g-menu-parent-indicator:after {', $css);
    }

    public function testArgonsCompiledStylesheetHasTheRules(): void
    {
        $css = str_replace("\r\n", "\n", (string) file_get_contents(self::THEMES . '/argon/common/css-compiled/argon.css'));
        self::assertStringContainsString("#g-navigation .g-main-nav .g-sublevel > li > .g-menu-parent-indicator {\n  color: #ffffff;\n}", $css);
        self::assertStringContainsString('#g-navigation .g-main-nav .g-sublevel > li:hover > .g-menu-parent-indicator, #g-navigation .g-main-nav .g-sublevel > li.active > .g-menu-parent-indicator {', $css);
    }
}
