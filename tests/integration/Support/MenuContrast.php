<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Support;

/**
 * Text and indicator contrast of the main menu of a rendered page: its top-level items and its first dropdown on a
 * desktop (1440 px) and the mobile menu in the offcanvas panel (375 px), computed with CssCascade from the page's
 * stylesheets.
 *
 * The page is prepared as the browser shows it: the first dropdown open (Bootstrap's .show), and below the
 * mobile menu breakpoint the menu list moved into #g-mobilemenu-container with its dropdowns as open
 * collapses and the offcanvas shown (assets/common/application/menu/index.js). An active item and a parent
 * item with its submenu indicator are added to the dropdown, so every theme is checked with the same items.
 *
 * The top-level items on a desktop are checked on the page with every dropdown closed: an item (normal and under
 * the pointer), an active item (the menu's own, else one added) and the parent item whose dropdown is open (the
 * "selected" item: Bootstrap's .show and aria-expanded on its toggle and its dropdown, the pointer elsewhere).
 */
final class MenuContrast
{
    /** A minimal user agent stylesheet (only what the checks read; element selectors, lowest specificity). */
    private const USER_AGENT = 'html{color:canvastext} a{color:linktext} button{color:buttontext;background-color:buttonface}'
        . ' head,script,style,template,[hidden]{display:none} div,section,nav,ul,li,header,footer,main,aside{display:block}';

    /**
     * @param string $html the rendered page
     * @param list<string> $stylesheets its CSS texts in document order
     * @param list<string> $imageFolders folders that the url()s of background images are resolved against
     * @return array<string, array{text: string, background: string, ratio: float, minimum: float, image: ?string, translucent: bool, rules: string}|string>
     *         check name => measured colours, or a string when the element is missing or not rendered
     */
    public static function measure(string $html, array $stylesheets, array $imageFolders = []): array
    {
        $results = [];
        foreach (['desktop' => 1440.0, 'top-level' => 1440.0, 'mobile' => 375.0] as $mode => $width) {
            $document = new \DOMDocument();
            libxml_use_internal_errors(true);
            $document->loadHTML($html, LIBXML_NOERROR);
            libxml_clear_errors();
            $xpath = new \DOMXPath($document);

            $items = $mode === 'top-level' ? self::prepareTopLevel($xpath) : self::prepare($document, $xpath, $mode);
            if (is_string($items)) {
                $results[$mode === 'top-level' ? 'desktop top-level' : $mode] = $items;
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
            if ($mode === 'top-level') {
                $checks = [
                    'link' => [$title($items['top']), false, null],
                    // The pointer over the item's title (the title, its link and their ancestors are hovered).
                    'link hover' => [$title($items['top']), false, $title($items['top'])],
                    'active link' => [$title($items['top active']), false, null],
                ];
                if (isset($items['selected'])) {
                    $checks['selected link'] = [$title($items['selected']), false, null];
                }
            } elseif (isset($items['top'])) {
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
                $key = $mode === 'top-level' ? "desktop top-level {$name}" : "{$mode} {$name}";
                // Hidden menus are checked too (Calypso's menu is in a sidebar panel that its toggle shows).
                $css->setHover($hover ? [$hover] : []);
                $color = $glyph ? $css->glyphColor($element) : $css->color($element);
                if ($color === null) {
                    $results[$key] = 'no glyph';
                    continue;
                }
                [$background, $image] = $css->background($element);
                $ratio = CssCascade::contrast($color, $background);
                if ($mode === 'top-level') {
                    // A top-level item may be over a background image (a header picture): every colour it paints
                    // counts, the lowest contrast is the result.
                    [$backdrops, $image] = $css->backdrops($element, static fn (string $layer): ?array => BackgroundImages::paint($layer, $imageFolders));
                    $ratio = INF;
                    foreach ($backdrops as $backdrop) {
                        if (CssCascade::contrast($color, $backdrop) < $ratio) {
                            [$ratio, $background] = [CssCascade::contrast($color, $backdrop), $backdrop];
                        }
                    }
                }
                $results[$key] = [
                    'text' => CssCascade::hex($color),
                    'background' => CssCascade::hex($background),
                    'ratio' => round($ratio, 2),
                    'minimum' => $glyph ? 3.0 : 4.5,
                    'image' => $image ? self::describe($image) : null,
                    // The dropdown and the offcanvas panel are positioned over the page: what shows through a
                    // translucent background depends on the page under them.
                    // Top-level items: the backgrounds of their ancestors are what is behind them (a header that a
                    // theme positions over the page content shows that content; the page's colour stands for it).
                    'translucent' => $mode !== 'top-level' && !$css->isOpaqueUpTo($element, $mode === 'desktop' ? $items['dropdown'] : $items['panel']),
                    'rules' => self::origins($css, $element, $glyph),
                ];
            }
        }

        return $results;
    }

    /**
     * The page prepared as the contrast checks see it, for each width: the first dropdown open with an added active
     * item and nested parent item (desktop, 1440 px), the menu in the shown offcanvas panel (mobile, 375 px).
     *
     * @return array<string, array{0: \DOMDocument, 1: float}> mode => prepared document, viewport width
     */
    public static function openMenus(string $html): array
    {
        $documents = [];
        foreach (['desktop' => 1440.0, 'mobile' => 375.0] as $mode => $width) {
            $document = new \DOMDocument();
            libxml_use_internal_errors(true);
            $document->loadHTML($html, LIBXML_NOERROR);
            libxml_clear_errors();
            self::prepare($document, new \DOMXPath($document), $mode);
            $documents[$mode] = [$document, $width];
        }

        return $documents;
    }

    /** The minimal user agent stylesheet that the checks put before the page's stylesheets. */
    public static function userAgent(): string
    {
        return self::USER_AGENT;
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
     * The top-level items of the main menu on a desktop, every dropdown closed: an item that is neither active nor
     * a parent if there is one, an active item (a copy of that item made active if the menu has none) and the first
     * parent item with its dropdown open (absent if no item has a dropdown).
     *
     * @return array<string, \DOMElement>|string the items to check, or why there are none
     */
    private static function prepareTopLevel(\DOMXPath $xpath): array|string
    {
        $class = static fn (string $name): string => "contains(concat(' ', normalize-space(@class), ' '), ' {$name} ')";
        $menus = "//*[{$class('g-main-nav')}][not(ancestor::*[@id='g-offcanvas'])][.//*[{$class('g-toplevel')}]]";
        $nav = self::first($xpath, "{$menus}[@data-g-mobile-target]") ?? self::first($xpath, $menus);
        $top = $nav ? self::first($xpath, ".//ul[{$class('g-toplevel')}]", $nav) : null;
        $first = $top ? self::first($xpath, './li', $top) : null;
        if ($top === null || $first === null) {
            return 'no menu';
        }
        $item = self::first($xpath, "./li[not({$class('active')})][not({$class('g-parent')})]", $top)
            ?? self::first($xpath, "./li[not({$class('active')})]", $top) ?? $first;
        $active = self::first($xpath, "./li[{$class('active')}]", $top);
        if ($active === null) {
            $active = $item->cloneNode(true);
            assert($active instanceof \DOMElement);
            self::addClass($active, 'active');
            $top->appendChild($active);
        }
        $items = ['top' => $item, 'top active' => $active];

        $parent = self::first($xpath, "./li[{$class('g-parent')}][./*[{$class('g-dropdown')}]]", $top);
        if ($parent !== null) {
            // Bootstrap's Dropdown marks its toggle (the item's container, or the indicator button next to its link)
            // and the dropdown as shown.
            foreach ($xpath->query('./*[@data-bs-toggle] | ./*/*[@data-bs-toggle]', $parent) ?: [] as $toggle) {
                if ($toggle instanceof \DOMElement) {
                    $toggle->setAttribute('class', trim(str_replace(' collapsed ', ' ', ' ' . $toggle->getAttribute('class') . ' ')) . ' show');
                    $toggle->setAttribute('aria-expanded', 'true');
                }
            }
            $dropdown = self::first($xpath, "./*[{$class('g-dropdown')}]", $parent);
            if ($dropdown !== null) {
                self::addClass($dropdown, 'show');
            }
            $items['selected'] = $parent;
        }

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
