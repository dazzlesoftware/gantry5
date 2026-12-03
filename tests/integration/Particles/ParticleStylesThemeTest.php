<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use Genesis\Admin\Particles;
use Genesis\Admin\Styles;
use Genesis\Framework\ParticleStyles;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The Particle Styles of every theme (docs/architecture/particle-styles.md): every particle with
 * a Style Source field has a Particle Styles section in the theme, shown on the Styles page, or
 * its Style Source field is hidden; the theme's default values reach the configuration and the
 * rendered particles. ParticleStylesTest covers the mechanism.
 *
 * Group theme-particles: one PHP process per theme (the data set names start with "<theme>/").
 *
 * @group theme-particles
 */
final class ParticleStylesThemeTest extends IntegrationTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function themes(): iterable
    {
        foreach (glob(GENESIS_ROOT . '/themes/*/common/blueprints/styles', GLOB_ONLYDIR) ?: [] as $folder) {
            $theme = basename(dirname($folder, 3));
            yield "{$theme}/particle styles" => [$theme];
        }
    }

    /**
     * @dataProvider themes
     */
    public function testEveryStyleSourceHasParticleStylesOrIsHidden(string $theme): void
    {
        $this->bootTheme('default', $theme);
        $particleStyles = ParticleStyles::forConfig($this->genesis['config']);
        $particles = new Particles($this->genesis);
        $shown = array_keys((new Styles($this->genesis))->group()['particle'] ?? []);

        $withStyles = [];
        foreach (array_keys($particles->all()) as $name) {
            $name = (string) $name;
            $form = $particles->getBlueprintForm($name);
            $sources = array_intersect(ParticleStyles::SOURCE_FIELDS, array_keys($form->fields()));
            if (!$sources) {
                self::assertNotContains("particle-{$name}", $shown, "{$theme}: {$name} has no Style Source field, its section is not shown.");
                continue;
            }

            $has = $particleStyles->has($name);
            foreach ($sources as $field) {
                self::assertSame(!$has, (bool) $form->get("form/fields/{$field}/skip"), "{$theme}: {$name}.{$field} is hidden exactly when there are no Particle Styles.");
            }
            self::assertSame($has, in_array("particle-{$name}", $shown, true), "{$theme}: the Styles page shows particle-{$name} exactly when it applies.");
            if ($has) {
                $withStyles[] = $name;
            }
        }

        // Every core particle with a Style Source field has Particle Styles, unless the theme
        // replaced it with a particle of its own without the field.
        foreach (glob(GENESIS_ROOT . '/engines/common/genesis-core/blueprints/styles/particle-*.yaml') ?: [] as $file) {
            $name = substr(basename($file, '.yaml'), \strlen('particle-'));
            $own = GENESIS_ROOT . "/themes/{$theme}/common/particles/{$name}.yaml";
            $replaced = is_file($own) && !array_intersect(ParticleStyles::SOURCE_FIELDS, array_keys((array) (Yaml::parseFile($own)['form']['fields'] ?? [])));
            self::assertSame(!$replaced, in_array($name, $withStyles, true), "{$theme}: Particle Styles of {$name}");
        }
    }

    /**
     * @dataProvider themes
     */
    public function testTheThemeValuesAreUsed(string $theme): void
    {
        $this->bootTheme('default', $theme);
        $config = $this->genesis['config'];

        $files = glob(GENESIS_ROOT . "/themes/{$theme}/common/blueprints/styles/particle-*.yaml") ?: [];
        self::assertNotEmpty($files, "{$theme} has Particle Styles values.");
        foreach ($files as $file) {
            $section = basename($file, '.yaml');
            foreach (Yaml::parseFile($file)['form']['fields'] as $field => $definition) {
                self::assertSame($definition['default'], $config->get("styles.{$section}.{$field}"), "{$theme}: styles.{$section}.{$field}");
            }
        }

        // A button that sets nothing takes the theme's colours; one that sets its colour keeps it.
        $background = $config->get('styles.particle-button.background');
        $render = function (array $attributes): string {
            $html = $this->genesis['theme']->getContent(['type' => 'particle', 'subtype' => 'button', 'id' => 'b', 'attributes' => $attributes + ['style' => 'custom', 'text' => 'Go']])->toString();

            return html_entity_decode($html);
        };
        self::assertStringContainsString("--gbtn-bg:{$background};", $render([]), "{$theme}: inherited");
        self::assertStringContainsString('--gbtn-bg:#010203;', $render(['background' => '#010203']), "{$theme}: set on the particle");
        self::assertStringContainsString('--gbtn-bg:#3366ff;', $render(['stylesource' => 'override']), "{$theme}: override, the particle default");
    }
}
