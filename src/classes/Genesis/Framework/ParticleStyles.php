<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Framework;

use Genesis\Component\Config\BlueprintSchema;
use Genesis\Component\Config\Config;

/**
 * Particle Styles: the outline-wide visual defaults of a particle (Styles page, "Particle Styles",
 * blueprint styles/particle-<name>.yaml, values in styles.particle-<name>).
 *
 * A particle has Particle Styles when its blueprint has a Style Source field (stylesource, or the
 * older colorsource) and the active theme has a styles/particle-<name> section sharing at least
 * one field with it. The shared section definitions are in the engine
 * (genesis-engine://blueprints/styles); a theme only overrides their default values
 * (`extends@: parent@`). See docs/architecture/particle-styles.md.
 *
 * Precedence of a style value (apply()):
 *   - Style Source "Override in This Particle" (on the particle or in the Particle Defaults):
 *     the Particle Styles are not used.
 *   - Style Source "Inherit from Particle Styles" chosen on the particle itself: the Particle
 *     Styles win over the values of the particle.
 *   - Otherwise (Style Source not set on the particle, e.g. particles saved before the field
 *     existed): a value set on the particle, or changed from the blueprint default in the
 *     Particle Defaults, is kept; the Particle Styles replace only the defaults.
 */
class ParticleStyles
{
    /** Fields of a particle blueprint that choose between the Particle Styles and its own values. */
    public const SOURCE_FIELDS = ['stylesource', 'colorsource'];

    public const INHERIT = 'inherit';
    public const OVERRIDE = 'override';

    /** @var array<string, string[]> */
    protected array $fields = [];

    /** @var \WeakMap<Config, self>|null */
    private static ?\WeakMap $instances = null;

    public function __construct(protected Config $config)
    {
    }

    /**
     * The Particle Styles of a configuration (one instance per configuration object, so the
     * style fields of a particle are looked up once per outline).
     */
    public static function forConfig(Config $config): self
    {
        self::$instances ??= new \WeakMap();

        return self::$instances[$config] ??= new self($config);
    }

    /**
     * The style fields of a particle: the fields of the Particle Styles section that the particle
     * has too. Empty when the particle has no Particle Styles in the active theme.
     *
     * @return string[]
     */
    public function fields(string $particle): array
    {
        if (!isset($this->fields[$particle])) {
            $schema = $this->config->blueprint();
            $this->fields[$particle] = $schema instanceof BlueprintSchema ? self::fieldsOf($schema, $particle) : [];
        }

        return $this->fields[$particle];
    }

    /**
     * The style fields of a particle in the compiled blueprints of the theme ($genesis['blueprints'],
     * the same for every outline: the administration uses it without loading an outline).
     *
     * @return string[]
     */
    public static function fieldsOf(BlueprintSchema $schema, string $particle): array
    {
        if ($particle === '') {
            return [];
        }

        $particleFields = $schema->getFieldNames("particles.{$particle}");
        if (!array_intersect(self::SOURCE_FIELDS, $particleFields)) {
            return [];
        }
        $styleFields = $schema->getFieldNames("styles.particle-{$particle}");

        return array_values(array_diff(array_intersect($styleFields, $particleFields), self::SOURCE_FIELDS));
    }

    /**
     * True when the particle has Particle Styles in the active theme (its Style Source field has
     * something to inherit).
     */
    public function has(string $particle): bool
    {
        return $this->fields($particle) !== [];
    }

    /**
     * The Style Source chosen on the particle itself (null: not set there).
     *
     * @param array<string, mixed> $attributes
     */
    public static function explicitSource(array $attributes): ?string
    {
        foreach (self::SOURCE_FIELDS as $field) {
            if (isset($attributes[$field]) && is_scalar($attributes[$field]) && (string) $attributes[$field] !== '') {
                return (string) $attributes[$field];
            }
        }

        return null;
    }

    /**
     * The settings of a particle with its Particle Styles.
     *
     * @param string $particle the particle type (subtype)
     * @param array<string, mixed>|object $values the settings of the particle: blueprint defaults,
     *        Particle Defaults and the attributes of this particle
     * @param array<string, mixed>|object|null $attributes the attributes stored on this particle
     * @return array<string, mixed>
     */
    public function apply(string $particle, array|object $values, array|object|null $attributes = []): array
    {
        $values = self::toArray($values);
        $fields = $this->fields($particle);
        if (!$fields) {
            return $values;
        }

        $attributes = self::toArray($attributes ?? []);
        $explicit = self::explicitSource($attributes);
        $source = $explicit ?? self::explicitSource($values) ?? self::INHERIT;
        if ($source === self::OVERRIDE) {
            return $values;
        }

        $styles = $this->config->get("styles.particle-{$particle}");
        if (!is_array($styles)) {
            return $values;
        }

        foreach ($fields as $field) {
            if (!array_key_exists($field, $styles) || $styles[$field] === null) {
                continue;
            }
            if ($explicit !== self::INHERIT
                && (array_key_exists($field, $attributes) || $this->customized($particle, $field))) {
                continue;
            }

            $values[$field] = $styles[$field];
        }

        return $values;
    }

    /**
     * True when the Particle Defaults of the outline change the blueprint default of a field.
     */
    protected function customized(string $particle, string $field): bool
    {
        $schema = $this->config->blueprint();
        $definition = $schema->get("particles.{$particle}.{$field}");
        $default = is_array($definition) ? ($definition['default'] ?? null) : null;

        return !self::same($this->config->get("particles.{$particle}.{$field}"), $default);
    }

    /**
     * Compares stored values the way they are entered: YAML and posted forms store numbers as
     * numbers or strings ('400' and 400 are the same weight), an empty value is no value.
     */
    protected static function same(mixed $a, mixed $b): bool
    {
        if ($a === '' || $a === []) {
            $a = null;
        }
        if ($b === '' || $b === []) {
            $b = null;
        }
        if ($a === null || $b === null) {
            return $a === $b;
        }
        if (is_scalar($a) && is_scalar($b)) {
            return (string) $a === (string) $b;
        }

        return $a == $b;
    }

    /**
     * @param array<string, mixed>|object $value
     * @return array<string, mixed>
     */
    protected static function toArray(array|object $value): array
    {
        if (is_object($value)) {
            $value = method_exists($value, 'toArray') ? $value->toArray() : get_object_vars($value);
        }

        return (array) $value;
    }
}
