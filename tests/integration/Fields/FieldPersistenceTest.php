<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Fields;

use Genesis\Admin\Controller\Html\Configurations\Settings;
use Genesis\Tests\Integration\Fields\Support\FormSubmission;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;
use Symfony\Component\Yaml\Yaml;

/**
 * Saving particle settings end to end, on a real particle (Copyright): the settings
 * form is rendered from the particle blueprint, edited, posted, saved by the Settings
 * controller (Settings::saveItem(), as Settings::save() does) into the outline
 * configuration, loaded again into the form, and used by the frontend.
 */
final class FieldPersistenceTest extends IntegrationTestCase
{
    use RendersAdmin;

    public function testSettingsAreSavedLoadedAndRenderedOnTheFrontend(): void
    {
        $this->bootTheme();
        $form = $this->settingsForm('copyright');

        // The administrator edits the form.
        $pairs = $form->pairs();
        self::assertArrayHasKey('particles[copyright][owner]', $pairs, 'The form has the owner field.');
        $pairs['particles[copyright][owner]'] = 'ACME & Sons';
        $pairs['particles[copyright][link]'] = 'https://example.com/about?a=1&b=2';
        $pairs['particles[copyright][target]'] = '_parent';
        $pairs['particles[copyright][date][start]'] = '2001';
        $pairs['particles[copyright][date][end]'] = '2026';
        $pairs['particles[copyright][css][class]'] = 'my-copyright';
        $posted = $this->post($pairs);

        $this->save('default', $posted['particles']);

        // Saved: one YAML file per particle, with the posted values.
        $saved = Yaml::parseFile($this->site . '/theme/config/default/particles/copyright.yaml');
        self::assertSame('ACME & Sons', $saved['owner']);
        self::assertSame('https://example.com/about?a=1&b=2', $saved['link']);
        self::assertSame('_parent', $saved['target']);
        self::assertSame(['start' => '2001', 'end' => '2026'], $saved['date']);
        self::assertSame('1', (string) $saved['enabled']);

        // Loaded: a new request shows the saved values in the form.
        $this->genesis = \Genesis\Framework\Genesis::restart();
        $this->setUpRequest();
        $this->bootTheme();
        $reloaded = $this->settingsForm('copyright')->pairs();
        self::assertSame('ACME & Sons', $reloaded['particles[copyright][owner]']);
        self::assertSame('_parent', $reloaded['particles[copyright][target]']);
        self::assertSame('2001', $reloaded['particles[copyright][date][start]']);

        // Frontend: the particle uses the saved settings.
        $html = $this->renderParticle('copyright');
        $link = $this->xpath($html)->query("//div[contains(@class, 'g-copyright')]//a")->item(0);
        self::assertInstanceOf(\DOMElement::class, $link, 'Owner link');
        self::assertSame('https://example.com/about?a=1&b=2', $link->getAttribute('href'));
        self::assertSame('_parent', $link->getAttribute('target'));
        self::assertFalse($link->hasAttribute('rel'), 'rel="noopener" is only for new windows.');
        self::assertStringContainsString('2001 - ', $html);
        self::assertStringContainsString('2026', $html);
        self::assertStringContainsString('my-copyright', $html);
    }

    /**
     * An outline saves only the fields it overrides and inherits the others from the
     * base outline ("default").
     */
    public function testOutlinesInheritSettingsTheyDoNotOverride(): void
    {
        $this->siteFile('theme/config/default/particles/copyright.yaml', Yaml::dump(['owner' => 'Base Owner', 'link' => 'https://example.com/base', 'target' => '_blank']));
        $this->siteFile('theme/config/46/index.yaml', "name: '46'\n");
        $this->bootTheme('46');

        // As Settings::display() for an outline: the outline's own values, the inherited
        // values as defaults, an override toggle per field; only the owner is overridden.
        $fields = $this->blueprint('copyright');
        $own = \Genesis\Framework\Services\ConfigServiceProvider::load($this->genesis, '46', false, false);
        $html = $this->renderFields($fields, $own->toArray(), ['particles' => ['copyright' => $this->genesis['defaults']->get('particles.copyright')]], ['overrideable' => true], 'particles.copyright.');
        $form = new FormSubmission($html);
        $pairs = $form->pairs();
        self::assertArrayNotHasKey('particles[copyright][owner]', $pairs, 'Not overridden yet: inherited values are not posted.');

        $overridden = str_replace(
            'id="of-particles.copyright.owner"',
            'id="of-particles.copyright.owner" checked="checked"',
            str_replace('value="Base Owner"', 'value="Outline Owner"', $html)
        );
        $posted = (new FormSubmission($overridden))->posted();
        self::assertSame(['owner' => 'Outline Owner'], $posted['particles']['copyright'] ?? null, 'Only the overridden field is posted.');

        $this->save('46', $posted['particles']);
        self::assertSame(['owner' => 'Outline Owner'], Yaml::parseFile($this->site . '/theme/config/46/particles/copyright.yaml'));

        $this->genesis = \Genesis\Framework\Genesis::restart();
        $this->setUpRequest();
        $this->bootTheme('46');
        $html = $this->renderParticle('copyright');
        self::assertStringContainsString('Outline Owner', $html, 'The outline value is used.');
        self::assertStringContainsString('https://example.com/base', $html, 'The base outline value is inherited.');

        $this->genesis = \Genesis\Framework\Genesis::restart();
        $this->setUpRequest();
        $this->bootTheme('default');
        self::assertStringContainsString('Base Owner', $this->renderParticle('copyright'), 'The base outline is unchanged.');
    }

    /**
     * Saving an empty form (all fields of a particle reset) removes the particle's file:
     * the defaults apply again.
     */
    public function testSavingNothingRemovesTheParticleSettings(): void
    {
        $file = $this->siteFile('theme/config/default/particles/copyright.yaml', "owner: Someone\n");
        $this->bootTheme();

        $this->save('default', ['copyright' => null]);

        self::assertFileDoesNotExist($file);
    }

    // ---------------------------------------------------------------------------------

    private function setUpRequest(): void
    {
        // Genesis::restart() drops the services the test case set up.
        $global = new \Genesis\Component\Config\Config(['debug' => true, 'production' => false, 'use_media_folder' => false, 'asset_timestamps' => false, 'compile_yaml' => true, 'compile_twig' => true, 'offline_message' => '']);
        $this->genesis['global'] = static fn () => $global;
        $this->genesis['streams']->register();
    }

    private function blueprint(string $particle): array
    {
        if (!isset($this->genesis['admin.theme'])) {
            // The administration theme registers the admin services (particles, ...).
            $this->adminTheme();
        }

        return $this->genesis['particles']->get($particle)['form']['fields'];
    }

    private function settingsForm(string $particle): FormSubmission
    {
        // As Settings::display() for the base outline: its configuration, no override toggles.
        $fields = $this->blueprint($particle);
        $html = $this->renderFields($fields, $this->genesis['config']->toArray(), [], [], "particles.{$particle}.");

        return new FormSubmission($html);
    }

    /**
     * @param array<string, string> $pairs
     */
    private function post(array $pairs): array
    {
        parse_str(http_build_query($pairs), $data);

        return (new \Genesis\Component\Request\Input($data))->getArray();
    }

    /**
     * Settings::save() for the given outline, without rendering the page afterwards.
     */
    private function save(string $outline, array $particles): void
    {
        self::assertSame($outline, $this->genesis['configuration'], 'Saving into the current outline.');
        $settings = new Settings($this->genesis);
        $saveDir = $this->genesis['locator']->findResource("genesis-config://{$outline}/particles", true, true);
        $saveItem = new \ReflectionMethod(Settings::class, 'saveItem');
        foreach ($particles as $name => $values) {
            $saveItem->invoke($settings, $name, $values, $saveDir);
        }
        @rmdir($saveDir);
    }

    private function renderParticle(string $particle): string
    {
        return $this->genesis['theme']->getContent(['type' => 'particle', 'subtype' => $particle, 'id' => "{$particle}-1", 'attributes' => []])->toString();
    }

    private function xpath(string $html): \DOMXPath
    {
        return (new FormSubmission($html))->xpath();
    }
}
