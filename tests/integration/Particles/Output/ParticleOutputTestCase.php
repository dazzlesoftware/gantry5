<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles\Output;

use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Base class of the behavioural output tests of the engine particles
 * (engines/common/genesis-core/particles).
 *
 * Every subclass lists the particles it covers in PARTICLES;
 * ParticleOutputCoverageTest fails when an engine particle has no output test.
 *
 * Escaping policy (what the tests assert):
 *
 *  - Values printed into attributes (href, src, title, alt, class, data-*, style)
 *    must be escaped: a payload like `"><img src=x onerror=alert(1)>` must not
 *    break out of the attribute (no injected element, no injected attribute).
 *  - Text fields that the template prints with |raw accept HTML by design
 *    (Gantry convention: titles and texts may contain <br>, <span>, icons; the
 *    themes' demo content relies on it). They are only editable by template
 *    managers, who can also add a Custom HTML particle. Tests document them by
 *    asserting the HTML passes through (assertRawHtmlField()).
 *  - URL fields are attribute-escaped, but the URL scheme is not filtered:
 *    `javascript:` links pass through as the configured value (Document::url()
 *    treats unknown schemes as external URLs). Documented by assertJavascriptUrlKept().
 */
abstract class ParticleOutputTestCase extends IntegrationTestCase
{
    /** @var list<string> Engine particles covered by the test class. */
    public const PARTICLES = [];

    public const XSS_SCRIPT = '<script>alert(1)</script>';
    public const XSS_ATTR = '"><img src=x onerror=alert(1)>';
    public const XSS_URL = 'javascript:alert(1)';
    /** Breaks out of a quoted or unquoted attribute without < or >. */
    public const XSS_ATTR_ONLY = 'x" onmouseover="alert(1)" data-x="';

    private bool $booted = false;

    /**
     * Renders a particle as the layout does (ThemeTrait::getContent() with the particle's
     * blueprint defaults and the outline configuration).
     *
     * @param array<string, mixed> $attributes particle settings of the layout instance
     * @param array<string, mixed> $options    render context (e.g. ['content' => '<p>Page</p>'])
     */
    protected function renderParticle(string $particle, array $attributes = [], string $outline = 'default', array $options = [], ?string $id = null): RenderedParticle
    {
        if ($this->booted) {
            // A container boots one outline: start a new one (same site) to render another.
            $global = $this->genesis['global'];
            $this->genesis = \Genesis\Framework\Genesis::restart();
            $this->genesis['global'] = static fn () => $global;
            $this->genesis['streams']->register();
        }
        $theme = $this->bootTheme($outline);
        $this->booted = true;
        $id ??= "{$particle}-1";

        $block = $theme->getContent(
            ['type' => self::particleType($particle), 'subtype' => $particle, 'id' => $id, 'attributes' => $attributes],
            $options
        );

        $html = $block->toString();
        self::assertStringNotContainsString('Error</strong> while rendering', $html);
        self::assertStringNotContainsString('Missing content:', $html);

        return new RenderedParticle($html, $block, $id);
    }

    /**
     * Writes outline configuration of a particle (theme/config/<outline>/particles/<particle>.yaml).
     *
     * @param array<string, mixed> $config
     */
    protected function configureParticle(string $particle, array $config, string $outline = 'default'): void
    {
        $this->siteFile("theme/config/{$outline}/particles/{$particle}.yaml", Yaml::dump($config, 10));
    }

    /**
     * Type of an engine particle from its blueprint: particle, atom, system, spacer or position.
     */
    protected static function particleType(string $particle): string
    {
        $file = GENESIS_ROOT . "/engines/common/genesis-core/particles/{$particle}.yaml";
        if (!is_file($file)) {
            return 'particle';
        }

        return (string) (Yaml::parseFile($file)['type'] ?? 'particle');
    }

    /**
     * Blueprint defaults of a particle (form fields with a default), keyed by dotted field name.
     *
     * @return array<string, mixed>
     */
    protected static function blueprintDefaults(string $particle): array
    {
        $blueprint = Yaml::parseFile(GENESIS_ROOT . "/engines/common/genesis-core/particles/{$particle}.yaml");
        $defaults = [];
        $walk = static function (array $fields, string $prefix) use (&$walk, &$defaults): void {
            foreach ($fields as $name => $field) {
                if (!is_array($field)) {
                    continue;
                }
                $name = (string) $name;
                if (isset($field['fields']) && is_array($field['fields']) && !str_starts_with((string) ($field['type'] ?? ''), 'collection')) {
                    $walk($field['fields'], $prefix);
                    continue;
                }
                if (array_key_exists('default', $field) && !str_starts_with($name, '_') && !str_starts_with($name, '.')) {
                    $defaults[$prefix . $name] = $field['default'];
                }
            }
        };
        $walk($blueprint['form']['fields'] ?? [], '');

        return $defaults;
    }

    /**
     * Asserts that none of the XSS payloads created markup: no injected script element,
     * no event handler attribute, no element from the attribute breakout payload.
     */
    protected static function assertNoInjectedMarkup(RenderedParticle $rendered, string $message = ''): void
    {
        $prefix = $message !== '' ? $message . ': ' : '';
        foreach ($rendered->xpath->query('//script') as $script) {
            self::assertStringNotContainsString('alert(1)', $script->textContent, $prefix . 'Payload rendered as a <script> element.');
        }
        self::assertSame(0, $rendered->count('//*[@onerror or @onmouseover or @onload or @onclick]'), $prefix . 'Payload injected an event handler attribute.' . "\n" . $rendered->html);
        self::assertSame(0, $rendered->count('//img[@src="x"]'), $prefix . 'Payload broke out of an attribute and injected an <img>.' . "\n" . $rendered->html);
    }

    /**
     * Documents a field printed raw by design: the HTML it contains becomes markup.
     */
    protected static function assertRawHtmlField(RenderedParticle $rendered, string $xpath, string $message = ''): void
    {
        self::assertGreaterThan(0, $rendered->count($xpath), ($message ?: 'Field accepts HTML by design') . "\n" . $rendered->html);
    }

    /**
     * Documents that javascript: URLs are attribute-escaped but not filtered.
     */
    protected static function assertJavascriptUrlKept(RenderedParticle $rendered, string $xpath): void
    {
        $nodes = $rendered->xpath->query($xpath);
        self::assertGreaterThan(0, $nodes->length, "No URL attribute at {$xpath}\n" . $rendered->html);
        foreach ($nodes as $node) {
            self::assertSame(self::XSS_URL, $node->nodeValue, 'The configured URL is kept as entered (no scheme filter), inside the attribute.');
        }
    }

    /**
     * Class list of an element.
     *
     * @return list<string>
     */
    protected static function classes(\DOMNode $element): array
    {
        return $element instanceof \DOMElement
            ? array_values(array_filter(preg_split('/\s+/', trim($element->getAttribute('class'))) ?: []))
            : [];
    }

    protected static function assertHasClass(string $class, \DOMNode $element, string $message = ''): void
    {
        self::assertContains($class, self::classes($element), $message ?: "Element has class {$class}.");
    }

    protected static function assertNotHasClass(string $class, \DOMNode $element, string $message = ''): void
    {
        self::assertNotContains($class, self::classes($element), $message ?: "Element does not have class {$class}.");
    }
}
