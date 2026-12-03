<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Admin\Controller\Html;

use Genesis\Component\Admin\HtmlController;
use Genesis\Component\Response\HtmlResponse;
use Genesis\Component\Response\JsonResponse;
use Genesis\Component\Response\RedirectResponse;
use Genesis\Component\Response\Response;
use Genesis\Component\Layout\Layout as LayoutObject;
use Genesis\Framework\Outlines as OutlinesObject;

/**
 * Class Configurations
 * @package Genesis\Admin\Controller\Html
 */
class Configurations extends HtmlController
{
    protected array $httpVerbs = [
        'GET' => [
            '/'                 => 'index',
            '/*'                => 'forward',
            '/*/delete'         => 'confirmDeletion',
            '/*/**'             => 'forward',
        ],
        'POST' => [
            '/'                 => 'undefined',
            '/*'                => 'undefined',
            '/create'           => 'createForm',
            '/create/new'       => 'create',
            '/*/rename'         => 'rename',
            '/*/duplicate'      => 'duplicateForm',
            '/*/duplicate/new'  => 'duplicate',
            '/*/delete'         => 'undefined',
            '/*/delete/confirm' => 'delete',
            '/*/**'             => 'forward',
        ],
        'PUT'    => [
            '/'   => 'undefined',
            '/**' => 'forward'
        ],
        'PATCH'  => [
            '/'   => 'undefined',
            '/**' => 'forward'
        ]
    ];

    /**
     * @return string
     */
    public function index(): string
    {
        return $this->render('@genesis-admin/pages/configurations/configurations.html.twig', $this->params);
    }

    /**
     * @return JsonResponse
     */
    public function createForm(): JsonResponse
    {
        if (!$this->authorize('outline.create')) {
            $this->forbidden();
        }

        $params = [
            'presets' => LayoutObject::presets(),
            'outlines' => $this->container['outlines']
        ];

        $response = ['html' => $this->render('@genesis-admin/ajax/outline-new.html.twig', $params)];

        return new JsonResponse($response);
    }

    /**
     * @return JsonResponse
     */
    public function create(): JsonResponse
    {
        // Check if we want to duplicate outline instead.
        if ($this->request->post['from'] === 'outline') {
            return $this->duplicate((string) $this->request->post['outline']);
        }

        if (!$this->authorize('outline.create')) {
            $this->forbidden();
        }

        /** @var OutlinesObject $outlines */
        $outlines = $this->container['outlines'];
        $title = (string) $this->request->post['title'];
        // The outline form posts the name of a layout preset. A posted array is not a preset:
        // used as the layout structure, it broke the layout ("Attempt to read property on string").
        $preset = $this->request->post['preset'];
        if (!is_string($preset)) {
            $preset = null;
        }

        $id = $outlines->create(null, $title, $preset);

        $html = $this->render('@genesis-admin/layouts/outline.html.twig', ['name' => $id, 'title' => $outlines[$id], 'outlines' => $outlines]);

        return new JsonResponse(['html' => 'Outline created.', 'id' => "outline-{$id}", 'outline' => $html]);
    }

    /**
     * @param string $outline
     * @return JsonResponse
     */
    public function rename(string $outline): JsonResponse
    {
        if (!$this->authorize('outline.rename')) {
            $this->forbidden();
        }

        /** @var OutlinesObject $outlines */
        $outlines = $this->container['outlines'];
        $title = (string) $this->request->post['title'];

        $id = $outlines->rename($outline, $title);

        $html = $this->render('@genesis-admin/layouts/outline.html.twig', ['name' => $id, 'title' => $outlines[$id], 'outlines' => $outlines]);

        return new JsonResponse(['html' => 'Outline renamed.', 'id' => "outline-{$outline}", 'outline' => $html]);
    }

    /**
     * @param string $outline
     * @return JsonResponse
     */
    public function duplicateForm(string $outline): JsonResponse
    {
        if (!$this->authorize('outline.create')) {
            $this->forbidden();
        }

        $params = [
            'outlines' => $this->container['outlines'],
            'outline' => $outline,
            'duplicate' => true
        ];

        $response = ['html' => $this->render('@genesis-admin/ajax/outline-new.html.twig', $params)];

        return new JsonResponse($response);
    }

    /**
     * @param string $outline
     * @return JsonResponse
     */
    public function duplicate(string $outline): JsonResponse
    {
        if (!$this->authorize('outline.create')) {
            $this->forbidden();
        }

        /** @var OutlinesObject $outlines */
        $outlines = $this->container['outlines'];
        $title = (string) $this->request->post['title'];
        $inherit = \in_array((string) $this->request->post['inherit'], ['1', 'true'], true);

        $id = $outlines->duplicate($outline, $title, $inherit);

        $html = $this->render('@genesis-admin/layouts/outline.html.twig', ['name' => $id, 'title' => $outlines[$id], 'outlines' => $outlines]);

        return new JsonResponse(['html' => 'Outline duplicated.', 'id' => $id, 'outline' => $html]);
    }

    /**
     * @param string $outline
     * @return JsonResponse
     * @throws \Exception
     */
    public function delete(string $outline): JsonResponse
    {
        if (!$this->authorize('outline.delete')) {
            $this->forbidden();
        }

        /** @var OutlinesObject $outlines */
        $outlines = $this->container['outlines'];
        $list = $outlines->user();

        if (!isset($list[$outline])) {
            $this->forbidden();
        }

        $outlines->delete($outline);

        return new JsonResponse(['html' => 'Outline deleted.', 'outline' => $outline]);
    }

    /**
     * @return JsonResponse
     */
    public function confirmDeletion(string $id): JsonResponse
    {
        /** @var OutlinesObject $outlines */
        $outlines = $this->container['outlines'];

        $params = [
            'id' => $id,
            'page_type' => 'OUTLINE',
            'outline' => $outlines->title($id),
            'inherited' => $outlines->getInheritingOutlines($id)
        ];

        $html = $this->render('@genesis-admin/pages/configurations/confirm-deletion.html.twig', $params);

        return new JsonResponse(['html' => $html]);
    }

    /**
     * @return Response
     */
    public function forward(string ...$path): Response
    {
        $outline = array_shift($path);
        $page = array_shift($path);

        $method = (string) $this->params['method'];

        if (!isset($outline) || !isset($page)) {
            if ($this->params['format'] !== 'json') {
                // Redirect path to the styles page of the selected outline.
                return new RedirectResponse($this->container->route('configurations', is_string($outline) ? $outline : 'default', 'layout'));
            }

            // In JSON response display the proper view instead.
            $page = null !== $outline ? $outline : 'layout';
            $outline = 'default';
        }

        $outlines = $this->container['outlines'];

        if (!isset($outlines[$outline])) {
            throw new \RuntimeException('Outline not found.', 404);
        }

        $this->container['outline'] = $outline;
        $this->container['configuration'] = $outline;

        $resource = $this->params['location'] . '/'. $page;

        $this->params['outline'] = $outline;
        $this->params['configuration'] = $outline;
        $this->params['location'] = $resource;
        $this->params['configuration_page'] = $page;
        $this->params['navbar'] = !empty($this->request->get['navbar']);

        return $this->executeForward($resource, $method, $path, $this->params);
    }

    /**
     * @param string $resource
     * @param string $method
     * @param array $path
     * @param array $params
     * @return Response
     */
    protected function executeForward(string $resource, string $method = 'GET', array $path = [], array $params = []): Response
    {
        $class = '\\Genesis\\Admin\\Controller\\Html\\' . \strtr(ucwords(\strtr($resource, '/', ' ')), ' ', '\\');
        if (!\class_exists($class)) {
            throw new \RuntimeException('Page not found', 404);
        }

        /** @var HtmlController $controller */
        $controller = new $class($this->container);

        // Execute action.
        $response = $controller->execute($method, $path, $params);

        if (!$response instanceof Response) {
            $response = new HtmlResponse($response);
        }

        return $response;
    }
}
