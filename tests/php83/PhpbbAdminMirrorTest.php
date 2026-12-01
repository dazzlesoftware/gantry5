<?php

namespace Genesis\Tests\PHP83;

use PHPUnit\Framework\TestCase;

/**
 * platforms/phpbb/genesis/admin/common is a development mirror of
 * platforms/common (the shared administration) for a local phpBB checkout;
 * packages copy platforms/common directly. The mirror had drifted: phpBB
 * development ran an old admin bundle and templates without newer features.
 *
 * Every file the mirror shares with platforms/common must be identical.
 * Files only in the mirror (phpBB fonts and logos) are allowed.
 */
final class PhpbbAdminMirrorTest extends TestCase
{
    public function testSharedAdministrationFilesAreIdentical(): void
    {
        $root = dirname(__DIR__, 2);
        $source = $root . '/platforms/common';
        $mirror = $root . '/platforms/phpbb/genesis/admin/common';

        $stale = [];
        $compared = 0;
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($mirror, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $relative = substr(str_replace('\\', '/', $file->getPathname()), strlen(str_replace('\\', '/', $mirror)) + 1);
            if (!is_file($source . '/' . $relative)) {
                continue;
            }
            $compared++;
            if (sha1_file($file->getPathname()) !== sha1_file($source . '/' . $relative)) {
                $stale[] = $relative;
            }
        }

        self::assertGreaterThan(100, $compared, 'The mirror was found.');
        self::assertSame([], $stale, 'Copy these files from platforms/common to platforms/phpbb/genesis/admin/common.');
    }

    /**
     * The mirror has every shared template: a missing one (the content source fields were)
     * is missing in phpBB development.
     */
    public function testMirrorHasEverySharedTemplate(): void
    {
        $root = dirname(__DIR__, 2);
        $missing = [];
        foreach ($this->files($root . '/platforms/common/templates') as $relative) {
            if (!is_file($root . '/platforms/phpbb/genesis/admin/common/templates/' . $relative)) {
                $missing[] = $relative;
            }
        }

        self::assertSame([], $missing, 'Copy these templates from platforms/common/templates to platforms/phpbb/genesis/admin/common/templates.');
    }

    /**
     * phpBB loads platforms/phpbb/genesis/admin/templates before the shared templates
     * (Genesis\Admin\Theme: the platform admin path, then common). Copies of shared templates
     * there override the shared administration: they drifted (old field templates, old atoms
     * page). Only deliberate phpBB overrides may differ.
     */
    public function testPlatformTemplatesOnlyDifferWhereOverridden(): void
    {
        $root = dirname(__DIR__, 2);
        $overrides = [
            'partials/header.html.twig',   // phpBB has no admin colour mode setting
            'partials/page.html.twig',     // ACP page chrome (phpBB only)
            'pages/menu/menu.html.twig',   // phpBB menus start empty: always show the drop zone
        ];

        $stale = [];
        foreach ($this->files($root . '/platforms/phpbb/genesis/admin/templates') as $relative) {
            $shared = $root . '/platforms/common/templates/' . $relative;
            if (in_array($relative, $overrides, true) || !is_file($shared)) {
                continue;
            }
            if (sha1_file($shared) !== sha1_file($root . '/platforms/phpbb/genesis/admin/templates/' . $relative)) {
                $stale[] = $relative;
            }
        }

        self::assertSame([], $stale, 'Copy these from platforms/common/templates, or list them as phpBB overrides.');
    }

    /**
     * @return list<string>
     */
    private function files(string $dir): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $files[] = substr(str_replace('\\', '/', $file->getPathname()), strlen(str_replace('\\', '/', $dir)) + 1);
        }
        sort($files);

        return $files;
    }
}
