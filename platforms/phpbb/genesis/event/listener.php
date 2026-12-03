<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace dazzlesoftware\genesis\event;

use phpbb\event\data;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Boots the Genesis Framework for the current phpBB request and lets Genesis render the entire
 * page, the same way Genesis owns the page in Joomla/WordPress/Grav.
 *
 * phpBB always compiles head+body+footer as a single Twig template per request (the "body"
 * handle, e.g. index_body.html, which itself `<!-- INCLUDE -->`s overall_header.html /
 * overall_footer.html). This listener suppresses phpBB's own final render/echo of that handle
 * (via the `display_template` override on `core.page_footer_after`), captures the fully
 * rendered HTML as a string instead, splits it at the `<!-- GENESIS:HEAD_END -->` marker (see
 * themes/argon/phpbb/template/overall_header.html and Genesis\phpBB\RenderedPage) into a <head>
 * fragment and a body fragment, and hands both to Genesis's own page.html.twig so Genesis can
 * build the real <html>/<head>/<body> around them with its own positions.
 */
class listener implements EventSubscriberInterface
{
    /** @var ContainerInterface */
    protected ContainerInterface $container;

    /** @var \phpbb\path_helper */
    protected \phpbb\path_helper $pathHelper;

    /** @var bool */
    protected bool $booted = false;

    /**
     * @param ContainerInterface $container
     * @param \phpbb\path_helper $pathHelper
     */
    public function __construct(ContainerInterface $container, \phpbb\path_helper $pathHelper)
    {
        $this->container = $container;
        $this->pathHelper = $pathHelper;
    }

    /**
     * @return array
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'core.user_setup' => 'onUserSetup',
            'core.user_setup_after' => 'onUserSetupAfter',
            'core.page_header' => 'onPageHeader',
            'core.page_footer_after' => 'onPageFooterAfter',
        ];
    }

    /**
     * Loads the language strings of the Genesis styles' board templates (language/<lang>/genesis_frontend.php).
     *
     * @param data $event
     * @return void
     */
    public function onUserSetup(data $event): void
    {
        $langSetExt = $event['lang_set_ext'];
        $langSetExt[] = ['ext_name' => 'dazzlesoftware/genesis', 'lang_set' => 'genesis_frontend'];
        $event['lang_set_ext'] = $langSetExt;
    }

    /**
     * Registers Genesis' Twig extension on phpBB's (shared) Twig environment (via getTheme()->renderer()) as soon
     * as the user's style is known, before phpBB renders any template: Twig locks its extension set the first
     * time it renders anything. Some pages render templates before page_header() -- the custom profile fields of
     * UCP > Profile > Edit profile (profilefields/*.html, assign_display()) -- and failed with "Unable to register
     * extension ... as extensions have already been initialized" when this ran on core.page_header only.
     *
     * Not in the ACP (its own style, and the Genesis module boots the administered theme) nor for AJAX requests
     * (their responses are not Genesis pages).
     *
     * @return void
     */
    public function onUserSetupAfter(): void
    {
        if (\defined('ADMIN_START') || \defined('IN_ADMIN')) {
            return;
        }

        /** @var \phpbb\request\request_interface $request */
        $request = $this->container->get('request');
        if ($request->is_ajax()) {
            return;
        }

        $this->getTheme()?->renderer();
    }

    /**
     * The same as onUserSetupAfter() for pages that did not set up the user's style before page_header()
     * (renderer() runs once per request).
     *
     * @return void
     */
    public function onPageHeader(): void
    {
        $this->getTheme()?->renderer();
    }

    /**
     * @param data $event
     * @return void
     */
    public function onPageFooterAfter(data $event): void
    {
        if (!$event['display_template']) {
            // Something already suppressed the normal render (e.g. an AJAX response); leave it alone.
            return;
        }

        $theme = $this->getTheme();
        if ($theme === null) {
            // The style shown is not a Genesis style (prosilver, ...): phpBB renders it alone.
            return;
        }

        /** @var \phpbb\template\template $template */
        $template = $this->container->get('template');
        $rendered = $template->assign_display('body', '', true);

        ['head' => $head, 'body' => $body] = \Genesis\phpBB\RenderedPage::split($rendered);

        try {
            $rendered_page = $theme->render('@genesis-core/index.html.twig', [
                'content' => $body,
                'phpbb_head' => $head,
            ]);
        } catch (\Throwable $e) {
            $rendered_page = '<pre style="white-space:pre-wrap;color:#c00;padding:1em;background:#fee;">'
                . htmlspecialchars($e->getMessage() . "\n" . $e->getTraceAsString(), ENT_QUOTES)
                . '</pre>';
        }

        // Defensive safety net: the base output-buffer level at this point in a phpBB request is
        // always exactly 1 (opened by phpBB's own bootstrap). A Twig \Exception/\Error thrown
        // while inside a native `{% set x %}...{% endset %}` capture (compiles to
        // `ob_start(); ...; $x = ob_get_clean();`) skips that ob_get_clean(), leaking an extra
        // open buffer level for the rest of the request -- this actually happened here once (see
        // Theme::renderer()'s Lexer-reset fix for the real cause: a SyntaxError from a corrupted
        // shared Twig Lexer, caught by the particle's own outer `{% try %}` so render() itself
        // still returned successfully) and produced a silent `Content-Length: 0` response, since
        // phpBB's own exit_handler() (includes/functions.php) only pops ONE buffer level
        // (`(ob_get_level() > 0) ? @ob_flush() : @flush();`) -- insufficient with 2+ open.
        // Collapse back to the 1-level baseline unconditionally before echoing, so any future
        // exception-during-a-capture bug degrades to a normal caught-error page instead of a
        // silently empty one.
        while (ob_get_level() > 1) {
            ob_end_flush();
        }

        echo $rendered_page;

        $event['display_template'] = false;
    }

    /**
     * The Genesis theme of the phpBB style shown to the current user, or null when that style is not a
     * Genesis style (see Genesis\phpBB\ThemeLocator).
     *
     * @return \Genesis\Framework\Theme|null
     */
    protected function getTheme(): ?\Genesis\Framework\Theme
    {
        $this->boot();

        $genesis = \Genesis\Framework\Genesis::instance();
        if (isset($genesis['theme'])) {
            return $genesis['theme'];
        }

        $theme = \Genesis\phpBB\Runtime::frontendTheme();

        return $theme === null ? null : \Genesis\phpBB\Runtime::registerTheme($genesis, $theme);
    }

    /**
     * Bootstraps the Genesis Framework container for this request, on first use only.
     *
     * @return void
     */
    protected function boot(): void
    {
        if ($this->booted) {
            return;
        }

        $this->booted = true;

        $rootPath = rtrim((string) realpath($this->pathHelper->get_phpbb_root_path()), '/\\') . '/';
        $extPath = rtrim((string) realpath(__DIR__ . '/..'), '/\\') . '/';

        if (!\defined('GENESIS_PHPBB_ROOT_PATH')) {
            \define('GENESIS_PHPBB_ROOT_PATH', $rootPath);
        }
        if (!\defined('GENESIS_PHPBB_EXT_PATH')) {
            \define('GENESIS_PHPBB_EXT_PATH', $extPath);
        }

        require_once $extPath . 'vendor/autoload.php';
        require_once $extPath . 'src/Loader.php';

        \Genesis\Loader::setup();

        \Genesis\phpBB\Runtime::boot($this->container, $rootPath, $this->pathHelper->get_php_ext(), $extPath);
    }
}
