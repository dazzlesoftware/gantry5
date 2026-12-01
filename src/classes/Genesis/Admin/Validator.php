<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Admin;

use Genesis\Component\Config\BlueprintForm;
use Genesis\Component\Config\BlueprintSchema;
use Genesis\Component\Config\Validation;
use Genesis\Component\Config\ValidationException;

/**
 * Server-side validation of the settings the administration saves.
 *
 * The posted values are validated against the blueprint that renders the form
 * (Genesis\Component\Config\BlueprintSchema::validate(), which also enforces the HTML
 * constraints of the fields: required, pattern, min, max, step, minlength, maxlength).
 *
 * - Only the posted values are checked: inherited and default values that are not posted
 *   (an outline that does not override a field, a disabled field) are not the editor's input.
 * - A required field that is not posted is valid when the value it falls back to (the
 *   inherited or default value) is set.
 * - Keys that are not in the blueprint are accepted and saved as before: the forms post
 *   keys of their own (hidden fields, show_when targets, blueprints that changed since the
 *   settings were saved).
 * - The items of a collection (collection.list) are validated where they are edited: in the
 *   form of one item (with a scope). The form of the whole particle posts the stored items
 *   back as JSON, unchecked by the browser too: there only the list itself is checked, so items
 *   saved before (theme presets, older versions) do not block saving other fields.
 *
 * An invalid value fails the request with HTTP 400 and a message that names the field.
 */
class Validator
{
    /**
     * @param BlueprintForm|BlueprintSchema $blueprint the blueprint of the form
     * @param array  $data      the posted values (in the shape of the blueprint)
     * @param array  $fallback  the values used when a field is not posted (inherited or default values)
     * @param string $context   what is validated, for the error message (e.g. 'particle "Logo"')
     * @param string $scope     validate only the fields below this field (e.g. "items" for one item
     *                          of the collection "items", edited in its own form)
     * @throws \RuntimeException with code 400 when a value is invalid
     */
    public static function validate(BlueprintForm|BlueprintSchema $blueprint, array $data, array $fallback = [], string $context = '', string $scope = ''): void
    {
        $schema = $blueprint instanceof BlueprintForm ? $blueprint->schema() : $blueprint;

        $messages = [];
        if ($scope === '') {
            [$data, $messages] = static::collectionLists($schema, $data);
        }

        $exception = null;
        try {
            $schema->validate(static::fillRequired($schema, $data, $fallback));
        } catch (ValidationException $e) {
            $exception = $e;
            $messages += $e->getMessages();
            if ($scope !== '' && $messages) {
                // Fields outside the scope are not in the form (e.g. required fields of the particle).
                $messages = array_filter(
                    $messages,
                    static fn ($name): bool => $name === $scope || str_starts_with((string) $name, $scope . '.'),
                    ARRAY_FILTER_USE_KEY
                );
                if (!$messages) {
                    return;
                }
            }
        }

        if ($messages || $exception) {
            throw new \RuntimeException(static::message($messages, $exception, $context), 400, $exception);
        }
    }

    /**
     * The collections (collection.list) of the form: each posted list is checked as a list (the
     * validation of the child fields does not check the list itself) and its items are removed.
     *
     * @param BlueprintSchema $schema
     * @param array $data
     * @return array{0: array, 1: array} the data without the items, field name => messages
     */
    protected static function collectionLists(BlueprintSchema $schema, array $data): array
    {
        $messages = [];
        $state = $schema->getState();
        foreach ((array) $state['items'] as $name => $field) {
            $name = (string) $name;
            if (!is_array($field) || ($field['type'] ?? null) !== 'collection.list' || str_contains($name, '*')) {
                continue;
            }

            $path = explode('.', $name);
            $value = static::getValue($data, $path);
            if (is_array($value)) {
                static::setValue($data, $path, []);
            } elseif ($value !== null) {
                $messages += Validation::validate($value, $field);
            }
        }

        return [$data, $messages];
    }

    /**
     * Required fields that are not posted take their fallback value (if it has one).
     *
     * @param BlueprintSchema $schema
     * @param array $data
     * @param array $fallback
     * @return array
     */
    protected static function fillRequired(BlueprintSchema $schema, array $data, array $fallback): array
    {
        if (!$fallback) {
            return $data;
        }

        $state = $schema->getState();
        foreach ((array) $state['items'] as $name => $field) {
            $name = (string) $name;
            if (!is_array($field) || empty($field['validate']['required']) || str_contains($name, '*')) {
                continue;
            }

            $path = explode('.', $name);
            if (static::getValue($data, $path) === null) {
                $value = static::getValue($fallback, $path);
                if ($value !== null) {
                    static::setValue($data, $path, $value);
                }
            }
        }

        return $data;
    }

    /**
     * @param array $fieldMessages field name => list of messages
     * @param ValidationException|null $e
     * @param string $context
     * @return string
     */
    protected static function message(array $fieldMessages, ?ValidationException $e, string $context): string
    {
        $messages = [];
        foreach ($fieldMessages as $list) {
            foreach ((array) $list as $message) {
                $messages[] = (string) $message;
            }
        }
        if (!$messages && $e) {
            // Errors without field messages (e.g. a strict blueprint with an undefined key).
            $messages[] = trim(str_replace('Form validation failed:', '', $e->getMessage()));
        }

        $prefix = $context !== '' ? "Invalid settings for {$context}" : 'Invalid settings';

        return $prefix . ': ' . implode('; ', array_unique($messages));
    }

    /**
     * @param array $data
     * @param string[] $path
     * @return mixed
     */
    protected static function getValue(array $data, array $path): mixed
    {
        foreach ($path as $part) {
            if (!is_array($data) || !array_key_exists($part, $data)) {
                return null;
            }
            $data = $data[$part];
        }

        return $data;
    }

    /**
     * @param array $data
     * @param string[] $path
     * @param mixed $value
     */
    protected static function setValue(array &$data, array $path, mixed $value): void
    {
        $current = &$data;
        foreach ($path as $part) {
            if (!is_array($current)) {
                return;
            }
            if (!isset($current[$part])) {
                $current[$part] = [];
            }
            $current = &$current[$part];
        }
        $current = $value;
    }
}
