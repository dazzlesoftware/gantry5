<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Framework;

use Genesis\Component\Outline\OutlineArchive;
use DazzleSoftware\Toolbox\ResourceLocator\UniformResourceLocator;
use Symfony\Component\Yaml\Yaml;

/**
 * Joomla outline import: imports an archive of Html\Export that Html\Import extracted.
 *
 * On Joomla the outlines are template styles (#__template_styles) with their configuration in
 * genesis-config://<style id>/. Every outline of the archive becomes a new template style of the
 * theme (created through ThemeInstaller and the Joomla Table API, as the Outlines page creates
 * them) and its configuration files are written to the folder of the new style. The base and
 * system outlines (default, _error, _offline, _body_only: names that are not styles) replace the
 * configuration of the same outline. The existing styles stay as they are.
 *
 * Layout and atom inheritance refers to outline names in the archive: it is changed to the ids
 * of the new styles. Outline assignments are never imported (on Joomla they are menu items of the
 * template style, and the archive has the menu item routes of the site it came from); neither
 * are menus, articles and modules of Joomla archives, nor the menu settings and positions of the
 * other platforms. Media files are copied, then the CSS of the imported outlines is compiled.
 *
 * @package Genesis\Framework
 */
class Importer
{
    protected string $folder;
    /** @var array<string, mixed> options of the Import page (pages: Grav only) */
    protected array $options;

    /**
     * @param string $folder the extracted archive
     * @param array<string, mixed> $options not used on Joomla
     */
    public function __construct(string $folder, array $options = [])
    {
        $this->folder = $folder;
        $this->options = $options;
    }

    /**
     * @return array{platform: string, outlines: string[], menus: string[], files: int, styles: array<string, string>}
     *         outlines: the configuration folders written (style ids and system outlines),
     *         styles: the new template style of each outline of the archive (name => id)
     */
    public function all(): array
    {
        $genesis = Genesis::instance();
        /** @var UniformResourceLocator $locator */
        $locator = $genesis['locator'];
        $archive = new OutlineArchive();

        // Read and check everything before a style is created or a file written.
        $manifest = $archive->validate($this->folder);
        $from = $manifest['platform']['name'] ?? '';
        $outlines = $archive->readOutlines($this->folder . '/outlines', false);
        $list = $archive->readOutlineList($this->folder . '/outlines');

        $target = $locator->findResource('genesis-config://', true, true);
        if (!is_string($target) || $target === '') {
            throw new \RuntimeException('Unable to locate configuration folder.', 500);
        }

        // Outline name of the archive => configuration folder (the new style id).
        $folders = [];
        $styles = [];
        foreach ($outlines as $name => $files) {
            $name = (string) $name;
            if (static::isSystemOutline($name)) {
                $folders[$name] = $name;
                continue;
            }

            $item = $list[$name] ?? [];
            $title = static::styleTitle(is_string($item['title'] ?? null) ? $item['title'] : OutlineArchive::title($name));
            $preset = static::presetName($item['preset'] ?? null, $files);

            $styles[$name] = $folders[$name] = $this->createStyle($title, $preset);
        }

        foreach ($outlines as $name => $files) {
            $folder = $folders[(string) $name];
            $archive->writeOutline("{$target}/{$folder}", $this->updateInheritance($files, $folders, $folder));
        }

        $files = $archive->importFiles(
            $this->folder . '/files',
            static fn (string $uri): string|false => $locator->findResource($uri, true, true)
        );

        clearstatcache();

        $written = array_map('strval', array_values($folders));
        // Particle settings of older formats in the imported layouts and particle defaults.
        $genesis['particle_migrations']->migrateOutlines($written);
        OutlineArchive::updateCss($genesis['theme'], $written);

        return [
            'platform' => is_string($from) ? $from : '',
            'outlines' => $written,
            'menus' => [],
            'files' => $files,
            'styles' => $styles,
        ];
    }

    /**
     * Creates a template style of the theme for an imported outline, with the parameters of the
     * styles that the Outlines page creates (Outlines::create()): the preset and the outline.
     *
     * @return string the style id
     */
    protected function createStyle(string $title, string $preset): string
    {
        $installer = new ThemeInstaller(Genesis::instance()['theme.name']);
        // "%s" is the theme name (ThemeInstaller::getStyleName()); a "%" of the title stays a "%".
        $style = $installer->addStyle('%s - ' . str_replace('%', '%%', $title));

        $id = (string) (int) ($style->id ?? 0);
        if ($id === '0') {
            throw new \RuntimeException('Unable to create the template style of an imported outline.', 500);
        }

        $installer->updateStyle($id, ['configuration' => $id, 'preset' => $preset]);

        return $id;
    }

    /**
     * Outlines that are configuration folders without a template style: the base outline and
     * the system outlines (_error, _offline, _body_only, ...).
     */
    protected static function isSystemOutline(string $name): bool
    {
        return $name === 'default' || str_starts_with($name, '_');
    }

    /**
     * The title of a new style: one line, at most 200 characters ("<theme> - " goes before it).
     */
    protected static function styleTitle(string $title): string
    {
        $title = trim((string) preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $title));
        if ($title === '') {
            $title = 'Untitled';
        }

        return function_exists('mb_substr') ? mb_substr($title, 0, 200) : substr($title, 0, 200);
    }

    /**
     * The preset of an imported outline: outlines.yaml, then the preset of its layout, else
     * "default". Presets are names (letters, digits, '_' and '-').
     *
     * @param array<string, string> $files
     */
    protected static function presetName(mixed $preset, array $files): string
    {
        if (!is_string($preset) && isset($files['layout.yaml'])) {
            $layout = Yaml::parse($files['layout.yaml']);
            $preset = is_array($layout) ? ($layout['preset']['name'] ?? null) : null;
        }

        return is_string($preset) && preg_match('/^[a-z0-9_-]+$/i', $preset) ? $preset : 'default';
    }

    /**
     * Changes the outline names of the archive in the layout and atom inheritance of an outline
     * (inherit: {outline: <name>}, and the inherit map and the name of index.yaml) to the
     * configuration folders they were imported to. Files without such a reference stay as they
     * are.
     *
     * @param array<string, string> $files relative path => YAML
     * @param array<string, string> $folders outline name => configuration folder
     * @return array<string, string>
     */
    protected function updateInheritance(array $files, array $folders, string $folder): array
    {
        foreach ($files as $relPath => $raw) {
            $data = Yaml::parse($raw);
            if (!is_array($data)) {
                continue;
            }

            $updated = static::replaceInheritedOutlines($data, $folders);

            if ($relPath === 'index.yaml') {
                if (isset($updated['name'])) {
                    $updated['name'] = $folder;
                }
                if (is_array($updated['inherit'] ?? null)) {
                    $inherit = [];
                    foreach ($updated['inherit'] as $outline => $items) {
                        $inherit[$folders[(string) $outline] ?? (string) $outline] = $items;
                    }
                    $updated['inherit'] = $inherit;
                }
            }

            if ($updated !== $data) {
                $files[$relPath] = Yaml::dump($updated, 10, 2);
            }
        }

        return $files;
    }

    /**
     * @param array<mixed> $data
     * @param array<string, string> $folders
     * @return array<mixed>
     */
    protected static function replaceInheritedOutlines(array $data, array $folders): array
    {
        foreach ($data as $key => $value) {
            if (!is_array($value)) {
                continue;
            }

            $outline = $value['outline'] ?? null;
            if ($key === 'inherit' && (is_string($outline) || is_int($outline)) && isset($folders[(string) $outline])) {
                $value['outline'] = $folders[(string) $outline];
            }

            $data[$key] = static::replaceInheritedOutlines($value, $folders);
        }

        return $data;
    }
}
