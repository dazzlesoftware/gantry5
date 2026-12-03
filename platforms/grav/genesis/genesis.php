<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Grav\Plugin;

use Composer\Autoload\ClassLoader;
use Genesis\Admin\Router;
use Genesis\Component\Config\Config;
use Genesis\Debugger;
use Genesis\Framework\Assignments;
use Genesis\Framework\Document;
use Genesis\Framework\Genesis;
use Genesis\Framework\Platform;
use Genesis\Framework\Request;
use Genesis\Framework\Theme;
use Genesis\Grav\Admin2\Access as Admin2Access;
use Genesis\Grav\Admin2\HandoffController as Admin2HandoffController;
use Genesis\Grav\Admin2\Standalone as Admin2Standalone;
use Genesis\Loader;
use Grav\Common\Config\Config as GravConfig;
use Grav\Common\Page\Interfaces\PageInterface;
use Grav\Common\Page\Page; // used in new Page()
use Grav\Common\Page\Pages;
use Grav\Common\Page\Types;
use Grav\Common\Plugin;
use Grav\Common\Themes;
use Grav\Common\Twig\Twig;
use Grav\Common\Uri;
use Grav\Common\User\Interfaces\UserInterface;
use Grav\Common\Utils;
use Grav\Events\PermissionsRegisterEvent;
use Grav\Framework\Acl\PermissionsReader;
use Grav\Plugin\Admin\Admin;
use DazzleSoftware\Toolbox\ResourceLocator\UniformResourceLocator;
use DazzleSoftware\Toolbox\Session\Message;
// Grav 1.7 dispatches its own toolbox events (RocketTheme\Toolbox\Event\Event, an ArrayAccess event) to plugins.
use RocketTheme\Toolbox\Event\Event;

/**
 * Class GenesisPlugin
 */
class GenesisPlugin extends Plugin
{
    /** @var string */
    public string $base = '';
    /** @var Theme */
    protected ?Theme $theme = null;
    /** @var string */
    protected string|int|null $outline = null;
    /** @var string */
    protected string $apiPath = '';
    /** Route inside the Genesis administration ('configurations/default/layout'), read by Genesis\Admin\Router. */
    public string $adminRoute = '';
    /** Genesis administration of Grav 2 with Admin2 (standalone page), when this request is for it. */
    protected ?Admin2Standalone $admin2 = null;
    /** Admin2: the rendered Genesis administration, printed by templates/genesis_admin2.html.twig. */
    protected string $admin2Body = '';

    /**
     * @return array
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onBeforeCacheClear' => [
                ['onBeforeCacheClear', 0],
            ],
            'onPluginsInitialized' => [
                ['initialize', 1000],
                ['initializeGenesisAdmin', -100]
            ],
            'onThemeInitialized' => [
                ['initializeGenesisTheme', -20]
            ],
            'onDataTypeExcludeFromDataManagerPluginHook' => [
                ['onDataTypeExcludeFromDataManagerPluginHook', 0],
            ],
            PermissionsRegisterEvent::class => [
                ['onRegisterPermissions', 100]
            ],
            // Grav 2 API plugin (Admin2): only fired inside API requests.
            'onApiSidebarItems' => [
                ['onApiSidebarItems', 0]
            ],
            'onApiPluginPageInfo' => [
                ['onApiPluginPageInfo', 0]
            ],
            'onApiRegisterRoutes' => [
                ['onApiRegisterRoutes', 0]
            ],
        ];
    }

    /**
     * [PluginsLoadedEvent:100000] Composer autoload.
     *
     * @return ClassLoader
     */
    public function autoload(): ClassLoader
    {
        /** @var ClassLoader $loader */
        $loader = require __DIR__ . '/vendor/autoload.php';
        $dev = __DIR__ . '/src/platforms/grav/classes/Genesis';
        if (is_dir($dev)) {
            $loader->addPsr4('Genesis\\', $dev, true);
        }

        return $loader;
    }

    /**
     * @param Event $event
     */
    public function onBeforeCacheClear(Event $event): void
    {
        $remove = $event['remove'];
        $paths = $event['paths'];

        if (in_array($remove, ['all', 'standard', 'cache-only'], true) && !in_array('cache://', $paths, true)) {
            $paths[] = 'cache://genesis/';
            $event['paths'] = $paths;
        }
    }

    /**
     * Bootstrap Genesis loader.
     */
    public function initialize(): void
    {
        $this->grav['genesis_plugin'] = $this;

        $this->registerThemeClassAlias();
    }

    /**
     * Genesis themes are installed as user/themes/<slug> but declare their Grav theme class as
     * Grav\Theme\Genesis_<Slug> (see bin/generate-grav-themes.php), while Grav only instantiates
     * Grav\Theme\<Camelized slug> or Grav\Theme\<Ucfirst slug> (Themes::load()). Without an alias Grav
     * falls back to its generic Theme class, the Genesis theme is never initialized and every page fails
     * with "default.html.twig template not found". Alias the Genesis class to the name Grav looks up.
     */
    protected function registerThemeClassAlias(): void
    {
        $slug = (string) $this->config->get('system.pages.theme');
        if ($slug === '' || !is_file("themes://{$slug}/genesis/theme.yaml")) {
            return;
        }

        $genesisClass = 'Grav\\Theme\\Genesis_' . str_replace(' ', '_', ucwords(str_replace(['-', '_'], ' ', $slug)));
        $gravClasses = [
            'Grav\\Theme\\' . \Grav\Common\Inflector::camelize($slug),
            'Grav\\Theme\\' . ucfirst($slug),
        ];

        spl_autoload_register(static function (string $class) use ($genesisClass, $gravClasses): void {
            if (in_array($class, $gravClasses, true) && strcasecmp($class, $genesisClass) !== 0 && class_exists($genesisClass, false)) {
                class_alias($genesisClass, $class);
            }
        });
    }

    /**
     * Initialize Genesis admin if in Grav admin (Grav 1.7 classic Admin), or in the Genesis administration
     * page of Grav 2 with Admin2 (initializeGenesisAdmin2()).
     */
    public function initializeGenesisAdmin(): void
    {
        /** @var Admin|null $admin */
        $admin = isset($this->grav['admin']) ? $this->grav['admin'] : null;
        if (!$admin) {
            $this->initializeGenesisAdmin2();
            return;
        }
        // Grav 2's API plugin registers an admin stand-in for its own requests: not the classic Admin.
        if (!$admin instanceof Admin || !$admin->user->authorize('admin.login')) {
            return;
        }

        // If Genesis theme is active, display extra menu item and make sure that page types get loaded.
        $theme = $this->config->get('system.pages.theme');
        if ($theme && is_file("themes://{$theme}/genesis/theme.yaml")) {
            $enabled = true;
            $this->enable([
                'onGetPageTemplates' => ['onGetPageTemplates', -10],
                'onAdminMenu' => ['onAdminMenu', -10],
                'onAdminThemeInitialized' => ['initAdminTheme', 0]
            ]);
        }

        if ($admin->location !== 'genesis') {
            return;
        }

        // Setup Genesis Framework or throw exception.
        Loader::setup();

        if (!defined('GENESIS_ADMIN_PATH')) {
            define('GENESIS_ADMIN_PATH', 'plugins://genesis/admin');
        }
        if (!defined('GENESISADMIN_PATH')) {
            define('GENESISADMIN_PATH', GENESIS_ADMIN_PATH);
        }

        $base = rtrim($this->grav['base_url_relative'], '/');
        $this->base = rtrim("{$base}{$admin->base}/{$admin->location}", '/');
        $this->adminRoute = (string) $admin->route;

        $genesis = Genesis::instance();
        $genesis['base_url'] = $this->base;
        $genesis['router'] = new Router($genesis);
        $genesis['router']->boot();

        $this->enable([
            'onPagesInitialized' => ['onAdminPagesInitialized', 900],
            'onTwigExtensions' => ['onAdminTwigInitialized', 900],
            'onTwigSiteVariables' => ['onAdminTwigVariables', 900]
        ]);

        if (empty($enabled)) {
            $this->enable([
            'onAdminThemeInitialized' => ['initAdminTheme', 0]
        ]);
        }

        if (\GENESIS_DEBUGGER) {
            Debugger::addMessage('Inside Genesis administration');
        }
    }

    /**
     * Grav 2 with Admin2: Admin2 cannot host the Genesis administration (it is an application talking to the
     * API), so Genesis serves it as a standalone page at {admin2 route}/genesis, the address of the classic
     * Admin's Genesis page on Grav 1.7. Admin2 links to it (onApiSidebarItems, onApiPluginPageInfo) and signs the
     * user in through a handoff ticket (onApiRegisterRoutes). See Genesis\Grav\Admin2\Standalone.
     */
    protected function initializeGenesisAdmin2(): void
    {
        if ($this->isCli()) {
            return;
        }

        $admin2 = Admin2Standalone::detect($this->grav);
        $route = $admin2 ? $admin2->currentSubRoute() : null;
        if (!$admin2 || $route === null) {
            return;
        }

        $this->admin2 = $admin2;
        $this->removeAdmin2Shell();

        /** @var Uri $uri */
        $uri = $this->grav['uri'];
        $root = rtrim($this->grav['base_url_relative'], '/');

        if ($route === 'handoff') {
            $this->admin2Handoff($admin2);
        }
        if ($route === 'signout') {
            if (Utils::verifyNonce((string) $uri->query('nonce'), 'genesis-admin')) {
                $admin2->signOut();
            }
            $this->grav->redirect($admin2->adminRoute(), 303);
        }

        if (!$admin2->user()) {
            if ($uri->extension() === 'json') {
                $this->grav->close(new \Grav\Framework\Psr7\Response(401, ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store'], (string) json_encode(['code' => 401, 'success' => false, 'message' => 'Your Genesis administration session has ended. Please reload the page.'])));
            }
            // Admin2 signs the user in (if needed), then hands the user over to this address.
            $return = (string) $uri->uri(false);
            $this->grav->redirect($admin2->admin2PageRoute() . '?return=' . rawurlencode($return), 303);
        }

        $this->adminRoute = $route;

        // Setup Genesis Framework or throw exception.
        Loader::setup();

        if (!defined('GENESIS_ADMIN_PATH')) {
            define('GENESIS_ADMIN_PATH', 'plugins://genesis/admin');
        }
        if (!defined('GENESISADMIN_PATH')) {
            define('GENESISADMIN_PATH', GENESIS_ADMIN_PATH);
        }

        $this->base = $root . $admin2->base();

        $genesis = Genesis::instance();
        $genesis['base_url'] = $this->base;
        $genesis['router'] = new Router($genesis);
        $genesis['router']->boot();
        $this->grav['genesis'] = $genesis;

        // The site theme is initialized as on any page (there is no admin theme); outline selection and the
        // other frontend hooks stay off (inGenesisAdmin()).
        $this->enable([
            'onGetPageTemplates' => ['onGetPageTemplates', -10],
            'onPagesInitialized' => ['onAdminPagesInitialized', 900],
            'onTwigExtensions' => ['onAdminTwigInitialized', 900],
            'onTwigSiteVariables' => ['onAdminTwigVariables', 900]
        ]);

        if (\GENESIS_DEBUGGER) {
            Debugger::addMessage('Inside Genesis administration (Admin2)');
        }
    }

    /**
     * POST {admin2 route}/genesis/handoff: opens the Genesis administration session from Admin2's ticket.
     */
    protected function admin2Handoff(Admin2Standalone $admin2): void
    {
        $request = $this->grav['request'];
        $body = $request->getMethod() === 'POST' ? (array) $request->getParsedBody() : [];
        $ticket = isset($body['ticket']) && is_string($body['ticket']) ? $body['ticket'] : '';
        $return = isset($body['return']) && is_string($body['return']) ? $body['return'] : null;

        if ($ticket === '' || !$admin2->signIn($ticket)) {
            $this->grav->redirect($admin2->admin2PageRoute() . '?genesis_error=1', 303);
        }

        $this->grav->redirect($admin2->returnTo($return), 303);
    }

    /**
     * Admin2 serves its application for every address under its route: not for the Genesis administration.
     */
    protected function removeAdmin2Shell(): void
    {
        $dispatcher = $this->grav['events'];
        foreach ($dispatcher->getListeners('onPagesInitialized') as $listener) {
            if (is_array($listener) && $listener[0] instanceof Plugin && $listener[0]->name === 'admin2') {
                $dispatcher->removeListener('onPagesInitialized', $listener);
            }
        }
    }

    /**
     * True inside the Genesis administration (classic Admin on Grav 1.7, standalone page with Admin2 on Grav 2).
     */
    public function inGenesisAdmin(): bool
    {
        return $this->isAdmin() || $this->admin2 !== null;
    }

    /**
     * The user of the Genesis administration: the classic Admin's user, the Admin2 handoff session's user or
     * the site user.
     */
    public function adminUser(): ?UserInterface
    {
        if (isset($this->grav['admin']) && $this->grav['admin'] instanceof Admin) {
            return $this->grav['admin']->user;
        }
        if ($this->admin2) {
            return $this->admin2->user();
        }

        $user = $this->grav['user'] ?? null;

        return $user instanceof UserInterface ? $user : null;
    }

    /**
     * Checks a classic Admin permission; in the Admin2 administration its Admin2 equivalents are accepted too.
     */
    public function authorizeAdmin(string $permission): bool
    {
        $user = $this->adminUser();
        if (!$user) {
            return false;
        }
        $authorize = static fn (string $action) => $user->authorize($action);

        return $this->admin2 ? Admin2Access::authorize($authorize, $permission) : $authorize($permission) === true;
    }

    /**
     * Address of the Genesis plugin settings in the Grav administration.
     */
    public function adminSettingsUrl(): string
    {
        $root = rtrim($this->grav['base_url_relative'], '/');
        if ($this->admin2) {
            return $root . $this->admin2->settingsRoute();
        }

        return $root . $this->grav['admin']->base . '/plugins/genesis';
    }

    /**
     * Admin2 sidebar: Genesis, when the Genesis administration is available (Admin2 without the classic Admin).
     *
     * @param Event $event
     */
    public function onApiSidebarItems(Event $event): void
    {
        $user = $event['user'] ?? null;
        if (!Admin2Standalone::detect($this->grav) || !$user instanceof UserInterface
            || !Admin2Access::canUseGenesis(static fn (string $permission) => $user->authorize($permission))) {
            return;
        }

        $items = $event['items'] ?? [];
        $items[] = [
            'id' => 'genesis',
            'plugin' => 'genesis',
            'label' => 'Genesis',
            'icon' => 'fa-tint',
            'route' => '/plugin/genesis',
            'priority' => 5,
            'badge' => null,
            'authorize' => Admin2Access::GENESIS,
        ];
        $event['items'] = $items;
    }

    /**
     * Admin2 page of the plugin (admin-next/pages/genesis.js): opens the Genesis administration.
     *
     * @param Event $event
     */
    public function onApiPluginPageInfo(Event $event): void
    {
        if (($event['plugin'] ?? null) !== 'genesis' || !Admin2Standalone::detect($this->grav)) {
            return;
        }

        $event['definition'] = [
            'id' => 'genesis',
            'plugin' => 'genesis',
            'title' => 'Genesis',
            'icon' => 'fa-tint',
            'page_type' => 'component',
        ];
    }

    /**
     * API route of the Admin2 handoff (Genesis\Grav\Admin2\HandoffController).
     *
     * @param Event $event
     */
    public function onApiRegisterRoutes(Event $event): void
    {
        if (!Admin2Standalone::detect($this->grav)) {
            return;
        }

        $event['routes']->post('/genesis/handoff', [Admin2HandoffController::class, 'handoff']);
    }

    /**
     * Initialize administration plugin if admin path matches.
     *
     * Disables system cache.
     */
    public function initializeGenesisTheme(): void
    {
        if (!class_exists(Genesis::class)) {
            return;
        }

        // Setup Genesis Framework or throw exception.
        Loader::setup();

        $genesis = Genesis::instance();

        if (!isset($genesis['theme'])) {
            return;
        }

        /** @var Theme $theme */
        $theme = $genesis['theme'];
        $version = isset($this->grav['theme']->genesis) ? $this->grav['theme']->genesis : 0;

        if (!$genesis->isCompatible($version)) {
            $message = "Theme requires Genesis/Genesis v{$version} (or later) in order to work! Please upgrade Genesis Framework.";
            if ($this->inGenesisAdmin()) {
                /** @var Message $messages */
                $messages = $this->grav['messages'];
                $messages->add($message, 'error');
                return;
            }

            throw new \LogicException($message);
        }

        $theme->registerStream(
            [
                "user://data/genesis/themes/{$theme->name}",
                "user://genesis/themes/{$theme->name}", // TODO: remove
            ]
        );

        /** @var UniformResourceLocator $locator */
        $locator = $genesis['locator'];
        $locator->resetScheme('theme')->addPath('theme', '', 'genesis-theme://');
        $locator->addPath('theme', 'blueprints', ['genesis-theme://blueprints', 'genesis-engine://blueprints/pages']);
        $locator->addPath('genesis-theme', 'images', ["image://{$theme->name}"]);

        $this->theme = $theme;
        if (!$this->inGenesisAdmin()) {
            /** @var Platform $platform */
            $platform = $genesis['platform'];

            $enginePaths = $platform->getEnginePaths('genesis-core')[''];
            $platform->set(
                'streams.genesis-admin.prefixes', [
                    ''        => ['genesis-theme://admin', 'plugins://genesis/admin', 'plugins://genesis/admin/common', 'genesis-engine://admin'],
                    'assets/' => array_merge(['plugins://genesis/admin', 'plugins://genesis/admin/common'], $enginePaths, ['genesis-assets://'])
                ]
            );

            // Add admin paths.
            foreach ($platform->get('streams.genesis-admin.prefixes') as $prefix => $paths) {
                $locator->addPath('genesis-admin', $prefix, $paths);
            }

            $this->enable([
                'onTwigTemplatePaths' => ['onThemeTwigTemplatePaths', 10000],
                'onPagesInitialized' => ['onThemePagesInitialized', 100000],
                'onPageInitialized' => ['onThemePageInitialized', -10000],
                'getMaintenancePage' => ['getMaintenancePage', 0],
                'onTwigExtensions' => ['onThemeTwigInitialized', 0],
                'onTwigSiteVariables' => ['onThemeTwigVariables', 0],
                'onPageNotFound' => ['onPageNotFound', 1000],
                'onOutputGenerated' => ['onOutputGenerated', 0],
            ]);
        }

        /** @var Config $global */
        $global = $genesis['global'];
        if ($global->get('asset_timestamps', 1)) {
            $age = $global->get('asset_timestamps_period', 7) * 86400;
            Document::$timestamp_age = $age > 0 ? $age : PHP_INT_MAX;
        } else {
            Document::$timestamp_age = 0;
        }

        // Initialize particle AJAX.
        $this->initializeApi();

        if (\GENESIS_DEBUGGER) {
            Debugger::addMessage("Genesis theme {$theme->name} selected");
        }
    }

    public function initAdminTheme(): void
    {
        /** @var Themes $themes */
        $themes = $this->grav['themes'];
        $themes->initTheme();

        $genesis = Genesis::instance();

        $this->grav['genesis'] = $genesis;
    }

    /**
     * Serve particle AJAX requests in '/api/particles'.
     */
    public function initializeApi(): void
    {
        /** @var Uri $uri */
        $uri = $this->grav['uri'];

        $apiBase = '/api/particle';
        $route = $uri->route();

        if ($route !== $apiBase && strpos($route, $apiBase . '/') !== 0) {
            return;
        }

        /** @var Pages $pages */
        $pages = $this->grav['pages'];

        $root = rtrim($pages->base(), '/');
        $this->apiPath = substr($route, strlen($root . $apiBase) + 1);

        $this->enable([
            'onPagesInitialized' => ['initializeParticleAjax', -9999]
        ]);
    }

    /**
     * Initialize Widgets page.
     */
    public function initializeParticleAjax(): void
    {
        // make sure page is not frozen!
        unset($this->grav['page']);

        // Replace page service with a widget.
        $this->grav['page'] = static function() {
            $page = new Page();
            $props = $_REQUEST;
            $outline = !empty($props['outline']) ? $props['outline'] : 'default';
            $id = !empty($props['id']) ? $props['id'] : null;
            unset($props['outline'], $props['id']);

            $page->init(new \SplFileInfo(__DIR__ . '/pages/particle.md'));
            $page->header(
                array_replace((array) $page->header(),
                ['genesis' => ['outline' => $outline], 'particle' => ['id' => $id], 'ajax' => $props])
            );
            $page->slug('particle');

            if (\GENESIS_DEBUGGER) {
                Debugger::addMessage("AJAX request for {$id}");
            }

            return $page;
        };
    }

    /**
     * Add page template types.
     *
     * @param Event $event
     * @since 5.4.3
     */
    public function onGetPageTemplates(Event $event): void
    {
        /** @var Types $types */
        $types = $event->types;
        $types->scanTemplates('genesis-engine://templates');
    }

    /**
     * Add navigation item to the admin plugin
     */
    public function onAdminMenu(): void
    {
        $nonce = Utils::getNonce('genesis-admin');

        $this->grav['twig']->plugins_hooked_nav['genesis'] = [
            'authorize' => ['admin.genesis', 'admin.themes', 'admin.super'],
            'location' => 'genesis',
            'route' => "genesis/configurations/default/layout?nonce={$nonce}",
            'icon' => 'fa-genesis'
        ];
    }

    /**
     * Replaces page object with admin one.
     */
    public function onAdminPagesInitialized(): void
    {
        // Create admin page. Admin2: a whole document of its own (templates/genesis_admin2.html.twig) and no page
        // access rules (checked before; the Login plugin would test them against the site user).
        $page = new Page;
        $page->init(new \SplFileInfo(__DIR__ . ($this->admin2 ? '/pages/genesis_admin2.md' : '/pages/genesis.md')));
        $page->slug('genesis');

        $genesis = Genesis::instance();

        /** @var Router $router */
        $router = $genesis['router'];
        $response = $router->dispatch();

        // Store response into the page. Admin2: the page content of a site page goes through the site's
        // content plugins (shortcodes, Markdown alerts, ...), which take seconds on the megabytes of the
        // administration; the template prints the response instead (onAdminTwigVariables()).
        if ($this->admin2) {
            $this->admin2Body = (string) $response->getBody();
        } else {
            $page->content($response->getBody());
        }

        // Hook page into Grav as current page.
        unset($this->grav['page']);
        $this->grav['page'] = $page;
    }

    /**
     * Add twig paths to plugin templates.
     */
    public function onAdminTwigInitialized(): void
    {
        /** @var Twig $twig */
        $twig = $this->grav['twig'];

        /** @var UniformResourceLocator $locator */
        $locator = $this->grav['locator'];

        $loader = $twig->loader();
        $loader->prependPath($locator->findResource('plugins://genesis/templates'));
    }

    /**
     * Set all twig variables for generating output.
     */
    public function onAdminTwigVariables(): void
    {
        /** @var Twig $twig */
        $twig = $this->grav['twig'];

        $twig->twig_vars['genesis_url'] = $this->base;
        if ($this->admin2) {
            $root = rtrim($this->grav['base_url_relative'], '/');
            $twig->twig_vars['genesis_admin2'] = [
                'content' => $this->admin2Body,
                'admin_url' => $root . $this->admin2->adminRoute(),
                'signout_url' => $this->base . '/signout?nonce=' . Utils::getNonce('genesis-admin'),
                // Admin2's appearance of the user: light, dark or system (the operating system's).
                'color_mode' => $this->admin2->colorMode(),
            ];
        }
    }

    /**
     * @param Event $event
     */
    public function onThemePagesInitialized(Event $event): void
    {
        $genesis = Genesis::instance();

        /** @var Config $global */
        $global = $genesis['global'];

        // Set page to offline.
        if ($global->get('offline', 0)) {
            if (\GENESIS_DEBUGGER) {
                Debugger::addMessage('Site is Offline!');
            }

            /** @var UserInterface $user */
            $user = $this->grav['user'];
            if (empty($user->authenticated && $user->authorize('site.login'))) {
                if (\GENESIS_DEBUGGER) {
                    Debugger::addMessage('Displaying Offline Page');
                }

                $page = new Page;
                $page->init(new \SplFileInfo(__DIR__ . '/pages/offline.md'));

                unset($this->grav['page']);
                $this->grav['page'] = $page;

                $this->enable([
                    'onMaintenancePage' => ['onMaintenancePage', 100000],
                ]);

                // Site is offline, there is nothing else to do.
                $event->stopPropagation();
            }
        }
    }

    /**
     * @param Event $event
     */
    public function getMaintenancePage(Event $event): void
    {
        if (\GENESIS_DEBUGGER) {
            Debugger::addMessage('Displaying Maintenance Page');
        }

        $page = new Page;
        $page->init(new \SplFileInfo(__DIR__ . '/pages/offline.md'));

        $event->page = $page;

        $this->enable([
            'onMaintenancePage' => ['onThemePageInitialized', 0],
        ]);

        $event->stopPropagation();
    }

    /**
     * Select outline to be used.
     */
    public function onThemePageInitialized(): void
    {
        /** @var PageInterface $page */
        $page = $this->grav['page'];
        $genesis = Genesis::instance();

        /** @var Theme $theme */
        $theme = $genesis['theme'];

        $assignments = new Assignments();

        $header = $page->header();
        if (!empty($header->genesis['outline'])) {
            $this->outline = $header->genesis['outline'];
            if (\GENESIS_DEBUGGER) {
                Debugger::addMessage("Current page forces outline {$this->outline} to be used");
            }
        } elseif ($page->name() === 'notfound.md') {
            $this->outline = '_error';
        }

        if (!$this->outline) {
            if (\GENESIS_DEBUGGER) {
                Debugger::addMessage('Selecting outline (rules, matches, scores):');
                Debugger::addMessage($assignments->getPage());
                Debugger::addMessage($assignments->matches());
                Debugger::addMessage($assignments->scores());
            }

            $this->outline = $assignments->select();
        }

        $theme->setLayout($this->outline);
        $this->setPreset();

        if (\GENESIS_DEBUGGER) {
            /** @var UniformResourceLocator $locator */
            $locator = $genesis['locator'];
            Debugger::setLocator($locator);
        }
    }

    /**
     * Initialize the Genesis Core layout engine.
     */
    public function onThemeTwigTemplatePaths(): void
    {
        /** @var Twig $twig */
        $twig = $this->grav['twig'];
        $twig->twig_paths = array_merge($twig->twig_paths, $this->theme->getTwigPaths());
    }

    /**
     * Initialize the Genesis Core layout engine.
     */
    public function onThemeTwigInitialized(): void
    {
        $this->theme->renderer();
    }

    /**
     * Load current layout.
     */
    public function onThemeTwigVariables(): void
    {
        /** @var Twig $twig */
        $twig = $this->grav['twig'];
        $twig->twig_vars += $this->theme->getContext($twig->twig_vars);
    }

    /**
     * Handle non-existing pages.
     */
    public function onPageNotFound(Event $event): void
    {
        /** @var PageInterface $page */
        $page = $this->grav['page'];

        if ($page->name() === 'offline.md') {
            $event->page = $page;
            $event->stopPropagation();
        } else {
            if (\GENESIS_DEBUGGER) {
                Debugger::addMessage('Page not found');
            }
            $this->outline = '_error';
        }
    }

    /**
     * Initial stab at registering permissions (WIP)
     *
     * @param PermissionsRegisterEvent $event
     * @return void
     */
    public function onRegisterPermissions(PermissionsRegisterEvent $event): void
    {
        $permissions = $event->permissions;

        $actions = PermissionsReader::fromYaml("plugin://{$this->name}/permissions.yaml");

        $permissions->addActions($actions);
    }

    public function setPreset(): void
    {
        $genesis = Genesis::instance();

        /** @var Theme $theme */
        $theme = $genesis['theme'];

        /** @var Request $request */
        $request = $genesis['request'];

        $cookie = md5($theme->name);

        $presetVar = 'presets';
        $resetVar = 'reset-settings';

        if ($request->request[$resetVar] !== null) {
            $preset = false;
        } else {
            $preset = preg_replace('/[^a-z0-9_-]/', '', (string) $request->request[$presetVar]) ?: null;
        }
        if ($preset !== null) {
            if ($preset === false) {
                // Invalidate the cookie.
                $this->updateCookie($cookie, '', time() - 42000);
            } else {
                // Update the cookie.
                $this->updateCookie($cookie, $preset, 0);
            }
        } else {
            $preset = $request->cookie[$cookie];
        }

        if ($preset) {
            $theme->setPreset($preset);
            if (\GENESIS_DEBUGGER) {
                $preset = $theme->preset();
                if ($preset) {
                    Debugger::addMessage("Using preset {$preset}");
                }
            }
        }
    }

    /**
     * @param string $name
     * @param string $value
     * @param int $expire
     */
    protected function updateCookie(string $name, string|false $value, int $expire = 0): void
    {
        /** @var Uri $uri */
        $uri = $this->grav['uri'];

        /** @var GravConfig $config */
        $config = $this->grav['config'];

        $path   = $config->get('system.session.path', '/' . ltrim($uri->rootUrl(false), '/'));
        $domain = $uri->host();

        setcookie($name, $value, $expire, $path, $domain);
    }

    public function onDataTypeExcludeFromDataManagerPluginHook(): void
    {
        if (isset($this->grav['admin']) && $this->grav['admin'] instanceof Admin) {
            $this->grav['admin']->dataTypesExcludedFromDataManagerPlugin[] = 'genesis';
        }
    }

    public function onOutputGenerated(): void
    {
        $genesis = Genesis::instance();

        /** @var Document $document */
        $document = $genesis['document'];

        // Only filter our streams. If there's an error (bad UTF8), fallback with original output.
        $this->grav->output = $document::urlFilter($this->grav->output, false, 0, true) ?: $this->grav->output;
    }
}
