<?php

declare(strict_types=1);
// phpcs:disable Generic.PHP.ForbiddenFunctions.Found,WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound,WordPress.Security.EscapeOutput.OutputNotEscaped,WordPress.Security.EscapeOutput.UnsafePrintingFunction

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\WordPress;

defined('ABSPATH') || exit;

use Genesis\Component\Genesis\GenesisTrait;
use Genesis\Framework\Theme;

/**
 * Class Widgets
 * @package Genesis\WordPress
 */
abstract class Widgets
{
    use GenesisTrait;

    /** @var array */
    protected static array $chromeArgs = [];

    /**
     * @param string $key
     * @param array $params
     * @return false|string|null
     */
    public static function displayPosition(string $key, array $params = []): string|null
    {
        $key = \sanitize_title($key);

        // Do nothing if sidebar is not active.
        if (!\is_active_sidebar($key)) {
            return null;
        }

        // Set chrome for the filter we add.
        static::$chromeArgs = static::getChromeArgs(isset($params['chrome']) ? $params['chrome'] : null);

        // Add sidebar params filter to give more options.
        \add_filter('dynamic_sidebar_params', ['Genesis\Wordpress\Widgets', 'sidebarChromeFilter'], -1000);

        if (!empty($params['prepare_layout'])) {
            // Only pre-render Genesis widgets on prepare layout.
            global $wp_registered_sidebars, $wp_registered_widgets;

            $sidebar          = $wp_registered_sidebars[$key];
            $sidebars_widgets = \wp_get_sidebars_widgets();
            $widgets          = !empty($sidebars_widgets[$key]) ? $sidebars_widgets[$key] : [];

            foreach ($widgets as $id) {
                // TODO: This should display an error
                if (empty($wp_registered_widgets[$id])) {
                    continue;
                }

                // Make sure we have Genesis compatible widget.
                if (empty($wp_registered_widgets[$id]['genesis'])
                    && $wp_registered_widgets[$id]['classname'] !== 'roksprocket_options'
                    && $wp_registered_widgets[$id]['classname'] !== 'rokgallery_options'
                ) {
                    continue;
                }

                $callback = $wp_registered_widgets[$id]['callback'];

                // Pre-render Genesis widget.
                if (is_callable($callback)) {
                    $name = $wp_registered_widgets[$id]['name'];

                    $args = array_merge(
                        [array_merge($sidebar, ['widget_id' => $id, 'widget_name' => $name])],
                        (array)$wp_registered_widgets[$id]['params']
                    );

                    // Apply sidebar filter for rokbox and other plugins.
                    $args = \apply_filters('dynamic_sidebar_params', $args);

                    // Grab the content of the plugin.
                    ob_start();
                    call_user_func_array($callback, $args);
                    $contents = ob_get_clean();

                    // As we already rendered content, we can later just display it.
                    $wp_registered_widgets[$id]['callback'] = static function () use ($contents): void {
                        echo $contents;
                    };
                }
            }

            $html = '@@DEFERRED@@';

        } else {
            // Display whole sidebar.
            ob_start();
            \dynamic_sidebar($key);
            $html = ob_get_clean();
        }

        // Remove sidebar params filter.
        \remove_filter('dynamic_sidebar_params', ['Genesis\Wordpress\Widgets', 'sidebarChromeFilter'], -1000);

        return $html;
    }

    /**
     * @param array|string $instance
     * @param array $params
     * @return string|null
     */
    public static function displayWidget(array|string $instance = [], array $params = []): ?string
    {
        if (is_string($instance)) {
            $instance = json_decode($instance, true);
        }
        if (!isset($instance['type']) || $instance['type'] !== 'widget' || !isset($instance['widget']) || !isset($instance['options'])) {
            return null;
        }

        $options = $instance['options'];

        $widgetData = static::getWidgetData($instance['widget']);
        if (!$widgetData) {
            return '';
        }
        $widgetClass   = $widgetData['class'];
        $widgetObj     = $widgetData['widget'];
        $genesisWidget = !empty($widgetObj->genesis);

        // Do not do anything yet if we are only preparing layout and widget isn't Genesis compatible.
        if (!$genesisWidget && !empty($params['prepare_layout'])
            && $widgetData['id'] !== 'roksprocket_options'
            && $widgetData['id'] !== 'rokgallery_options'
        ) {
            return '@@DEFERRED@@';
        }

        $id = static::displayWidgetId(true);

        $args = static::getWidgetChrome($widgetClass, $params['chrome']);

        ob_start();
        \the_widget($widgetClass, $options['widget'], $args);
        $html = ob_get_clean();

        if (!$genesisWidget && \trim($html)) {
            /** @var Theme $theme */
            $theme = static::genesis()['theme'];
            $theme->wordpress(true);
        }

        return $html;
    }

    /**
     * @param string|int $sidebar_id
     * @param string|int $id
     * @param array $props
     * @return string|null
     */
    public static function getAjax(string|int $sidebar_id, string|int $id, array $props = []): ?string
    {
        global $wp_registered_sidebars, $wp_registered_widgets;

        // Do nothing if sidebar is not active or widget doesn't exist.
        if (!$sidebar_id || !$id || empty($wp_registered_widgets[$id]) || !\is_active_sidebar($sidebar_id)) {
            return null;
        }

        // Make sure we have Genesis compatible widget.
        if (empty($wp_registered_widgets[$id]['genesis'])) {
            return null;
        }

        $sidebar = $wp_registered_sidebars[$sidebar_id];
        $callback = $wp_registered_widgets[$id]['callback'];

        // Pre-render Genesis widget.
        $contents = null;
        if (is_callable($callback)) {
            $name = $wp_registered_widgets[$id]['name'];

            $args = array_merge(
                [array_merge($sidebar, [
                    'widget_id' => $id,
                    'widget_name' => $name,
                    'ajax' => $props,
                    'before_widget' => '',
                    'after_widget' => '',
                    'before_title' => '',
                    'after_title' => '',
                ])],
                (array)$wp_registered_widgets[$id]['params']
            );

            // Apply sidebar filter for rokbox and other plugins.
            $args = \apply_filters('dynamic_sidebar_params', $args);

            // Grab the content of the plugin.
            ob_start();
            call_user_func_array($callback, $args);
            $contents = ob_get_clean();
        }

        return $contents;
    }

    /**
     * @return array
     */
    public static function listWidgets(): array
    {
        static $list;

        if ($list !== null) {
            return $list;
        }

        $widgets = $GLOBALS['wp_widget_factory']->widgets;

        $list = [];
        foreach ($widgets as $key => $widget) {
            $description = isset($widget->widget_options['description']) ? $widget->widget_options['description'] : '';
            $info = [
                'id' => $widget->id_base, 'title' => $widget->name, 'description' => $description, 'class' => $key,
                'widget' => $widget
            ];
            $list[$widget->id_base] = $info;
        }

        uasort($list, static function (array $a, array $b): int { return strcmp($a['title'], $b['title']); });

        return $list;
    }

    /**
     * @param bool $particlesOnly
     * @return array
     */
    public static function export(bool $particlesOnly = true): array
    {
        global $wp_registered_widget_controls;

        // Where the widgets come from: re-imports update the widgets they created (WidgetImporter).
        $site = WidgetImporter::siteId();

        // Get all widget instances.
        $list = [];
        foreach ((array) $wp_registered_widget_controls as $widget) {
            if (!empty($widget['id_base'])) {
                $base = $widget['id_base'];
                if ($base === 'particle_widget') {
                    $type = 'genesis.particle';
                    $isParticle = true;
                } else {
                    $type = "wordpress.{$base}";
                    $isParticle = false;
                    if ($particlesOnly) {
                        continue;
                    }
                }
                foreach ((array) \get_option("widget_{$base}") as $id => $instance) {
                    if (\is_numeric($id) && \is_array($instance)) {
                        // The import identity of this site's copy is not part of the widget.
                        unset($instance[WidgetImporter::MARKER]);
                        $wordpress = $particle = [];
                        if (!$isParticle) {
                            $wordpress = $instance;
                        } else {
                            if (isset($instance['genesis_classes'])) {
                                $wordpress['genesis_classes'] = $instance['genesis_classes'];
                                unset($instance['genesis_classes']);
                            }
                            $particle = $instance;
                        }


                        $data = ['type' => $type];
                        if ($particle) {
                            $data['particle'] = $particle;
                        }
                        if ($wordpress) {
                            $data['wordpress'] = $wordpress;
                        }
                        $data['source'] = ['site' => $site, 'widget' => "{$base}-{$id}"];

                        $list["{$base}-{$id}"] = $data;
                    }
                }
            }
        }

        $sidebars = [];
        foreach ((array) \get_option('sidebars_widgets') as $sidebar => $widgets) {
            if (!is_array($widgets) || $sidebar === 'wp_inactive_widgets' || \strpos($sidebar, 'orphaned_widgets_') === 0) {
                continue;
            }

            foreach ($widgets as $widgetId) {
                if (isset($list[$widgetId])) {
                    $sidebars[$sidebar][] = $list[$widgetId];
                }
            }
        }

        ksort($sidebars);

        return $sidebars;
    }

    /**
     * @param array $positions
     */
    public static function import(array $positions): void
    {
        // Load sidebars.
        $sidebars = (array)\get_option('sidebars_widgets');
        $widgets = [];

        foreach ($positions as $sidebar => $list) {
            foreach ($list as $data) {
                $type = static::getImportType($data['type']);
                if (!$type) {
                    continue;
                }

                if (!isset($widgets[$type])) {
                    // Load widgets.
                    $widgets[$type] = (array)\get_option("widget_{$type}");
                }

                static::addWidget($type, $data, $sidebar, $widgets[$type], $sidebars);
            }
        }

        // Bulk update all widgets and sidebars.
        foreach ($widgets as $type => $list) {
            \update_option("widget_{$type}", $list);
        }

        \update_option('sidebars_widgets', $sidebars);
    }

    /**
     * @param string $type
     * @param array $data
     * @param string $sidebar
     */
    public static function create(string $type, array $data, string|int $sidebar = 'wp_inactive_widgets'): void
    {
        // Load widgets and sidebars.
        $sidebars = (array)\get_option('sidebars_widgets');
        $widgets = (array)\get_option("widget_{$type}");

        // Add widget to the sidebar.
        static::addWidget($type, $data, $sidebar, $widgets, $sidebars);

        // Save widgets and sidebars.
        \update_option("widget_{$type}", $widgets);
        \update_option('sidebars_widgets', $sidebars);
    }

    /**
     * @param bool $next
     * @return int
     */
    protected static function displayWidgetId(bool $next = false): int
    {
        static $id = -1;

        if ($next) {
            $id--;
        }

        return $id;
    }

    /**
     * The widget type (id base) of an archive's widget type ("wordpress.<id base>" or
     * "genesis.particle"), if the site has it.
     */
    public static function importType(string $type): string|false
    {
        return static::getImportType($type);
    }

    /**
     * The widget settings of an archive's widget (particle settings plus WordPress settings).
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function importInstance(string $type, array $data): array
    {
        $widget = [];
        if ($type === 'particle_widget' && isset($data['particle']) && is_array($data['particle'])) {
            $widget = $data['particle'];
        }
        if (isset($data['wordpress']) && is_array($data['wordpress'])) {
            $widget += $data['wordpress'];
        }

        return $widget;
    }

    /**
     * @param string $type
     * @return string|false
     */
    protected static function getImportType(string $type): string|false
    {
        if (!\str_contains($type, '.')) {
            return false;
        }
        if ($type === 'genesis.particle') {
            list ($scope, $type) = ['wordpress', 'particle_widget'];
        } else {
            list ($scope, $type) = explode('.', $type, 2);
        }

        if ($scope !== 'wordpress') {
            return false;
        }

        // Check if widget type exists in the site.
        $widgetTypes = static::listWidgets();
        if (!isset($widgetTypes[$type])) {
            return false;
        }

        return $type;
    }

    /**
     * @param string $type
     * @param array $data
     * @param string|int $sidebar
     * @param array $widgets
     * @param array $sidebars
     */
    protected static function addWidget(string $type, array $data, string|int $sidebar, array &$widgets, array &$sidebars): void
    {
        global $wp_registered_sidebars;

        $widget = static::importInstance($type, $data);

        // Check if sidebar exists in the site.
        if (!isset($wp_registered_sidebars[$sidebar])) {
            $sidebar = 'wp_inactive_widgets';
        }

        // Add new widget while making sure that key 0 will not be used.
        $widgets[0] = true;
        $widgets[] = $widget;
        end($widgets);
        $id = key($widgets);

        // Append _multiwidget=1 into the end of the list.
        unset($widgets[0], $widgets['_multiwidget']);
        $widgets['_multiwidget'] = 1;

        $sidebars[$sidebar][] = "{$type}-{$id}";
    }

    /**
     * @param array $params
     * @return array
     */
    public static function sidebarChromeFilter(array $params): array
    {
        if (empty(static::$chromeArgs)) {
            return $params;
        }

        $sidebar = &$params[0];
        $id = $sidebar['widget_id'];

        $sidebar = array_replace($sidebar, static::$chromeArgs);
        $sidebar['before_widget'] = sprintf($sidebar['before_widget'], $id, static::getWidgetClassname($id));

        return $params;
    }

    /**
     * @param string|object $id
     * @return string
     */
    protected static function getWidgetClassname(string|object $id): string
    {
        if (is_string($id)) {
            $classes = !empty($GLOBALS['wp_registered_widgets'][$id]) ? $GLOBALS['wp_registered_widgets'][$id]['classname'] : null;
        } else {
            $classes = is_object($id) && !empty($id->widget_options) ? $id->widget_options['classname'] : null;
        }

        // Substitute HTML id and class attributes into before_widget.
        $classname = '';
        foreach ((array)$classes as $cn) {
            if (is_string($cn)) {
                $classname .= '_' . $cn;
            } elseif (is_object($cn)) {
                $classname .= '_' . get_class($cn);
            }
        }

        return \ltrim($classname, '_');
    }

    /**
     * @param string|int $id
     * @return array|null
     */
    protected static function getWidgetData(string|int $id): ?array
    {
        $widgets = static::listWidgets();
        if (!isset($widgets[$id])) {
            return null;
        }
        return $widgets[$id];
    }

    /**
     * @param string $chrome
     * @return array
     */
    protected static function getChromeArgs(?string $chrome = 'Genesis'): array
    {
        /** @var Theme $theme */
        $theme = static::genesis()['theme'];

        return (array)$theme->details()->get('chrome.' . $chrome);
    }

    /**
     * @param string $widgetClass
     * @param mixed $chrome
     * @return array
     */
    protected static function getWidgetChrome(string $widgetClass, ?string $chrome): array
    {
        global $wp_widget_factory;

        $widgetObj         = clone $wp_widget_factory->widgets[$widgetClass];
        $widgetObj->number = static::displayWidgetId();
        $widgetObj->id     = "{$widgetObj->id_base}-{$widgetObj->number}";

        $chromeArgs = static::getChromeArgs($chrome);

        if (!empty($chromeArgs['before_widget'])) {
            $chromeArgs['before_widget'] = sprintf(
                $chromeArgs['before_widget'],
                $widgetObj->id,
                static::getWidgetClassname($widgetObj)
            );
        }

        $args = [];

        $search = [
            '%id%',
            '%classname%'
        ];

        $replace = [
            $widgetObj->id,
            $widgetObj->widget_options['classname']
        ];

        foreach ($chromeArgs as $key => $arg) {
            $arg        = \str_replace($search, $replace, $arg);
            $args[$key] = $arg;
        }

        return $args + ['widget_id' => $widgetObj->id, 'widget_name' => $widgetObj->name];
    }

    /**
     * @param object $widget
     * @param mixed $return
     * @param array $instance
     * @return null
     */
    public static function widgetCustomClassesForm(object $widget, mixed $return, array $instance): null
    {
        $instance = \wp_parse_args($instance, ['genesis_classes' => '']);

        // TODO: Move this HTML to a Twig file ?
        ?>
        <p>
            <label for="<?php echo $widget->get_field_id('genesis_classes'); ?>"><?php \_e('Custom class(es):', 'genesis'); ?></label>
            <input type="text" class="widefat" id="<?php echo $widget->get_field_id('genesis_classes'); ?>"
                   name="<?php echo $widget->get_field_name('genesis_classes'); ?>" value="<?php echo \esc_attr($instance['genesis_classes']); ?>"/>
            <br />
            <small><?php \_e('Multiple class names must be separated by white space characters.', 'genesis'); ?></small>
        </p>
        <?php

        return null;
    }

    /**
     * @param array $instance
     * @param array $new_instance
     * @param array $old_instance
     * @param mixed $widget
     * @return array
     */
    public static function widgetCustomClassesUpdate(array $instance, array $new_instance, array $old_instance, mixed $widget): array
    {
        if (!empty($new_instance['genesis_classes'])) {
            $instance['genesis_classes'] = \implode(' ', array_map('sanitize_html_class', explode(' ', $new_instance['genesis_classes'])));
        } else {
            $instance['genesis_classes'] = '';
        }

        // The identity of an imported widget stays when it is edited (WidgetImporter): the next
        // import of the same archive finds it, and sees that it was changed here.
        if (isset($old_instance[WidgetImporter::MARKER]) && is_array($old_instance[WidgetImporter::MARKER])) {
            $instance[WidgetImporter::MARKER] = $old_instance[WidgetImporter::MARKER];
        }

        return $instance;
    }

    /**
     * @param array $params
     * @return array
     */
    public static function widgetCustomClassesSidebarParams(array $params): array
    {
        global $wp_registered_widgets;

        $widget_id  = $params[0]['widget_id'];
        $widget_obj = $wp_registered_widgets[$widget_id];

        if (!is_array($widget_obj['callback']) || !isset($widget_obj['callback'][0]->option_name)) {
            return $params;
        }

        $widget_options = \get_option($widget_obj['callback'][0]->option_name);

        if (empty($widget_options)) {
            return $params;
        }

        $widget_num = $widget_obj['params'][0]['number'];

        if (empty($widget_options[$widget_num])) {
            return $params;
        }

        $instance = $widget_options[$widget_num];

        if (!empty($instance['genesis_classes'])) {
            $params[0]['before_widget'] = \preg_replace('/class="/', sprintf('class="%s ', $instance['genesis_classes']), $params[0]['before_widget'], 1);
        }

        return $params;
    }
}
