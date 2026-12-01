<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Config;

use Genesis\Component\Config\CompiledConfig;
use Genesis\Component\Config\ConfigFileFinder;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Outline ids are numeric on Joomla ("46"); PHP turns them into integer array
 * keys. Once outline 46 had saved assignments every page failed with
 * "CompiledConfig::loadFile(): Argument #1 ($name) must be of type string, int given".
 */
final class CompiledConfigTest extends IntegrationTestCase
{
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
}
