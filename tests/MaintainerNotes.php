<?php

declare(strict_types=1);

namespace Genesis\Tests;

/**
 * Locates the maintainer notes (migration registers and reports) that some
 * tests check. They are not part of the repository: they live in
 * `local-notes/` (git-ignored) or in the sibling notes checkout
 * `../gantry5_Notes/local-notes`, or wherever GENESIS_NOTES_DIR points.
 */
final class MaintainerNotes
{
    public static function dir(): ?string
    {
        $root = dirname(__DIR__);
        $candidates = array_filter([
            getenv('GENESIS_NOTES_DIR') ?: null,
            $root . '/local-notes',
            dirname($root) . '/gantry5_Notes/local-notes',
        ]);

        foreach ($candidates as $dir) {
            if (is_dir($dir)) {
                return $dir;
            }
        }

        return null;
    }

    /**
     * Path of a notes file; skips the calling test when the notes are not available (e.g. CI).
     */
    public static function file(string $name): string
    {
        $dir = self::dir();
        if ($dir === null) {
            \PHPUnit\Framework\TestCase::markTestSkipped('Needs the maintainer notes (local-notes/, ../gantry5_Notes/local-notes or GENESIS_NOTES_DIR); they are not part of the repository.');
        }

        return $dir . '/' . $name;
    }
}
