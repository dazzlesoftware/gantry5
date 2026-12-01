<?php

namespace Genesis\Tests\Integration\Blueprints;

use PHPUnit\Framework\TestCase;

/**
 * Every blueprint (particles, styles, page settings, ...) parses, and every
 * field type it uses has an administration template. An unknown type renders
 * as "unknown field" in the admin, so the setting cannot be edited.
 *
 * Shared blueprints (engines/common, platforms/common, themes/<theme>/common)
 * ship to every platform and may only use shared field types; platform field
 * types (joomla.*, wordpress.*) belong in platform folders.
 */
final class BlueprintFieldTypesTest extends TestCase
{
    /**
     * Shared theme blueprints that still use the Joomla category field (known issue,
     * docs/testing/KNOWN_ISSUES.md): they show an unknown field on WordPress and Grav.
     * The list may only shrink; move these particles to content providers instead.
     */
    private const KNOWN_PLATFORM_FIELDS_IN_SHARED_BLUEPRINTS = __DIR__ . '/fixtures/shared-blueprints-with-joomla-fields.txt';

    private string $root;

    protected function setUp(): void
    {
        $this->root = str_replace('\\', '/', GENESIS_ROOT);
    }

    public function testEveryFieldTypeHasATemplate(): void
    {
        $shared = $this->fieldTemplates($this->root . '/platforms/common/templates/forms/fields');
        $platformTypes = [
            'joomla' => $this->fieldTemplates($this->root . '/platforms/joomla/com_genesis/admin/templates/forms/fields'),
            'wordpress' => $this->fieldTemplates($this->root . '/platforms/wordpress/genesis/admin/templates/forms/fields'),
        ];
        self::assertContains('input.text', $shared, 'The shared field templates were found.');

        $unknown = [];
        $sharedUsingPlatformTypes = [];
        foreach ($this->blueprints() as $file) {
            $relative = substr($file, strlen($this->root) + 1);
            $platform = $this->platformOf($relative);
            $available = array_merge($shared, $platform ? ($platformTypes[$platform] ?? []) : []);

            foreach ($this->fieldTypes($this->parse($file)) as $type) {
                if (in_array($type, $available, true)) {
                    continue;
                }
                $isPlatformType = (bool) array_filter($platformTypes, static fn (array $types): bool => in_array($type, $types, true));
                if ($platform === null && $isPlatformType) {
                    $sharedUsingPlatformTypes[$relative] = true;
                } else {
                    $unknown[] = "{$relative}: {$type}";
                }
            }
        }

        self::assertSame([], array_values(array_unique($unknown)), 'Field types without an administration template.');

        $known = array_filter(array_map('trim', file(self::KNOWN_PLATFORM_FIELDS_IN_SHARED_BLUEPRINTS) ?: []), static fn (string $line): bool => $line !== '' && $line[0] !== '#');
        $new = array_diff(array_keys($sharedUsingPlatformTypes), $known);
        self::assertSame([], array_values($new), 'Shared blueprints must not use platform field types (use content providers).');

        $fixed = array_diff($known, array_keys($sharedUsingPlatformTypes));
        self::assertSame([], array_values($fixed), 'Fixed: remove these from ' . basename(self::KNOWN_PLATFORM_FIELDS_IN_SHARED_BLUEPRINTS) . '.');
    }

    /**
     * @return list<string>
     */
    private function fieldTemplates(string $dir): array
    {
        $types = [];
        if (!is_dir($dir)) {
            return $types;
        }
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (str_ends_with($file->getFilename(), '.html.twig')) {
                $relative = substr(str_replace('\\', '/', $file->getPathname()), strlen(str_replace('\\', '/', $dir)) + 1, -10);
                // forms/fields/<group>/<name>.html.twig is the field type <group>.<name>.
                $types[] = str_replace('/', '.', $relative);
            }
        }

        return $types;
    }

    /**
     * @return list<string>
     */
    private function blueprints(): array
    {
        $files = [];
        $folders = ['engines', 'themes', 'platforms/common/blueprints', 'platforms/joomla', 'platforms/wordpress', 'platforms/grav', 'platforms/phpbb'];
        foreach ($folders as $folder) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root . '/' . $folder, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                if ($file->getExtension() !== 'yaml' || preg_match('#/(vendor|node_modules|dist|config|layouts|language|languages)/|/platforms/[^/]+/[^/]+/src/#', $path)) {
                    continue;
                }
                // Blueprints are YAML files with a form.
                if (str_contains((string) file_get_contents($path), 'form:')) {
                    $files[] = $path;
                }
            }
        }

        return $files;
    }

    private function platformOf(string $relative): ?string
    {
        if (preg_match('#^(engines|platforms)/(joomla|wordpress|grav|phpbb)/#', $relative, $m)) {
            return $m[2];
        }
        if (preg_match('#^themes/[^/]+/(joomla|wordpress|grav|phpbb)/#', $relative, $m)) {
            return $m[1];
        }

        return null;
    }

    private function parse(string $file): array
    {
        try {
            $data = \Symfony\Component\Yaml\Yaml::parseFile($file);
        } catch (\Throwable $e) {
            self::fail(substr($file, strlen($this->root) + 1) . ' is not valid YAML: ' . $e->getMessage());
        }

        return is_array($data) ? $data : [];
    }

    /**
     * Field types of a blueprint: the "type" of every entry of a "fields" map.
     *
     * @return list<string>
     */
    private function fieldTypes(array $node): array
    {
        $types = [];
        foreach ($node as $key => $value) {
            if (!is_array($value)) {
                continue;
            }
            if ($key === 'fields') {
                foreach ($value as $field) {
                    if (is_array($field) && isset($field['type']) && is_string($field['type']) && str_contains($field['type'], '.')) {
                        $types[] = $field['type'];
                    }
                }
            }
            $types = array_merge($types, $this->fieldTypes($value));
        }

        return $types;
    }
}
