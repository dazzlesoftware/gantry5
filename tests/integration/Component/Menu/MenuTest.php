<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Menu;

use Genesis\Framework\Menu;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The menu model (Genesis\Component\Menu\AbstractMenu, Item) and the Menu particle:
 * CMS items, levels, menu editor overrides (genesis-config://menu/<menu>.yaml: titles,
 * hidden items, ordering, columns, particles in menus) and the rendered navigation.
 *
 * The test platform menu (tests/integration/Support/Menu.php) has Home, About,
 * About / Team and Contact; Home is the active page.
 */
final class MenuTest extends IntegrationTestCase
{
    public function testLevelsLimitTheItems(): void
    {
        $this->bootTheme();

        self::assertSame(['home', 'about', 'about/team', 'contact'], $this->routes(['startLevel' => 1, 'maxLevels' => 0]));
        self::assertSame(['home', 'about', 'contact'], $this->routes(['startLevel' => 1, 'maxLevels' => 1]));
        self::assertSame(['about/team'], $this->routes(['startLevel' => 2, 'maxLevels' => 0, 'base' => 'about']));
    }

    public function testMenuEditorOverridesTitlesOrderingAndVisibility(): void
    {
        $this->menuFile([
            'ordering' => ['contact' => '', 'about' => ['team' => ''], 'home' => ''],
            'items' => [
                'about' => ['title' => 'About Us', 'columns' => [60, 40], 'dropdown' => 'fullwidth'],
                'contact' => ['enabled' => false],
            ],
        ]);
        $this->bootTheme();

        $menu = $this->menu();
        self::assertSame('About Us', $menu['about']->title);
        self::assertSame('fullwidth', $menu['about']->dropdown);
        self::assertSame(['contact', 'about', 'home'], array_keys($this->childrenOf($menu->root())), 'Ordering from the menu editor.');
        self::assertSame(60, $menu['about']->columnWidth(0));
        self::assertSame(40, $menu['about']->columnWidth(1));

        $html = $this->renderMenu();
        self::assertStringContainsString('About Us', $html);
        self::assertStringNotContainsString('>Contact<', $html, 'Disabled items are not shown.');
    }

    public function testParticlesInMenus(): void
    {
        $this->menuFile(['items' => [
            'about/__particle-copyright' => [
                'type' => 'particle',
                'particle' => 'copyright',
                'title' => 'Copyright',
                'options' => ['particle' => ['enabled' => '1', 'owner' => 'Menu Particle Owner', 'date' => ['start' => '2020', 'end' => '2020']]],
            ],
        ]]);
        $this->bootTheme();

        self::assertArrayHasKey('about/__particle-copyright', $this->childrenOf($this->menu()['about']));
        self::assertStringContainsString('Menu Particle Owner', $this->renderMenu(), 'The particle renders in the dropdown.');
    }

    public function testRenderedNavigation(): void
    {
        $this->menuFile(['items' => ['about' => ['title' => '<img src=x onerror=alert(1)>About', 'class' => 'about-item', 'target' => '_blank']]]);
        $this->bootTheme();

        $html = $this->renderMenu();
        $xpath = $this->xpath($html);

        self::assertSame(1, $xpath->query('//ul[contains(@class, "g-toplevel")]')->length, 'One top level list.');
        $home = $xpath->query('//li[contains(@class, "g-menu-item-home")]')->item(0);
        self::assertInstanceOf(\DOMElement::class, $home);
        self::assertStringContainsString('active', $home->getAttribute('class'), 'The current page is active.');

        $about = $xpath->query('//li[contains(@class, "g-menu-item-about")]')->item(0);
        self::assertInstanceOf(\DOMElement::class, $about);
        self::assertStringContainsString('about-item', $about->getAttribute('class'), 'Custom item class.');
        self::assertStringContainsString('g-parent', $about->getAttribute('class'), 'Items with children are parents.');
        self::assertSame(0, $xpath->query('//img[@onerror]')->length, 'Titles are escaped.');

        $link = $xpath->query('.//a', $about)->item(0);
        self::assertSame('_blank', $link->getAttribute('target'));
        self::assertStringContainsString('noopener', $link->getAttribute('rel'), 'New windows do not get access to the opener.');
        self::assertSame(1, $xpath->query('.//ul//li[contains(@class, "g-menu-item-about/team") or contains(@class, "g-menu-item-team")]', $about)->length, 'The child is in the submenu.');
    }

    // ---------------------------------------------------------------------------------

    private function menuFile(array $config): void
    {
        $this->siteFile('theme/config/menu/mainmenu.yaml', Yaml::dump($config, 10));
    }

    private function menu(array $params = []): Menu
    {
        return $this->genesis['menu']->instance($params + ['menu' => 'mainmenu', 'base' => '/', 'startLevel' => 1, 'maxLevels' => 0, 'showAllChildren' => true, 'highlightAlias' => true, 'highlightParentAlias' => true]);
    }

    /**
     * @return list<string>
     */
    private function routes(array $params): array
    {
        $routes = [];
        foreach ($this->menu($params)->items(false) as $route => $item) {
            $routes[] = (string) $route;
        }

        return $routes;
    }

    /**
     * @return array<string, mixed>
     */
    private function childrenOf(?object $item): array
    {
        $children = [];
        foreach ($item?->children() ?? [] as $child) {
            $children[(string) $child->path] = $child;
        }

        return $children;
    }

    private function renderMenu(): string
    {
        return $this->genesis['theme']->getContent([
            'type' => 'particle',
            'subtype' => 'menu',
            'id' => 'menu-1',
            'attributes' => ['menu' => 'mainmenu', 'base' => '/', 'startLevel' => 1, 'maxLevels' => 0, 'renderTitles' => 0, 'hoverExpand' => 1, 'mobileTarget' => 0],
        ])->toString();
    }

    private function xpath(string $html): \DOMXPath
    {
        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><div>' . $html . '</div>', LIBXML_NOERROR);
        libxml_clear_errors();

        return new \DOMXPath($document);
    }
}
