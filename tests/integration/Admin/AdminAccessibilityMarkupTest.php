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
        foreach (['platforms/common/templates', 'platforms/grav/genesis/admin/templates', 'platforms/phpbb/genesis/admin/templates', 'platforms/wordpress/genesis/admin/templates'] as $root) {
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

    /**
     * Settings links named only by an icon carried the name on the aria-hidden icon (no name for
     * the link: axe link-name on the menu editor and the atoms), and the outline and theme preview
     * images had no alt (image-alt).
     */
    public function testNoTemplateNamesAHiddenIconOrHasAnImageWithoutAlt(): void
    {
        $offenders = [];
        foreach (['platforms/common/templates', 'platforms/grav/genesis/admin/templates', 'platforms/phpbb/genesis/admin/templates', 'platforms/phpbb/genesis/admin/common/templates', 'platforms/wordpress/genesis/admin/templates'] as $root) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(GENESIS_ROOT . '/' . $root, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if (!str_ends_with($file->getFilename(), '.twig')) {
                    continue;
                }
                $path = substr(str_replace('\\', '/', $file->getPathname()), strlen(GENESIS_ROOT) + 1);
                preg_match_all('/<[a-z]+\b[^>]*>/i', (string) file_get_contents($file->getPathname()), $tags);
                foreach ($tags[0] as $tag) {
                    if (str_contains($tag, 'aria-hidden="true"') && str_contains($tag, 'aria-label=')) {
                        $offenders[] = "{$path}: named but hidden: {$tag}";
                    }
                    if (str_starts_with(strtolower($tag), '<img') && !preg_match('/\salt=/', $tag)) {
                        $offenders[] = "{$path}: image without alt: {$tag}";
                    }
                }
            }
        }

        self::assertSame([], $offenders);
    }

    public function testTheMenuAndAtomSettingsLinksAreNamed(): void
    {
        $this->nextRequest('default', 'nectarion');
        $xpath = $this->xpath($this->adminRequest('GET', 'menu')->getContent());
        $links = $xpath->query("//a[contains(@class, 'config-cog') or contains(@class, 'global-menu-settings')]");
        self::assertGreaterThan(3, $links->length);
        foreach ($links as $link) {
            \assert($link instanceof \DOMElement);
            self::assertNotSame('', trim($link->getAttribute('aria-label')), $link->getAttribute('href'));
        }

        $this->nextRequest('default', 'nectarion');
        $xpath = $this->xpath($this->adminRequest('GET', 'configurations/default/page')->getContent());
        $atoms = $xpath->query("//a[contains(@class, 'atom-settings')]");
        foreach ($atoms as $link) {
            \assert($link instanceof \DOMElement);
            self::assertSame('Configure Atom Settings', $link->getAttribute('aria-label'));
        }
    }

    /**
     * The tabs of the settings modals and of the preset switcher are valid ARIA tabs: the tab
     * links had role="presentation" and role="tab" (the first one wins), and some tab ids did
     * not match the aria-labelledby of their panel.
     */
    public function testTheModalTabsAreValidTabs(): void
    {
        $this->nextRequest('default', 'nectarion');
        $switcher = $this->adminJson('GET', 'configurations/default/layout/switch');
        $this->assertValidTabs($this->xpath($switcher['html']), 2, 'preset switcher');

        $this->nextRequest('default', 'nectarion');
        $html = $this->adminRequest('POST', 'configurations/default/layout/particle/logo-0000', ['subtype' => 'logo'])->getContent();
        $this->assertValidTabs($this->xpath($html), 2, 'particle settings');

        $this->nextRequest('default', 'nectarion');
        $html = $this->adminRequest('POST', 'menu/particle', ['particle' => 'copyright'])->getContent();
        $this->assertValidTabs($this->xpath($html), 2, 'menu particle settings');

        // The lists of presets and outlines in the switcher are groups of buttons, not tab lists.
        $xpath = $this->xpath($switcher['html']);
        foreach ($xpath->query("//ul[contains(@class, 'g-switch-')]") as $list) {
            \assert($list instanceof \DOMElement);
            self::assertSame('group', $list->getAttribute('role'), $list->getAttribute('class'));
        }
        self::assertSame(0, $xpath->query("//*[contains(@class, 'g-switch-title')][@tabindex]")->length, 'Group titles are not focusable.');
    }

    /**
     * Every template of the administration: no element has two role attributes (only the first
     * counts), and every tab names its panel and its selected state.
     */
    public function testNoTemplateHasConflictingRolesOrIncompleteTabs(): void
    {
        $offenders = [];
        foreach (['platforms/common/templates', 'platforms/grav/genesis/admin/templates', 'platforms/phpbb/genesis/admin/templates', 'platforms/phpbb/genesis/admin/common/templates', 'platforms/wordpress/genesis/admin/templates', 'platforms/joomla/com_genesis/admin/templates'] as $root) {
            if (!is_dir(GENESIS_ROOT . '/' . $root)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(GENESIS_ROOT . '/' . $root, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if (!str_ends_with($file->getFilename(), '.twig')) {
                    continue;
                }
                $path = substr(str_replace('\\', '/', $file->getPathname()), strlen(GENESIS_ROOT) + 1);
                preg_match_all('/<[a-z]+\b[^>]*>/i', (string) file_get_contents($file->getPathname()), $tags);
                foreach ($tags[0] as $tag) {
                    if (preg_match_all('/\srole=/', $tag) > 1) {
                        $offenders[] = "{$path}: two roles: {$tag}";
                    }
                    if (preg_match('/\srole="tab"/', $tag) && !(str_contains($tag, 'aria-selected=') && str_contains($tag, 'aria-controls='))) {
                        $offenders[] = "{$path}: tab without aria-selected/aria-controls: {$tag}";
                    }
                }
            }
        }

        self::assertSame([], $offenders);
    }

    private function assertValidTabs(\DOMXPath $xpath, int $minimum, string $where): void
    {
        $tabs = $xpath->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' g-tabs ')]//a");
        self::assertGreaterThanOrEqual($minimum, $tabs->length, "Tabs of the {$where}.");

        $selected = 0;
        foreach ($tabs as $tab) {
            \assert($tab instanceof \DOMElement);
            $id = $tab->getAttribute('id');
            self::assertSame('tab', $tab->getAttribute('role'), "{$where}: {$id}");
            self::assertContains($tab->getAttribute('aria-selected'), ['true', 'false'], "{$where}: {$id}");
            $selected += $tab->getAttribute('aria-selected') === 'true' ? 1 : 0;

            // The owner chain up to the tablist has no other semantics.
            $item = $tab->parentNode;
            \assert($item instanceof \DOMElement);
            self::assertSame(['li', 'presentation'], [$item->tagName, $item->getAttribute('role')], "{$where}: {$id}");
            $list = $item->parentNode;
            \assert($list instanceof \DOMElement);
            self::assertSame(['ul', 'presentation'], [$list->tagName, $list->getAttribute('role')], "{$where}: {$id}");
            $tablist = $list->parentNode;
            \assert($tablist instanceof \DOMElement);
            self::assertSame('tablist', $tablist->getAttribute('role'), "{$where}: {$id}");

            // The panel it controls exists and is labelled by it.
            $panel = $xpath->query("//*[@id='" . $tab->getAttribute('aria-controls') . "']")->item(0);
            self::assertInstanceOf(\DOMElement::class, $panel, "{$where}: the panel of {$id}");
            self::assertSame('tabpanel', $panel->getAttribute('role'));
            self::assertSame($id, $panel->getAttribute('aria-labelledby'), "{$where}: the panel of {$id} is labelled by it");
        }
        self::assertSame(1, $selected, "{$where}: one selected tab");
    }

    private function xpath(string $html): \DOMXPath
    {
        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>');
        libxml_clear_errors();

        return new \DOMXPath($document);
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
