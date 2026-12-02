<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin;

use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;
use Symfony\Component\Yaml\Yaml;

/**
 * Accessibility of the administration markup that the end-to-end axe scans of the layout
 * manager reported (tests/e2e/support/a11y-baseline.ts, area "admin"), checked on the rendered
 * pages without a browser:
 *
 * - list: the header menu (`.genesis-content > ul`) had a `<li role="presentation">` (the Extras
 *   popover): a list may only contain list items.
 * - aria-allowed-attr: popover triggers had aria-haspopup/aria-expanded on elements whose role
 *   does not allow them (role="presentation", a plain div).
 * - label / aria-required-parent: the outline selector (selectize) had a search input without a
 *   name and selected items with role="treeitem" outside a tree. The script side is tested in
 *   tests/js/admin/ui/selectize.test.js; here the selector gives the name to copy.
 * - focusable elements hidden from assistive technology (edit title icons: aria-hidden with
 *   tabindex="0").
 */
final class AdminAccessibilityMarkupTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    /** Roles that allow aria-haspopup and aria-expanded (WAI-ARIA 1.2) for the elements used here. */
    private const POPUP_ROLES = ['button', 'link', 'combobox', 'menuitem', 'tab', 'treeitem'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->siteFile('theme/config/default/layout.yaml', Yaml::dump(['version' => 3, 'preset' => ['name' => 'test'], 'layout' => ['/header/' => []]], 10));
        $this->siteFile('theme/config/blog/index.yaml', "name: blog\n");
        $this->siteFile('theme/config/blog/layout.yaml', Yaml::dump(['version' => 3, 'preset' => ['name' => 'test'], 'layout' => ['/header/' => []]], 10));
        $this->nextRequest();
    }

    public function testTheHeaderMenuOnlyContainsListItems(): void
    {
        $xpath = $this->page('configurations/default/layout');

        $menus = $xpath->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' genesis-content ')]/ul");
        self::assertGreaterThan(0, $menus->length, 'The header menu is rendered.');
        foreach ($menus as $menu) {
            foreach ($menu->childNodes as $child) {
                if ($child instanceof \DOMElement) {
                    self::assertSame('li', $child->tagName, 'Only list items in the header menu.');
                    self::assertFalse($child->hasAttribute('role'), 'The list items keep their listitem role: ' . $child->getAttribute('class'));
                }
            }
        }

        // The Extras popover is opened by its link, which carries the popup state.
        $extras = $xpath->query('//li[@data-g-extras]')->item(0);
        self::assertInstanceOf(\DOMElement::class, $extras);
        $link = $xpath->query('./a', $extras)->item(0);
        self::assertInstanceOf(\DOMElement::class, $link);
        self::assertSame('true', $link->getAttribute('aria-haspopup'));
        self::assertSame('false', $link->getAttribute('aria-expanded'));
    }

    public function testPopupAttributesAreOnlyOnRolesThatAllowThem(): void
    {
        $xpath = $this->page('configurations/default/layout');

        $popups = $xpath->query('//*[@aria-haspopup or @aria-expanded]');
        self::assertGreaterThan(0, $popups->length);
        foreach ($popups as $element) {
            \assert($element instanceof \DOMElement);
            $role = $element->getAttribute('role') ?: match ($element->tagName) {
                'a' => $element->hasAttribute('href') ? 'link' : '',
                'button' => 'button',
                'select' => 'combobox',
                default => '',
            };
            self::assertContains($role, self::POPUP_ROLES, 'aria-haspopup/aria-expanded on <' . $element->tagName . ' class="' . $element->getAttribute('class') . '">');
        }

        // The Clear popovers of the layout manager are keyboard operable buttons, named by their text.
        $triggers = $xpath->query("//*[contains(@class, 'main-block') or contains(@class, 'g-footer-actions')]//*[@data-g-popover]");
        self::assertSame(2, $triggers->length, 'Top and bottom Clear menus.');
        foreach ($triggers as $trigger) {
            \assert($trigger instanceof \DOMElement);
            self::assertSame('button', $trigger->getAttribute('role'));
            self::assertSame('0', $trigger->getAttribute('tabindex'));
            self::assertStringContainsString('Clear', trim($trigger->textContent));
        }

        // Menu entries are named by (at least) their visible text.
        foreach ($xpath->query('//a[@data-lm-clear]') as $link) {
            \assert($link instanceof \DOMElement);
            self::assertStringContainsString(trim($link->textContent), $link->getAttribute('aria-label'));
        }
    }

    public function testTheOutlineSelectorIsNamed(): void
    {
        $xpath = $this->page('configurations/default/layout');

        $selector = $xpath->query("//select[@id='configuration-selector']")->item(0);
        self::assertInstanceOf(\DOMElement::class, $selector);
        self::assertSame('Outlines', $selector->getAttribute('aria-label'), 'The name the selectize search input takes.');
    }

    public function testFocusableElementsAreNotHiddenFromAssistiveTechnology(): void
    {
        // An outline other than the base outline has an editable title.
        $this->nextRequest('blog');
        $xpath = $this->page('configurations/blog/layout');

        self::assertGreaterThan(0, $xpath->query('//*[@data-title-edit]')->length, 'The edit title icon is rendered.');
        self::assertSame(0, $xpath->query("//*[@aria-hidden='true'][@tabindex and @tabindex!='-1']")->length, 'Focusable elements with aria-hidden="true".');
        foreach ($xpath->query('//*[@data-title-edit][@tabindex]') as $icon) {
            \assert($icon instanceof \DOMElement);
            self::assertSame('button', $icon->getAttribute('role'));
            self::assertNotSame('', $icon->getAttribute('aria-label'));
        }
    }

    /**
     * Templates of the administration, not rendered by the pages above (modals, menu editor,
     * field templates): no focusable element is hidden from assistive technology.
     */
    public function testNoTemplateHidesAFocusableElement(): void
    {
        $offenders = [];
        foreach (['platforms/common/templates', 'platforms/grav/genesis/admin/templates', 'platforms/phpbb/genesis/admin/templates'] as $root) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(GENESIS_ROOT . '/' . $root, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if (!str_ends_with($file->getFilename(), '.twig')) {
                    continue;
                }
                if (preg_match_all('/<[a-z]+\b[^>]*\baria-hidden="true"[^>]*>/i', (string) file_get_contents($file->getPathname()), $tags)) {
                    foreach ($tags[0] as $tag) {
                        if (preg_match('/\btabindex="0"/', $tag)) {
                            $offenders[] = substr(str_replace('\\', '/', $file->getPathname()), strlen(GENESIS_ROOT) + 1) . ': ' . $tag;
                        }
                    }
                }
            }
        }

        self::assertSame([], $offenders);
    }

    private function page(string $view): \DOMXPath
    {
        // A full page (not an AJAX request): with the header and the navigation.
        $html = $this->adminRequest('GET', $view)->getContent();

        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>');
        libxml_clear_errors();

        return new \DOMXPath($document);
    }
}
