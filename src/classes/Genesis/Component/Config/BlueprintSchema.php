<?php

declare(strict_types=1);
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Component\Config;

use Genesis\Framework\Genesis;
use DazzleSoftware\Toolbox\Blueprints\BlueprintSchema as BlueprintSchemaBase;

/**
 * Blueprint schema handles the internal logic of blueprints.
 *
 * @author Dazzle Software https://dazzlesoftware.org
 * @license MIT
 */
class BlueprintSchema extends BlueprintSchemaBase
{
    /** @var Config */
    protected Config $configuration;

    /** @var array */
    protected $ignoreFormKeys = [
        'title' => true,
        'help' => true,
        'placeholder' => true,
        'fields' => true
    ];

    /** @var array */
    protected $types = [
        'container.set' => [
            'input@' => false
        ],
        'container.tabs' => [
            'input@' => false
        ],
        'separator.note' => [
            'input@' => false
        ],
        'separator.separator' => [
            'input@' => false
        ],
        'key' => [
            'input@' => false
        ],
        'collection.list' => [
            'array' => true
        ]
    ];

    /**
     * Constructor.
     *
     * @param array $serialized  Serialized content if available.
     */
    public function __construct(mixed $serialized = null)
    {
        parent::__construct($serialized);

        $this->configuration = new Config(isset($serialized['configuration']) ? $serialized['configuration'] : []);
    }

    /**
     * Convert object into an array.
     *
     * @return array
     */
    public function getState(): array
    {
        return parent::getState() + ['configuration' => $this->configuration->toArray()];
    }

    /**
     * Get nested structure containing default values defined in the blueprints.
     *
     * Fields without default value are ignored in the list.
     *
     * @return array
     */
    public function getDefaults(): array
    {
        return array_merge_recursive($this->configuration->toArray(), $this->buildDefaults($this->nested));
    }

    /**
     * Names of the fields directly below a path (e.g. "particles.button": the fields of the
     * Button particle). Empty when nothing is defined there.
     *
     * @param string $name dot separated path
     * @return string[]
     */
    public function getFieldNames(string $name): array
    {
        $nested = $this->nested;
        foreach (explode('.', $name) as $part) {
            if (!isset($nested[$part]) || !\is_array($nested[$part])) {
                return [];
            }
            $nested = $nested[$part];
        }

        $names = [];
        foreach (array_keys($nested) as $key) {
            $key = (string) $key;
            if ($key !== '' && $key !== '*') {
                $names[] = $key;
            }
        }

        return $names;
    }

    /**
     * Embed an array to the blueprint.
     *
     * @param string $name
     * @param array $value
     * @param string $separator
     * @param bool $merge   Merge fields instead replacing them.
     * @return $this
     */
    public function embed(mixed $name, array $value, mixed $separator = '.', mixed $merge = false): static
    {
        parent::embed($name, $value, $separator, $merge);

        if (isset($value['configuration'])) {
            $this->configuration->set($name, $value['configuration'], $separator);
        }

        return $this;
    }

    /**
     * Validate data against blueprints.
     *
     * @param  array $data
     * @throws \RuntimeException
     */
    public function validate(array $data): void
    {
        try {
            $messages = $this->validateArray($data, $this->nested);

        } catch (\RuntimeException $e) {
            $exception = new ValidationException($e->getMessage(), $e->getCode(), $e);
            throw $exception->setMessages();
        }

        if (!empty($messages)) {
            $exception = new ValidationException();
            throw $exception->setMessages($messages);
        }
    }

    /**
     * Filter data by using blueprints.
     *
     * @param  array $data
     * @return array
     */
    public function filter(array $data): array
    {
        return $this->filterArray($data, $this->nested);
    }

    /**
     * @param array $data
     * @param array $rules
     * @returns array
     * @throws \RuntimeException
     * @internal
     */
    protected function validateArray(array $data, array $rules): array
    {
        $messages = $this->checkRequired($data, $rules);

        foreach ($data as $key => $field) {
            $val = isset($rules[$key]) ? $rules[$key] : (isset($rules['*']) ? $rules['*'] : null);
            $rule = is_string($val) ? $this->items[$val] : null;

            if ($rule) {
                // Item has been defined in blueprints.
                $messages += Validation::validate($field, $rule);
            } elseif (is_array($field) && is_array($val)) {
                // Array has been defined in blueprints.
                $messages += $this->validateArray($field, $val);
            } elseif (isset($rules['validation']) && $rules['validation'] === 'strict') {
                // Undefined/extra item.
                throw new \RuntimeException(sprintf('%s is not defined in blueprints', $key));
            }
        }

        return $messages;
    }

    /**
     * @param array $data
     * @param array $rules
     * @return array
     * @internal
     */
    protected function filterArray(array $data, array $rules): array
    {
        $results = [];
        foreach ($data as $key => $field) {
            $val = isset($rules[$key]) ? $rules[$key] : (isset($rules['*']) ? $rules['*'] : null);
            $rule = is_string($val) ? $this->items[$val] : null;

            if ($rule) {
                // Item has been defined in blueprints.
                $field = Validation::filter($field, $rule);
            } elseif (is_array($field) && is_array($val)) {
                // Array has been defined in blueprints.
                $field = $this->filterArray($field, $val);
            } elseif (isset($rules['validation']) && $rules['validation'] === 'strict') {
                $field = null;
            }

            if (isset($field) && (!is_array($field) || !empty($field))) {
                $results[$key] = $field;
            }
        }

        return $results;
    }

    /**
     * Tabs (container.tabs) only lay out their fields, as the template renders them
     * (forms/fields/container/tabs.html.twig): neither the tabs nor their panes (the untyped
     * fields of the tabs) are part of the field names, so a field ".name" of a pane is ".name" of
     * the parent of the tabs. Inside a collection item (Article Tabs: "tabs.*") the fields of the
     * panes are fields of the item ("tabs.*.items", "tabs.*.items.*.image"); at the top level they
     * are fields of the form ("feed", not "_tab_collection.feed").
     *
     * @param string $key
     * @param array $field
     * @param array $params
     * @param string $prefix
     * @param string $parent
     * @param bool $merge
     * @param array $formPath
     * @return void
     */
    protected function parseFormField($key, array $field, array $params, $prefix = '', $parent = '', $merge = false, array $formPath = [])
    {
        if (($field['type'] ?? null) === 'container.tabs' && isset($field['fields']) && is_array($field['fields'])) {
            foreach ($field['fields'] as $pane) {
                if (is_array($pane) && isset($pane['fields']) && is_array($pane['fields'])) {
                    $this->parseFormFields($pane['fields'], $params, $prefix, $parent, $merge, $formPath);
                }
            }

            return;
        }

        parent::parseFormField($key, $field, $params, $prefix, $parent, $merge, $formPath);
    }

    /**
     * A field ".name" with no parent (at the top level of the form) is "name".
     *
     * @param string $key
     * @param string $prefix
     * @param string $parent
     * @return string
     */
    protected function getFieldKey($key, $prefix, $parent)
    {
        $key = parent::getFieldKey($key, $prefix, $parent);

        return is_string($key) && str_starts_with($key, '.') ? substr($key, 1) : $key;
    }

    /**
     * Field types whose templates render the HTML `pattern`, `minlength` and `maxlength`
     * attributes on a text control (platforms/common/templates/forms/fields).
     */
    protected const TEXT_TYPES = [
        'input.text', 'input.email', 'input.password', 'input.search', 'input.tel', 'input.url',
        'input.colorpicker', 'key.key', 'genesis.module',
    ];

    /**
     * Field types whose templates render `minlength` and `maxlength` only.
     */
    protected const TEXTAREA_TYPES = ['textarea.textarea', 'textarea.editor'];

    /**
     * Field types whose templates render the HTML `min`, `max` and `step` attributes on a number control.
     */
    protected const NUMBER_TYPES = ['input.number', 'input.range'];

    /**
     * Blueprints give the form constraints as HTML attributes of the field (`required`,
     * `pattern`, `min`, `max`, `step`, `minlength`, `maxlength`), which the browser enforces.
     * They become validation rules too, so the server enforces what the browser does. Rules
     * in `validate` win.
     *
     * @param string $key
     * @param array $properties
     */
    protected function parseProperties($key, array &$properties)
    {
        // The parent stores "action-property@" keys by their property; "import@" (resolved when
        // the blueprint is loaded, no schema action) has none, and a null array offset is
        // deprecated in PHP 8.5. They are passed over and kept in the properties.
        $imports = [];
        foreach ($properties as $name => $value) {
            if (\is_string($name) && str_ends_with($name, '@') && !str_contains($name, '-')) {
                $imports[$name] = $value;
                unset($properties[$name]);
            }
        }

        parent::parseProperties($key, $properties);
        $properties += $imports;

        $rules = static::htmlRules($properties);
        if (!empty($properties['array'])) {
            // A field with "array: true" and no child fields holds a list (e.g. the page atoms,
            // posted as JSON) whatever its type renders: it must be a list, its items are not checked.
            $rules += ['type' => 'novalidate', 'array' => true];
        }
        if ($rules) {
            $properties['validate'] = (isset($properties['validate']) ? (array) $properties['validate'] : []) + $rules;
        }
    }

    /**
     * Validation rules for the HTML constraint attributes of a field (as the field templates render them).
     *
     * @param array $field
     * @return array
     */
    public static function htmlRules(array $field): array
    {
        $type = isset($field['type']) && is_string($field['type']) ? $field['type'] : '';
        $rules = [];

        // Templates: {% if field.required in ['on', 'true', 1] %}.
        if (isset($field['required']) && in_array($field['required'], [true, 1, '1', 'on', 'true'], true)) {
            $rules['required'] = true;
        }

        if (in_array($type, static::TEXT_TYPES, true) && isset($field['pattern']) && is_string($field['pattern']) && $field['pattern'] !== '') {
            $rules['pattern'] = $field['pattern'];
        }

        if (in_array($type, static::TEXT_TYPES, true) || in_array($type, static::TEXTAREA_TYPES, true)) {
            // Text lengths: "min" and "max" of the text rules.
            foreach (['minlength' => 'min', 'maxlength' => 'max'] as $attribute => $rule) {
                if (isset($field[$attribute]) && is_numeric($field[$attribute])) {
                    $rules[$rule] = $field[$attribute];
                }
            }
        }

        if (in_array($type, static::NUMBER_TYPES, true)) {
            foreach (['min', 'max', 'step'] as $attribute) {
                // step: "any" (no step) is not a number.
                if (isset($field[$attribute]) && is_numeric($field[$attribute])) {
                    $rules[$attribute] = $field[$attribute];
                }
            }
        }

        return $rules;
    }

    /**
     * @param array $data
     * @param array $fields
     * @return array
     */
    protected function checkRequired(array $data, array $fields): array
    {
        $messages = [];

        foreach ($fields as $name => $field) {
            if (!is_string($field)) {
                continue;
            }
            $field = $this->items[$field];
            if (isset($field['validate']['required'])
                && $field['validate']['required'] === true
                && !isset($data[$name])) {
                $value = isset($field['label']) ? $field['label'] : $field['name'];
                // TODO: translate
                $message  = sprintf("Please fill up required field '%s'.", $value);
                $messages[$field['name']][] = $message;
            }
        }

        return $messages;
    }

    /**
     * @param array $field
     * @param string $property
     * @param array $call
     */
    protected function dynamicConfig(array &$field, mixed $property, array &$call): void
    {
        $var = $call['params'];

        $default = isset($field[$property]) ? $field[$property] : null;

        /** @var Config $config */
        $config = Genesis::instance()['config'];
        $value = $config->get($var, $default);

        if (null !== $value) {
            $field[$property] = $value;
        }
    }
}
