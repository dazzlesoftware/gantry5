<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use Genesis\Admin\Particles;
use Genesis\Admin\Styles;
use Genesis\Component\Config\BlueprintSchema;
use Genesis\Framework\ParticleStyles;
use Genesis\Tests\Integration\Support\AdminRequest;
use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\OutlineSite;
use Genesis\Tests\Integration\Support\RendersAdmin;
use Genesis\Tests\Integration\Support\UploadedArchiveImport;
use Symfony\Component\Yaml\Yaml;

/**
 * Particle Styles (docs/architecture/particle-styles.md): the shared sections of the engine
 * (engines/common/genesis-core/blueprints/styles/particle-*.yaml) and the default values of the
 * themes (themes/<theme>/common/blueprints/styles/particle-*.yaml, `extends@: parent@`), which
 * particles have them (Genesis\Framework\ParticleStyles), the Style Source field hidden where
 * there is nothing to inherit, the precedence of the values, and the outline export and import.
 * ParticleStylesThemeTest checks every theme.
 */
final class ParticleStylesTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;
    use OutlineSite;

    private const ENGINE = GENESIS_ROOT . '/engines/common/genesis-core';

    /**
     * @return array<string, array<string, mixed>> particle => engine section
     */
    private static function engineSections(): array
    {
        $sections = [];
        foreach (glob(self::ENGINE . '/blueprints/styles/particle-*.yaml') ?: [] as $file) {
            $sections[substr(basename($file, '.yaml'), \strlen('particle-'))] = Yaml::parseFile($file);
        }

        return $sections;
    }

    /**
     * A theme that ships its own particle may define that particle's Particle Styles section
     * itself: a complete section (not an extension), only for a particle of the theme that has a
     * Style Source field, sharing fields with it (same type), with hex or empty colour defaults.
     *
     * @param array<string, mixed> $data
     */
    private static function assertThemeParticleSection(string $file, string $particle, array $data): void
    {
        $name = substr($file, \strlen(GENESIS_ROOT) + 1);
        $themeDir = \dirname($file, 4);
        $blueprint = null;
        foreach (glob($themeDir . "/*/particles/{$particle}.yaml") ?: [] as $candidate) {
            $blueprint = Yaml::parseFile($candidate);
            break;
        }

        self::assertIsArray($blueprint, "{$name}: no engine section, so the theme must ship the particle {$particle}");
        $particleFields = (array) ($blueprint['form']['fields'] ?? []);
        self::assertTrue(isset($particleFields['stylesource']) || isset($particleFields['colorsource']), "{$name}: the theme particle has a Style Source field");
        self::assertArrayNotHasKey('extends@', $data, "{$name}: a theme particle section is complete");
        self::assertSame('particle', $data['type'] ?? null, $name);
        self::assertNotEmpty($data['name'] ?? null, $name);
        self::assertNotEmpty($data['form']['fields'] ?? [], $name);

        foreach ($data['form']['fields'] as $field => $definition) {
            self::assertArrayHasKey($field, $particleFields, "{$name}: {$field} is a field of the particle");
            self::assertSame($particleFields[$field]['type'] ?? null, $definition['type'] ?? null, "{$name}: {$field} has the particle's field type");
            self::assertSame((string) ($particleFields[$field]['default'] ?? ''), (string) ($definition['default'] ?? ''), "{$name}: {$field} default is the particle default");
            if (($definition['type'] ?? '') === 'input.colorpicker') {
                self::assertMatchesRegularExpression('/^(#[0-9a-f]{6})?$/', (string) ($definition['default'] ?? ''), "{$name}: {$field}");
            }
        }
    }

    public function testTheEngineSectionsMirrorTheFieldsAndDefaultsOfTheirParticle(): void
    {
        $sections = self::engineSections();
        self::assertCount(52, $sections, 'One section per core particle with a Style Source field.');

        $withSource = [];
        foreach (glob(self::ENGINE . '/particles/*.yaml') ?: [] as $file) {
            $fields = (array) (Yaml::parseFile($file)['form']['fields'] ?? []);
            if (array_intersect(ParticleStyles::SOURCE_FIELDS, array_keys($fields))) {
                $withSource[] = basename($file, '.yaml');
            }
        }
        self::assertEqualsCanonicalizing($withSource, array_keys($sections), 'Every particle with a Style Source field has a section, and only those.');

        foreach ($sections as $particle => $section) {
            self::assertSame('particle', $section['type'] ?? null, "particle-{$particle}: Styles page group");
            $particleFields = (array) Yaml::parseFile(self::ENGINE . "/particles/{$particle}.yaml")['form']['fields'];
            self::assertNotEmpty($section['form']['fields'], "particle-{$particle} has fields");
            foreach ($section['form']['fields'] as $name => $field) {
                self::assertArrayHasKey($name, $particleFields, "particle-{$particle}.{$name} is a field of the particle");
                self::assertNotContains($name, ParticleStyles::SOURCE_FIELDS);
                self::assertSame($particleFields[$name]['type'] ?? null, $field['type'] ?? null, "particle-{$particle}.{$name}: type");
                self::assertSame(
                    self::normalize($particleFields[$name]['default'] ?? null),
                    self::normalize($field['default'] ?? null),
                    "particle-{$particle}.{$name}: the engine default is the particle default (a theme without values renders as the particle alone)"
                );
            }
        }
    }

    public function testThemeFilesOnlySetDefaultsOfEngineFields(): void
    {
        $sections = self::engineSections();
        $files = glob(GENESIS_ROOT . '/themes/*/common/blueprints/styles/particle-*.yaml') ?: [];
        self::assertNotEmpty($files);

        foreach ($files as $file) {
            $name = substr($file, \strlen(GENESIS_ROOT) + 1);
            $particle = substr(basename($file, '.yaml'), \strlen('particle-'));
            $data = Yaml::parseFile($file);

            if (!isset($sections[$particle])) {
                // A section of the theme's own particle (no engine section to extend).
                self::assertThemeParticleSection($file, $particle, $data);
                continue;
            }

            self::assertArrayHasKey($particle, $sections, "{$name}: extends an engine section");
            self::assertSame('parent@', $data['extends@'] ?? null, "{$name}: extends the engine section (no copied definitions)");
            self::assertSame(['extends@', 'form'], array_keys($data), "{$name}: only default values");
            self::assertSame(['fields'], array_keys($data['form']), $name);
            foreach ($data['form']['fields'] as $field => $definition) {
                self::assertArrayHasKey($field, $sections[$particle]['form']['fields'], "{$name}: {$field} is defined in the engine");
                self::assertSame(['default'], array_keys($definition), "{$name}: {$field} only sets its default");
                if (($sections[$particle]['form']['fields'][$field]['type'] ?? '') === 'input.colorpicker') {
                    self::assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', (string) $definition['default'], "{$name}: {$field}");
                }
            }
        }
    }

    public function testTheGeneratedThemeValuesAreUpToDate(): void
    {
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(GENESIS_ROOT . '/bin/builder/generate-theme-particle-styles.php') . ' --check';
        exec($command . ' 2>&1', $output, $code);

        self::assertSame(0, $code, "Run php bin/builder/generate-theme-particle-styles.php:\n" . implode("\n", $output));
    }

    public function testATheme(): void
    {
        // The test theme: the engine sections, with a default value of the theme.
        $this->siteFile('theme/blueprints/styles/particle-button.yaml', Yaml::dump([
            'extends@' => 'parent@',
            'form' => ['fields' => ['background' => ['default' => '#123456']]],
        ], 10));
        $this->bootTheme();
        $config = $this->genesis['config'];

        self::assertSame('#123456', $config->get('styles.particle-button.background'), 'The theme value.');
        self::assertSame('#3366ff', $config->get('particles.button.background'), 'The particle default is unchanged.');
        self::assertSame('#0037dd', $config->get('styles.particle-button.hoverbackground'), 'The other defaults come from the engine section.');

        $styles = new Styles($this->genesis);
        self::assertSame('Button', $styles->get('particle-button')['name'], 'The theme file is read with the engine section it extends.');
        self::assertSame('particle', $styles->all()['particle-button']['type']);
        $form = $styles->getBlueprintForm('particle-button');
        self::assertSame('#123456', $form->get('form/fields/background/default'));
        self::assertSame('input.colorpicker', $form->get('form/fields/background/type'));
        self::assertArrayHasKey('particle-button', $styles->group()['particle']);
    }

    public function testParticlesWithoutParticleStylesHideTheStyleSourceField(): void
    {
        // A theme particle with a Style Source field and no Particle Styles section.
        $this->siteFile('theme/particles/fancy.yaml', Yaml::dump(['name' => 'Fancy', 'type' => 'particle', 'form' => ['fields' => [
            'stylesource' => ['type' => 'select.select', 'label' => 'Style Source', 'default' => 'inherit', 'options' => ['inherit' => 'Inherit', 'override' => 'Override']],
            'color' => ['type' => 'input.colorpicker', 'label' => 'Override Color', 'default' => '#000000'],
        ]]], 10));
        // A theme replacing a core particle with its own blueprint without a Style Source field.
        $this->siteFile('theme/particles/accordion.yaml', Yaml::dump(['name' => 'Accordion', 'type' => 'particle', 'form' => ['fields' => [
            'titlecolor' => ['type' => 'input.colorpicker', 'label' => 'Title', 'default' => '#000000'],
        ]]], 10));
        $this->nextRequest();

        $particleStyles = ParticleStyles::forConfig($this->genesis['config']);
        self::assertFalse($particleStyles->has('fancy'));
        self::assertFalse($particleStyles->has('accordion'), 'Replaced by a particle without a Style Source field.');
        self::assertTrue($particleStyles->has('button'), 'Core particle with the engine section.');
        self::assertFalse($particleStyles->has('missing'));
        self::assertFalse($particleStyles->has('date'), 'Particles without a Style Source field.');

        $particles = new Particles($this->genesis);
        self::assertTrue($particles->getBlueprintForm('fancy')->get('form/fields/stylesource/skip'), 'Hidden: nothing to inherit.');
        self::assertNull($particles->getBlueprintForm('button')->get('form/fields/stylesource/skip'), 'Shown: the particle has Particle Styles.');
        self::assertSame('Color', $particles->getBlueprintForm('fancy')->get('form/fields/color/label'), 'Nothing to override: no "Override" in the labels.');
        self::assertSame('Override Font', $particles->getBlueprintForm('button')->get('form/fields/font/label'), 'Shown: the labels say what the field overrides.');

        // The forms of the administration.
        $this->nextRequest();
        $fancy =$this->adminRequest('GET', 'configurations/default/settings/particles/fancy')->getContent();
        self::assertStringNotContainsString('particle[stylesource]', $fancy, 'The Particle Defaults do not show the field.');
        self::assertStringContainsString('particle[color]', $fancy);
        $this->nextRequest();
        $button = $this->adminRequest('GET', 'configurations/default/settings/particles/button')->getContent();
        self::assertStringContainsString('particle[stylesource]', $button);

        $this->nextRequest();
        $groups = (new Styles($this->genesis))->group();
        self::assertArrayHasKey('particle-button', $groups['particle']);
        self::assertArrayNotHasKey('particle-accordion', $groups['particle'], 'The Styles page does not show a section that changes nothing.');

        // A stored Style Source stays valid when the field is hidden; the theme particle renders.
        $this->nextRequest();
        $out = $this->renderParticle('fancy', ['stylesource' => 'inherit', 'color' => '#ff0000']);
        self::assertSame(['stylesource' => 'inherit', 'color' => '#ff0000'], array_intersect_key($out, ['stylesource' => 1, 'color' => 1]));

        // With a section, the field is shown and the section is listed.
        $this->siteFile('theme/blueprints/styles/particle-fancy.yaml', Yaml::dump(['name' => 'Fancy', 'type' => 'particle', 'form' => ['fields' => [
            'color' => ['type' => 'input.colorpicker', 'label' => 'Color', 'default' => '#00ff00'],
        ]]], 10));
        $this->nextRequest();
        self::assertTrue(ParticleStyles::forConfig($this->genesis['config'])->has('fancy'));
        self::assertNull((new Particles($this->genesis))->getBlueprintForm('fancy')->get('form/fields/stylesource/skip'));
        self::assertSame('Override Color', (new Particles($this->genesis))->getBlueprintForm('fancy')->get('form/fields/color/label'));
        self::assertArrayHasKey('particle-fancy', (new Styles($this->genesis))->group()['particle']);
    }

    public function testPrecedence(): void
    {
        $this->siteFile('theme/config/default/styles.yaml', Yaml::dump(['particle-button' => ['background' => '#ff0000', 'fontsize' => 20]]));
        $this->bootTheme();

        // Not set on the particle: the Particle Styles replace the defaults, values set on the particle stay.
        $values = $this->renderParticle('button', []);
        self::assertSame('#ff0000', $values['background']);
        self::assertSame(20, $values['fontsize']);
        self::assertSame('#0037dd', $values['hoverbackground'], 'The Particle Styles defaults (engine section).');

        $values = $this->renderParticle('button', ['background' => '#00ff00']);
        self::assertSame('#00ff00', $values['background'], 'Set on the particle (also particles saved before the Style Source field).');
        self::assertSame(20, $values['fontsize']);

        // Chosen on the particle.
        $values = $this->renderParticle('button', ['stylesource' => 'inherit', 'background' => '#00ff00']);
        self::assertSame('#ff0000', $values['background'], 'Inherit from Particle Styles: the outline wins.');
        $values = $this->renderParticle('button', ['stylesource' => 'override', 'background' => '#00ff00']);
        self::assertSame('#00ff00', $values['background'], 'Override in This Particle.');
        self::assertSame(16, $values['fontsize'], 'Override: the particle defaults, not the Particle Styles.');

        // Older Advanced Progress Bar setting.
        $this->siteFile('theme/config/default/styles.yaml', Yaml::dump(['particle-advancedprogressbar' => ['customcolor' => '#ff0000']]));
        $this->nextRequest();
        self::assertSame('#ff0000', $this->renderParticle('advancedprogressbar', [])['customcolor']);
        self::assertSame('#00ff00', $this->renderParticle('advancedprogressbar', ['colorsource' => 'override', 'customcolor' => '#00ff00'])['customcolor']);
        self::assertSame('#ff0000', $this->renderParticle('advancedprogressbar', ['colorsource' => 'inherit', 'customcolor' => '#00ff00'])['customcolor']);
    }

    public function testParticleDefaultsOfTheOutline(): void
    {
        $this->siteFile('theme/config/default/styles.yaml', Yaml::dump(['particle-button' => ['background' => '#ff0000', 'color' => '#eeeeee']]));
        // Particle Defaults: a changed value, a value equal to the blueprint default ('400' is 400).
        $this->siteFile('theme/config/default/particles/button.yaml', Yaml::dump(['background' => '#00ff00', 'color' => '#ffffff', 'weight' => 400]));
        $this->bootTheme();

        $values = $this->renderParticle('button', []);
        self::assertSame('#00ff00', $values['background'], 'Changed in the Particle Defaults: kept.');
        self::assertSame('#eeeeee', $values['color'], 'Particle Defaults equal to the blueprint default do not hide the Particle Styles.');

        self::assertSame('#ff0000', $this->renderParticle('button', ['stylesource' => 'inherit'])['background'], 'Inherit chosen on the particle.');

        // "Override" in the Particle Defaults: no Particle Styles for the outline's buttons.
        $this->siteFile('theme/config/default/particles/button.yaml', Yaml::dump(['stylesource' => 'override']));
        $this->nextRequest();
        self::assertSame('#3366ff', $this->renderParticle('button', [])['background']);
        self::assertSame('#ff0000', $this->renderParticle('button', ['stylesource' => 'inherit'])['background'], 'The particle can still inherit.');
    }

    public function testRenderedButton(): void
    {
        $this->siteFile('theme/config/default/styles.yaml', Yaml::dump(['particle-button' => ['style' => 'custom', 'background' => '#ff0000']]));
        $this->bootTheme();

        $html = html_entity_decode($this->genesis['theme']->getContent(['type' => 'particle', 'subtype' => 'button', 'id' => 'b', 'attributes' => ['text' => 'Go']])->toString());
        self::assertStringContainsString('--gbtn-bg:#ff0000;', $html, 'The Particle Styles reach the template.');
        self::assertStringContainsString('g-button-custom', $html);

        $html = html_entity_decode($this->genesis['theme']->getContent(['type' => 'particle', 'subtype' => 'button', 'id' => 'b', 'attributes' => ['text' => 'Go', 'stylesource' => 'override']])->toString());
        self::assertStringNotContainsString('#ff0000', $html);
        self::assertStringContainsString('btn-primary', $html, 'Override: the particle defaults (Bootstrap primary button).');
    }

    public function testExportAndImportKeepTheParticleStyles(): void
    {
        $this->outlineSite();
        $styles = [
            'base' => ['background' => '#ffffff'],
            'particle-button' => ['background' => '#112233', 'fontsize' => 18],
            'particle-heading' => ['color' => '#445566'],
        ];
        $this->siteFile('theme/config/default/styles.yaml', Yaml::dump($styles, 10));
        $this->siteFile('theme/config/blog/styles.yaml', Yaml::dump(['particle-button' => ['background' => '#778899']], 10));
        $this->nextRequest();
        $this->positionsStream();

        $archive = $this->exportArchive();
        $entries = self::zipEntries($archive);
        self::assertSame($styles, Yaml::parse($entries['outlines/default/styles.yaml']), 'Exported.');
        self::assertSame(['particle-button' => ['background' => '#778899']], Yaml::parse($entries['outlines/blog/styles.yaml']));

        // Changed after the export: the import restores the exported values.
        $this->siteFile('theme/config/default/styles.yaml', Yaml::dump(['particle-button' => ['background' => '#000000']], 10));
        $this->removeSitePath('theme/config/blog');
        $this->nextRequest();
        $this->positionsStream();
        $this->import($archive);

        self::assertSame($styles, Yaml::parseFile($this->site . '/theme/config/default/styles.yaml'));
        self::assertSame(['particle-button' => ['background' => '#778899']], Yaml::parseFile($this->site . '/theme/config/blog/styles.yaml'));

        // And they are used.
        $this->nextRequest();
        self::assertSame('#112233', $this->renderParticle('button', [])['background']);
        self::assertSame(18, $this->renderParticle('button', [])['fontsize']);
        $this->nextRequest('blog');
        self::assertSame('#778899', $this->renderParticle('button', [])['background'], 'The outline value.');
        self::assertSame(18, $this->renderParticle('button', [])['fontsize'], 'Inherited from the default outline.');
    }

    public function testSavingTheStylesPageStoresTheParticleStyles(): void
    {
        // Saving compiles the CSS of the theme (the Particle Styles are SCSS variables too).
        $this->siteFile('themes/test/genesis/theme.yaml', Yaml::dump(['details' => ['name' => 'Test', 'title' => 'Test Theme', 'version' => '1.0.0'], 'configuration' => ['css' => [
            'compiler' => '\Genesis\Component\Stylesheet\ScssCompiler', 'target' => 'genesis-media://css-compiled', 'paths' => ['genesis-theme://scss'], 'files' => ['test'],
        ]]], 10));
        $this->siteFile('theme/scss/test.scss', ".button { background: \$particle-button-background; }\n");
        $this->nextRequest();

        $this->adminRequest('POST', 'configurations/default/styles', ['styles' => ['particle-button' => ['background' => '#abcdef', 'style' => 'custom']]], 'json');
        $saved = Yaml::parseFile($this->site . '/theme/config/default/styles.yaml');
        self::assertSame('#abcdef', $saved['particle-button']['background']);

        $this->nextRequest();
        self::assertSame('#abcdef', $this->genesis['config']->get('styles.particle-button.background'), 'Loaded again.');
        self::assertSame('#abcdef', $this->renderParticle('button', [])['background']);

        // Invalid values are refused like any other style.
        $this->nextRequest();
        $this->assertAdminError(400, 'POST', 'configurations/default/styles', ['styles' => ['particle-button' => ['style' => 'nope']]], 'json');
    }

    public function testFieldNamesOfTheCompiledBlueprints(): void
    {
        $this->bootTheme();
        $schema = $this->genesis['config']->blueprint();
        self::assertInstanceOf(BlueprintSchema::class, $schema);

        self::assertContains('stylesource', $schema->getFieldNames('particles.button'));
        self::assertContains('background', $schema->getFieldNames('styles.particle-button'));
        self::assertNotContains('stylesource', $schema->getFieldNames('styles.particle-button'));
        self::assertSame([], $schema->getFieldNames('styles.particle-missing'));
        self::assertSame([], $schema->getFieldNames('particles.button.background'), 'A field has no fields below it.');
    }

    /**
     * The settings a particle is rendered with (ParticleStyles::apply() through the particle
     * template's Twig function).
     *
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    private function renderParticle(string $particle, array $attributes): array
    {
        $config = $this->genesis['config'];
        $joined = $config->getJoined("particles.{$particle}", $attributes);
        $template = $this->genesis['theme']->compile('{{ particle_styles(subtype, particle, attributes)|json_encode|raw }}', [
            'subtype' => $particle, 'particle' => $joined, 'attributes' => $attributes,
        ]);

        return json_decode($template, true, 512, JSON_THROW_ON_ERROR);
    }

    private function import(string $archive): void
    {
        $_FILES = ['file' => ['name' => 'export.zip', 'tmp_name' => $archive, 'error' => UPLOAD_ERR_OK]];
        try {
            unset($this->genesis['request']);
            $this->genesis['request'] = new AdminRequest('POST');
            $html = (string) (new UploadedArchiveImport($this->genesis))->execute('POST', [], ['ajax' => false, 'location' => 'import', 'format' => 'html']);
        } finally {
            $_FILES = [];
        }
        self::assertStringContainsString('alert-success', $html);
    }

    private static function normalize(mixed $value): mixed
    {
        return is_scalar($value) ? (string) $value : $value;
    }
}
