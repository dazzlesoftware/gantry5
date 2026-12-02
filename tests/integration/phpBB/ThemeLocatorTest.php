<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\phpBB;

use Genesis\phpBB\ThemeLocator;
use PHPUnit\Framework\TestCase;

require_once GENESIS_ROOT . '/src/platforms/phpbb/classes/Genesis/phpBB/ThemeLocator.php';

/**
 * phpBB: where the Genesis theme of a phpBB style is found (src/platforms/phpbb, loadable without phpBB).
 *
 * The style package (phpbb-style_<theme>.zip) is installed to <phpBB>/styles/<theme>/, as docs/phpbb/README.md
 * and bin/tools/unix/phpbb-deploy-builds.sh do. Genesis used to look only in <ext>/themes/argon, so a board
 * installed from the packages answered "Theme not found!" on every page, whatever style was active.
 */
final class ThemeLocatorTest extends TestCase
{
    private string $root;
    private string $ext;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/genesis-phpbb-' . bin2hex(random_bytes(6));
        $this->ext = $this->root . '/ext/dazzlesoftware/genesis';
        mkdir($this->ext . '/themes', 0777, true);
        mkdir($this->root . '/styles/prosilver/template', 0777, true);
        file_put_contents($this->root . '/styles/prosilver/style.cfg', "name = prosilver\n");
    }

    protected function tearDown(): void
    {
        $this->remove($this->root);
    }

    private function remove(string $path): void
    {
        if (is_dir($path) && !is_link($path)) {
            foreach (scandir($path) ?: [] as $entry) {
                if ($entry !== '.' && $entry !== '..') {
                    $this->remove($path . '/' . $entry);
                }
            }
            rmdir($path);
        } elseif (file_exists($path)) {
            unlink($path);
        }
    }

    private function genesisTheme(string $path): void
    {
        mkdir($path . '/genesis', 0777, true);
        file_put_contents($path . '/genesis/theme.yaml', "details:\n  name: test\n");
    }

    public function testThemeInstalledFromTheStylePackageIsFoundInStyles(): void
    {
        $this->genesisTheme($this->root . '/styles/argon');

        $found = ThemeLocator::find($this->root . '/', $this->ext . '/', 'argon');

        self::assertSame($this->root . '/styles/argon', $found);
    }

    public function testDevelopmentThemeInTheExtensionIsFound(): void
    {
        $this->genesisTheme($this->ext . '/themes/argon');

        self::assertSame($this->ext . '/themes/argon', ThemeLocator::find($this->root, $this->ext, 'argon'));
    }

    public function testTheInstalledStyleWinsOverADevelopmentCopy(): void
    {
        $this->genesisTheme($this->root . '/styles/argon');
        $this->genesisTheme($this->ext . '/themes/argon');

        self::assertSame($this->root . '/styles/argon', ThemeLocator::find($this->root, $this->ext, 'argon'));
    }

    public function testStylesThatAreNotGenesisThemesAreNotThemes(): void
    {
        // prosilver: a phpBB style without genesis/theme.yaml. phpBB must render it alone.
        self::assertNull(ThemeLocator::find($this->root, $this->ext, 'prosilver'));
        self::assertNull(ThemeLocator::find($this->root, $this->ext, 'missing'));
        self::assertNull(ThemeLocator::find($this->root, $this->ext, ''));
        self::assertNull(ThemeLocator::find($this->root, $this->ext, null));
    }

    public function testStylePathsThatAreNotAFolderNameAreRefused(): void
    {
        $this->genesisTheme($this->root . '/styles/argon');
        $this->genesisTheme($this->root . '/outside');

        foreach (['..', '.', '../outside', 'argon/../../outside', '/etc', 'argon\\..', "argon\0"] as $name) {
            self::assertNull(ThemeLocator::find($this->root, $this->ext, $name), $name);
        }
    }

    public function testFirstReturnsTheFirstGenesisStyleInOrderOfPreference(): void
    {
        $this->genesisTheme($this->root . '/styles/argon');
        $this->genesisTheme($this->root . '/styles/nectarion');

        self::assertSame(
            ['path' => $this->root . '/styles/nectarion', 'name' => 'nectarion'],
            ThemeLocator::first($this->root, $this->ext, ['prosilver', null, 'nectarion', 'argon'])
        );
        self::assertSame(
            ['path' => $this->root . '/styles/argon', 'name' => 'argon'],
            ThemeLocator::first($this->root, $this->ext, ['argon', 'nectarion'])
        );
        self::assertNull(ThemeLocator::first($this->root, $this->ext, ['prosilver']));
        self::assertNull(ThemeLocator::first($this->root, $this->ext, []));
    }
}
