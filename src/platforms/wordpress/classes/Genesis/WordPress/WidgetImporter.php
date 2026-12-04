<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\WordPress;

defined('ABSPATH') || exit;

/**
 * Imports the widgets of the sidebars of an outline archive (Framework\Importer) without
 * duplicating them when the same archive, or a newer archive of the same site, is imported again.
 *
 * Identity: every exported widget carries its source (`source: {site, widget}`: the Genesis site id
 * of the exporting installation and its widget id, Widgets::export()). A widget created by an
 * import records that identity and the hash of the settings it was given in its instance
 * (`genesis_import: {key, hash}`, kept when the widget is edited: Widgets::widgetCustomClassesUpdate()).
 * Archives made before sources were exported are identified by their content.
 *
 * Policy, for each widget of the archive:
 *
 * | Found on the site                                          | Result                                   |
 * |------------------------------------------------------------|------------------------------------------|
 * | the widget imported with this identity, unchanged locally | updated with the archive (or unchanged)  |
 * | the widget imported with this identity, edited locally    | kept as edited (`modified`)              |
 * | nothing (never imported, or deleted)                       | created                                  |
 * | same installation: the source widget itself, never imported| kept; `conflict` when it differs, never overwritten |
 *
 * Widgets that were not created by an import are never overwritten, and widgets of another
 * installation never map to the local widget that has the same id. The sidebars of the archive
 * get the archive's widgets in its order; their other widgets become inactive widgets. With
 * `copies`, every widget of the archive is added as a new, independent widget (the former
 * behaviour).
 */
class WidgetImporter
{
    /** Option with the Genesis id of this installation (source of exported widgets). */
    public const SITE_OPTION = 'genesis_site_id';

    /** Instance key of imported widgets. */
    public const MARKER = 'genesis_import';

    /** @var array<string, array<int|string, mixed>> type => widget option */
    protected array $widgets = [];

    /** @var array<string, array<string, int|string>>|null type => identity => widget number */
    protected ?array $index = null;

    /**
     * @param bool $copies import every widget as a new widget
     */
    public function __construct(protected bool $copies = false)
    {
    }

    /**
     * The Genesis id of this installation (created once).
     */
    public static function siteId(): string
    {
        $id = \get_option(self::SITE_OPTION);
        if (!is_string($id) || $id === '') {
            $id = \function_exists('wp_generate_uuid4') ? \wp_generate_uuid4() : bin2hex(random_bytes(16));
            \update_option(self::SITE_OPTION, $id);
        }

        return $id;
    }

    /**
     * The identity of a widget of an archive: "<site>:<widget id>" from its source, or
     * "content:<hash>" for archives without sources.
     *
     * @param array<string, mixed> $data the widget data of the archive
     * @param array<string, mixed> $instance its settings
     */
    public static function identity(string $type, array $data, array $instance): string
    {
        $site = $data['source']['site'] ?? null;
        $widget = $data['source']['widget'] ?? null;
        if (is_string($site) && $site !== '' && (is_string($widget) || is_int($widget)) && (string) $widget !== '') {
            return "{$site}:{$widget}";
        }

        return 'content:' . static::hash(['type' => $type, 'instance' => $instance]);
    }

    /**
     * Hash of widget settings (without the import marker), independent of the key order.
     *
     * @param array<mixed> $instance
     */
    public static function hash(array $instance): string
    {
        unset($instance[self::MARKER]);

        return sha1((string) json_encode(static::sortKeys($instance)));
    }

    /**
     * Imports the widgets of the archive's sidebars.
     *
     * @param array<string, array<int, array<string, mixed>>> $positions sidebar => [widget data]
     * @return list<array{sidebar: string, widget: string, type: string, action: string}>
     *         action: created, updated, unchanged, modified, conflict, copied
     */
    public function import(array $positions): array
    {
        global $wp_registered_sidebars;

        $sidebars = (array) \get_option('sidebars_widgets');
        $local = static::siteId();
        $report = [];
        $placed = [];
        $seen = [];

        foreach ($positions as $sidebar => $list) {
            $sidebar = (string) $sidebar;
            // Sidebars the site does not have: the widgets become inactive widgets.
            $target = isset($wp_registered_sidebars[$sidebar]) ? $sidebar : 'wp_inactive_widgets';
            $placed[$target] = $placed[$target] ?? [];

            foreach ((array) $list as $data) {
                if (!is_array($data) || !isset($data['type']) || !is_string($data['type'])) {
                    continue;
                }
                $type = Widgets::importType($data['type']);
                if (!$type) {
                    continue;
                }

                $instance = Widgets::importInstance($type, $data);
                unset($instance[self::MARKER]);
                $key = static::identity($type, $data, $instance);

                if ($this->copies || isset($seen[$key])) {
                    $id = $this->add($type, $instance, null);
                    $action = 'copied';
                } else {
                    $seen[$key] = true;
                    [$id, $action] = $this->resolve($type, $key, $instance, $data, $local);
                }

                $widgetId = "{$type}-{$id}";
                $placed[$target][] = $widgetId;
                $report[] = ['sidebar' => $target, 'widget' => $widgetId, 'type' => $type, 'action' => $action];
            }
        }

        // The placed widgets leave the lists they were in; the other widgets of the archive's
        // sidebars become inactive.
        $all = array_merge(...array_values($placed ?: [[]]));
        foreach ($sidebars as $name => $ids) {
            if (is_array($ids)) {
                $sidebars[$name] = array_values(array_diff($ids, $all));
            }
        }
        foreach ($placed as $target => $ids) {
            if ($target === 'wp_inactive_widgets') {
                continue;
            }
            $previous = isset($sidebars[$target]) && is_array($sidebars[$target]) ? $sidebars[$target] : [];
            $inactive = isset($sidebars['wp_inactive_widgets']) && is_array($sidebars['wp_inactive_widgets']) ? $sidebars['wp_inactive_widgets'] : [];
            $sidebars['wp_inactive_widgets'] = array_values(array_merge($inactive, $previous));
            $sidebars[$target] = $ids;
        }
        if (isset($placed['wp_inactive_widgets'])) {
            $inactive = isset($sidebars['wp_inactive_widgets']) && is_array($sidebars['wp_inactive_widgets']) ? $sidebars['wp_inactive_widgets'] : [];
            $sidebars['wp_inactive_widgets'] = array_values(array_merge($inactive, $placed['wp_inactive_widgets']));
        }

        foreach ($this->widgets as $type => $list) {
            \update_option("widget_{$type}", $list);
        }
        \update_option('sidebars_widgets', $sidebars);

        return $report;
    }

    /**
     * The local widget of an identity, and what was done with it.
     *
     * @param array<string, mixed> $instance
     * @param array<string, mixed> $data
     * @return array{0: int|string, 1: string}
     */
    protected function resolve(string $type, string $key, array $instance, array $data, string $local): array
    {
        $widgets = &$this->load($type);
        $hash = static::hash($instance);

        // The widget an import created with this identity.
        $id = $this->index()[$type][$key] ?? null;
        if ($id !== null) {
            $current = (array) $widgets[$id];
            $recorded = $current[self::MARKER]['hash'] ?? null;
            if ($recorded !== static::hash($current)) {
                // Edited on this site since it was imported: kept.
                return [$id, 'modified'];
            }
            if ($recorded === $hash) {
                return [$id, 'unchanged'];
            }
            $widgets[$id] = $instance + [self::MARKER => ['key' => $key, 'hash' => $hash]];

            return [$id, 'updated'];
        }

        // An archive of this installation: the source widget is the local widget itself.
        $source = (string) ($data['source']['widget'] ?? '');
        if (\str_starts_with($key, $local . ':') && \preg_match('/^(.+)-(\d+)$/', $source, $match) && $match[1] === $type && isset($widgets[(int) $match[2]]) && is_array($widgets[(int) $match[2]])) {
            $number = (int) $match[2];

            // Not created by an import: never overwritten.
            return [$number, static::hash((array) $widgets[$number]) === $hash ? 'unchanged' : 'conflict'];
        }

        return [$this->add($type, $instance, $key), 'created'];
    }

    /**
     * Adds a widget (key 0 is never used) and returns its number.
     *
     * @param array<string, mixed> $instance
     */
    protected function add(string $type, array $instance, ?string $key): int
    {
        $widgets = &$this->load($type);
        if ($key !== null) {
            $instance[self::MARKER] = ['key' => $key, 'hash' => static::hash($instance)];
        }

        $numbers = array_filter(array_keys($widgets), 'is_int');
        $number = \max([0, ...$numbers]) + 1;

        unset($widgets['_multiwidget']);
        $widgets[$number] = $instance;
        $widgets['_multiwidget'] = 1;

        if ($key !== null && $this->index !== null) {
            $this->index[$type][$key] = $number;
        }

        return $number;
    }

    /**
     * @return array<int|string, mixed>
     */
    protected function &load(string $type): array
    {
        if (!isset($this->widgets[$type])) {
            $this->widgets[$type] = (array) \get_option("widget_{$type}");
            unset($this->widgets[$type][0]);
        }

        return $this->widgets[$type];
    }

    /**
     * Imported widgets by identity, per loaded type (the first widget of an identity wins).
     *
     * @return array<string, array<string, int|string>>
     */
    protected function index(): array
    {
        foreach (array_keys($this->widgets) as $type) {
            if (isset($this->index[$type])) {
                continue;
            }
            $this->index[$type] = [];
            foreach ($this->widgets[$type] as $number => $instance) {
                $key = is_int($number) && is_array($instance) ? ($instance[self::MARKER]['key'] ?? null) : null;
                if (is_string($key) && !isset($this->index[$type][$key])) {
                    $this->index[$type][$key] = $number;
                }
            }
        }

        return $this->index ?? [];
    }

    /**
     * @param array<mixed> $data
     * @return array<mixed>
     */
    protected static function sortKeys(array $data): array
    {
        if (!array_is_list($data)) {
            ksort($data);
        }
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = static::sortKeys($value);
            }
        }

        return $data;
    }
}
