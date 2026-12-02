<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Admin\Controller\Html;

use Genesis\Admin\Validator;
use Genesis\Component\Admin\HtmlController;
use Genesis\Component\Config\BlueprintSchema;
use Genesis\Component\Config\BlueprintForm;
use Genesis\Component\Config\Config;
use Genesis\Component\Position\Module;
use Genesis\Component\Position\Position;
use Genesis\Component\Response\JsonResponse;
use Genesis\Framework\Assignments;
use Genesis\Framework\Positions as PositionsObject;

/**
 * Class Positions
 * @package Genesis\Admin\Controller\Html
 */
class Positions extends HtmlController
{
    protected array $httpVerbs = [
        'GET' => [
            '/'                   => 'index',
            '/*'                  => 'undefined',
            '/*/add'              => 'selectParticle',
        ],
        'POST' => [
            '/'                   => 'save',
            '/create'             => 'create',
            '/*'                  => 'undefined',
            '/*/rename'           => 'rename',
            '/*/duplicate'        => 'duplicate',
            '/*/delete'           => 'delete',
            '/*/edit'             => 'undefined',
            '/*/edit/particle'    => 'particle',
            '/*/edit/particle/*'  => 'validateParticle',
            '/edit'               => 'undefined',
            '/edit/particle'      => 'particle',
        ]
    ];

    /**
     * @return string
     */
    public function index(): string
    {
        $this->params['positions'] = $this->container['positions'];

        return $this->render('@genesis-admin/pages/positions/positions.html.twig', $this->params);
    }

    /**
     * @return JsonResponse
     */
    public function create(): JsonResponse
    {
        // Create only exists for JSON.
        if (empty($this->params['ajax'])) {
            $this->undefined();
        }

        /** @var PositionsObject $positions */
        $positions = $this->container['positions'];

        $title = (string) $this->request->post->get('title', 'Untitled');
        $key = (string) $this->request->post['key'];

        $id = $positions->create($title, $key);

        // The template lists the modules of the position object (a new position has none).
        $html = $this->render('@genesis-admin/layouts/position.html.twig', ['position' => new Position($id, ['title' => $title])]);

        return new JsonResponse(['html' => sprintf("Position '%s' created.", $id), 'id' => "position-{$id}", 'key' => $id, 'position' => $html]);
    }

    /**
     * @param string $old
     * @return JsonResponse
     */
    public function rename(string $old): JsonResponse
    {
        // Rename only exists for JSON.
        if (empty($this->params['ajax'])) {
            $this->undefined();
        }

        $title = (string) $this->request->post['title'];
        $key = (string) $this->request->post['key'];
        $data = (string) $this->request->post['data'];

        /** @var PositionsObject $positions */
        $positions = $this->container['positions'];
        $position = $positions[$old];
        $exists = isset($position);

        if (!$exists) {
            if (!$data) {
                throw new \RuntimeException('Position not found.', 404);
            }

            $position = new Position($key ?: $old);
        }

        if (strlen($title)) {
            $position->title = (string) $title;
        }
        if ($exists && strlen($key)) {
            $position = $position->rename($key);
        } else {
            $position->save();
        }

        if ($data) {
            $decoded = json_decode($data, true);
            $data = ['title' => $position->title] + (is_array($decoded) ? $decoded : []);

            $position = new Position($position->name, $data);
        }

        $html = $this->render('@genesis-admin/layouts/position.html.twig', ['position' => $position]);

        return new JsonResponse(['html' => sprintf("Position saved"), 'id' => "position-{$position->name}", 'key' => $position->name, 'position' => $html]);
    }

    /**
     * @param string $position
     * @return JsonResponse
     */
    public function duplicate(string $position): JsonResponse
    {
        // Duplicate only exists for JSON.
        if (empty($this->params['ajax'])) {
            $this->undefined();
        }

        /** @var PositionsObject $positions */
        $positions = $this->container['positions'];

        $id = $positions->duplicate($position);

        return new JsonResponse(['html' => sprintf("Position duplicated as '%s'.", $id)]);
    }

    /**
     * @param string $position
     * @return JsonResponse
     */
    public function delete(string $position): JsonResponse
    {
        // Delete only exists for JSON.
        if (empty($this->params['ajax'])) {
            $this->undefined();
        }

        /** @var PositionsObject $positions */
        $positions = $this->container['positions'];

        $positions->delete($position);

        return new JsonResponse(['html' => sprintf("Position '%s' deleted.", $position), 'position' => $position]);
    }

    /**
     * @return JsonResponse
     */
    public function save(): JsonResponse
    {
        // Save only exists for JSON.
        if (empty($this->params['ajax'])) {
            $this->undefined();
        }

        $data = $this->request->post->getJsonArray('positions');

        /** @var PositionsObject $positions */
        $positions = $this->container['positions'];
        $positions->import($data);

        return new JsonResponse(['html' => sprintf("Positions saved.")]);
    }

    /**
     * @param string|null $position
     * @return string
     */
    public function particle(?string $position = null): string
    {
        if (!$position) {
            $position = (string) $this->request->post['position'];
        }
        $data = $this->request->post['item'];
        if ($data) {
            $decoded = json_decode((string) $data, true);
            $data = is_array($decoded) ? $decoded : [];
        } else {
            $data = $this->request->post->getArray();
        }
        $name = isset($data['options']['type']) ? $data['options']['type'] : (isset($data['particle']) ? $data['particle'] : null);
        if (!is_string($name) || $name === '') {
            throw new \RuntimeException('Particle type was not provided', 400);
        }

        $blueprints = $this->container['particles']->getBlueprintForm($name);

        $chromeBlueprints = BlueprintForm::instance('position/chrome.yaml', 'genesis-admin://blueprints');

        $data['title'] = isset($data['title']) ? $data['title'] : $blueprints['name'];
        $data['chrome'] = isset($data['chrome']) ? $data['chrome'] : [];
        $data['options'] = isset($data['options']) ? $data['options'] : [];
        $data['options']['type'] = $name;
        $attributes = isset($data['options']['attributes']) ? $data['options']['attributes'] : [];
        // Settings saved with the former "Content Source: Joomla" select: shown as that content source.
        $attributes = $this->container['particles']->upgradeLegacyContent($name, $attributes, $this->container['config']->get("particles.{$name}"));
        $assignments = new Assignments();

        $this->params += [
            'item'          => $data,
            'data'          => [
                'particles' => [$name => $attributes],
                'chrome'    => $data['chrome'],
                'assignments' => isset($data['assignments']) ? $data['assignments'] : 'all'
            ],
            'particle'      => $blueprints,
            'chrome'        => $chromeBlueprints,
            'assignments'   => $assignments->get(),
            'parent'        => 'settings',
            'prefix'        => "particles.{$name}.",
            'route'         => "configurations.default.settings",
            'action'        => "positions/{$position}/edit/particle/{$name}"
        ];

        return $this->render('@genesis-admin/pages/positions/particle.html.twig', $this->params);
    }

    /**
     * @param string $position
     * @param string $name
     * @return JsonResponse
     */
    public function validateParticle(string $position, string $name): JsonResponse
    {
        // Validate only exists for JSON.
        if (empty($this->params['ajax'])) {
            $this->undefined();
        }

        if (!$this->request->post->get('_end')) {
            throw new \OverflowException("Incomplete data received. Please increase the value of 'max_input_vars' variable (in php.ini or .htaccess)", 400);
        }

        // Load particle blueprints and default settings.
        $validator = new BlueprintSchema;
        $validator->embed('options', $this->container['particles']->get($name));

        $blueprints = $this->container['particles']->getBlueprintForm($name);

        // Create configuration from the defaults.
        $data = new Config([],
            static function () use ($validator): BlueprintSchema {
                return $validator;
            }
        );

        $data->set('position', $position);
        $data->set('id', $id = $this->request->post['id']);
        $data->set('type', 'particle');
        $data->set('title', $this->request->post['title'] ?: $blueprints->get('name'));
        $data->set('chrome', $this->request->post->getArray('chrome'));
        $data->set('options.type', $name);
        $data->set('options.attributes', $this->request->post->getArray("particles.{$name}"));
        $data->def('options.attributes.enabled', 1);

        $assignments = (new Assignments())->filter($this->request->post->getArray('assignments'), true);

        if (!$assignments) {
            // Use special syntax for no assignments.
            $assignments = 'none';
        } elseif ($assignments === ['page' => [true]]) {
            // Use special syntax for assigned to all pages. This is a special case and hardcoded for now.
            $assignments = 'all';
        }

        $data->set('assignments', $assignments);

        // The particle and chrome settings against the blueprints of the form (Positions::particle()).
        // The particle fields the module does not override fall back to the particle defaults.
        Validator::validate(
            $blueprints,
            (array) $data->get('options.attributes'),
            (array) $this->container['config']->get("particles.{$name}"),
            sprintf('particle "%s"', $blueprints->get('name') ?: $name)
        );
        Validator::validate(
            BlueprintForm::instance('position/chrome.yaml', 'genesis-admin://blueprints'),
            (array) $data->get('chrome'),
            [],
            'the module chrome'
        );

        // Fill parameters to be passed to the template file.
        $this->params['position'] = $position;
        $this->params['item'] = (object) $data->toArray();
        // A new module has no id yet.
        $this->params['module'] = new Module((string) $id, $position, $data->toArray());

        $html = $this->render('@genesis-admin/pages/positions/item.html.twig', $this->params);

        return new JsonResponse(['item' => $data->toArray(), 'html' => $html, 'position' => $position]);
    }

    /**
     * @param string $position
     * @return string
     */
    public function selectParticle(string $position): string
    {
        $groups = [];
        foreach ($this->container['particles']->categories() as $category) {
            $groups[$category] = ['particle' => []];
        }

        $particles = [
            'position'    => [],
            'spacer'      => [],
            'system'      => [],
            'particle'    => [],
        ];

        $particles = array_replace($particles, $this->getParticles());
        unset($particles['atom'], $particles['position']);

        foreach ($particles as &$group) {
            asort($group);
        }
        unset($group);

        foreach ($particles['particle'] as $name => $particle) {
            $groups[$particle['_genesis_category']]['particle'][$name] = $particle;
        }

        $this->params += [
            'particles' => $groups,
            'route' => "positions/{$position}/edit/particle",
        ];

        return $this->render('@genesis-admin/modals/particle-picker.html.twig', $this->params);
    }

    /**
     * @return array
     */
    protected function getParticles(): array
    {
        $particles = $this->container['particles']->all();

        $list = [];
        foreach ($particles as $name => $particle) {
            $type = isset($particle['type']) ? $particle['type'] : 'particle';
            $particleName = isset($particle['name']) ? $particle['name'] : $name;
            $particleIcon = isset($particle['icon']) ? $particle['icon'] : null;
            $category = $this->container['particles']->category($name, $particle);
            $list[$type][$name] = [
                'name' => $particleName,
                'icon' => $particleIcon,
                '_genesis_source' => $this->container['particles']->isThemeParticle($name) ? 'theme' : null,
                '_genesis_category' => $category['label'],
                '_genesis_category_slug' => $category['slug']
            ];
        }

        return $list;
    }
}
