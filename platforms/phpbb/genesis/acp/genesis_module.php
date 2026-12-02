<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace dazzlesoftware\genesis\acp;

class genesis_module
{
    /** @var string */
    public string $page_title = '';

    /** @var string */
    public string $tpl_name = '';

    /** @var string */
    public string $u_action = '';

    /**
     * @param int|string $id
     * @param string $mode
     * @return void
     */
    public function main(int|string $id, string $mode): void
    {
        global $phpbb_container;

        $this->boot($phpbb_container);

        if (!\defined('GENESIS_ADMIN_PATH')) {
            \define('GENESIS_ADMIN_PATH', GENESIS_PHPBB_EXT_PATH . 'admin');
        }
        if (!\defined('GENESISADMIN_PATH')) {
            \define('GENESISADMIN_PATH', GENESIS_ADMIN_PATH);
        }

        $genesis = \Genesis\Framework\Genesis::instance();

        /** @var \phpbb\template\template $template */
        $template = $phpbb_container->get('template');
        $this->tpl_name = 'acp_genesis';
        $this->page_title = 'ACP_GENESIS_TITLE';

        // The theme of the board's default style (a Genesis style installed from phpbb-style_<theme>.zip).
        $theme = \Genesis\phpBB\Runtime::adminTheme();
        if ($theme === null) {
            $template->assign_var('GENESIS_ADMIN_HTML', '<div class="errorbox"><p>'
                . 'No Genesis style is installed. Install a Genesis style (phpbb-style_&lt;theme&gt;.zip) in '
                . 'Customise &raquo; Styles, then make it the default style.</p></div>');

            return;
        }
        \Genesis\phpBB\Runtime::registerTheme($genesis, $theme);

        $router = new \Genesis\Admin\Router($genesis);

        // If something fatals (not merely throws) inside dispatch(), make sure whatever ended up
        // in the output buffer -- including any error text phpBB or PHP itself printed -- still
        // reaches the browser instead of being silently swallowed by an open ob_start().
        \register_shutdown_function(static function (): void {
            while (\ob_get_level() > 0) {
                \ob_end_flush();
            }
        });

        /** @var \phpbb\request\request $request */
        $request = $phpbb_container->get('request');

        // The shared admin JS calls fetch() directly and never sets X-Requested-With, so
        // \phpbb\request\request::is_ajax() (which keys off that header) never returns true for
        // these calls. `genesis_path` is NOT a safe signal on its own: page.html.twig rewrites the
        // visible URL via history.replaceState() to include the current genesis_path (so a plain
        // POST-to-window.location.href submit picks it up too), so a plain F5 reload of that
        // rewritten URL would also carry genesis_path and would incorrectly get routed as ajax. Only
        // `genesis_format` (appended via Router's ajax_suffix, '&genesis_format=json') is exclusive to
        // JS-issued fetch() calls -- the URL rewrite deliberately never sets it.
        $isGenesisAjax = $request->is_set('genesis_format');

        if ($isGenesisAjax) {
            // The admin JS fetches particle forms / save results to inject directly into a modal
            // or to parse as JSON -- it wants Genesis's own response completely bare, not wrapped
            // in phpBB's ACP chrome (which would nest a second full <html> document inside the
            // modal, with its own relative asset links resolving wrong once injected).
            try {
                $router->dispatch();
            } catch (\Throwable $e) {
                echo '<pre style="white-space:pre-wrap;color:#c00;padding:1em;background:#fee;">'
                    . htmlspecialchars($e->getMessage() . "\n" . $e->getTraceAsString(), ENT_QUOTES)
                    . '</pre>';
            }
            exit;
        }

        \ob_start();
        try {
            $router->dispatch();
            $html = \ob_get_clean();
        } catch (\Throwable $e) {
            $html = \ob_get_clean();
            $html .= '<pre style="white-space:pre-wrap;color:#c00;padding:1em;background:#fee;">'
                . htmlspecialchars($e->getMessage() . "\n" . $e->getTraceAsString(), ENT_QUOTES)
                . '</pre>';
        }

        $template->assign_var('GENESIS_ADMIN_HTML', $html);
    }

    /**
     * Bootstraps the Genesis Framework container for this request, on first use only. Mirrors
     * event/listener.php::boot() (front-end bootstrap) -- kept separate since the ACP module and
     * the front-end listener are wired through completely different phpBB entry points, and the
     * module has direct access to $phpbb_container while the listener gets it via constructor
     * injection.
     *
     * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
     * @return void
     */
    protected function boot(\Symfony\Component\DependencyInjection\ContainerInterface $container): void
    {
        static $booted = false;

        if ($booted) {
            return;
        }

        $booted = true;

        /** @var \phpbb\path_helper $pathHelper */
        $pathHelper = $container->get('path_helper');

        $rootPath = rtrim((string) realpath($pathHelper->get_phpbb_root_path()), '/\\') . '/';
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

        \Genesis\phpBB\Runtime::boot($container, $rootPath, $pathHelper->get_php_ext(), $extPath);
    }
}
