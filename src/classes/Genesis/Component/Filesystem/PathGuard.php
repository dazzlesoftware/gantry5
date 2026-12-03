<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Component\Filesystem;

/**
 * Path normalisation and allow-list checks for client-supplied file paths (admin file picker).
 *
 * Every path is resolved with realpath() (symbolic links included) and must end up inside one of
 * the allowed root folders: read roots for listing and downloading, write roots for uploading and
 * deleting. Ported from the Gantry 5.6.6 security fixes.
 *
 * @package Genesis\Component\Filesystem
 */
class PathGuard
{
    /** @var string */
    protected string $siteRoot;

    /** @var string[] */
    protected array $readRoots = [];

    /** @var string[] */
    protected array $writeRoots = [];

    /**
     * @param string $siteRoot
     * @param string[] $readRoots
     * @param string[] $writeRoots
     */
    public function __construct(string $siteRoot, array $readRoots, array $writeRoots)
    {
        $realRoot = realpath($siteRoot);
        $this->siteRoot = $realRoot !== false ? $realRoot : $siteRoot;

        foreach ($writeRoots as $root) {
            $real = is_string($root) && $root !== '' ? realpath($root) : false;
            if ($real !== false && is_dir($real) && !\in_array($real, $this->writeRoots, true)) {
                $this->writeRoots[] = $real;
            }
        }

        foreach ($readRoots as $root) {
            $real = is_string($root) && $root !== '' ? realpath($root) : false;
            if ($real !== false && is_dir($real) && !\in_array($real, $this->readRoots, true)) {
                $this->readRoots[] = $real;
            }
        }

        // Write roots are always readable.
        foreach ($this->writeRoots as $root) {
            if (!\in_array($root, $this->readRoots, true)) {
                $this->readRoots[] = $root;
            }
        }
    }

    /**
     * @return string[]
     */
    public function getReadRoots(): array
    {
        return $this->readRoots;
    }

    /**
     * @return string[]
     */
    public function getWriteRoots(): array
    {
        return $this->writeRoots;
    }

    /**
     * Rejects NUL bytes, control characters, '..' segments (also URL-encoded, up to three times),
     * Windows drive letters and UNC paths. Returns the decoded path with forward slashes.
     *
     * @param mixed $path
     * @return string
     */
    public static function assertCleanInput(mixed $path): string
    {
        if (!is_string($path)) {
            throw new \RuntimeException('Invalid path.', 400);
        }

        if (\str_contains($path, "\0")) {
            throw new \RuntimeException('Access denied.', 403);
        }

        $len = strlen($path);
        for ($i = 0; $i < $len; $i++) {
            if (ord($path[$i]) < 0x20 || ord($path[$i]) === 0x7f) {
                throw new \RuntimeException('Invalid path.', 400);
            }
        }

        self::assertNoDotDotSegments($path);

        $decoded = $path;
        for ($round = 0; $round < 3; $round++) {
            $next = rawurldecode($decoded);
            if ($next === $decoded) {
                break;
            }
            $decoded = $next;

            if (\str_contains($decoded, "\0")) {
                throw new \RuntimeException('Access denied.', 403);
            }

            self::assertNoDotDotSegments($decoded);
        }

        $decoded = \str_replace('\\', '/', $decoded);
        self::assertNoDotDotSegments($decoded);

        // Absolute Windows paths: drive letters (C:/, C:foo) and UNC shares (//server/share).
        if (\preg_match('#^[a-zA-Z]:#', $decoded) || \str_starts_with($decoded, '//')) {
            throw new \RuntimeException('Access denied.', 403);
        }

        return $decoded;
    }

    /**
     * @param string $path
     */
    protected static function assertNoDotDotSegments(string $path): void
    {
        $segments = preg_split('#[/\\\\]#', $path);

        if (!is_array($segments)) {
            throw new \RuntimeException('Invalid path.', 400);
        }

        foreach ($segments as $segment) {
            // Reject '..' and other dot-only segments ('...', '....'), also with trailing spaces
            // or dots that Windows strips ('.. ', '.. .').
            if (\preg_match('/^\.{2,}[\s.]*$/', $segment)) {
                throw new \RuntimeException('Access denied.', 403);
            }
        }
    }

    /**
     * Resolves an existing file or folder that must be inside a read (or write) root.
     *
     * @param string $absolutePath
     * @param bool $write
     * @return string The real path.
     */
    public function resolveExisting(string $absolutePath, bool $write = false): string
    {
        $real = realpath($absolutePath);
        if ($real === false || !file_exists($real)) {
            throw new \RuntimeException('File not found.', 404);
        }

        if (!$this->isInsideRoots($real, $write ? $this->writeRoots : $this->readRoots)) {
            throw new \RuntimeException('Access denied.', 403);
        }

        return $real;
    }

    /**
     * Resolves the path of a new file: an existing folder inside a write root plus a safe file name.
     *
     * @param string $directory
     * @param string $filename
     * @return string
     */
    public function resolveNewFile(string $directory, string $filename): string
    {
        self::assertSafeFilename($filename);

        $realDir = realpath($directory);
        if ($realDir === false || !is_dir($realDir)) {
            throw new \RuntimeException('File not found.', 404);
        }

        if (!$this->isInsideRoots($realDir, $this->writeRoots)) {
            throw new \RuntimeException('Access denied.', 403);
        }

        return $realDir . DIRECTORY_SEPARATOR . $filename;
    }

    /**
     * @param string $path
     * @param string[] $roots
     * @return bool
     */
    protected function isInsideRoots(string $path, array $roots): bool
    {
        $windows = DIRECTORY_SEPARATOR === '\\';
        $path = $windows ? \strtolower(\str_replace('\\', '/', $path)) : $path;

        foreach ($roots as $root) {
            $root = $windows ? \strtolower(\str_replace('\\', '/', $root)) : $root;
            if ($path === $root || \str_starts_with($path, \rtrim($root, '/') . '/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether an existing path is inside a read (or write) root.
     *
     * @param string $absolutePath
     * @param bool $write
     * @return bool
     */
    public function isUnderRoots(string $absolutePath, bool $write = false): bool
    {
        $real = realpath($absolutePath);
        if ($real === false) {
            return false;
        }

        return $this->isInsideRoots($real, $write ? $this->writeRoots : $this->readRoots);
    }

    /**
     * Whether a (possibly not yet existing) folder can be created inside a write root.
     *
     * @param string $directory
     * @return bool
     */
    public function canCreateDirectory(string $directory): bool
    {
        try {
            self::assertNoDotDotSegments($directory);
        } catch (\RuntimeException $e) {
            return false;
        }

        $current = $directory;
        while ($current !== '' && $current !== '/' && $current !== '.' && $current !== DIRECTORY_SEPARATOR) {
            $real = realpath($current);
            if ($real !== false) {
                return is_dir($real) && $this->isInsideRoots($real, $this->writeRoots);
            }
            $parent = \dirname($current);
            if ($parent === $current) {
                break;
            }
            $current = $parent;
        }

        return false;
    }

    /**
     * Files that are never listed, served, uploaded or deleted: dot files, CMS configuration files
     * and anything a web server could execute (also as a double extension: shell.php.jpg).
     *
     * @param string $path
     * @return bool
     */
    public static function isForbiddenFile(string $path): bool
    {
        $basename = basename(\str_replace('\\', '/', $path));

        if ($basename === '' || $basename[0] === '.') {
            return true;
        }

        $lower = \strtolower(\rtrim($basename, ' .'));
        $blockedNames = [
            'configuration.php',
            'wp-config.php',
            'wp-config-sample.php',
            'config.php',
            '.htaccess',
            '.user.ini',
            'php.ini',
            'web.config',
        ];
        if (\in_array($lower, $blockedNames, true)) {
            return true;
        }

        if (\preg_match('/\.(php\d*|phtml|phar|pht|phps|inc|cgi|pl|py|sh|asp|aspx|jsp|shtml|htaccess)$/i', $lower)) {
            return true;
        }

        // Double extension: shell.php.jpg
        $parts = explode('.', $lower);
        if (count($parts) > 2) {
            foreach (array_slice($parts, 1, -1) as $part) {
                if (\preg_match('/^(php\d*|phtml|phar|pht)$/i', $part)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return string[]
     */
    public static function imageExtensions(): array
    {
        return ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg', 'bmp', 'ico'];
    }

    /**
     * @param string $path
     * @return bool
     */
    public static function isImageFile(string $path): bool
    {
        if (self::isForbiddenFile($path)) {
            return false;
        }

        $ext = \strtolower(pathinfo(basename(\str_replace('\\', '/', $path)), PATHINFO_EXTENSION));

        return $ext !== '' && \in_array($ext, self::imageExtensions(), true);
    }

    /**
     * @param mixed $name
     * @return string
     */
    public static function assertSafeFilename(mixed $name): string
    {
        if (!is_string($name) || $name === '' || strlen($name) > 255) {
            throw new \RuntimeException('Invalid filename.', 400);
        }

        if (\str_contains($name, '/') || \str_contains($name, '\\') || \str_contains($name, "\0") || \str_contains($name, ':')) {
            throw new \RuntimeException('Invalid filename.', 400);
        }

        if (\preg_match('/^\.+$/', $name) || \preg_match('/[\x00-\x1f\x7f]/', $name)) {
            throw new \RuntimeException('Invalid filename.', 400);
        }

        if (self::isForbiddenFile($name)) {
            throw new \RuntimeException('File type not allowed.', 400);
        }

        return $name;
    }

    /**
     * Upload types: extension => accepted MIME types (as detected by fileinfo).
     *
     * @return array<string,string[]>
     */
    public static function allowedUploadTypes(): array
    {
        return [
            // Images
            'jpg'  => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png'  => ['image/png'],
            'gif'  => ['image/gif'],
            'webp' => ['image/webp'],
            'avif' => ['image/avif'],
            'bmp'  => ['image/bmp', 'image/x-ms-bmp'],
            'ico'  => ['image/x-icon', 'image/vnd.microsoft.icon'],
            'svg'  => ['image/svg+xml', 'image/svg', 'text/xml', 'application/xml', 'text/plain', 'text/html'],
            // Fonts
            'woff'  => ['font/woff', 'application/font-woff', 'application/octet-stream'],
            'woff2' => ['font/woff2', 'application/octet-stream'],
            'ttf'   => ['font/ttf', 'font/sfnt', 'application/x-font-ttf', 'application/font-sfnt', 'application/octet-stream'],
            'otf'   => ['font/otf', 'font/sfnt', 'application/vnd.ms-opentype', 'application/octet-stream'],
            'eot'   => ['application/vnd.ms-fontobject', 'application/octet-stream'],
            // Video and audio
            'mp4'  => ['video/mp4', 'application/mp4'],
            'webm' => ['video/webm', 'audio/webm'],
            'ogv'  => ['video/ogg', 'application/ogg'],
            'ogg'  => ['audio/ogg', 'video/ogg', 'application/ogg'],
            'mov'  => ['video/quicktime'],
            'mp3'  => ['audio/mpeg', 'audio/mp3', 'application/octet-stream'],
            // Documents
            'pdf'  => ['application/pdf'],
            'zip'  => ['application/zip', 'application/x-zip-compressed'],
            'doc'  => ['application/msword', 'application/CDFV2', 'application/vnd.ms-office', 'application/x-ole-storage'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
            'txt'  => ['text/plain'],
            'md'   => ['text/plain', 'text/markdown', 'text/x-markdown'],
        ];
    }

    /**
     * Checks the name, extension and content (MIME type, SVG without scripts) of an uploaded file.
     *
     * @param string $filename
     * @param string $tmpFile
     * @param string[]|null $extraAllowedExtensions Further restricts the allowed extensions (fonts and SVG excepted).
     */
    public static function assertUploadAllowed(string $filename, string $tmpFile, ?array $extraAllowedExtensions = null): void
    {
        self::assertSafeFilename($filename);

        $ext = \strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $allowed = self::allowedUploadTypes();

        if ($ext === '' || !isset($allowed[$ext])) {
            throw new \RuntimeException('File type not allowed.', 400);
        }

        $isSvg = $ext === 'svg';
        $isFont = \in_array($ext, ['woff', 'woff2', 'ttf', 'otf', 'eot'], true);

        if ($extraAllowedExtensions !== null && !$isSvg && !$isFont) {
            if (!\in_array($ext, array_map('strtolower', $extraAllowedExtensions), true)) {
                throw new \RuntimeException('File type not allowed.', 400);
            }
        }

        $detected = null;
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $detected = finfo_file($finfo, $tmpFile);
            }
        }

        if (is_string($detected) && $detected !== '') {
            if (!\in_array($detected, $allowed[$ext], true)) {
                throw new \RuntimeException('File type not allowed.', 400);
            }
        } elseif (\in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'bmp', 'ico'], true)) {
            // Fallback when fileinfo is unavailable.
            if (@getimagesize($tmpFile) === false) {
                throw new \RuntimeException('File type not allowed.', 400);
            }
        }

        if ($isSvg) {
            $size = @filesize($tmpFile);
            if ($size === false || $size > 2 * 1024 * 1024) {
                throw new \RuntimeException('File type not allowed.', 400);
            }
            $content = @file_get_contents($tmpFile);
            if ($content === false || \preg_match('/<\s*script|\bon[a-z]+\s*=|javascript\s*:|<\s*foreignObject|<!ENTITY|<\s*iframe|<\s*embed|<\s*object/i', $content)) {
                throw new \RuntimeException('File type not allowed.', 400);
            }
        }
    }

    /**
     * Rejects archive entry names that could be written outside the extraction folder: absolute
     * paths, drive letters, UNC paths, NUL bytes and '..' segments.
     *
     * @param string $entry
     */
    public static function assertSafeArchiveEntry(string $entry): void
    {
        if ($entry === ''
            || \str_contains($entry, "\0")
            || $entry[0] === '/' || $entry[0] === '\\'
            || \preg_match('/^[a-z]:/i', $entry)
        ) {
            throw new \RuntimeException('Invalid export file.', 400);
        }

        foreach (explode('/', \str_replace('\\', '/', $entry)) as $segment) {
            if (\preg_match('/^\.{2,}[\s.]*$/', $segment)) {
                throw new \RuntimeException('Invalid export file.', 400);
            }
        }
    }

    /**
     * Checks every entry name of an archive before it is extracted.
     *
     * @param \ZipArchive $zip
     */
    public static function assertSafeArchive(\ZipArchive $zip): void
    {
        for ($i = 0, $n = $zip->numFiles; $i < $n; $i++) {
            $entry = $zip->getNameIndex($i);
            if (!is_string($entry)) {
                throw new \RuntimeException('Invalid export file.', 400);
            }
            self::assertSafeArchiveEntry($entry);
        }
    }
}
