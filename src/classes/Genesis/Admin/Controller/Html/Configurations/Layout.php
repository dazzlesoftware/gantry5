<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Admin\Controller\Html\Configurations;

use Genesis\Admin\Events\LayoutEvent;
use Genesis\Admin\Validator;
use Genesis\Component\Admin\HtmlController;
use Genesis\Component\Config\BlueprintSchema;
use Genesis\Component\Config\BlueprintForm;
use Genesis\Component\Config\Config;
use Genesis\Component\File\CompiledYamlFile;
use Genesis\Component\Layout\Layout as LayoutObject;
use Genesis\Component\Response\JsonResponse;
use Genesis\Framework\Outlines;

/**
 * Class Layout
 * @package Genesis\Admin\Controller\Html\Configurations
 */
class Layout extends HtmlController
{
    protected array $httpVerbs = [
        'GET'    => [
            '/'         => 'index',
            '/create'   => 'create',
            '/create/*' => 'create',
            '/*'        => 'undefined',
            '/switch'   => 'listSwitches',
            '/switch/*' => 'switchLayout',
            '/preset'   => 'undefined',
            '/preset/*' => 'preset'
        ],
        'POST'   => [
            '/'                     => 'save',
            '/*'                    => 'undefined',
            '/*/*'                  => 'particle',
            '/switch'               => 'undefined',
            '/switch/*'             => 'switchLayout',
            '/preset'               => 'undefined',
            '/preset/*'             => 'preset',
            '/particles'            => 'undefined',
            '/particles/*'          => 'undefined',
            '/particles/*/validate' => 'validate'
        ],
        'PUT'    => [
            '/*' => 'replace'
        ],
        'PATCH'  => [
            '/*' => 'update'
        ],
        'DELETE' => [
            '/*' => 'destroy'
        ]
    ];

    /**
     * @param string|null $id
     * @return string
     */
    public function create(?string $id = null): string
    {
        if (!$id) {
            // TODO: we might want to display list of options here
            throw new \RuntimeException('Not Implemented', 404);
        }

        // A layout from the preset (not an outline): presets are not outlines, Layout::instance("presets/<id>") failed.
        $layout = new LayoutObject($id, LayoutObject::preset($id));

        $this->params['page_id'] = $id;
        $this->params['layout'] = $layout->prepareColumns()->toArray();

        return $this->render('@genesis-admin/pages/configurations/layouts/create.html.twig', $this->params);
    }

    /**
     * @return string
     */
    public function index(): string
    {
        $outline = (string) $this->params['outline'];
        $layout = $this->getLayout($outline);

        $groups = [
            'Positions' => ['position' => [], 'spacer' => [], 'system' => []]
        ];
        foreach ($this->container['particles']->categories() as $category) {
            $groups[$category] = ['particle' => []];
        }

        $particles = [
            'position' => [],
            'spacer' => [],
            'system' => [],
            'particle' => []
        ];

        $particles = array_replace($particles, $this->getParticles());
        foreach ($particles as &$group) {
            asort($group);
        }
        unset($group);

        foreach (['position', 'spacer', 'system'] as $type) {
            $groups['Positions'][$type] = $particles[$type];
        }
        foreach ($particles['particle'] as $name => $particle) {
            $groups[$particle['_genesis_category']]['particle'][$name] = $particle;
        }

        $this->params['page_id'] = $outline;
        $this->params['layout'] = $layout->prepareColumns()->toArray();
        $this->params['preset'] = $layout->preset;
        $this->params['preset_title'] = ucwords(\trim(\str_replace('_', ' ', $layout->preset['name'])));
        $this->params['id'] = ucwords(\str_replace('_', ' ', \ltrim($outline, '_')));
        $this->params['particles'] = $groups;
        $this->params['switcher_url'] = \str_replace('.', '/', "configurations.{$outline}.layout.switch");

        return $this->render('@genesis-admin/pages/configurations/layouts/edit.html.twig', $this->params);
    }

    public function save(): void
    {
        $layout = $this->request->post->get('layout');
        $layout = json_decode((string) $layout, false);

        if (!isset($layout)) {
            throw new \RuntimeException('Error while saving layout: Structure missing', 400);
        }

        $outline = (string) $this->params['outline'];
        $preset = $this->request->post->getJsonArray('preset');

        // Create layout from the data.
        $layout = new LayoutObject($outline, $layout, $preset);
        $layout->init(false, false);

        // Validate every item first: nothing is saved when a value is invalid.
        $this->validateLayout($layout);

        /** @var Outlines $outlines */
        $outlines = $this->container['outlines'];

        // Update layouts from all inheriting outlines.
        $elements = $layout->sections() + $layout->particles(false);
        foreach ($outlines->getInheritingOutlines($outline) as $inheritedId => $inheritedName) {
            LayoutObject::instance($inheritedId)->updateInheritance($outline, $outline, $elements)->save()->saveIndex();
        }

        // Save layout and its index.
        $layout->save()->saveIndex();

        // Fire save event.
        $event = new LayoutEvent();
        $event->genesis = $this->container;
        $event->theme = $this->container['theme'];
        $event->controller = $this;
        $event->layout = $layout;
        $this->container->fireEvent('admin.layout.save', $event);
    }

    /**
     * @param string $type
     * @param string $id
     * @return string
     */
    public function particle(string $type, string $id): string
    {
        if ($type === 'atom') {
            return '';
        }

        $outline = (string) $this->params['outline'];
        $layout = $this->getLayout($outline);
        $item = $layout->find($id);
        if ($item === null) {
            throw new \RuntimeException('Layout item not found', 404);
        }

        $item->type    = $this->request->post['type'] ?: $type;
        $item->subtype = $this->request->post['subtype'] ?: $type;
        $item->title   = $this->request->post['title'] ?: ucfirst($type);
        $parent   = $this->request->post['parent'] ?: $layout->getParentId($id);
        if (!isset($item->attributes)) {
            $item->attributes = new \stdClass;
        }
        if (!isset($item->inherit)) {
            $item->inherit = new \stdClass;
        }

        $block = $this->request->post->getArray('block');
        if (!empty($block)) {
            $item->block = (object) $block;
        }

        $attributes = $this->request->post->getArray('options');
        $inherit = $this->request->post->getArray('inherit');

        $particle = !$layout->isLayoutType($type);
        if (!$particle) {
            $name = $type;
            $section = ($type === 'section');
            $hasBlock = $section && !empty($block);
            $prefix = "particles.{$type}";
            $defaults = [];
            $attributes += (array) $item->attributes;
            $blueprints = BlueprintForm::instance("layout/{$type}.yaml", 'genesis-admin://blueprints');

        } else {
            $name = $item->subtype;
            $hasBlock = true;
            $prefix = "particles.{$name}";
            $defaults = (array) $this->container['config']->get($prefix);
            // Settings saved with the former "Content Source: Joomla" select: shown as that content source.
            $attributes = $this->container['particles']->upgradeLegacyContent($name, $attributes, $defaults);

            $blueprints = $this->container['particles']->getBlueprintForm($name);
            $blueprints->set('form/fields/_inherit', ['type' => 'genesis.inherit']);
        }

        if ($hasBlock) {
            $blockBlueprints = BlueprintForm::instance('layout/block.yaml', 'genesis-admin://blueprints');
        } else {
            $blockBlueprints = null;
        }

        $file = "genesis-admin://blueprints/layout/inheritance/{$type}.yaml";
        if (file_exists($file)) {
            $inheritType = $particle ? 'particle' : 'section';

            /** @var Outlines $outlines */
            $outlines = $this->container['outlines'];

            if ($outline !== 'default') {
                if ($particle) {
                    $list = $outlines->getOutlinesWithParticle($item->subtype, false);
                } else {
                    $list = $outlines->getOutlinesWithSection($item->id, false);
                }
                unset($list[$outline]);
            } else {
                $list = [];
            }

            if (!empty($inherit['outline']) || (!($inheriting = $outlines->getInheritingOutlines($outline, [$id, $parent])) && $list)) {
                $inheritable = true;
                $inheritance = BlueprintForm::instance($file, 'genesis-admin://blueprints');

                $inheritance->set('form/fields/outline/filter', array_keys($list));
                if (!$hasBlock) {
                    $inheritance->undef('form/fields/include/options/block');
                }

                if ($particle) {
                    $inheritance->set('form/fields/particle/particle', $name);
                }

            } elseif (!empty($inheriting)) {
                // Already inherited by other outlines.
                $inheritance = BlueprintForm::instance('layout/inheritance/messages/inherited.yaml', 'genesis-admin://blueprints');
                $inheritance->set(
                    'form/fields/_note/content',
                    sprintf($inheritance->get('form/fields/_note/content'), $inheritType, ' <ul><li>' . \implode('</li> <li>', $inheriting) . '</li></ul>')
                );

            } elseif ($outline === 'default') {
                // Base outline.
                $inheritance = BlueprintForm::instance('layout/inheritance/messages/default.yaml', 'genesis-admin://blueprints');

            } else {
                // Nothing to inherit from.
                $inheritance = BlueprintForm::instance('layout/inheritance/messages/empty.yaml', 'genesis-admin://blueprints');
            }
        }

        $item->attributes = (object) $attributes;
        $item->inherit = (object) $inherit;

        $this->params['id'] = $name;
        $this->params += [
            'extra'         => $blockBlueprints,
            'inherit'       => !empty($inherit['outline']) ? $inherit['outline'] : null,
            'inheritance'   => isset($inheritance) ? $inheritance : null,
            'inheritable'   => !empty($inheritable),
            'item'          => $item,
            'data'          => ['particles' => [$name => $item->attributes]],
            'defaults'      => ['particles' => [$name => $defaults]],
            'prefix'        => "particles.{$name}.",
            'particle'      => $blueprints,
            'parent'        => 'settings',
            'route'         => "configurations.{$outline}.settings",
            'action'        => \str_replace('.', '/', "configurations.{$outline}.layout.{$prefix}.validate"),
            'skip'          => ['enabled'],
            'editable'      => $particle,
            'overrideable'  => $particle,
        ];

        if ($particle) {
            $result = $this->render('@genesis-admin/pages/configurations/layouts/particle.html.twig', $this->params);
        } else {
            $typeLayout = $type === 'container' ? 'container' : 'section';
            $result = $this->render('@genesis-admin/pages/configurations/layouts/' . $typeLayout . '.html.twig', $this->params);
        }

        return $result;
    }

    /**
     * @return JsonResponse
     */
    public function listSwitches(): JsonResponse
    {
        $this->params['presets'] = LayoutObject::presets();
        $result = $this->render('@genesis-admin/layouts/switcher.html.twig', $this->params);

        return new JsonResponse(['html' => $result]);
    }

    /**
     * @param string $id
     * @return JsonResponse
     */
    public function switchLayout(string $id): JsonResponse
    {
        // Validate only exists for JSON.
        if (empty($this->params['ajax'])) {
            $this->undefined();
        }

        $outline = (string) $this->params['outline'];
        try {
            $layout = $this->getLayout($id);
        } catch (\RuntimeException $e) {
            // An unknown outline has no layout or preset: loading it threw instead of using the fallback below.
            $layout = null;
        }
        if (!$layout || !$layout->toArray()) {
            // Layout hasn't been defined, return default layout instead.
            $layout = $this->getLayout('default');
        }

        $input = $this->request->post->getJson('layout');
        $deleted = isset($input) ? $layout->clearSections()->copySections($input): [];
        if ($outline === 'default') {
            $layout->inheritNothing();
        } elseif (!$input && $this->request->post['inherit'] === '1') {
            $layout->inheritAll();
        }

        $message = $deleted
            ? $this->render('@genesis-admin/ajax/particles-loss.html.twig', ['particles' => $deleted])
            : null;

        return new JsonResponse([
            'title' => ucwords(\trim(\str_replace('_', ' ', $layout->preset['name']))),
            'preset' => json_encode($layout->preset),
            'data' => $layout->prepareColumns()->toJson(),
            'deleted' => $deleted,
            'message' => $message
        ]);
    }

    /**
     * @param string $id
     * @return JsonResponse
     */
    public function preset(string $id): JsonResponse
    {
        // Validate only exists for JSON.
        if (empty($this->params['ajax'])) {
            $this->undefined();
        }

        $preset = LayoutObject::preset($id);
        if (!$preset) {
            throw new \RuntimeException('Preset not found', 404);
        }

        $layout = new LayoutObject($id, $preset);

        $input = $this->request->post->getJson('layout');
        $deleted = isset($input) ? $layout->clearSections()->copySections($input): [];
        $message = $deleted
            ? $this->render('@genesis-admin/ajax/particles-loss.html.twig', ['particles' => $deleted])
            : null;

        return new JsonResponse([
            'title' => ucwords(\trim(\str_replace('_', ' ', $id))),
            'preset' => json_encode($layout->preset),
            'data' => $layout->prepareColumns()->toJson(),
            'deleted' => $deleted,
            'message' => $message
        ]);
    }

    /**
     * @param string|null $particle
     * @return JsonResponse
     */
    public function validate(?string $particle): JsonResponse
    {
        // Validate only exists for JSON.
        if (empty($this->params['ajax'])) {
            $this->undefined();
        }

        // Load particle blueprints and default settings.
        $validator = new BlueprintSchema;

        if ($particle === null || $particle === '') {
            throw new \RuntimeException('Particle type was not provided', 400);
        }

        $name = $particle;
        if (\in_array($particle, ['wrapper', 'section', 'container', 'grid', 'offcanvas'], true)) {
            $type = $particle;
            $particle = null;
            $file = CompiledYamlFile::instance("genesis-admin://blueprints/layout/{$type}.yaml");
            $validator->embed('options', (array)$file->content());
            $file->free();
        } else {
            $type = \in_array($particle, ['spacer', 'system', 'position'], true) ? $particle :  'particle';
            $validator->embed('options', $this->container['particles']->get($particle));
        }

        // Create configuration from the defaults.
        $data = new Config(
            [
                'type'    => $type,
            ],
            static function () use ($validator): BlueprintSchema {
                return $validator;
            }
        );

        // Join POST data.
        $data->join('options', $this->request->post->getArray("particles." . $name));
        if ($particle) {
            $data->set('options.enabled', (int) $data->get('options.enabled', 1));
        }

        if ($particle) {
            if ($type !== $particle) {
                $data->set('subtype', $particle);
            }

            $data->join('title', $this->request->post['title'] ?: ucfirst($particle));
        }

        $block = $this->request->post->getArray('block');
        if ($block) {
            // TODO: remove empty items in some other way:
            foreach ($block as $key => $param) {
                if ($param === '') {
                    unset($block[$key]);
                    continue;
                }
            }

            $data->join('block', $block);
        }

        $inherit = $this->request->post->getArray('inherit');
        $clone = !empty($inherit['mode']) && $inherit['mode'] === 'clone';
        $inherit['include'] = !empty($inherit['include']) ? explode(',', $inherit['include']) : [];
        if (!$clone && !empty($inherit['outline']) && count($inherit['include'])) {
            // Clean up inherit and add it to the data.
            if (!$block) {
                $inherit['include'] = array_values(array_diff($inherit['include'], ['block']));
            }

            unset($inherit['mode']);
            $data->join('inherit', $inherit);
        }

        // Optionally send children of the object.
        if (\in_array('children', $inherit['include'], true)) {
            $layout = LayoutObject::instance((string) ($inherit['outline'] ?: $this->params['outline']));
            if ($clone) {
                $item = $layout->find($inherit['section']);
            } else {
                $item = $layout->inheritAll()->find($inherit['section']);
            }
            $data->join('children', !empty($item->children) ? $item->children : []);
        }

        // The settings against the blueprints of the form (Layout::particle()). The particle
        // fields the item does not override are not posted: they fall back to the particle defaults.
        if ($particle) {
            $blueprints = $this->container['particles']->getBlueprintForm($particle);
            $fallback = (array) $this->container['config']->get("particles.{$particle}");
            $context = sprintf('particle "%s"', $blueprints->get('name') ?: $particle);
        } else {
            // Wrappers and grids have no settings form.
            $blueprints = file_exists("genesis-admin://blueprints/layout/{$type}.yaml")
                ? BlueprintForm::instance("layout/{$type}.yaml", 'genesis-admin://blueprints')
                : null;
            $fallback = [];
            $context = $type;
        }
        if ($blueprints) {
            Validator::validate($blueprints, (array) $data->get('options'), $fallback, $context);
        }
        if ($block) {
            Validator::validate(BlueprintForm::instance('layout/block.yaml', 'genesis-admin://blueprints'), $block, [], 'the block');
        }

        return new JsonResponse(['data' => $data->toArray()]);
    }

    /**
     * Validates the settings of every item of a layout (Layout::save()) as their settings
     * modals do (Layout::validate()): particles and atoms against the blueprint of the particle
     * (fields the item does not set fall back to the particle defaults), sections, containers and
     * offcanvas against their layout blueprint, blocks against the block blueprint.
     *
     * Settings an item inherits from another outline are that outline's: they are not checked
     * here. Particles that are not installed have no blueprint: their settings are kept as they are.
     *
     * @param LayoutObject $layout
     * @throws \RuntimeException with code 400 when a value is invalid
     */
    protected function validateLayout(LayoutObject $layout): void
    {
        $particles = $this->container['particles'];
        $installed = $particles->all();
        $blueprints = [];

        // Every invalid item is reported, not only the first one.
        $errors = [];
        $first = null;
        $check = static function (BlueprintForm $blueprint, array $data, array $fallback, string $context) use (&$errors, &$first): void {
            try {
                Validator::validate($blueprint, $data, $fallback, $context);
            } catch (\RuntimeException $e) {
                if ($e->getCode() !== 400) {
                    throw $e;
                }
                $errors[] = $e->getMessage();
                $first ??= $e;
            }
        };

        foreach ($layout->references() as $id => $item) {
            if (!is_object($item) || !isset($item->type) || !is_string($item->type)) {
                continue;
            }

            $type = $item->type;
            $include = isset($item->inherit->outline, $item->inherit->include) && $item->inherit->outline
                ? (array) $item->inherit->include
                : [];
            $attributes = isset($item->attributes) ? json_decode((string) json_encode($item->attributes), true) : [];
            $attributes = is_array($attributes) ? $attributes : [];

            if ($layout->isLayoutType($type)) {
                if ($type === 'block') {
                    // As Layout::validate(): empty block settings are not set.
                    $attributes = array_filter($attributes, static fn ($value): bool => $value !== '');
                }
                $file = "genesis-admin://blueprints/layout/{$type}.yaml";
                if (\in_array('attributes', $include, true) || !$attributes || !file_exists($file)) {
                    // Wrappers and grids have no settings form.
                    continue;
                }
                $blueprints[$type] ??= BlueprintForm::instance("layout/{$type}.yaml", 'genesis-admin://blueprints');
                $context = $type === 'block' ? sprintf('the block "%s"', $id) : sprintf('%s "%s"', $type, $item->title ?? $id);
                $check($blueprints[$type], $attributes, [], $context);

                continue;
            }

            $name = !empty($item->subtype) && is_string($item->subtype) ? $item->subtype : $type;
            if (!isset($installed[$name]) || \in_array('attributes', $include, true)) {
                continue;
            }
            $blueprint = $particles->getBlueprintForm($name);
            $check(
                $blueprint,
                $attributes,
                (array) $this->container['config']->get("particles.{$name}"),
                sprintf('%s "%s" (%s)', $type === 'atom' ? 'atom' : 'particle', $item->title ?? ($blueprint->get('name') ?: $name), $id)
            );

            // A block posted with the particle (older layouts).
            $block = isset($item->block) ? json_decode((string) json_encode($item->block), true) : null;
            if (is_array($block) && !\in_array('block', $include, true)) {
                $block = array_filter($block, static fn ($value): bool => $value !== '');
                if ($block) {
                    $blueprints['block'] ??= BlueprintForm::instance('layout/block.yaml', 'genesis-admin://blueprints');
                    $check($blueprints['block'], $block, [], sprintf('the block of "%s"', $id));
                }
            }
        }

        if ($errors) {
            throw new \RuntimeException(\implode("\n", array_unique($errors)), 400, $first);
        }
    }

    /**
     * @param string $name
     * @return LayoutObject
     */
    protected function getLayout(string $name): LayoutObject
    {
        return LayoutObject::instance($name);
    }

    /**
     * @param bool $onlyEnabled
     * @return array
     */
    protected function getParticles(bool $onlyEnabled = false): array
    {
        /** @var Config $config */
        $config = $this->container['config'];

        $particles = $this->container['particles']->all();

        $list = [];
        foreach ($particles as $name => $particle) {
            $type = isset($particle['type']) ? $particle['type'] : 'particle';
            $particleName = isset($particle['name']) ? $particle['name'] : $name;
            $particleIcon = isset($particle['icon']) ? $particle['icon'] : null;
            $category = $this->container['particles']->category($name, $particle);

            if (!$onlyEnabled || $config->get("particles.{$name}.enabled", true)) {
                $list[$type][$name] = [
                    'name' => $particleName,
                    'icon' => $particleIcon,
                    '_genesis_source' => $this->container['particles']->isThemeParticle($name) ? 'theme' : null,
                    '_genesis_category' => $category['label'],
                    '_genesis_category_slug' => $category['slug']
                ];
            }
        }

        return $list;
    }
}
