<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Component\Outline;

use Genesis\Component\Filesystem\PathGuard;
use DazzleSoftware\Toolbox\ResourceLocator\UniformResourceLocator;
use Symfony\Component\Yaml\Yaml;

/**
 * Reads and writes the files of an outline export archive (Html\Export, Html\Import and the
 * platform Exporter and Importer classes):
 *
 *   export.yaml                          manifest: genesis (version, format), platform, theme
 *   outlines/<outline>/<file>.yaml       outline configuration (index, layout, styles, page/*, particles/*, ...)
 *   outlines/outlines.yaml               outline titles and presets
 *   menus/<menu>.yaml                    menu settings ({config: ...})
 *   positions/<position>.yaml            module position (title, ordering)
 *   positions/<position>/<module>.yaml   module of the position
 *   files/<stream>/<path>                media files the configuration refers to (genesis-media://, genesis-theme://images)
 *
 * Ported from the Gantry 5 WordPress outline export and import (Gantry\WordPress\OutlineArchive,
 * upstream acf718a85), shared by all platforms. Nothing is written before every outline file of
 * the archive has been read and parsed; archive entries, extracted files and file references are
 * checked on the way (PathGuard, no symbolic links, allowed media types only).
 *
 * @package Genesis\Component\Outline
 */
class OutlineArchive
{
    /** Streams that media files are exported from and imported to. */
    public const FILE_STREAMS = ['genesis-media', 'genesis-theme'];

    /** Largest uncompressed archive accepted for an import (all entries). */
    public const MAX_ARCHIVE_SIZE = 64 * 1024 * 1024;

    /** Most entries accepted in an import archive. */
    public const MAX_ARCHIVE_ENTRIES = 5000;

    /** @var callable(string): mixed */
    protected $parse;

    /** @var callable(mixed): string */
    protected $dump;

    /**
     * @param callable|null $parse YAML parser (string => data)
     * @param callable|null $dump YAML writer (data => string)
     */
    public function __construct(?callable $parse = null, ?callable $dump = null)
    {
        $this->parse = $parse ?? static fn (string $yaml): mixed => Yaml::parse($yaml);
        $this->dump = $dump ?? static fn (mixed $data): string => Yaml::dump($data, 10, 2);
    }

    /**
     * Media file types that are exported and imported.
     *
     * @return string[]
     */
    public static function fileExtensions(): array
    {
        return [
            'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'bmp', 'ico', 'svg',
            'woff', 'woff2', 'ttf', 'otf', 'eot',
            'mp4', 'webm', 'ogv', 'mov',
        ];
    }

    /**
     * Whether the parsed export.yaml is a Genesis export manifest. "Genesis" was the key of the
     * exports of earlier Genesis versions.
     */
    public static function isManifest(mixed $manifest): bool
    {
        return is_array($manifest)
            && (is_array($manifest['genesis'] ?? null) || is_array($manifest['Genesis'] ?? null));
    }

    /**
     * Rejects archives that are too large to import, before anything is extracted: more than
     * MAX_ARCHIVE_ENTRIES entries, more than MAX_ARCHIVE_SIZE bytes uncompressed (a zip bomb
     * claims a small size in its central directory only when it lies, and extractTo() then stops
     * at the claimed size), and symbolic links.
     */
    public static function assertArchiveLimits(\ZipArchive $zip, int $maxEntries = self::MAX_ARCHIVE_ENTRIES, int $maxSize = self::MAX_ARCHIVE_SIZE): void
    {
        if ($zip->numFiles > $maxEntries) {
            throw new \RuntimeException('The export file is too large.', 400);
        }

        $total = 0;
        for ($i = 0, $n = $zip->numFiles; $i < $n; $i++) {
            $stat = $zip->statIndex($i);
            if (!is_array($stat)) {
                throw new \RuntimeException('Invalid export file.', 400);
            }

            $total += (int) $stat['size'];
            if ($total > $maxSize) {
                throw new \RuntimeException('The export file is too large.', 400);
            }

            // Unix symbolic links: S_IFLNK in the upper 16 bits of the external attributes.
            $opsys = $attributes = 0;
            if ($zip->getExternalAttributesIndex($i, $opsys, $attributes)
                && $opsys === \ZipArchive::OPSYS_UNIX
                && (($attributes >> 16) & 0170000) === 0120000
            ) {
                throw new \RuntimeException('Invalid export file.', 400);
            }
        }
    }

    /**
     * Reads the manifest (export.yaml) of an extracted archive.
     *
     * @return array<string, mixed>
     */
    public function readManifest(string $folder): array
    {
        $file = $folder . '/export.yaml';
        if (!is_file($file) || is_link($file)) {
            throw new \RuntimeException('Invalid export file.', 400);
        }

        try {
            $manifest = ($this->parse)((string) file_get_contents($file));
        } catch (\Exception $e) {
            throw new \RuntimeException('Invalid export file.', 400);
        }

        if (!static::isManifest($manifest)) {
            throw new \RuntimeException('Invalid export file.', 400);
        }

        return $manifest;
    }

    /**
     * Rejects extracted files that could point outside the folder (symbolic links) or have control
     * characters in their names.
     */
    public function assertSafeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        if (is_link($dir)) {
            throw new \RuntimeException('Invalid export file.', 400);
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        /** @var \SplFileInfo $file */
        foreach ($iterator as $file) {
            if (is_link($file->getPathname()) || \preg_match('/[\x00-\x1f\x7f]/', $file->getFilename())) {
                throw new \RuntimeException('Invalid export file.', 400);
            }
        }
    }

    /**
     * Outlines of the configuration folders (genesis-config://, overrides first): every outline
     * folder with an index or layout (and the base outline), with the configuration of each file;
     * a file of an override folder hides the same file of the folders after it.
     *
     * @param string[] $configDirs
     * @return array<string, array{title: string, preset: mixed, config: array<string, mixed>}>
     */
    public function collectOutlines(array $configDirs): array
    {
        $names = [];
        foreach ($configDirs as $dir) {
            foreach ($this->entries($dir) as $entry) {
                $path = $dir . '/' . $entry;
                if ($entry !== 'menu' && static::isName($entry) && is_dir($path) && !is_link($path)) {
                    $names[$entry] = true;
                }
            }
        }

        $outlines = [];
        foreach (array_keys($names) as $name) {
            $name = (string) $name;
            $config = [];

            foreach ($configDirs as $dir) {
                $outlineDir = $dir . '/' . $name;
                if (!is_dir($outlineDir) || is_link($outlineDir)) {
                    continue;
                }

                foreach ($this->collectYamlFiles($outlineDir) as $relPath => $absPath) {
                    $key = (string) \preg_replace('/\.ya?ml$/i', '', (string) $relPath);
                    // The export writes the "particles" and "page" sections as one file per
                    // particle or page section: a particles.yaml or page.yaml would collide.
                    if (isset($config[$key]) || $key === 'particles' || $key === 'page') {
                        continue;
                    }

                    $raw = @file_get_contents($absPath);
                    if ($raw === false) {
                        continue;
                    }

                    $config[$key] = ($this->parse)($raw) ?? [];
                }
            }

            if (!isset($config['index']) && !isset($config['layout']) && ($name !== 'default' || !$config)) {
                continue;
            }

            ksort($config);
            $outlines[$name] = [
                'title' => static::title($name),
                'preset' => $config['layout']['preset']['name'] ?? null,
                'config' => $config,
            ];
        }

        uksort($outlines, [static::class, 'compareNames']);

        return $outlines;
    }

    /**
     * Menu settings of the configuration folders (genesis-config://menu/<menu>.yaml).
     *
     * @param string[] $configDirs
     * @return array<string, array{config: mixed}>
     */
    public function collectMenus(array $configDirs): array
    {
        $menus = [];
        foreach ($configDirs as $dir) {
            $menuDir = $dir . '/menu';
            if (is_link($menuDir)) {
                continue;
            }
            foreach ($this->entries($menuDir) as $entry) {
                if (!\preg_match('/^([a-z0-9_-]+)\.ya?ml$/i', $entry, $match) || isset($menus[$match[1]])) {
                    continue;
                }

                $path = $menuDir . '/' . $entry;
                if (is_link($path) || !is_file($path)) {
                    continue;
                }

                $raw = @file_get_contents($path);
                if ($raw === false) {
                    continue;
                }

                $menus[$match[1]] = ['config' => ($this->parse)($raw) ?? []];
            }
        }

        ksort($menus);

        return $menus;
    }

    /**
     * Module positions stored in files (genesis-positions://, as on Grav and phpBB), in the
     * export format: [position => [title, ..., items => [module => data]]] in the order of the
     * position's ordering (modules missing from it last, by name).
     *
     * @param string[] $positionDirs
     * @return array<string, array<string, mixed>>
     */
    public function collectPositions(array $positionDirs): array
    {
        $positions = [];
        foreach ($positionDirs as $dir) {
            foreach ($this->readPositionFiles($dir) as $name => $position) {
                // Positions::load() skips empty position files too.
                if (isset($positions[$name]) || !$position['position']) {
                    continue;
                }

                $positions[$name] = $position['position'] + ['items' => $position['modules']];
            }
        }

        ksort($positions);

        return $positions;
    }

    /**
     * Media files that the configuration refers to (genesis-media://... and
     * genesis-theme://images/...), with an allowed media type: [stream => [path => uri]].
     *
     * @param array<string, mixed> $outlines
     * @param array<string, mixed> $menus
     * @param callable(string): bool $exists whether the file of a stream URI exists
     * @param array<string, mixed> $positions
     * @return array<string, array<string, string>>
     */
    public function collectFileRefs(array $outlines, array $menus, callable $exists, array $positions = []): array
    {
        $files = [];
        $extensions = static::fileExtensions();

        $walk = static function (mixed $value) use (&$walk, &$files, $exists, $extensions): void {
            if (is_array($value)) {
                foreach ($value as $item) {
                    $walk($item);
                }

                return;
            }

            if (!is_string($value) || !\preg_match('#^(genesis-media|genesis-theme)://([A-Za-z0-9_./ -]+)$#', $value, $match)) {
                return;
            }

            [, $stream, $path] = $match;
            if (!static::isSafeRelativePath($path)
                || ($stream === 'genesis-theme' && !\str_starts_with($path, 'images/'))
                || !\in_array(\strtolower(pathinfo($path, PATHINFO_EXTENSION)), $extensions, true)
                || PathGuard::isForbiddenFile($path)
                || !$exists($value)
            ) {
                return;
            }

            $files[$stream][$path] = $value;
        };

        foreach ($outlines as $outline) {
            $walk($outline['config'] ?? []);
        }
        $walk($menus);
        $walk($positions);

        ksort($files);

        return $files;
    }

    /**
     * WordPress widget positions (Widgets::export(): [sidebar => [widget data]]) in the export
     * format: [sidebar => [title, items => [NN-type => data]]].
     *
     * @param array<mixed> $widgetsExport
     * @param array<string, string> $sidebarTitles
     * @return array<string, array{title: string, items: array<string, array<mixed>>}>
     */
    public function positionsForExport(array $widgetsExport, array $sidebarTitles): array
    {
        $positions = [];
        foreach ($widgetsExport as $sidebar => $items) {
            if (!is_string($sidebar) || !static::isName($sidebar)) {
                continue;
            }

            $ordered = [];
            foreach ((array) $items as $data) {
                if (!is_array($data)) {
                    continue;
                }

                $type = isset($data['type']) && is_string($data['type']) ? $data['type'] : 'item';
                $slug = \trim((string) \preg_replace('/[^a-z0-9_-]+/', '-', \strtolower(\str_replace('.', '-', $type))), '-');
                $ordered[sprintf('%02d-%s', count($ordered) + 1, $slug)] = $data;
            }

            $positions[$sidebar] = [
                'title' => $sidebarTitles[$sidebar] ?? $sidebar,
                'items' => $ordered,
            ];
        }

        return $positions;
    }

    /**
     * The positions of an extracted archive as lists of modules, in their order (the
     * position's ordering, then the other modules by name): [position => [module data]].
     * Modules without a type are skipped.
     *
     * @return array<string, array<int, array<mixed>>>
     */
    public function readPositions(string $positionsDir): array
    {
        $result = [];
        foreach ($this->readPositionFiles($positionsDir) as $name => $position) {
            $result[$name] = array_values(array_filter(
                $position['modules'],
                static fn ($data): bool => is_array($data) && isset($data['type']) && is_string($data['type'])
            ));
        }

        return $result;
    }

    /**
     * Replaces the positions stored in files (genesis-positions://) with the positions of an
     * extracted archive. Every file is parsed before anything is written; the archive must have
     * at least one position, or nothing changes.
     *
     * @return string[] the imported positions
     */
    public function importPositions(string $sourceDir, string $targetDir): array
    {
        $positions = $this->readPositionFiles($sourceDir);
        if (!$positions) {
            return [];
        }

        $this->deleteRecursive($targetDir);
        $this->createFolder($targetDir);

        foreach ($positions as $name => $position) {
            $data = $position['position'];
            $data['ordering'] = array_keys($position['modules']);
            file_put_contents("{$targetDir}/{$name}.yaml", ($this->dump)($data));

            if ($position['modules']) {
                $this->createFolder("{$targetDir}/{$name}");
                foreach ($position['modules'] as $module => $moduleData) {
                    file_put_contents("{$targetDir}/{$name}/{$module}.yaml", ($this->dump)($moduleData));
                }
            }
        }

        return array_keys($positions);
    }

    /**
     * Replaces the outlines of the configuration folder with the outlines of an extracted archive.
     * Every outline file is read and parsed before anything is written; an archive without
     * outlines leaves the existing outlines alone.
     *
     * @param bool $includeAssignments false for archives of another platform (their assignments
     *                                 refer to pages of that platform)
     * @return string[] the imported outlines (the base outline first)
     */
    public function importOutlines(string $sourceDir, string $targetConfigDir, bool $includeAssignments = true): array
    {
        $prepared = $this->readOutlines($sourceDir, $includeAssignments);
        if (!$prepared) {
            return [];
        }

        $this->createFolder($targetConfigDir);
        foreach ($this->entries($targetConfigDir) as $entry) {
            $path = $targetConfigDir . '/' . $entry;
            if ($entry !== 'menu' && (is_dir($path) || is_link($path))) {
                $this->deleteRecursive($path);
            }
        }

        foreach ($prepared as $name => $files) {
            $this->writeOutline("{$targetConfigDir}/{$name}", $files);
        }

        return array_map('strval', array_keys($prepared));
    }

    /**
     * Reads and parses the outline files of an extracted archive (outlines/<outline>/...yaml)
     * without writing anything: [outline => [relative path => YAML]], the base outline first.
     * Outlines without configuration files are left out; invalid or non-map YAML is refused, and so is a layout
     * that is not in layout format 3 (assertLayoutFormat()).
     *
     * @param bool $includeAssignments false to leave out the assignments.yaml files
     * @return array<string, array<string, string>>
     */
    public function readOutlines(string $sourceDir, bool $includeAssignments = true): array
    {
        $this->assertSafeTree($sourceDir);

        $prepared = [];
        foreach ($this->entries($sourceDir) as $entry) {
            $outlineDir = $sourceDir . '/' . $entry;
            if ($entry === 'menu' || !static::isName($entry) || !is_dir($outlineDir) || is_link($outlineDir)) {
                continue;
            }

            $files = [];
            foreach ($this->collectYamlFiles($outlineDir) as $relPath => $absPath) {
                $relPath = (string) $relPath;
                if (!$includeAssignments && strcasecmp($relPath, 'assignments.yaml') === 0) {
                    continue;
                }

                $raw = @file_get_contents($absPath);
                if ($raw === false) {
                    throw new \RuntimeException('Invalid export file.', 400);
                }

                $data = $this->parseConfiguration($raw);
                if (strcasecmp($relPath, 'layout.yaml') === 0) {
                    static::assertLayoutFormat($data, $entry);
                }
                $files[$relPath] = $raw;
            }

            if ($files) {
                $prepared[$entry] = $files;
            }
        }

        uksort($prepared, [static::class, 'compareNames']);

        return $prepared;
    }

    /**
     * The outline list of an extracted archive (outlines/outlines.yaml: [outline => [title,
     * preset, ...]]), parsed: an empty list without the file; invalid or non-map YAML is refused.
     *
     * @return array<string, array<mixed>>
     */
    public function readOutlineList(string $sourceDir): array
    {
        $file = $sourceDir . '/outlines.yaml';
        if (!is_file($file) || is_link($file)) {
            return [];
        }

        $list = $this->parseConfiguration((string) file_get_contents($file)) ?? [];

        return array_filter($list, static fn ($item, $name): bool => is_array($item) && is_string($name), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Writes the files of an outline (readOutlines()) to its configuration folder: the files
     * replace the folder.
     *
     * @param array<string, string> $files relative path => YAML
     */
    public function writeOutline(string $outlineDir, array $files): void
    {
        $this->deleteRecursive($outlineDir);
        foreach ($files as $relPath => $raw) {
            $destination = "{$outlineDir}/{$relPath}";
            $this->createFolder(\dirname($destination));
            file_put_contents($destination, $raw);
        }
    }

    /**
     * Writes the menu settings of an extracted archive (menus/<menu>.yaml: {config: ...}) to the
     * configuration folder (menu/<menu>.yaml). Menus of the archive without settings are skipped.
     *
     * @return string[] the imported menus
     */
    public function importMenus(string $sourceDir, string $targetConfigDir): array
    {
        $prepared = [];
        foreach ($this->entries($sourceDir) as $entry) {
            $path = $sourceDir . '/' . $entry;
            if (!\preg_match('/^([a-z0-9_-]+)\.ya?ml$/i', $entry, $match) || !is_file($path) || is_link($path)) {
                continue;
            }

            $data = $this->parseConfiguration((string) file_get_contents($path));
            if (is_array($data['config'] ?? null)) {
                $prepared[$match[1]] = $data['config'];
            }
        }

        foreach ($prepared as $name => $config) {
            $this->createFolder("{$targetConfigDir}/menu");
            file_put_contents("{$targetConfigDir}/menu/{$name}.yaml", ($this->dump)($config));
        }

        return array_map('strval', array_keys($prepared));
    }

    /**
     * Copies the media files of an extracted archive (files/<stream>/<path>) to their streams.
     * Only allowed media types with safe names are copied; SVG files with scripts are skipped.
     *
     * @param callable(string): (string|false|null) $resolveTarget the file to write for a stream URI
     * @return int the number of files copied
     */
    public function importFiles(string $sourceDir, callable $resolveTarget): int
    {
        if (!is_dir($sourceDir)) {
            return 0;
        }

        $this->assertSafeTree($sourceDir);

        $copied = 0;
        foreach (static::FILE_STREAMS as $stream) {
            $streamDir = $sourceDir . '/' . $stream;
            if (!is_dir($streamDir) || is_link($streamDir)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($streamDir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::LEAVES_ONLY
            );

            /** @var \SplFileInfo $file */
            foreach ($iterator as $file) {
                $full = $file->getPathname();
                if (!$file->isFile() || is_link($full)) {
                    continue;
                }

                $rel = \str_replace('\\', '/', \substr($full, strlen($streamDir) + 1));
                if (!static::isSafeRelativePath($rel)
                    || !\preg_match('#^[A-Za-z0-9_. /-]+$#', $rel)
                    || ($stream === 'genesis-theme' && !\str_starts_with($rel, 'images/'))
                    || !\in_array(\strtolower(pathinfo($rel, PATHINFO_EXTENSION)), static::fileExtensions(), true)
                    || PathGuard::isForbiddenFile($rel)
                ) {
                    continue;
                }

                if (\strtolower(pathinfo($rel, PATHINFO_EXTENSION)) === 'svg') {
                    $content = @file_get_contents($full);
                    if ($content === false || \preg_match('/<\s*script|\bon[a-z]+\s*=|javascript\s*:|<\s*foreignObject|<!ENTITY|<\s*iframe|<\s*embed|<\s*object/i', $content)) {
                        continue;
                    }
                }

                $target = $resolveTarget("{$stream}://{$rel}");
                if (!is_string($target) || $target === '') {
                    continue;
                }

                $parent = \dirname($target);
                if (!is_dir($parent) && !@mkdir($parent, 0755, true) && !is_dir($parent)) {
                    continue;
                }

                if (@copy($full, $target)) {
                    $copied++;
                }
            }
        }

        return $copied;
    }

    /**
     * Imports an extracted archive into the configuration of the current site: outlines (with
     * their assignments only from the same platform), menu settings and positions (same platform
     * only) and media files. The archive must have at least one outline.
     *
     * @param string $platform name of the current platform
     * @param callable(string): mixed|null $positions imports the positions folder of an archive
     *                                                of the same platform
     * @return array{platform: string, outlines: string[], menus: string[], files: int}
     */
    public function import(string $folder, UniformResourceLocator $locator, string $platform, ?callable $positions = null): array
    {
        // Read and check everything before the existing outlines are replaced.
        $manifest = $this->validate($folder);
        $from = $manifest['platform']['name'] ?? '';
        $samePlatform = is_string($from) && $from === $platform;

        $target = $locator->findResource('genesis-config://', true, true);
        if (!is_string($target) || $target === '') {
            throw new \RuntimeException('Unable to locate configuration folder.', 500);
        }

        $outlines = $this->importOutlines($folder . '/outlines', $target, $samePlatform);
        $menus = [];
        if ($samePlatform) {
            $menus = $this->importMenus($folder . '/menus', $target);
            if ($positions !== null && is_dir($folder . '/positions')) {
                $positions($folder . '/positions');
            }
        }

        $files = $this->importFiles(
            $folder . '/files',
            static fn (string $uri): string|false => $locator->findResource($uri, true, true)
        );

        clearstatcache();

        return ['platform' => is_string($from) ? $from : '', 'outlines' => $outlines, 'menus' => $menus, 'files' => $files];
    }

    /**
     * Checks an extracted archive before anything of it is imported: no symbolic links, a
     * manifest, at least one outline, and maps of valid YAML in the outline list, the menus and
     * the positions (the outline files are checked by readOutlines()).
     *
     * @return array<string, mixed> the manifest
     */
    public function validate(string $folder): array
    {
        if ($folder === '' || !is_dir($folder)) {
            throw new \RuntimeException('Invalid export file.', 400);
        }

        $this->assertSafeTree($folder);
        $manifest = $this->readManifest($folder);

        if (!$this->hasOutlines($folder . '/outlines')) {
            throw new \RuntimeException('The export file has no outlines.', 400);
        }
        $this->readOutlineList($folder . '/outlines');
        foreach (['menus' => 1, 'positions' => 2] as $section => $depth) {
            foreach ($this->collectYamlFiles($folder . '/' . $section, $depth) as $file) {
                $this->parseConfiguration((string) file_get_contents($file));
            }
        }

        return $manifest;
    }

    /**
     * Compiles the CSS of the imported outlines (Theme::updateCss() of the platforms). A theme whose SCSS does not compile still has its
     * outlines imported: the styles page shows the errors.
     *
     * @param string[] $outlines
     */
    public static function updateCss(object $theme, array $outlines): void
    {
        if (!method_exists($theme, 'updateCss')) {
            return;
        }

        $list = [];
        foreach ($outlines as $name) {
            $list[$name] = static::title($name);
        }

        try {
            $theme->updateCss($list);
        } catch (\Exception $e) {
            // Ignore CSS compile failures.
        }
    }

    /**
     * Whether a folder of an extracted archive has at least one outline with configuration files.
     */
    protected function hasOutlines(string $sourceDir): bool
    {
        foreach ($this->entries($sourceDir) as $entry) {
            $path = $sourceDir . '/' . $entry;
            if ($entry !== 'menu' && static::isName($entry) && is_dir($path) && !is_link($path) && $this->collectYamlFiles($path)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Positions of an extracted archive or of a positions folder: [position => [position (title,
     * ...), modules (module => data, in order)]]. Every file is parsed: invalid YAML is refused.
     *
     * @return array<string, array{position: array<mixed>, modules: array<string, mixed>}>
     */
    protected function readPositionFiles(string $positionsDir): array
    {
        $result = [];
        if (is_link($positionsDir)) {
            return $result;
        }

        foreach ($this->entries($positionsDir) as $entry) {
            $path = $positionsDir . '/' . $entry;
            if (!\preg_match('/^([A-Za-z0-9_-]+)\.ya?ml$/', $entry, $match) || !is_file($path) || is_link($path)) {
                continue;
            }

            $name = $match[1];
            $position = $this->parseConfiguration((string) file_get_contents($path)) ?? [];
            if (!is_array($position)) {
                throw new \RuntimeException('Invalid export file.', 400);
            }

            $modules = [];
            $moduleDir = $positionsDir . '/' . $name;
            if (is_dir($moduleDir) && !is_link($moduleDir)) {
                foreach ($this->entries($moduleDir) as $moduleEntry) {
                    $modulePath = $moduleDir . '/' . $moduleEntry;
                    if (\preg_match('/^([A-Za-z0-9_-]+)\.ya?ml$/', $moduleEntry, $moduleMatch) && is_file($modulePath) && !is_link($modulePath)) {
                        $modules[$moduleMatch[1]] = $this->parseConfiguration((string) file_get_contents($modulePath)) ?? [];
                    }
                }
            }

            $ordering = array_values(array_unique(array_filter(
                is_array($position['ordering'] ?? null) ? $position['ordering'] : [],
                static fn ($module): bool => is_string($module) && isset($modules[$module])
            )));
            $remaining = array_diff(array_keys($modules), $ordering);
            sort($remaining);

            $ordered = [];
            foreach (array_merge($ordering, $remaining) as $module) {
                $ordered[$module] = $modules[$module];
            }

            unset($position['ordering']);
            $result[$name] = ['position' => $position, 'modules' => $ordered];
        }

        ksort($result);

        return $result;
    }

    /**
     * Parses a configuration file of an archive: YAML with a map (or nothing) at the top.
     */
    protected function parseConfiguration(string $raw): mixed
    {
        try {
            $data = ($this->parse)($raw);
        } catch (\Exception $e) {
            throw new \RuntimeException('Invalid export file.', 400);
        }

        if ($data !== null && !is_array($data)) {
            throw new \RuntimeException('Invalid export file.', 400);
        }

        return $data;
    }

    /**
     * A layout of an archive must be in layout format 3 (`version: 3` and a `layout` map), the only one Genesis
     * reads (LayoutReader). Older layouts would be imported as outlines that cannot be loaded, reported only in the
     * PHP error log ("Only Bootstrap layout format 3 is supported."); the archive is refused instead.
     */
    public static function assertLayoutFormat(mixed $layout, string $outline): void
    {
        if ($layout === null) {
            return;
        }

        if (!is_array($layout) || (int) ($layout['version'] ?? 0) !== 3 || !is_array($layout['layout'] ?? null)) {
            throw new \RuntimeException(sprintf(
                'The layout of outline "%s" is not in layout format 3. Export the outline again with this version of Genesis.',
                $outline
            ), 400);
        }
    }

    /**
     * Outline, menu and position names: letters, digits, '_' and '-'.
     */
    protected static function isName(string $name): bool
    {
        return (bool) \preg_match('/^[a-z0-9_-]+$/i', $name);
    }

    /**
     * A relative path without empty, '.' or '..' segments or hidden files.
     */
    protected static function isSafeRelativePath(string $path): bool
    {
        if ($path === '' || $path[0] === '/') {
            return false;
        }

        foreach (explode('/', \str_replace('\\', '/', $path)) as $segment) {
            if ($segment === '' || $segment[0] === '.' || \trim($segment) !== $segment) {
                return false;
            }
        }

        return true;
    }

    /**
     * The title of an outline name: "Default" for the base outline, else the name in words.
     */
    public static function title(string $name): string
    {
        return $name === 'default' ? 'Default' : ucwords(\trim((string) \preg_replace(['|_|', '|/|'], [' ', ' / '], $name)));
    }

    /**
     * Outline order: the base outline first, then by name.
     */
    protected static function compareNames(string|int $a, string|int $b): int
    {
        if ((string) $a === 'default') {
            return -1;
        }
        if ((string) $b === 'default') {
            return 1;
        }

        return strcmp((string) $a, (string) $b);
    }

    /**
     * The entries of a folder without dot files (none for a missing folder).
     *
     * @return string[]
     */
    protected function entries(string $dir): array
    {
        $entries = is_dir($dir) ? @scandir($dir) : false;

        return $entries === false ? [] : array_values(array_filter($entries, static fn (string $entry): bool => $entry[0] !== '.'));
    }

    /**
     * YAML files under a folder, up to $maxDepth folders deep, with safe names only:
     * [relative path => absolute path]. Symbolic links are skipped.
     *
     * @return array<string, string>
     */
    protected function collectYamlFiles(string $dir, int $maxDepth = 3, string $prefix = ''): array
    {
        $result = [];
        if (is_link($dir)) {
            return $result;
        }

        foreach ($this->entries($dir) as $entry) {
            $path = $dir . '/' . $entry;
            $rel = $prefix === '' ? $entry : $prefix . '/' . $entry;
            if (is_link($path)) {
                continue;
            }

            if (is_dir($path)) {
                if ($maxDepth > 1 && \preg_match('/^[A-Za-z0-9_-]+$/', $entry)) {
                    $result += $this->collectYamlFiles($path, $maxDepth - 1, $rel);
                }
                continue;
            }

            if (is_file($path) && \preg_match('/^[A-Za-z0-9_.-]+\.ya?ml$/i', $entry)) {
                $result[$rel] = $path;
            }
        }

        ksort($result);

        return $result;
    }

    protected function createFolder(string $dir): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException('Unable to locate configuration folder.', 500);
        }
    }

    /**
     * Deletes a file or folder; a symbolic link is removed, never followed.
     */
    protected function deleteRecursive(string $path): void
    {
        if (is_link($path)) {
            if (!@unlink($path)) {
                @rmdir($path);
            }

            return;
        }

        if (is_file($path)) {
            @unlink($path);

            return;
        }

        if (!is_dir($path)) {
            return;
        }

        foreach ((array) @scandir($path) as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                $this->deleteRecursive($path . '/' . $entry);
            }
        }

        @rmdir($path);
    }
}
