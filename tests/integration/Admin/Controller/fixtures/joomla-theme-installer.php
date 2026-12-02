<?php

declare(strict_types=1);

namespace Genesis\Framework;

/**
 * The Joomla ThemeInstaller (src/platforms/joomla/classes/Genesis/Framework/ThemeInstaller.php)
 * as the Joomla Importer uses it, for JoomlaImportTest (in its own PHP process: it replaces the
 * shared ThemeInstaller). The template styles (#__template_styles of the theme) are kept in
 * $GLOBALS['joomla_test_styles']: id => {id, template, title, home, params (JSON)}. The style
 * table answers id 0 (store failed) while $GLOBALS['joomla_test_style_fails'] is true.
 */
final class ThemeInstaller
{
    public string $name;

    public function __construct(?string $extension = null)
    {
        $this->name = (string) $extension;
    }

    /**
     * Text::sprintf($title, Text::_($template name)) of Joomla: "%s" is the theme name.
     */
    public function getStyleName(string $title): string
    {
        return sprintf($title, ucfirst($this->name));
    }

    /**
     * @param array<string, mixed> $configuration
     */
    public function addStyle(string $title, array $configuration = [], int $home = 0): object
    {
        $style = (object) ['id' => 0, 'template' => $this->name, 'title' => $this->getStyleName($title), 'home' => $home, 'params' => json_encode($configuration)];
        if (!empty($GLOBALS['joomla_test_style_fails'])) {
            return $style;
        }

        $style->id = max(array_merge([19], array_keys($GLOBALS['joomla_test_styles']))) + 1;
        $GLOBALS['joomla_test_styles'][$style->id] = $style;

        return $style;
    }

    /**
     * @param array<string, mixed> $configuration
     */
    public function updateStyle(string $name, array $configuration, ?int $home = null): object
    {
        $style = $GLOBALS['joomla_test_styles'][(int) $name] ?? (object) ['id' => 0];
        if ($style->id) {
            $style->params = json_encode($configuration + (array) json_decode($style->params, true));
            if ($home !== null) {
                $style->home = $home;
            }
        }

        return $style;
    }
}

$GLOBALS['joomla_test_styles'] = [];
$GLOBALS['joomla_test_style_fails'] = false;
