<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller;

use Genesis\Framework\Importer;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\OutlineSite;
use Symfony\Component\Yaml\Yaml;

/**
 * The Grav outline import (src/platforms/grav/.../Framework/Importer.php): like the shared
 * Importer, with the positions of Grav archives (genesis-positions://, user://data/genesis/positions
 * on Grav). The Grav class replaces the shared Importer (same class name): each test runs in its
 * own PHP process, which loads the Grav class first. It needs no Grav class.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class GravImportTest extends IntegrationTestCase
{
    use OutlineSite;

    protected function setUp(): void
    {
        require_once GENESIS_ROOT . '/src/platforms/grav/classes/Genesis/Framework/Importer.php';
        self::assertStringContainsString('platforms/grav', str_replace('\\', '/', (string) (new \ReflectionClass(Importer::class))->getFileName()));

        parent::setUp();
        $this->bootTheme();
        $this->positionsStream();
    }

    public function testGravArchivesReplaceTheOutlinesMenusAndPositions(): void
    {
        $this->siteFile('theme/config/old/index.yaml', "name: old\n");
        $this->siteFile('positions/old.yaml', "title: Old\n");
        $folder = $this->extracted('grav');

        $result = (new Importer($folder))->all();

        self::assertSame(['platform' => 'grav', 'outlines' => ['default', 'blog'], 'menus' => ['mainmenu'], 'files' => 1], $result);
        self::assertDirectoryDoesNotExist($this->site . '/theme/config/old');
        self::assertSame(['page' => [['blog' => true]]], Yaml::parseFile($this->site . '/theme/config/blog/assignments.yaml'));
        self::assertSame(['settings' => ['title' => 'Main']], Yaml::parseFile($this->site . '/theme/config/menu/mainmenu.yaml'));
        self::assertSame(['title' => 'Header', 'ordering' => ['logo']], Yaml::parseFile($this->site . '/positions/header.yaml'));
        self::assertSame(['title' => 'Logo', 'type' => 'particle'], Yaml::parseFile($this->site . '/positions/header/logo.yaml'));
        self::assertFileDoesNotExist($this->site . '/positions/old.yaml');
        self::assertStringEqualsFile($this->site . '/media/images/logo.png', static::png());
    }

    public function testArchivesOfOtherPlatformsKeepTheMenusAndPositions(): void
    {
        $this->siteFile('positions/old.yaml', "title: Old\n");

        $result = (new Importer($this->extracted('joomla')))->all();

        self::assertSame(['default', 'blog'], $result['outlines']);
        self::assertFileDoesNotExist($this->site . '/theme/config/blog/assignments.yaml');
        self::assertDirectoryDoesNotExist($this->site . '/theme/config/menu');
        self::assertFileExists($this->site . '/positions/old.yaml');
        self::assertDirectoryDoesNotExist($this->site . '/positions/header');
    }

    public function testTheLegacyOutlineImportSkipsFilesOtherThanYaml(): void
    {
        $folder = $this->extracted('joomla', ['outlines/blog/evil.php' => '<?php']);

        (new Importer($folder))->outlines();

        self::assertFileExists($this->site . '/theme/config/blog/index.yaml');
        self::assertFileDoesNotExist($this->site . '/theme/config/blog/evil.php');
        self::assertFileDoesNotExist($this->site . '/theme/config/blog/assignments.yaml');
    }

    /**
     * An extracted archive of the given platform.
     *
     * @param array<string, string> $extra
     */
    private function extracted(string $platform, array $extra = []): string
    {
        $entries = $extra + [
            'export.yaml' => Yaml::dump(['genesis' => ['version' => '1', 'format' => 1], 'platform' => ['name' => $platform]]),
            'outlines/default/styles.yaml' => "base: {}\n",
            'outlines/blog/index.yaml' => "name: blog\n",
            'outlines/blog/assignments.yaml' => Yaml::dump(['page' => [['blog' => true]]]),
            'menus/mainmenu.yaml' => Yaml::dump(['config' => ['settings' => ['title' => 'Main']]]),
            'positions/header.yaml' => Yaml::dump(['title' => 'Header', 'ordering' => ['logo']]),
            'positions/header/logo.yaml' => Yaml::dump(['title' => 'Logo', 'type' => 'particle']),
            'files/genesis-media/images/logo.png' => static::png(),
        ];
        $folder = $this->site . '/cache/import';
        foreach ($entries as $name => $contents) {
            $this->siteFile('cache/import/' . $name, $contents);
        }

        return $folder;
    }
}
