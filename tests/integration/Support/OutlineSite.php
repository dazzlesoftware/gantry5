<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Support;

use Symfony\Component\Yaml\Yaml;

/**
 * A site with outlines, menu settings, positions and media files for the outline export and
 * import tests (IntegrationTestCase subclasses):
 *
 *   theme/config/default/      page/head.yaml, particles/logo.yaml (genesis-media://images/logo.png), styles.yaml
 *   theme/config/blog/         index.yaml, layout.yaml, assignments.yaml, particles/menu.yaml
 *   theme/config/menu/         mainmenu.yaml
 *   theme/images/bg.jpg        genesis-theme://images/bg.jpg (styles.yaml)
 *   media/images/logo.png      genesis-media://images/logo.png
 *   positions/                 header.yaml (ordering: logo), header/logo.yaml (genesis-positions://, as on Grav and phpBB)
 *
 * The configuration also refers to files that are never exported: outside the streams, not
 * media files, missing, or with an executable extension.
 */
trait OutlineSite
{
    /** A 1x1 PNG image. */
    protected static function png(): string
    {
        return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGNgYGD4DwABBAEAwS2OUAAAAABJRU5ErkJggg==');
    }

    /**
     * @return array<string, mixed> the configuration files: path => data
     */
    protected function outlineSite(): array
    {
        $files = [
            'theme/config/default/page/head.yaml' => ['head_bottom' => '<!-- head -->'],
            'theme/config/default/particles/logo.yaml' => [
                'image' => 'genesis-media://images/logo.png',
                'text' => 'Logo',
                // Never exported: not in the streams, outside them, missing, not a media file, executable.
                'others' => [
                    'genesis-media://../secret.png',
                    'genesis-media://images/missing.png',
                    'genesis-theme://config/default/styles.yaml',
                    'genesis-theme://logo.png',
                    'genesis-media://images/shell.php.png',
                    'https://example.com/images/logo.png',
                ],
            ],
            'theme/config/default/styles.yaml' => ['base' => ['background' => '#ffffff', 'image' => 'genesis-theme://images/bg.jpg']],
            'theme/config/blog/index.yaml' => ['name' => 'blog', 'preset' => ['name' => 'default'], 'positions' => ['header' => 'Header']],
            'theme/config/blog/layout.yaml' => ['version' => 3, 'preset' => ['name' => 'default'], 'layout' => ['/header/' => []]],
            'theme/config/blog/assignments.yaml' => ['page' => [['blog' => true]]],
            'theme/config/blog/particles/menu.yaml' => ['menu' => 'mainmenu'],
            'theme/config/menu/mainmenu.yaml' => ['settings' => ['title' => 'Main Menu'], 'items' => ['home' => ['title' => 'Home']]],
            'positions/header.yaml' => ['title' => 'Header', 'ordering' => ['logo']],
            'positions/header/logo.yaml' => ['title' => 'Logo', 'type' => 'particle', 'options' => ['type' => 'logo', 'particle' => ['image' => 'genesis-media://images/logo.png']]],
        ];

        foreach ($files as $path => $data) {
            $this->siteFile($path, Yaml::dump($data, 10, 2));
        }
        $this->siteFile('media/images/logo.png', static::png());
        $this->siteFile('media/images/shell.php.png', static::png());
        $this->siteFile('media/secret.png', static::png());
        $this->siteFile('theme/logo.png', static::png());
        $this->siteFile('theme/images/bg.jpg', 'not really a jpeg');

        return $files;
    }

    /**
     * Module positions in files (genesis-positions://), as on Grav and phpBB.
     */
    protected function positionsStream(): void
    {
        $root = str_replace('\\', '/', GENESIS_ROOT);
        $path = ltrim(substr(str_replace('\\', '/', $this->site . '/positions'), strlen($root)), '/');
        // Forced: like user://data/genesis/positions on Grav, the folder may not exist yet.
        $this->genesis['streams']->add(['genesis-positions' => ['type' => 'ReadOnlyStream', 'force' => true, 'prefixes' => ['' => [$path]]]]);
    }

    /**
     * Writes the export archive of the site (Html\Export without sending it).
     *
     * @return string the zip file, in the site folder
     */
    protected function exportArchive(): string
    {
        $archive = (new ArchiveExport($this->genesis))->archive();
        $file = $this->site . '/export-' . bin2hex(random_bytes(4)) . '.zip';
        rename($archive['file'], $file);
        if (is_file($archive['reserved'])) {
            unlink($archive['reserved']);
        }

        return $file;
    }

    /**
     * @return array<string, string> the entries of a zip file: name => contents
     */
    protected static function zipEntries(string $file): array
    {
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($file) === true, "{$file} is a zip file.");
        $entries = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            $entries[$name] = (string) $zip->getFromIndex($i);
        }
        $zip->close();
        ksort($entries);

        return $entries;
    }

    /**
     * @param array<string, string> $entries name => contents
     */
    protected function zipFile(array $entries): string
    {
        $file = $this->site . '/upload-' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($file, \ZipArchive::CREATE));
        foreach ($entries as $name => $contents) {
            self::assertTrue($zip->addFromString($name, $contents), $name);
        }
        self::assertTrue($zip->close());

        return $file;
    }

    /**
     * Removes a file or folder of the site.
     */
    protected function removeSitePath(string $path): void
    {
        $path = $this->site . '/' . $path;
        if (is_file($path)) {
            unlink($path);

            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($path);
    }
}

