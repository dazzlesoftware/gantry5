<?php

declare(strict_types=1);

/**
 * Administration classes of the test platform for RouterTest, loaded only in the separate
 * processes of RouterTest, so the other tests run without them:
 *
 *   Genesis\Admin\Controller\Html\Routertest   a page ("routertest")
 *   Genesis\Admin\EventListener                the platform's admin event listener (as
 *                                              src/platforms/<platform>/classes/Genesis/Admin/EventListener.php)
 */

namespace Genesis\Admin\Controller\Html {

    use Genesis\Component\Admin\HtmlController;
    use Genesis\Component\Response\HtmlResponse;

    final class Routertest extends HtmlController
    {
        public function index(): string
        {
            return '<p>Router test page</p>';
        }

        public function display(mixed $id): mixed
        {
            return match ($id) {
                // A PHP error converted by the error handler (Whoops).
                'php-error' => throw new \Whoops\Exception\ErrorException('Undefined variable', 0, E_WARNING, __FILE__, __LINE__),
                'failure' => throw new \LogicException('Broken page', 500),
                'redirect' => new \Genesis\Component\Response\RedirectResponse('/admin/elsewhere'),
                default => new HtmlResponse("<p>{$id}</p>", 404),
            };
        }
    }
}

namespace Genesis\Admin {

    use Genesis\Component\Event\Event;
    use Symfony\Component\EventDispatcher\EventSubscriberInterface;

    final class EventListener implements EventSubscriberInterface
    {
        public static function getSubscribedEvents(): array
        {
            return ['admin.global.save' => ['onGlobalSave', 0]];
        }

        public function onGlobalSave(Event $event): void
        {
            $event['saved'] = true;
        }
    }
}
