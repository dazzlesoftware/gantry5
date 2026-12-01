<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

use Genesis\Component\Config\Config;
use Symfony\Component\Yaml\Yaml;

/**
 * Menu and Mobile Menu particles. The menu comes from the test platform menu
 * (tests/integration/Support/Menu.php): Home (active), About > Team, Contact; menu item
 * settings from the theme's menu configuration (config/menu/mainmenu.yaml).
 */
final class MenuOutputTest extends ParticleOutputTestCase
{
    public const PARTICLES = ['menu', 'mobile-menu'];

    private const NAV = '//div[@id="menu-1-particle"]/nav';
    private const TOP = self::NAV . '/ul[contains(@class, "g-toplevel")]';

    public function testDefaultMenuStructureWithBootstrapClasses(): void
    {
        $out = $this->renderParticle('menu');

        $nav = $out->one(self::NAV);
        self::assertSame(['navbar', 'navbar-expand', 'g-main-nav'], self::classes($nav));
        self::assertTrue($nav->hasAttribute('data-g-mobile-target'), 'Mobile target is on by default (blueprint).');
        self::assertSame(['navbar-nav', 'g-toplevel'], self::classes($out->one(self::TOP)));

        $items = $out->all(self::TOP . '/li');
        self::assertCount(3, $items, 'Top level: Home, About, Contact.');
        self::assertSame(['Home', 'About', 'Contact'], array_map(static fn (\DOMElement $li): string => trim($li->getElementsByTagName('span')->item(1)->textContent), $items));
        foreach ($items as $li) {
            self::assertHasClass('nav-item', $li);
            self::assertHasClass('g-menu-item', $li);
            self::assertHasClass('g-menu-item-type-link', $li);
        }

        $home = $out->one(self::TOP . '/li[contains(@class, "g-menu-item-home")]');
        self::assertHasClass('active', $home, 'The active page.');
        self::assertNotHasClass('active', $out->one(self::TOP . '/li[contains(@class, "g-menu-item-contact")]'));

        $link = $out->one(self::TOP . '/li[contains(@class, "g-menu-item-home")]/a');
        self::assertSame(['g-menu-item-container', 'nav-link'], self::classes($link));
        self::assertSame('/home', $link->getAttribute('href'));
        self::assertFalse($link->hasAttribute('target'), 'No target for _self links.');
        self::assertFalse($link->hasAttribute('title'), 'No titles by default.');

        self::assertSame(['bootstrap.5'], $out->frameworks());
    }

    public function testSubmenuUsesBootstrapDropdown(): void
    {
        $out = $this->renderParticle('menu');

        $about = $out->one(self::TOP . '/li[contains(@class, "g-menu-item-about")]');
        self::assertHasClass('g-parent', $about);
        self::assertHasClass('g-menu-item-link-parent', $about);

        $toggle = $out->one(self::TOP . '/li[contains(@class, "g-menu-item-about")]/button');
        self::assertSame(['g-menu-parent-indicator', 'dropdown-toggle'], self::classes($toggle));
        self::assertSame('dropdown', $toggle->getAttribute('data-bs-toggle'));
        self::assertSame('false', $toggle->getAttribute('aria-expanded'));
        self::assertSame('Open About submenu', $toggle->getAttribute('aria-label'));

        $submenu = $out->one(self::TOP . '/li[contains(@class, "g-menu-item-about")]/ul');
        self::assertSame($toggle->getAttribute('aria-controls'), $submenu->getAttribute('id'));
        self::assertHasClass('dropdown-menu', $submenu);
        self::assertHasClass('g-dropdown', $submenu);
        self::assertHasClass('g-fade', $submenu, 'Default menu animation.');

        $team = $out->one(self::TOP . '/li[contains(@class, "g-menu-item-about")]/ul/li[@class="g-dropdown-column"]/div[@class="row"]/div/ul[@class="g-sublevel"]/li/a');
        self::assertSame(['g-menu-item-container', 'dropdown-item'], self::classes($team), 'Sub levels use dropdown-item.');
        self::assertSame('/about/team', $team->getAttribute('href'));
        self::assertSame('Team', RenderedParticle::normalize($team->textContent));
    }

    /**
     * Two menu particles on one page (main menu and footer menu, nectarion particles_3 preset)
     * gave both submenus the id "g-menu-item-about-submenu": the second toggle opened the first menu.
     */
    public function testSubmenuIdsArePrefixedWithTheParticleId(): void
    {
        $first = $this->renderParticle('menu', [], 'default', [], 'menu-1111');
        $second = $this->renderParticle('menu', [], 'default', [], 'menu-2222');

        $ids = [];
        foreach ([$first, $second] as $out) {
            $toggle = $out->one('//li[contains(@class, "g-menu-item-about")]/button');
            $submenu = $out->one('//li[contains(@class, "g-menu-item-about")]/ul');
            self::assertSame($toggle->getAttribute('aria-controls'), $submenu->getAttribute('id'));
            self::assertStringStartsWith('g-menu-item-' . $out->id . '-', $submenu->getAttribute('id'));
            $ids[] = $submenu->getAttribute('id');
        }
        self::assertNotSame($ids[0], $ids[1]);
    }

    public function testStartAndMaxLevels(): void
    {
        $top = $this->renderParticle('menu', ['maxLevels' => 1]);
        self::assertSame(0, $top->count('//ul[contains(@class, "dropdown-menu")]'), 'One level: no submenu.');
        self::assertSame(3, $top->count(self::TOP . '/li'));

        // The test platform menu has no root below level 1 (unlike Grav / Joomla, where level 2 shows
        // the active item's children): level 2 items have no parent in the menu, so nothing is shown.
        $second = $this->renderParticle('menu', ['startLevel' => 2, 'maxLevels' => 0]);
        self::assertSame(0, $second->count('//nav'), 'No empty navbar.');
    }

    public function testRenderTitlesAndMobileTarget(): void
    {
        $out = $this->renderParticle('menu', ['renderTitles' => 1, 'mobileTarget' => 0]);

        self::assertSame('Home', $out->attr(self::TOP . '/li[contains(@class, "g-menu-item-home")]', 'title'));
        self::assertFalse($out->one(self::NAV)->hasAttribute('data-g-mobile-target'));
    }

    public function testMenuItemSettingsFromTheMenuConfiguration(): void
    {
        $this->menuConfig(['items' => [
            'contact' => [
                'target' => '_blank',
                'subtitle' => 'Write to us',
                'icon' => 'fa fa-envelope',
                'class' => 'highlight',
                'anchor_class' => 'special',
                'link_title' => 'Contact us',
                'link_attributes' => [['rel' => 'nofollow'], ['data-track' => 'contact']],
                'attributes' => [['data-x' => '1']],
            ],
            'about' => ['enabled' => false],
        ]]);

        $out = $this->renderParticle('menu');

        self::assertSame(0, $out->count('//li[contains(@class, "g-menu-item-about")]'), 'Disabled items are hidden with their children.');
        $li = $out->one(self::TOP . '/li[contains(@class, "g-menu-item-contact")]');
        self::assertHasClass('highlight', $li);
        self::assertSame('1', $li->getAttribute('data-x'));

        $link = $out->one(self::TOP . '/li[contains(@class, "g-menu-item-contact")]/a');
        self::assertHasClass('special', $link);
        self::assertSame('_blank', $link->getAttribute('target'));
        self::assertSame(['noopener', 'noreferrer', 'nofollow'], explode(' ', $link->getAttribute('rel')), 'New window: noopener noreferrer, plus the configured rel.');
        self::assertSame('contact', $link->getAttribute('data-track'));
        self::assertSame('Contact us', $link->getAttribute('title'));
        self::assertSame('fa fa-envelope', $out->attr(self::TOP . '/li[contains(@class, "g-menu-item-contact")]/a/i', 'class'));
        self::assertSame('Write to us', $out->text(self::TOP . '//span[@class="g-menu-item-subtitle"]'));
    }

    public function testIconOnlyItemsHaveAnAccessibleName(): void
    {
        $this->menuConfig(['items' => ['home' => ['icon' => 'fa fa-home', 'icon_only' => true]]]);

        $out = $this->renderParticle('menu');
        $link = $out->one(self::TOP . '/li[contains(@class, "g-menu-item-home")]/a');
        self::assertSame('Home', $link->getAttribute('aria-label'));
        self::assertSame('Home', $link->getAttribute('title'));
        self::assertSame(0, $out->count(self::TOP . '/li[contains(@class, "g-menu-item-home")]//span[@class="g-menu-item-title"]'), 'No visible title.');
    }

    public function testMenuItemValuesAreEscaped(): void
    {
        $this->menuConfig(['items' => [
            'home' => [
                'title' => self::XSS_SCRIPT,
                'subtitle' => self::XSS_ATTR,
                'link_title' => self::XSS_ATTR,
                'icon' => self::XSS_ATTR_ONLY,
                'class' => self::XSS_ATTR_ONLY,
                'anchor_class' => self::XSS_ATTR_ONLY,
                'target' => self::XSS_ATTR_ONLY,
                'rel' => self::XSS_ATTR,
                'link_attributes' => [['data-a' => self::XSS_ATTR]],
                'attributes' => [['data-b' => self::XSS_ATTR_ONLY]],
            ],
            'contact' => ['image' => self::XSS_ATTR, 'title' => self::XSS_ATTR],
        ]]);

        $out = $this->renderParticle('menu', ['renderTitles' => 1]);

        self::assertNoInjectedMarkup($out);
        self::assertSame(self::XSS_SCRIPT, $out->text(self::TOP . '/li[1]//span[@class="g-menu-item-title"]'), 'Menu titles are text.');
        $link = $out->one(self::TOP . '/li[1]/a');
        self::assertSame(self::XSS_ATTR, $link->getAttribute('title'));
        self::assertSame(self::XSS_ATTR_ONLY, $link->getAttribute('target'));
        self::assertSame(self::XSS_ATTR, $link->getAttribute('data-a'));
        self::assertSame(self::XSS_ATTR_ONLY, $out->attr(self::TOP . '/li[1]', 'data-b'));
        self::assertSame(self::XSS_ATTR, $out->attr(self::TOP . '/li[last()]/a/img', 'alt'));
    }

    public function testUnknownMenuShowsAnErrorMessageInsteadOfBreakingThePage(): void
    {
        // Production (no debug): the template catches the error. In debug mode it is rethrown.
        $this->genesis->offsetUnset('global');
        $this->genesis['global'] = static fn () => new Config([
            'debug' => false, 'production' => false, 'use_media_folder' => false, 'asset_timestamps' => false,
            'compile_yaml' => true, 'compile_twig' => true, 'offline_message' => '',
        ]);

        $out = $this->renderParticle('menu', ['menu' => 'does-not-exist<b>']);

        self::assertSame('Menu not found', $out->text('//div[contains(@class, "alert")]'));
        self::assertSame(['alert', 'alert-error'], self::classes($out->one('//div[contains(@class, "alert")]')));
        self::assertSame(0, $out->count('//nav'));
    }

    public function testOutlineOverridesTheDefaultOutline(): void
    {
        $this->configureParticle('menu', ['maxLevels' => 1, 'renderTitles' => 1]);
        $this->configureParticle('menu', ['maxLevels' => 0], 'home');

        $default = $this->renderParticle('menu');
        self::assertSame(0, $default->count('//ul[contains(@class, "dropdown-menu")]'));

        $outline = $this->renderParticle('menu', [], 'home');
        self::assertSame(1, $outline->count('//ul[contains(@class, "dropdown-menu")]'), 'The outline shows all levels.');
        self::assertSame('Home', $outline->attr(self::TOP . '/li[1]', 'title'), 'Render titles inherited from the default outline.');
    }

    public function testMobileMenuMountPoint(): void
    {
        $out = $this->renderParticle('mobile-menu');

        $mount = $out->one('//div[@id="mobile-menu-1-particle"]/div');
        self::assertSame('g-mobilemenu-container', $mount->getAttribute('id'));
        self::assertSame(['g-mobilemenu'], self::classes($mount));
        self::assertSame('48rem', $mount->getAttribute('data-g-menu-breakpoint'), 'Default breakpoint.');
        self::assertSame('', $out->text('//div[@id="g-mobilemenu-container"]'));
    }

    public function testMobileMenuBreakpointFromTheOutlineStyles(): void
    {
        $this->siteFile('theme/config/home/styles.yaml', Yaml::dump(['breakpoints' => ['mobile-menu-breakpoint' => '60rem" onmouseover="alert(1)']]));

        self::assertSame('48rem', $this->renderParticle('mobile-menu')->attr('//div[@id="g-mobilemenu-container"]', 'data-g-menu-breakpoint'));

        $out = $this->renderParticle('mobile-menu', [], 'home');
        self::assertNoInjectedMarkup($out);
        self::assertSame('60rem" onmouseover="alert(1)', $out->attr('//div[@id="g-mobilemenu-container"]', 'data-g-menu-breakpoint'));
    }

    public function testMobileMenuDisabled(): void
    {
        $this->configureParticle('mobile-menu', ['enabled' => false]);

        self::assertTrue($this->renderParticle('mobile-menu')->isEmpty(), 'The layout supplies the mount point when the particle is disabled.');
    }

    /**
     * @param array<string, mixed> $config
     */
    private function menuConfig(array $config): void
    {
        $this->siteFile('theme/config/menu/mainmenu.yaml', Yaml::dump($config, 10));
    }
}
