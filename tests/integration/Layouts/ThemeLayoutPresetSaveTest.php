<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Layouts;

use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;

/**
 * Saving a whole layout validates the settings of every item (Layout::save(), with
 * Genesis\Admin\Validator): every layout preset of every theme (themes/<theme>/common/layouts),
 * loaded in the layout manager (layout/preset/<name>) and saved as it is, must be accepted, or
 * the theme's own layouts could not be saved.
 *
 * Presets the administration rejects are listed in fixtures/layout-presets-rejected-on-save.txt,
 * one line per invalid item (theme data issues: fix the preset and remove the line; the list may
 * only shrink).
 *
 * Group theme-particles: one PHP process per theme (the data set names start with "<theme>/").
 *
 * @group theme-particles
 */
final class ThemeLayoutPresetSaveTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    /**
     * @return iterable<string, array{string}>
     */
    public static function themesWithPresets(): iterable
    {
        foreach (glob(GENESIS_ROOT . '/themes/*/common', GLOB_ONLYDIR) ?: [] as $folder) {
            if (glob("{$folder}/layouts/*.yaml")) {
                $theme = basename(dirname($folder));
                yield "{$theme}/layout presets saved" => [$theme];
            }
        }
    }

    /**
     * @dataProvider themesWithPresets
     */
    public function testEveryLayoutPresetOfTheThemeCanBeSaved(string $theme): void
    {
        $rejected = [];
        $saved = 0;
        foreach (glob(GENESIS_ROOT . "/themes/{$theme}/common/layouts/*.yaml") ?: [] as $file) {
            $preset = basename($file, '.yaml');

            // As the layout manager: load the preset, then save the layout it shows.
            $this->nextRequest('default', $theme);
            try {
                $json = $this->adminJson('POST', "configurations/default/layout/preset/{$preset}");
            } catch (\Throwable $e) {
                continue; // Broken presets are reported by the layout tests.
            }

            $this->nextRequest('default', $theme);
            try {
                $response = $this->adminRequest('POST', 'configurations/default/layout', ['layout' => $json['data'], 'preset' => $json['preset']], 'json');
                self::assertSame(200, $response->getStatusCode(), "{$theme}/{$preset}");
                $saved++;
            } catch (\RuntimeException $e) {
                self::assertSame(400, $e->getCode(), "{$theme}/{$preset}: " . get_class($e) . ': ' . $e->getMessage());
                // One line per invalid item.
                foreach (explode("\n", $e->getMessage()) as $message) {
                    $rejected[] = "{$theme}/{$preset}: {$message}";
                }
            }
        }

        $listed = [];
        foreach (file(__DIR__ . '/fixtures/layout-presets-rejected-on-save.txt', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if ($line !== '' && $line[0] !== '#' && str_starts_with($line, "{$theme}/")) {
                $listed[] = $line;
            }
        }

        self::assertSame($listed, $rejected, 'Layout presets the administration does not save (fixtures/layout-presets-rejected-on-save.txt; may only shrink).');
        self::assertGreaterThan(0, $saved + count($rejected), 'The presets of the theme are loaded.');
    }
}
