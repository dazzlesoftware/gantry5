<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Config;

use Genesis\Component\Config\BlueprintSchema;
use Genesis\Component\Config\CompiledConfig;
use Genesis\Component\Config\Config;
use Genesis\Component\Config\ConfigFileFinder;
use Genesis\Framework\Services\ConfigServiceProvider;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Compiled configuration (CompiledConfig / CompiledBase): the PHP cache of the YAML files
 * (reused, compiled again when outdated or invalid, disabled by the global setting),
 * blueprint defaults, and the configuration services (ConfigServiceProvider).
 */
final class CompiledConfigTest extends IntegrationTestCase
{
    /**
     * Outline ids are numeric on Joomla ("46"); PHP turns them into integer array
     * keys. Once outline 46 had saved assignments every page failed with
     * "CompiledConfig::loadFile(): Argument #1 ($name) must be of type string, int given".
     */
    public function testAssignmentsOfNumericOutlinesCompile(): void
    {
        $this->siteFile('theme/config/46/assignments.yaml', "menu:\n  mainmenu:\n    101: true\n");
        $this->siteFile('theme/config/blog/assignments.yaml', "page:\n  - home\n");

        $files = (new ConfigFileFinder())->locateFileInFolder('assignments', [$this->site . '/theme/config']);
        self::assertContains(46, array_keys($files), 'PHP stores the outline id as an integer key.');

        $config = (new CompiledConfig($this->site . '/cache', [$files], ''))->load()->toArray();

        self::assertSame(['mainmenu' => [101 => true]], $config['46']['menu'] ?? null);
        self::assertSame(['home'], $config['blog']['page'] ?? null);
    }

    public function testCompiledConfigIsReusedFromCache(): void
    {
        $this->siteFile('theme/config/46/assignments.yaml', "menu: {  }\n");
        $files = (new ConfigFileFinder())->locateFileInFolder('assignments', [$this->site . '/theme/config']);

        (new CompiledConfig($this->site . '/cache', [$files], ''))->load();
        self::assertNotEmpty(glob($this->site . '/cache/*.php'), 'The compiled configuration is cached.');

        $cached = (new CompiledConfig($this->site . '/cache', [$files], ''))->load()->toArray();
        self::assertSame([], $cached['46']['menu'] ?? null);
    }

    /**
     * A cache file that is not a compiled configuration of this class, or was compiled from
     * other files (checksum), is compiled again; the configuration is loaded once per object.
     */
    public function testOutdatedOrInvalidCacheIsCompiledAgain(): void
    {
        $file = $this->siteFile('theme/config/default/page.yaml', "doctype: html\n");
        $files = (new ConfigFileFinder())->locateFiles([$this->site . '/theme/config/default']);
        $cache = $this->site . '/cache/compiled.php';

        foreach (['<?php return "invalid";', '<?php return ["@class" => "Other", "checksum" => "x", "data" => []];'] as $invalid) {
            file_put_contents($cache, $invalid);
            $compiled = (new CompiledConfig($this->site . '/cache', $files, GENESIS_ROOT))->name('compiled');
            $config = $compiled->load();
            self::assertSame('html', $config->get('page.doctype'));
            self::assertSame($config, $compiled->load(), 'Loaded once.');
            self::assertSame(CompiledConfig::class, (include $cache)['@class'], 'The cache was written again.');
        }

        // Another version of the file: another checksum.
        file_put_contents($file, "doctype: xhtml\n");
        touch($file, time() + 10);
        clearstatcache();
        $files = (new ConfigFileFinder())->locateFiles([$this->site . '/theme/config/default']);
        self::assertSame('xhtml', (new CompiledConfig($this->site . '/cache', $files, GENESIS_ROOT))->name('compiled')->load()->get('page.doctype'));
    }

    /**
     * Without compiled YAML (global setting) nothing is cached.
     */
    public function testNothingIsCachedWhenCompilingIsDisabled(): void
    {
        $this->genesis->offsetUnset('global');
        $this->genesis['global'] = new Config(['compile_yaml' => false]);
        $this->siteFile('theme/config/default/page.yaml', "doctype: html\n");
        $files = (new ConfigFileFinder())->locateFiles([$this->site . '/theme/config/default']);

        $compiled = new CompiledConfig($this->site . '/cache', $files, GENESIS_ROOT . '/');
        self::assertSame('html', $compiled->load()->get('page.doctype'));
        self::assertSame([], glob($this->site . '/cache/*.php'));
    }

    /**
     * With defaults: the blueprint defaults are the base of the configuration.
     */
    public function testDefaultsFromTheBlueprints(): void
    {
        $this->siteFile('theme/config/default/page.yaml', "doctype: html\n");
        $files = (new ConfigFileFinder())->locateFiles([$this->site . '/theme/config/default']);
        $schema = new BlueprintSchema();
        $schema->embed('page', ['form' => ['fields' => ['lang' => ['type' => 'input.text', 'default' => 'en'], 'doctype' => ['type' => 'input.text', 'default' => 'xhtml']]]]);

        $compiled = (new CompiledConfig($this->site . '/cache', $files, GENESIS_ROOT))->setBlueprints(static fn (): BlueprintSchema => $schema);
        self::assertSame(['lang' => 'en', 'doctype' => 'html'], $compiled->load(true)->get('page'));

        $this->expectException(\BadMethodCallException::class);
        $this->expectExceptionMessage('Cache folder not defined.');
        new CompiledConfig('', $files);
    }

    /**
     * The configuration services: the current outline must be set first; other outlines are
     * combined with the default one; page atoms get their inheritance.
     */
    public function testConfigurationService(): void
    {
        $this->siteFile('theme/config/default/page/head.yaml', "atoms:\n  - { id: a1, type: frameworks, title: Frameworks, attributes: { enabled: 1 } }\n");
        $this->siteFile('theme/config/default/page/body.yaml', "attribs:\n  class: default-class\n");
        $this->siteFile('theme/config/home/page/body.yaml', "attribs:\n  id: home\n");
        $this->bootTheme();

        $home = ConfigServiceProvider::load($this->genesis, 'home');
        self::assertSame('home', $home->get('page.body.attribs.id'));
        self::assertSame('default-class', $home->get('page.body.attribs.class'), 'Combined with the default outline.');
        self::assertSame('a1', $home->get('page.head.atoms.0.id'));
        self::assertSame('fa7css', $home->get('page.fontawesome.default_version'));

        $alone = ConfigServiceProvider::load($this->genesis, 'home', false, false);
        self::assertNull($alone->get('page.body.attribs.class'), 'Not combined.');

        unset($this->genesis['configuration']);
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Please set current configuration');
        $this->genesis['config'];
    }
}
