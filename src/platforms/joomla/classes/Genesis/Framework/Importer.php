<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Framework;

use Genesis\Component\Outline\AssignmentImport;
use Genesis\Component\Outline\MenuImport;
use Genesis\Component\Outline\OutlineArchive;
use Genesis\Component\Outline\SqlImportValidator;
use Genesis\Joomla\Import\MenuStore;
use Genesis\Joomla\Import\SqlRunner;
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
 * of the new styles. Media files are copied, then the CSS of the imported outlines is compiled.
 *
 * Options of the Import page (Html\Import checks the permission of each):
 * - menus (Joomla archives): the menus and menu items of joomla/menus.yaml are imported
 *   (Genesis\Component\Outline\MenuImport: missing ones created, existing ones mapped by menu
 *   and path, nothing duplicated by a second import).
 * - assignments (Joomla archives): the menu items of outlines/<outline>/assignments.yaml are
 *   assigned to the new style of their outline (AssignmentImport); menu items that the site
 *   does not have are reported, not imported.
 * - sql: joomla/mysql/custom.sql runs if SqlImportValidator accepts every statement of it (else
 *   the archive is refused before anything is written), in one transaction after everything
 *   else (Genesis\Joomla\Import\SqlRunner).
 * Without them, and for the archives of the other platforms, only the outlines and the files
 * are imported (not the menu settings and positions of the other platforms). Modules and
 * articles of Joomla archives are not imported (docs/architecture/outline-import-export.md).
 *
 * @package Genesis\Framework
 */
class Importer
{
    protected string $folder;
    /** @var array<string, mixed> options of the Import page (menus, assignments, sql; pages: Grav only) */
    protected array $options;

    /**
     * @param string $folder the extracted archive
     * @param array<string, mixed> $options menus, assignments, sql (booleans)
     */
    public function __construct(string $folder, array $options = [])
    {
        $this->folder = $folder;
        $this->options = $options;
    }

    /**
     * @return array{platform: string, outlines: string[], menus: string[], files: int, styles: array<string, string>, messages: list<array{type: string, text: string}>}
     *         outlines: the configuration folders written (style ids and system outlines),
     *         menus: the menus created, styles: the new template style of each outline of the
     *         archive (name => id), messages: the report of the menus, assignments and SQL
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
        $joomla = $from === 'joomla';
        // Joomla exports the titles of the styles, which begin with the theme name ("Argon - Home").
        $themeTitle = is_string($manifest['theme']['title'] ?? null) ? \trim($manifest['theme']['title']) : '';
        $outlines = $archive->readOutlines($this->folder . '/outlines', false);
        $list = $archive->readOutlineList($this->folder . '/outlines');
        $messages = [];

        $menus = null;
        if (!empty($this->options['menus'])) {
            $menus = $joomla ? MenuImport::parse($this->readYaml('joomla/menus.yaml')) : null;
            if (!$menus || !$menus['menus']) {
                $messages[] = ['type' => 'info', 'text' => 'Menus: the export file has no Joomla menus.'];
                $menus = null;
            }
        }

        $assignments = [];
        if (!empty($this->options['assignments']) && $joomla) {
            foreach (array_keys($outlines) as $name) {
                $name = (string) $name;
                $entries = AssignmentImport::entries($this->readYaml("outlines/{$name}/assignments.yaml"));
                if ($entries && !static::isSystemOutline($name)) {
                    $assignments[$name] = $entries;
                }
            }
        }

        $statements = [];
        if (!empty($this->options['sql'])) {
            $statements = $this->readSql();
            if (!$statements) {
                $messages[] = ['type' => 'info', 'text' => 'SQL: the export file has no SQL statements (joomla/mysql/custom.sql).'];
            } elseif (($error = $this->sqlRunner()->check($statements)) !== '') {
                // Checked against the site before a style is created or a file written.
                throw new \RuntimeException('The SQL of the export file was refused, nothing was imported. ' . $error, 400);
            }
        }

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
            $title = static::styleTitle(is_string($item['title'] ?? null) ? $item['title'] : OutlineArchive::title($name), $themeTitle);
            $preset = static::presetName($item['preset'] ?? null, $files);

            $styles[$name] = $folders[$name] = $this->createStyle($title, $preset);
        }

        foreach ($outlines as $name => $files) {
            $folder = $folders[(string) $name];
            $archive->writeOutline("{$target}/{$folder}", $this->updateInheritance($files, $folders, $folder));
        }

        $menusCreated = [];
        if ($menus !== null || $assignments) {
            $store = new MenuStore();
            $ids = [];
            if ($menus !== null) {
                $result = (new MenuImport())->import($menus, $store);
                $ids = $result['ids'];
                $menusCreated = $result['menus_created'];
                array_push($messages, ...$result['messages']);
            }
            if ($assignments) {
                $byStyle = [];
                foreach ($assignments as $name => $entries) {
                    $byStyle[$styles[$name]] = $entries;
                }
                $result = (new AssignmentImport())->import($byStyle, $ids, $store);
                array_push($messages, ...$result['messages']);
            }
            $store->cleanCache();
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

        if ($statements) {
            $result = $this->sqlRunner()->run($statements);
            $messages[] = $result['error'] === ''
                ? ['type' => 'info', 'text' => sprintf('SQL: %d statement(s) run, %d row(s) changed.', $result['executed'], $result['rows'])]
                : ['type' => 'warning', 'text' => 'SQL: ' . $result['error']];
        }

        return [
            'platform' => is_string($from) ? $from : '',
            'outlines' => $written,
            'menus' => $menusCreated,
            'files' => $files,
            'styles' => $styles,
            'messages' => $messages,
        ];
    }

    protected function sqlRunner(): SqlRunner
    {
        return new SqlRunner();
    }

    /**
     * A YAML file of the extracted archive, parsed (null without the file); invalid YAML is an
     * invalid archive.
     */
    protected function readYaml(string $path): mixed
    {
        $file = "{$this->folder}/{$path}";
        if (!is_file($file) || is_link($file)) {
            return null;
        }

        try {
            return Yaml::parse((string) file_get_contents($file));
        } catch (\Exception $e) {
            throw new \RuntimeException('Invalid export file.', 400);
        }
    }

    /**
     * The statements of joomla/mysql/custom.sql (SqlImportValidator): none without the file; a
     * file with a refused statement refuses the archive.
     *
     * @return list<array{type: string, table: string, ignore: bool, columns: list<string>, rows: list<list<string|int|float|null>>, set: array<string, string|int|float|null>, where: array<string, string|int|float|null>, line: int}>
     */
    protected function readSql(): array
    {
        $file = "{$this->folder}/joomla/mysql/custom.sql";
        if (!is_file($file) || is_link($file)) {
            return [];
        }

        $result = (new SqlImportValidator())->validate((string) file_get_contents($file));
        if ($result['errors']) {
            $shown = array_slice($result['errors'], 0, 5);
            $more = count($result['errors']) - count($shown);
            throw new \RuntimeException(
                'The SQL of the export file was refused, nothing was imported. ' . \implode(' ', $shown)
                . ($more > 0 ? " ({$more} more.)" : ''),
                400
            );
        }

        return $result['statements'];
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
        $style = $installer->addStyle('%s - ' . \str_replace('%', '%%', $title));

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
        return $name === 'default' || \str_starts_with($name, '_');
    }

    /**
     * The title of a new style: one line, at most 200 characters ("<theme> - " goes before it).
     */
    protected static function styleTitle(string $title, string $themeTitle = ''): string
    {
        $title = \trim((string) \preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $title));
        // The theme name goes before the title (createStyle()): not twice.
        if ($themeTitle !== '' && stripos($title, $themeTitle . ' - ') === 0) {
            $title = \trim(\substr($title, strlen($themeTitle) + 3));
        }
        if ($title === '') {
            $title = 'Untitled';
        }

        return function_exists('mb_substr') ? mb_substr($title, 0, 200) : \substr($title, 0, 200);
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

        return is_string($preset) && \preg_match('/^[a-z0-9_-]+$/i', $preset) ? $preset : 'default';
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
