<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Fields;

use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;
use Twig\Source;

/**
 * Coverage guard for administration field types: every field template is tested
 * (FieldCatalogue) or listed as not being a field type, the listed ones are not used
 * by any blueprint, and the platform field templates compile.
 */
final class FieldDiscoveryTest extends IntegrationTestCase
{
    use RendersAdmin;

    private const SHARED = 'platforms/common/templates/forms/fields';

    /**
     * Platform field types: they need their CMS (categories, posts, widgets) to render,
     * so they are compiled here and exercised by the end-to-end tests (tests/e2e).
     */
    private const PLATFORM = [
        'joomla' => 'platforms/joomla/com_genesis/admin/templates/forms/fields',
        'wordpress' => 'platforms/wordpress/genesis/admin/templates/forms/fields',
        'grav' => 'platforms/grav/genesis/admin/templates/forms/fields',
        'phpbb' => 'platforms/phpbb/genesis/admin/templates/forms/fields',
    ];

    public function testEveryFieldTypeIsTested(): void
    {
        $types = $this->fieldTypes(GENESIS_ROOT . '/' . self::SHARED);
        self::assertGreaterThan(60, count($types), 'Field templates were found.');

        $catalogue = array_keys(FieldCatalogue::all());
        $excluded = array_keys(FieldCatalogue::NOT_FIELD_TYPES);

        self::assertSame([], array_values(array_diff($types, $catalogue, $excluded)), 'Field types without tests: add them to FieldCatalogue.');
        self::assertSame([], array_values(array_diff($catalogue, $types)), 'FieldCatalogue has field types without a template.');
        self::assertSame([], array_values(array_intersect($catalogue, $excluded)), 'A field type is both tested and excluded.');
    }

    public function testExcludedTemplatesAreNotUsedByBlueprints(): void
    {
        $used = [];
        foreach (['engines', 'themes', 'platforms'] as $folder) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(GENESIS_ROOT . '/' . $folder, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if ($file->getExtension() !== 'yaml' || str_contains($file->getPathname(), 'node_modules')) {
                    continue;
                }
                $contents = (string) file_get_contents($file->getPathname());
                foreach (array_keys(FieldCatalogue::NOT_FIELD_TYPES) as $type) {
                    if (preg_match('/^\s*type:\s*[\'"]?' . preg_quote($type, '/') . '[\'"]?\s*$/m', $contents)) {
                        $used[] = $type . ' in ' . substr(str_replace('\\', '/', $file->getPathname()), strlen(GENESIS_ROOT) + 1);
                    }
                }
            }
        }

        self::assertSame([], $used, 'Blueprints use templates that are not working field types (see FieldCatalogue::NOT_FIELD_TYPES).');
    }

    /**
     * Every field template compiles with the administration's Twig environment
     * (shared and platform templates, including the ones that need a CMS to render).
     */
    public function testEveryFieldTemplateCompiles(): void
    {
        $this->bootTheme();
        $twig = $this->adminTheme()->renderer();

        $errors = [];
        $compiled = 0;
        foreach (array_merge([self::SHARED], array_values(self::PLATFORM)) as $folder) {
            $dir = GENESIS_ROOT . '/' . $folder;
            if (!is_dir($dir)) {
                continue;
            }
            foreach ($this->templates($dir) as $file) {
                $type = $this->typeOf($dir, $file);
                if (isset(FieldCatalogue::NOT_FIELD_TYPES[$type])) {
                    continue;
                }
                try {
                    $twig->parse($twig->tokenize(new Source((string) file_get_contents($file), $folder . "/" . basename($file), $file)));
                    $compiled++;
                } catch (\Throwable $e) {
                    $errors[] = "{$folder}: {$type}: " . $e->getMessage();
                }
            }
        }

        self::assertSame([], $errors);
        self::assertGreaterThan(65, $compiled, 'Shared and platform field templates were compiled.');
    }

    /**
     * Platform field types stay in their platform: shared blueprints may not use them
     * (BlueprintFieldTypesTest) and a platform's templates may not use another platform's types.
     */
    public function testPlatformFieldTemplatesStayInTheirPlatform(): void
    {
        $leaks = [];
        foreach (self::PLATFORM as $platform => $folder) {
            $dir = GENESIS_ROOT . '/' . $folder;
            if (!is_dir($dir)) {
                continue;
            }
            foreach ($this->templates($dir) as $file) {
                $source = (string) file_get_contents($file);
                foreach (array_keys(self::PLATFORM) as $other) {
                    if ($other !== $platform && preg_match('/\b' . $other . '\.(?!com)\w+\(/', $source)) {
                        $leaks[] = "{$platform}: " . basename($file) . " calls {$other} code";
                    }
                }
            }
        }

        self::assertSame([], $leaks);
    }

    /**
     * @return list<string>
     */
    private function fieldTypes(string $dir): array
    {
        $types = array_map(fn (string $file): string => $this->typeOf($dir, $file), $this->templates($dir));
        sort($types);

        return $types;
    }

    /**
     * @return list<string>
     */
    private function templates(string $dir): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (str_ends_with($file->getFilename(), '.html.twig')) {
                $files[] = str_replace('\\', '/', $file->getPathname());
            }
        }
        sort($files);

        return $files;
    }

    private function typeOf(string $dir, string $file): string
    {
        return str_replace('/', '.', substr($file, strlen(str_replace('\\', '/', $dir)) + 1, -strlen('.html.twig')));
    }
}
