<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Framework\Services;

use Genesis\Component\Whoops\SystemFacade;
use Genesis\Debugger;
use Genesis\Framework\Platform;
use Genesis\Framework\Request;
use Pimple\Container;
use Pimple\ServiceProviderInterface;
use DazzleSoftware\Toolbox\ResourceLocator\UniformResourceLocator;
use Whoops\Handler\JsonResponseHandler;
use Whoops\Handler\PrettyPageHandler;
use Whoops\Run;

/**
 * Class ErrorServiceProvider
 * @package Genesis\Framework\Services
 */
class ErrorServiceProvider implements ServiceProviderInterface
{
    /** @var string */
    protected string $format;

    /**
     * ErrorServiceProvider constructor.
     * @param string $format
     */
    public function __construct(string $format = 'html')
    {
        $this->format = $format;
    }

    /**
     * Detailed error pages (Whoops) are only allowed for logged-in administrators: never for
     * anonymous visitors, even when the site is in development mode or debugging is on.
     *
     * @param Container $container
     * @return bool
     */
    public static function allowed(Container $container): bool
    {
        try {
            /** @var Platform $platform */
            $platform = $container['platform'];

            return $platform->canViewErrorDetails();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * @param Container $container
     */
    public function register(Container $container): void
    {
        // Defense in depth: never register the detailed handler for anyone but administrators.
        if (!static::allowed($container)) {
            return;
        }

        /** @var UniformResourceLocator $locator */
        $locator = $container['locator'];

        /** @var Platform $platform */
        $platform = $container['platform'];

        // Setup Whoops-based error handler
        $system = new SystemFacade($platform->errorHandlerPaths());
        $errors = new Run($system);

        $error_page = new PrettyPageHandler();
        $error_page->setPageTitle('Crikey! There was an error...');
        // No editor links: they expose absolute file paths as URLs.
        $error_page->setEditor(static fn () => false);
        foreach ($locator->findResources('genesis-assets://css/whoops.css') as $path) {
            $error_page->addResourcePath(\dirname($path));
        }
        $error_page->addCustomCss('whoops.css');

        static::hideSensitiveData($error_page);

        $errors->pushHandler($error_page);

        // Go through Genesis's own Request abstraction rather than $_SERVER / Whoops's
        // Misc::isAjaxRequest() directly -- some hosts (e.g. phpBB) replace the raw superglobals
        // with guarded objects that trigger a fatal error on any direct access outside of their
        // own request abstraction, which Request's platform-specific implementation already
        // knows how to read safely.
        /** @var Request $request */
        $request = $container['request'];
        $accept = (string) $request->server['HTTP_ACCEPT'];
        $requestedWith = (string) $request->server['HTTP_X_REQUESTED_WITH'];

        $jsonRequest = $this->format === 'json' || $accept === 'application/json';
        $ajaxRequest = \strtolower($requestedWith) === 'xmlhttprequest';

        if ($ajaxRequest || $jsonRequest) {
            $json_handler = new JsonResponseHandler();
            $json_handler->addTraceToOutput(false);
            //$json_handler->setJsonApi(true);

            $errors->pushHandler($json_handler);
        }

        $errors->register();

        $container['errors'] = $errors;

        if (\GENESIS_DEBUGGER) {
            Debugger::setErrorHandler();
        }
    }

    /**
     * Hides request and environment data on the error page: every superglobal value except a
     * short list of harmless request details, all cookies, session, POST and uploaded file data,
     * and the whole environment (database credentials, keys, salts, tokens).
     *
     * @param PrettyPageHandler $page
     */
    public static function hideSensitiveData(PrettyPageHandler $page): void
    {
        $safeServerKeys = [
            'REQUEST_METHOD', 'REQUEST_URI', 'QUERY_STRING', 'HTTP_HOST', 'HTTP_USER_AGENT', 'HTTP_ACCEPT',
            'REQUEST_TIME', 'REQUEST_TIME_FLOAT', 'SERVER_PROTOCOL',
        ];

        // Some hosts (phpBB) replace the superglobals with guarded objects: only real arrays are read.
        // phpcs:disable WordPress.Security.NonceVerification -- only array keys are read, to hide them.
        $globals = [
            '_SERVER' => isset($_SERVER) && is_array($_SERVER) ? $_SERVER : [],
            '_ENV' => isset($_ENV) && is_array($_ENV) ? $_ENV : [],
            '_COOKIE' => isset($_COOKIE) && is_array($_COOKIE) ? $_COOKIE : [],
            '_SESSION' => isset($_SESSION) && is_array($_SESSION) ? $_SESSION : [],
            '_POST' => isset($_POST) && is_array($_POST) ? $_POST : [],
            '_FILES' => isset($_FILES) && is_array($_FILES) ? $_FILES : [],
        ];
        // phpcs:enable WordPress.Security.NonceVerification

        foreach ($globals as $global => $values) {
            foreach (array_keys($values) as $key) {
                if ($global !== '_SERVER' || !\in_array($key, $safeServerKeys, true)) {
                    $page->hideSuperglobalKey($global, $key);
                }
            }
        }

        // Environment variables also show up in $_SERVER on most hosts.
        foreach (array_keys((array) getenv()) as $key) {
            $page->hideSuperglobalKey('_ENV', $key);
            if (!\in_array($key, $safeServerKeys, true)) {
                $page->hideSuperglobalKey('_SERVER', $key);
            }
        }
    }
}
