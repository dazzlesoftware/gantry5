<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use Genesis\Admin\Validator;
use Genesis\Component\Config\BlueprintForm;
use Genesis\Tests\Integration\Fields\Support\FormSubmission;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;
use Symfony\Component\Yaml\Yaml;

/**
 * The administration validates the settings it saves (Genesis\Admin\Validator): what it posts
 * for a theme's own settings must be valid, or the theme could not be saved.
 *
 * For every theme (themes/<theme>/common):
 *  - the particle defaults page, the styles page and the page settings page, rendered with the
 *    theme configuration and blueprint defaults, and posted as the administration does
 *    (FormSubmission), are accepted (the particle defaults are saved through the controller);
 *  - every style preset (genesis/presets.yaml) applied to the styles form is accepted;
 *  - every particle of every layout preset, rendered in the layout settings modal
 *    (Layout::particle(): the preset attributes overriding the particle defaults, and the block
 *    settings) and posted, is accepted (Layout::validate() validates the same way).
 *
 * Preset values the forms post but do not accept are listed in
 * fixtures/presets-with-invalid-settings.txt (theme data issues: the browser rejects them too;
 * the list may only shrink).
 *
 * Group theme-particles: one PHP process per theme (the data set names start with "<theme>/").
 *
 * @group theme-particles
 */
final class ThemeSettingsValidationTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    /**
     * @return iterable<string, array{string}>
     */
    public static function themes(): iterable
    {
        foreach (glob(GENESIS_ROOT . '/themes/*/common', GLOB_ONLYDIR) ?: [] as $folder) {
            $theme = basename(dirname($folder));
            yield "{$theme}/settings" => [$theme];
        }
    }

    /**
     * @dataProvider themes
     */
    public function testTheSettingsFormsOfTheThemeAreAccepted(string $theme): void
    {
        $this->nextRequest('default', $theme);

        // Particle defaults: saved through the controller (it validates every particle first).
        $posted = (new FormSubmission($this->adminRequest('GET', 'configurations/default/settings')->getContent()))->posted();
        self::assertNotEmpty($posted['particles'] ?? [], 'The settings page posts the particles.');
        $this->nextRequest('default', $theme);
        $json = $this->adminJson('POST', 'configurations/default/settings', ['_end' => '1', 'particles' => $posted['particles']]);
        self::assertTrue($json['success'], 'The particle defaults are accepted.');

        // Styles: validated as Styles::save() does (saving compiles the CSS: ThemePageTest compiles it).
        $this->nextRequest('default', $theme);
        $posted = (new FormSubmission($this->adminRequest('GET', 'configurations/default/styles')->getContent()))->posted();
        $styles = $this->genesis['styles'];
        foreach (array_keys($styles->all()) as $block) {
            self::assertArrayHasKey($block, $posted['styles'] ?? [], "The styles page posts the style block {$block}.");
        }
        $this->controllerValidates(\Genesis\Admin\Controller\Html\Configurations\Styles::class, 'validateStyles', [$posted['styles'] ?? []], 'styles');

        // Style presets, applied to the styles form.
        $presets = GENESIS_ROOT . "/themes/{$theme}/common/genesis/presets.yaml";
        foreach (is_file($presets) ? (array) Yaml::parseFile($presets) : [] as $name => $preset) {
            foreach ((array) ($preset['styles'] ?? []) as $block => $values) {
                if (!isset($styles->all()[$block])) {
                    continue;
                }
                $blueprint = $styles->getBlueprintForm((string) $block);
                $data = ['styles' => [$block => array_replace((array) $this->genesis['config']->get("styles.{$block}"), (array) $values)]];
                $html = $this->renderFields($blueprint->fields(), $data, [], [], "styles.{$block}.");
                $this->assertAccepted($blueprint, (array) ((new FormSubmission($html))->posted()['styles'][$block] ?? []), [], "style preset {$name} ({$block})");
            }
        }

        // Page settings: validated as Page::save() does (saving moves the atoms out of the layout).
        if (!is_file(GENESIS_ROOT . "/themes/{$theme}/common/config/default/layout.yaml")) {
            // The page shows the atoms of the outline layout (a theme without one: neon-demo).
            $this->siteFile('theme/config/default/layout.yaml', Yaml::dump(['version' => 3, 'preset' => ['name' => 'test'], 'layout' => ['/header/' => []]], 10));
        }
        $this->nextRequest('default', $theme);
        $posted = (new FormSubmission($this->adminRequest('GET', 'configurations/default/page')->getContent()))->posted();
        self::assertNotEmpty($posted['page'] ?? [], 'The page settings page posts the page settings.');
        foreach ($posted['page'] as $id => $values) {
            $this->controllerValidates(\Genesis\Admin\Controller\Html\Configurations\Page::class, 'validateItem', [(string) $id, $values], "page settings {$id}");
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function themesWithPresets(): iterable
    {
        foreach (glob(GENESIS_ROOT . '/themes/*/common', GLOB_ONLYDIR) ?: [] as $folder) {
            if (glob("{$folder}/layouts/*.yaml")) {
                $theme = basename(dirname($folder));
                yield "{$theme}/layout presets" => [$theme];
            }
        }
    }

    /**
     * @dataProvider themesWithPresets
     */
    public function testTheParticlesOfTheLayoutPresetsAreAccepted(string $theme): void
    {
        $this->nextRequest('default', $theme);
        $particles = $this->genesis['particles'];
        $known = array_keys($particles->all());
        $block = BlueprintForm::instance('layout/block.yaml', 'genesis-admin://blueprints');

        $rejected = [];
        foreach (glob(GENESIS_ROOT . "/themes/{$theme}/common/layouts/*.yaml") ?: [] as $file) {
            $preset = basename($file, '.yaml');
            try {
                $layout = Yaml::parseFile($file);
            } catch (\Throwable $e) {
                continue; // Broken presets are reported by the layout tests.
            }
            foreach ((array) ($layout['content'] ?? []) as $id => $item) {
                if (!is_array($item)) {
                    continue;
                }
                $name = (string) ($item['type'] ?? preg_replace('/-\d+$/', '', (string) $id));
                if (!in_array($name, $known, true)) {
                    continue; // Missing particles are reported by ThemePageTest.
                }

                // As Layout::particle(): the item's attributes, the particle defaults, override toggles.
                $blueprint = $particles->getBlueprintForm($name);
                $defaults = (array) $this->genesis['config']->get("particles.{$name}");
                $html = $this->renderFields(
                    $blueprint->fields(),
                    ['particles' => [$name => (array) ($item['attributes'] ?? [])]],
                    ['particles' => [$name => $defaults]],
                    ['overrideable' => true, 'skip' => ['enabled']],
                    "particles.{$name}."
                );
                $posted = (array) ((new FormSubmission($html))->posted()['particles'][$name] ?? []);
                $message = $this->rejection($blueprint, $posted, $defaults);
                if ($message !== null) {
                    $rejected[] = "{$theme}/{$preset}:{$id}: {$message}";
                }
                // A stored value that is not an option of its select field: the form shows (and
                // posts) another option, so saving the particle silently changes the value.
                foreach (self::valuesNotInOptions($blueprint, (array) ($item['attributes'] ?? [])) as $message) {
                    $rejected[] = "{$theme}/{$preset}:{$id}: {$message}";
                }
                // Every stored collection item, validated as its own item form is when it is applied.
                foreach ($this->collectionItemRejections($blueprint, (array) ($item['attributes'] ?? [])) as $message) {
                    $rejected[] = "{$theme}/{$preset}:{$id}: {$message}";
                }

                if (!empty($item['block']) && is_array($item['block'])) {
                    $html = $this->renderFields($block->fields(), ['block' => $item['block']], [], [], 'block.');
                    $posted = array_filter((array) ((new FormSubmission($html))->posted()['block'] ?? []), static fn ($value) => $value !== '');
                    $message = $this->rejection($block, $posted, []);
                    if ($message !== null) {
                        $rejected[] = "{$theme}/{$preset}:{$id}: block: {$message}";
                    }
                }
            }
        }

        // The particle defaults the theme ships (config/<outline>/particles/<particle>.yaml): stored
        // select values and collection items, as above.
        foreach (glob(GENESIS_ROOT . "/themes/{$theme}/common/config/*/particles/*.yaml") ?: [] as $file) {
            $name = basename($file, '.yaml');
            if (!in_array($name, $known, true)) {
                continue;
            }
            $label = substr($file, strlen(GENESIS_ROOT . "/themes/{$theme}/common/"), -5);
            $blueprint = $particles->getBlueprintForm($name);
            $stored = (array) Yaml::parseFile($file);
            foreach ([...self::valuesNotInOptions($blueprint, $stored), ...$this->collectionItemRejections($blueprint, $stored)] as $message) {
                $rejected[] = "{$theme}/{$label}: {$message}";
            }
        }

        $listed = [];
        foreach (file(__DIR__ . '/fixtures/presets-with-invalid-settings.txt', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if ($line !== '' && $line[0] !== '#' && str_starts_with($line, "{$theme}/")) {
                $listed[] = $line;
            }
        }

        self::assertSame($listed, $rejected, 'Preset settings the administration rejects (fixtures/presets-with-invalid-settings.txt; may only shrink).');
    }

    /**
     * Calls the validation of a controller's save action (protected) for the base outline.
     *
     * @param class-string $class
     * @param array<int, mixed> $arguments
     */
    private function controllerValidates(string $class, string $method, array $arguments, string $what): void
    {
        $controller = new $class($this->genesis);
        $controller->setParams(['outline' => 'default', 'ajax' => true]);
        try {
            (new \ReflectionMethod($controller, $method))->invokeArgs($controller, $arguments);
        } catch (\RuntimeException $e) {
            self::fail("{$what}: " . $e->getMessage());
        }
        $this->addToAssertionCount(1);
    }

    /**
     * Stored values of select fields (with a fixed list of options) that are not one of the options.
     *
     * @param array<mixed> $attributes
     * @return list<string>
     */
    private static function valuesNotInOptions(BlueprintForm $blueprint, array $attributes): array
    {
        $messages = [];
        foreach ((array) $blueprint->schema()->getState()['items'] as $field => $definition) {
            $field = (string) $field;
            if (!is_array($definition) || !str_starts_with((string) ($definition['type'] ?? ''), 'select.')
                || empty($definition['options']) || !is_array($definition['options']) || !empty($definition['multiple'])) {
                continue;
            }
            $options = array_map('strval', array_keys($definition['options']));
            // Fields of collection items ("items.*.target") are checked in every stored item.
            foreach (self::valuesAt($attributes, explode('.', $field)) as $value) {
                if ($value === null || $value === '' || !is_scalar($value)) {
                    continue;
                }
                if (!in_array((string) $value, $options, true)) {
                    $label = (string) ($definition['label'] ?? $field);
                    $messages[] = "Value \"{$value}\" is not an option of field \"{$label}\" ({$field})";
                }
            }
        }

        return $messages;
    }

    /**
     * Stored items of the collections (collection.list) that their item form does not accept:
     * each item is validated as Settings::validate() validates the item dialog (the item at
     * "<collection>.<index>", only the fields of the collection).
     *
     * @param array<mixed> $attributes
     * @return list<string>
     */
    private function collectionItemRejections(BlueprintForm $blueprint, array $attributes): array
    {
        $messages = [];
        foreach ((array) $blueprint->schema()->getState()['items'] as $field => $definition) {
            $field = (string) $field;
            if (!is_array($definition) || ($definition['type'] ?? null) !== 'collection.list' || str_contains($field, '*')) {
                continue;
            }
            $items = self::valuesAt($attributes, explode('.', $field))[0] ?? null;
            if (!is_array($items)) {
                continue;
            }
            foreach ($items as $index => $item) {
                if (!is_array($item)) {
                    continue;
                }
                $data = [];
                $node = &$data;
                foreach ([...explode('.', $field), (string) $index] as $key) {
                    $node[$key] = [];
                    $node = &$node[$key];
                }
                $node = $item;
                unset($node);

                $scope = (string) strstr($field . '.', '.', true);
                try {
                    Validator::validate($blueprint, $data, [], '', $scope);
                } catch (\RuntimeException $e) {
                    self::assertSame(400, $e->getCode(), $e->getMessage());
                    $messages[] = "item {$field}.{$index}: {$e->getMessage()}";
                }
            }
        }

        return $messages;
    }

    /**
     * The values at a field path ("*" matches every item of a list).
     *
     * @param list<string> $path
     * @return list<mixed>
     */
    private static function valuesAt(mixed $data, array $path): array
    {
        if ($path === []) {
            return [$data];
        }
        if (!is_array($data)) {
            return [];
        }
        $key = array_shift($path);
        if ($key === '*') {
            $values = [];
            foreach ($data as $item) {
                array_push($values, ...self::valuesAt($item, $path));
            }

            return $values;
        }

        return array_key_exists($key, $data) ? self::valuesAt($data[$key], $path) : [];
    }

    private function assertAccepted(BlueprintForm $blueprint, array $posted, array $fallback, string $what): void
    {
        $message = $this->rejection($blueprint, $posted, $fallback);
        self::assertNull($message, "{$what}: {$message}");
    }

    private function rejection(BlueprintForm $blueprint, array $posted, array $fallback): ?string
    {
        try {
            Validator::validate($blueprint, $posted, $fallback);
        } catch (\RuntimeException $e) {
            self::assertSame(400, $e->getCode(), $e->getMessage());

            return $e->getMessage();
        }

        return null;
    }
}
