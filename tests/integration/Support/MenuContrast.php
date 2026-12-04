<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Support;

/**
 * Text and indicator contrast of the main menu of a rendered page: its first dropdown on a desktop (1440 px)
 * and the mobile menu in the offcanvas panel (375 px), computed with CssCascade from the page's stylesheets.
 *
 * The page is prepared as the browser shows it: the first dropdown open (Bootstrap's .show), and below the
 * mobile menu breakpoint the menu list moved into #g-mobilemenu-container with its dropdowns as open
 * collapses and the offcanvas shown (assets/common/application/menu/index.js). An active item and a parent
 * item with its submenu indicator are added to the dropdown, so every theme is checked with the same items.
 */
final class MenuContrast
{
    /** A minimal user agent stylesheet (only what the checks read; element selectors, lowest specificity). */
    private const USER_AGENT = 'html{color:canvastext} a{color:linktext} button{color:buttontext;background-color:buttonface}'
        . ' head,script,style,template,[hidden]{display:none} div,section,nav,ul,li,header,footer,main,aside{display:block}';

    /**
     * @param string $html the rendered page
     * @param list<string> $stylesheets its CSS texts in document order
     * @return array<string, array{text: string, background: string, ratio: float, minimum: float, image: ?string, translucent: bool, rules: string}|string>
     *         check name => measured colours, or a string when the element is missing or not rendered
     */
    public static function measure(string $html, array $stylesheets): array
    {
        $results = [];
        foreach (['desktop' => 1440.0, 'mobile' => 375.0] as $mode => $width) {
            $document = new \DOMDocument();
            libxml_use_internal_errors(true);
            $document->loadHTML($html, LIBXML_NOERROR);
            libxml_clear_errors();
            $xpath = new \DOMXPath($document);

            $items = self::prepare($document, $xpath, $mode);
            if (is_string($items)) {
                $results[$mode] = $items;
                continue;
            }
            $css = new CssCascade(array_merge([self::USER_AGENT], $stylesheets), $width);

            $title = static fn (\DOMElement $item): \DOMElement => self::first($xpath, ".//*[contains(concat(' ', normalize-space(@class), ' '), ' g-menu-item-title ')]", $item->getElementsByTagName('a')->item(0) ?? $item) ?? $item;
            $checks = [];
            if (isset($items['offcanvas'])) {
                $checks['offcanvas text'] = [$items['offcanvas'], false, null];
            }
            if (isset($items['link'])) {
                $checks += [
                    'dropdown link' => [$title($items['link']), false, null],
                    'dropdown link hover' => [$title($items['link']), false, $items['link']->getElementsByTagName('a')->item(0)],
                    'dropdown active link' => [$title($items['active']), false, null],
                    'dropdown submenu indicator' => [$items['nested indicator'], true, null],
                ];
            }
            if (isset($items['top'])) {
                $checks += [
                    'top-level link' => [$title($items['top']), false, null],
                    'top-level link hover' => [$title($items['top']), false, $items['top']->getElementsByTagName('a')->item(0)],
                    'top-level active link' => [$title($items['top active']), false, null],
                    'top-level submenu indicator' => [$items['top indicator'], true, null],
                ];
            }
            if (isset($items['missing'])) {
                $results["{$mode} menu"] = $items['missing'];
            }
            foreach ($checks as $name => [$element, $glyph, $hover]) {
                // Hidden menus are checked too (Calypso's menu is in a sidebar panel that its toggle shows).
                $css->setHover($hover ? [$hover] : []);
                $color = $glyph ? $css->glyphColor($element) : $css->color($element);
                if ($color === null) {
                    $results["{$mode} {$name}"] = 'no glyph';
                    continue;
                }
                [$background, $image] = $css->background($element);
                $results["{$mode} {$name}"] = [
                    'text' => CssCascade::hex($color),
                    'background' => CssCascade::hex($background),
                    'ratio' => round(CssCascade::contrast($color, $background), 2),
                    'minimum' => $glyph ? 3.0 : 4.5,
                    'image' => $image ? self::describe($image) : null,
                    // The dropdown and the offcanvas panel are positioned over the page: what shows through a
                    // translucent background depends on the page under them.
                    'translucent' => !$css->isOpaqueUpTo($element, $mode === 'desktop' ? $items['dropdown'] : $items['panel']),
                    'rules' => self::origins($css, $element, $glyph),
                ];
            }
        }

        return $results;
    }

    /**
     * @return array<string, \DOMElement|string>|string the items to check (with "missing": why there is no menu to
     *         check), or why the page has nothing to check
     */
    private static function prepare(\DOMDocument $document, \DOMXPath $xpath, string $mode): array|string
    {
        $class = static fn (string $name): string => "contains(concat(' ', normalize-space(@class), ' '), ' {$name} ')";
        $offcanvas = $document->getElementById('g-offcanvas');
        $panel = [];
        if ($mode === 'mobile' && $offcanvas !== null) {
            self::addClass($offcanvas, 'show');
            $panel = ['panel' => $offcanvas, 'offcanvas' => self::first($xpath, ".//*[{$class('offcanvas-body')}]", $offcanvas) ?? $offcanvas];
        }
        // The menu the menu script moves into the offcanvas: the one flagged as the mobile target, else the first.
        $menus = "//*[{$class('g-main-nav')}][not(ancestor::*[@id='g-offcanvas'])][.//*[{$class('g-toplevel')}]]";
        $nav = self::first($xpath, "{$menus}[@data-g-mobile-target]") ?? self::first($xpath, $menus);
        $top = $nav ? self::first($xpath, ".//ul[{$class('g-toplevel')}]", $nav) : null;
        $parent = $top ? self::first($xpath, "./li[{$class('g-parent')}][./*[{$class('g-dropdown')}]]", $top) : null;
        if ($parent === null) {
            // No main menu with a dropdown in the layout (a vertical menu particle instead): the panel only.
            $missing = $nav === null ? 'no menu' : 'no dropdown';

            return $panel ? $panel + ['missing' => $missing] : $missing;
        }
        $dropdown = self::first($xpath, "./*[{$class('g-dropdown')}]", $parent);
        $sublevel = self::first($xpath, ".//ul[{$class('g-sublevel')}]", $dropdown);
        // The first menu item (not a theme's "back" item of a sliding menu).
        $link = $sublevel ? (self::first($xpath, "./li[{$class('g-menu-item')}]", $sublevel) ?? self::first($xpath, './li', $sublevel)) : null;
        if ($link === null) {
            return 'no dropdown item';
        }

        // An active item and a parent item with the submenu indicator of the menu's own parent item: the Genesis
        // menu particle's toggle button next to the link, or the indicator in the link of a theme's own menu.
        $active = $link->cloneNode(true);
        self::addClass($active, 'active');
        $sublevel->appendChild($active);
        $nested = $link->cloneNode(true);
        self::addClass($nested, 'g-parent g-menu-item-link-parent');
        $nestedLink = $nested->getElementsByTagName('a')->item(0);
        $prototype = self::first($xpath, "./*[{$class('g-menu-parent-indicator')}] | ./a/*[{$class('g-menu-parent-indicator')}]", $parent);
        $indicator = $prototype !== null ? $prototype->cloneNode(true) : $document->createElement('button');
        if ($prototype === null) {
            $indicator->setAttribute('class', 'g-menu-parent-indicator dropdown-toggle');
            $indicator->setAttribute('type', 'button');
        }
        if ($prototype !== null && $prototype->parentNode !== $parent) {
            $nestedLink->appendChild($indicator);
        } else {
            $nestedLink->parentNode->insertBefore($indicator, $nestedLink->nextSibling);
        }
        $sublevel->appendChild($nested);

        $items = ['link' => $link, 'active' => $active, 'nested indicator' => $indicator, 'dropdown' => $dropdown];
        if ($mode === 'desktop') {
            self::addClass($dropdown, 'show');

            return $items;
        }

        if ($offcanvas === null) {
            return 'no offcanvas';
        }
        $container = $document->getElementById('g-mobilemenu-container');
        if ($container === null) {
            $container = $document->createElement('div');
            $container->setAttribute('id', 'g-mobilemenu-container');
            $container->setAttribute('class', 'g-mobilemenu');
            self::first($xpath, ".//*[{$class('offcanvas-body')}]", $offcanvas)?->appendChild($container);
        }
        foreach ($xpath->query(".//li[{$class('g-parent')}]", $top) ?: [] as $item) {
            // Items with a Bootstrap toggle (the Genesis menu particle) get open collapses; the markup of other menus
            // (a theme's own menu particle) is left to the theme.
            $submenu = self::first($xpath, "./*[{$class('g-dropdown')}]", $item);
            if ($submenu !== null && self::first($xpath, './*[@aria-controls]', $item) !== null) {
                $submenu->setAttribute('class', trim(str_replace(' dropdown-menu ', ' ', ' ' . $submenu->getAttribute('class') . ' ')) . ' collapse show');
            }
        }
        self::addClass($nav, 'hidden');
        $container->insertBefore($top, $container->firstChild);

        $items += $panel;
        $items['top'] = self::first($xpath, "./li[not({$class('active')})]", $top) ?? $parent;
        $items['top active'] = self::first($xpath, "./li[{$class('active')}]", $top) ?? $parent;
        $items['top indicator'] = self::first($xpath, "./*[{$class('g-menu-parent-indicator')}]", $parent) ?? $indicator;

        return $items;
    }

    /**
     * The rules that gave the text (or glyph) its colour and the nearest background its colour.
     */
    private static function origins(CssCascade $css, \DOMElement $element, bool $glyph): string
    {
        $text = null;
        if ($glyph) {
            $text = $css->origin($element, 'color', 'after') ?? $css->origin($element, 'border-top-color', 'after');
        }
        for ($node = $element; $text === null && $node instanceof \DOMElement; $node = $node->parentNode) {
            $text = $css->origin($node, 'color');
        }
        $background = null;
        for ($node = $element; $background === null && $node instanceof \DOMElement; $node = $node->parentNode) {
            if ($css->backgroundColor($node)[3] > 0) {
                $background = $css->origin($node, 'background-color');
            }
        }

        return 'text: ' . ($text ?? 'initial') . '; background: ' . ($background ?? 'none');
    }

    private static function first(\DOMXPath $xpath, string $query, ?\DOMNode $context = null): ?\DOMElement
    {
        $node = $xpath->query($query, $context)?->item(0);

        return $node instanceof \DOMElement ? $node : null;
    }

    private static function addClass(\DOMElement $element, string $classes): void
    {
        $element->setAttribute('class', trim($element->getAttribute('class') . ' ' . $classes));
    }

    private static function describe(\DOMElement $element): string
    {
        return $element->tagName . ($element->getAttribute('id') !== '' ? '#' . $element->getAttribute('id') : '')
            . ($element->getAttribute('class') !== '' ? '.' . str_replace(' ', '.', trim($element->getAttribute('class'))) : '');
    }
}
