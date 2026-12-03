<?php
declare(strict_types=1);

// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Admin\Controller\Json;

use Genesis\Component\Admin\JsonController;
use Genesis\Component\Filesystem\Folder;
use Genesis\Component\Filesystem\PathGuard;
use Genesis\Component\Response\JsonResponse;
use Genesis\Framework\Genesis;
use DazzleSoftware\Toolbox\File\File;
use DazzleSoftware\Toolbox\ResourceLocator\UniformResourceIterator;
use DazzleSoftware\Toolbox\ResourceLocator\UniformResourceLocator;

/**
 * Class Filepicker
 *
 * Every client-supplied path goes through {@see PathGuard}: the picker only lists and serves files
 * inside the media, theme images/custom and assets folders, only writes (uploads, deletes) inside
 * the media and theme images/custom folders, and never lists, serves, uploads or deletes
 * server-side code or configuration files.
 *
 * @package Genesis\Admin\Controller\Json
 */
class Filepicker extends JsonController
{
    /** @var string */
    protected string $base = '';
    /** @var string */
    protected string $value = '';
    /** @var string|false */
    protected string|false $filter = false;
    /** @var PathGuard|null */
    protected ?PathGuard $pathGuard = null;
    /** @var string[] Streams the picker may list and read. */
    protected static array $readSchemes = ['genesis-media', 'genesis-theme', 'genesis-assets'];
    /** @var string[] Streams the picker may write to (upload, delete). */
    protected static array $writeSchemes = ['genesis-media', 'genesis-theme'];
    /** @var array */
    protected array $httpVerbs = [
        'GET'    => [
            '/'            => 'index',
            '/*'           => 'index',
            '/display'     => 'undefined',
            '/display/**'  => 'displayFile',
            '/download'    => 'undefined',
            '/download/**' => 'downloadFile',
        ],
        'POST'   => [
            '/'            => 'index',
            '/*'           => 'index',
            '/subfolder'   => 'subfolder',
            '/subfolder/*' => 'subfolder',
            '/upload'      => 'undefined',
            '/upload/**'   => 'upload'
        ],
        'DELETE' => [
            '/'   => 'undefined',
            '/**' => 'delete'
        ]
    ];

    /**
     * @return JsonResponse
     */
    public function index(string ...$path): JsonResponse
    {
        if (!$this->authorize('filemanager.manage')) {
            throw new \RuntimeException('Not authorized.', 403);
        }

        /** @var UniformResourceLocator $locator */
        $locator   = $this->container['locator'];
        $bookmarks = [];
        $drives    = ['/'];
        $subfolder = false;

        $this->base = $locator->base;

        if ($this->method === 'POST') {
            $root         = $this->request->post['root'];
            $drives       = isset($root) ? ($root !== 'false' ? (array) $root : ['/']) : ['/'];
            $subfolder    = $this->request->post['subfolder'] ? true : false;
            $filter       = $this->request->post['filter'];
            $this->filter = isset($filter) && $filter !== 'false' ? (string) $filter : false;
            $this->value  = (string) ($this->request->post['value'] ?: '');

            // Ignore filters that are not valid regular expressions.
            if ($this->filter !== false && @\preg_match('/' . $this->filter . '/i', '') === false) {
                $this->filter = false;
            }
        }

        $guard = $this->getPathGuard();

        foreach ($drives as $drive) {
            // Only folders inside the allowed roots (media, theme images/custom, assets).
            try {
                $drive = PathGuard::assertCleanInput((string) $drive);
            } catch (\RuntimeException $e) {
                continue;
            }

            $isStream = $locator->isStream($drive);
            $path     = \rtrim($this->base, '/') . '/' . \ltrim($drive, '/');

            if ($isStream) {
                if (!\in_array(explode('://', $drive, 2)[0], static::$readSchemes, true) || !$locator->findResources($drive)) {
                    continue;
                }
            } elseif (\strpos($drive, '://') !== false || !file_exists($path) || !$guard->isUnderRoots($path)) {
                continue;
            }

            $key = $isStream ? $drive : \preg_replace('#/{2,}+#', '/', $drive);

            if (!array_key_exists($key, $bookmarks)) {
                $bookmarks[$key] = $isStream
                    ? [$locator->getIterator($drive)]
                    : [\rtrim(Folder::getRelativePath($path), '/') . '/'];
            }
        }

        // Nothing allowed left: open the media folder.
        if (!count($bookmarks) && $locator->findResources('genesis-media://')) {
            $bookmarks['genesis-media://'] = [$locator->getIterator('genesis-media://')];
        }

        if (!count($bookmarks)) {
            throw new \RuntimeException('Requested directory was not found.', 404);
        }

        $folders = [];
        $active  = [];

        $index = 0;
        $activeFallback = '';

        // iterating the folder and collecting subfolders and files
        foreach ($bookmarks as $key => $bookmark) {
            $folders[$key] = [];

            if (!$index) {
                $activeFallback = $key;
            }

            foreach ($bookmark as $folder) {
                $isStream = $this->isStream($folder);

                if ($isStream) {
                    unset($bookmarks[$key]);
                    $iterator = new \IteratorIterator($folder);
                    $folder   = $key;
                } else {
                    $iterator = new \DirectoryIterator($this->base . '/' . \ltrim($folder, '/'));
                }

                $folders[$key][$folder] = new \ArrayObject();
                if (!$index && !$this->value) {
                    $active[] = $folder;
                }

                /** @var \DirectoryIterator $info */
                foreach ($iterator as $info) {
                    // no dot files nor files beginning with dot
                    if ($info->isDot() || \substr($info->getFilename(), 0, 1) === '.') {
                        continue;
                    }

                    // Never list server-side code or configuration files.
                    if (!$info->isDir() && PathGuard::isForbiddenFile($info->getFilename())) {
                        continue;
                    }

                    $file = new \stdClass();
                    $this->attachData($file, $info, $folder);

                    if ($file->dir) {
                        if ($file->pathname === \dirname($this->value)) {
                            $active[] = $file->pathname;
                        }

                        $folders[$key][$folder]->append($file);
                    }
                }

                if ($isStream) {
                    $bookmarks[$key][] = $key;
                }

                $index++;
            }
        }

        if (!count($active)) {
            $active[] = $activeFallback;
        }

        $lastItem = end($active);
        $files    = $this->listFiles($lastItem);
        $response = [];

        reset($active);
        if (!$subfolder) {
            $response['html'] = $this->render(
                '@genesis-admin/ajax/filepicker.html.twig', [
                    'active'    => $active,
                    'base'      => $this->base,
                    'bookmarks' => $bookmarks,
                    'folders'   => $folders,
                    'files'     => $files,
                    'filter'    => $this->filter,
                    'value'     => $this->value
                ]
            );
        } else {
            $current = isset($folders[$key][$folder]) ? $folders[$key][$folder] : null;
            $count = $current ? $current->count() : 0;
            if ($current && $count) {
                $response['subfolder'] = $this->render(
                    '@genesis-admin/ajax/filepicker/subfolders.html.twig',
                    ['folder' => $current]
                );
            } else {
                $response['subfolder'] = false;
            }

            $response['files'] = $this->render(
                '@genesis-admin/ajax/filepicker/files.html.twig',
                ['files' => $files, 'value' => $this->value]
            );
        }

        return new JsonResponse($response);
    }

    /**
     * @param \stdClass $node
     * @param object $iteration
     * @param string $folder
     */
    protected function attachData(\stdClass &$node, object $iteration, string $folder): void
    {
        foreach (
            ['getFilename', 'getExtension', 'getPerms', 'getMTime', 'getBasename', 'getPathname', 'getSize', 'getType', 'isReadable', 'isWritable',
             'isDir', 'isFile'] as $method
        ) {
            $keyMethod          = \strtolower(\preg_replace('/^(is|get)/', '', $method));
            $node->{$keyMethod} = $iteration->{$method}();

            if ($method === 'getPathname') {
                $node->{$keyMethod} = $this->isStream($folder) ? $iteration->getUrl() : Folder::getRelativePath($node->{$keyMethod});
            } else {
                if ($method === 'getExtension') {
                    $node->isImage = \in_array(\strtolower((string) $node->{$keyMethod}), ['jpg', 'jpeg', 'png', 'gif', 'ico', 'svg', 'bmp', 'webp'], true);
                }
            }
        }
    }

    /**
     * @param string $folder
     * @return \ArrayObject
     */
    protected function listFiles(string $folder): \ArrayObject
    {
        $isStream = $this->isStream($folder);
        $locator  = $this->container['locator'];
        $files    = new \ArrayObject();

        // The active folder can come from the request (value): list only folders inside the allowed roots.
        try {
            $folder = PathGuard::assertCleanInput($folder);
        } catch (\RuntimeException $e) {
            return $files;
        }
        if ($isStream) {
            if (!\in_array(explode('://', $folder, 2)[0], static::$readSchemes, true)) {
                return $files;
            }
        } elseif (!$this->getPathGuard()->isUnderRoots($this->base . '/' . \ltrim($folder, '/'))) {
            return $files;
        }

        $iterator = $isStream ? new \IteratorIterator($locator->getIterator($folder)) : new \DirectoryIterator($this->base . '/' . \ltrim($folder, '/'));

        /** @var \DirectoryIterator $info */
        foreach ($iterator as $info) {
            // no dot files nor files beginning with dot
            if ($info->isDot() || \substr($info->getFilename(), 0, 1) === '.') {
                continue;
            }

            // Never list server-side code or configuration files.
            if (PathGuard::isForbiddenFile($info->getFilename())) {
                continue;
            }

            $file = new \stdClass();
            $this->attachData($file, $info, $folder);

            if (!$file->dir) {
                if ($this->filter && !\preg_match("/" . $this->filter . "/i", $file->filename)) {
                    continue;
                }

                $file->isInCustom = false;

                if ($isStream) {
                    $stream         = explode('://', $folder);
                    $stream         = array_shift($stream) . '://';
                    $customLocation = $locator->findResource($stream, true, true);
                    if (is_string($customLocation) && \substr($info->getPathname(), 0, strlen($customLocation)) === $customLocation) {
                        $file->isInCustom = true;
                    }
                }


                $files->append($file);
            }
        }

        $files->asort();

        return $files;
    }

    /**
     * @return JsonResponse
     */
    public function subfolder(?string $folder = null): JsonResponse
    {
        $response         = [];
        $response['html'] = 'subfolder';

        return new JsonResponse($response);

    }

    public function displayFile(string ...$pathParts): never
    {
        $path = \implode('/', $pathParts);

        $this->doDownload($path, false);
    }

    /**
     * Validates and resolves a file to display or download.
     *
     * @param string $path
     * @param bool $download
     * @return array{path:string,inline:bool,mime:?string,name:string}
     */
    protected function prepareDownload(string $path, bool $download): array
    {
        if (!$this->authorize('filemanager.manage')) {
            throw new \RuntimeException('Not authorized.', 403);
        }

        if (!$path) {
            throw new \RuntimeException('No file specified', 400);
        }

        $targetPath = $this->resolveRequestPath($path, false);

        if (!is_file($targetPath) || PathGuard::isForbiddenFile($targetPath)) {
            throw new \RuntimeException('Access denied.', 403);
        }

        // Only raster images are displayed inline (SVG or HTML could run scripts in the admin origin).
        $info = @getimagesize($targetPath);
        $safeInlineMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif', 'image/bmp', 'image/x-icon', 'image/vnd.microsoft.icon'];
        $inline = !$download && is_array($info) && isset($info['mime']) && \in_array($info['mime'], $safeInlineMimes, true);

        return [
            'path'   => $targetPath,
            'inline' => $inline,
            'mime'   => $inline ? $info['mime'] : null,
            'name'   => \str_replace(['"', '\\', "\r", "\n"], '', Genesis::basename($targetPath)),
        ];
    }

    /**
     * @param string $path
     * @param bool $download
     */
    protected function doDownload(string $path, bool $download): never
    {
        $prepared = $this->prepareDownload($path, $download);
        $targetPath = $prepared['path'];

        $hash = md5_file($targetPath);

        // Handle 304 Not Modified
        if (isset($this->request->server['HTTP_IF_NONE_MATCH'])) {
            $etag = stripslashes($this->request->server['HTTP_IF_NONE_MATCH']);

            if ($etag == $hash) {
                header('Last-Modified: ' . gmdate('D, d M Y H:i:s', filemtime($targetPath)) . ' GMT', true, 304);

                // Give fast response.
                flush();
                exit();
            }
        }

        // Set file headers.
        header('X-Content-Type-Options: nosniff');
        header('ETag: ' . $hash);
        header('Pragma: public');
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s', filemtime($targetPath)) . ' GMT');

        if ($prepared['inline']) {
            // Force re-validate.
            header('Expires: 0');
            header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
            header('Content-type: ' . $prepared['mime']);
            header('Content-Disposition: inline; filename="' . $prepared['name'] . '"');
        } else {
            // Force file download.
            header('Expires: 0');
            header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
            header('Content-Description: File Transfer');
            header('Content-Type: application/force-download');
            header('Content-Type: application/octet-stream');
            header('Content-Type: application/download');
            header('Content-Disposition: attachment; filename="' . $prepared['name'] . '"');
        }

        header('Content-Transfer-Encoding: binary');
        header('Content-Length: ' . filesize($targetPath));
        flush();

        // Output the file contents.
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
        @readfile($targetPath);
        flush();

        exit();
    }

    public function downloadFile(string ...$pathParts): never
    {
        $path = \implode('/', $pathParts);

        $this->doDownload($path, true);
    }

    /**
     * @return JsonResponse
     */
    public function upload(string ...$pathParts): JsonResponse
    {
        if (!$this->authorize('filemanager.manage')) {
            throw new \RuntimeException('Not authorized.', 403);
        }

        /** @var UniformResourceLocator $locator */
        $locator = $this->container['locator'];
        $path    = \implode('/', $pathParts);

        if (function_exists('check_ajax_referer') && !check_ajax_referer('genesis-layout-manager', '_wpnonce', false)) {
            throw new \RuntimeException('Invalid request token.', 403);
        }

        if (base64_decode($path, true) !== false) {
            $path = urldecode(base64_decode($path));
        }

        $path = PathGuard::assertCleanInput($path);

        // The upload comes from the request object: phpBB disables $_FILES (Framework\Request).
        $uploadedFile = $this->request->files['file'] ?? null;
        if (!\is_array($uploadedFile)) {
            throw new \RuntimeException('No file sent', 400);
        }

        if (!isset($uploadedFile['error']) || is_array($uploadedFile['error'])) {
            throw new \RuntimeException('No file sent', 400);
        }

        // Check uploaded file error value.
        switch ($uploadedFile['error']) {
            case UPLOAD_ERR_OK:
                break;
            case UPLOAD_ERR_NO_FILE:
                throw new \RuntimeException('No file sent', 400);
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                throw new \RuntimeException('Exceeded filesize limit.', 400);
            default:
                throw new \RuntimeException('Unknown upload error', 400);
        }

        $maxSize = \min(
            $this->returnBytes((string) ini_get('post_max_size')),
            $this->returnBytes((string) ini_get('upload_max_filesize'))
        );
        $uploadedSize = isset($uploadedFile['size']) ? (int) $uploadedFile['size'] : 0;
        if ($uploadedSize > $maxSize) {
            throw new \RuntimeException('Exceeded filesize limit.', 400);
        }

        // Check extension
        $uploadedName = isset($uploadedFile['name']) && is_string($uploadedFile['name']) ? Genesis::basename($uploadedFile['name']) : '';
        if (function_exists('sanitize_file_name')) {
            $uploadedName = sanitize_file_name($uploadedName);
        }
        $tmpName = isset($uploadedFile['tmp_name']) ? (string) $uploadedFile['tmp_name'] : '';
        if ($uploadedName === '' || $tmpName === '' || !$this->isUploadedFile($tmpName)) {
            throw new \RuntimeException('Invalid uploaded file.', 400);
        }

        // Name, extension and content (detected MIME type, no scripts in SVG files).
        PathGuard::assertUploadAllowed($uploadedName, $tmpName);

        $targetPath = $this->getUploadTargetPath($path, $locator);
        $guard = $this->getPathGuard();

        // The target folder must be (or be created) inside a write root.
        if (!is_dir($targetPath)) {
            if (!$guard->canCreateDirectory($targetPath)) {
                throw new \RuntimeException('Access denied.', 403);
            }
            Folder::create($targetPath);
        }

        $destination = \str_replace('\\', '/', $guard->resolveNewFile($targetPath, $uploadedName));

        if (!$this->writeUploadedFile($tmpName, $destination)) {
            throw new \RuntimeException('Failed to move uploaded file.', 500);
        }

        $finfo = new \stdClass();
        $this->attachData($finfo, new \SplFileInfo($destination), $targetPath);

        return new JsonResponse(['success' => 'File uploaded successfully', 'finfo' => $finfo, 'url' => $path]);
    }

    /**
     * Persist an uploaded file through the active filesystem layer.
     *
     * @param string $source
     * @param string $destination
     * @return bool
     */
    protected function writeUploadedFile(string $source, string $destination): bool
    {
        // Platforms with their own filesystem layer (WordPress) handle the write.
        $stored = $this->container['platform']->storeUploadedFile($source, $destination);

        return $stored ?? $this->moveLocalFile($source, $destination);
    }

    /**
     * Move a local file without using the directory-only Folder::move() helper.
     *
     * @param string $source
     * @param string $destination
     * @return bool
     */
    protected function moveLocalFile(string $source, string $destination): bool
    {
        try {
            Folder::moveFile($source, $destination);
            return true;
        } catch (\RuntimeException $e) {
            return false;
        }
    }

    /**
     * Resolve the real directory where the uploaded file should be written.
     *
     * @param string $path
     * @param UniformResourceLocator $locator
     * @return string
     */
    protected function getUploadTargetPath(string $path, UniformResourceLocator $locator): string
    {
        $path = PathGuard::assertCleanInput($path);

        $stream = explode('://', $path, 2);
        $scheme = $stream[0];

        if (count($stream) === 2 && !\in_array($scheme, static::$writeSchemes, true)) {
            throw new \RuntimeException('Access denied.', 403);
        }

        if ($locator->schemeExists($scheme)) {
            $directory = $this->getUploadDirectory($path);
            $targetPath = $locator->findResource($directory, true, true);

            if (!$targetPath) {
                throw new \RuntimeException(
                    sprintf(
                        'Unable to resolve upload target: %s',
                        $directory
                    ),
                    500
                );
            }

            return \rtrim($targetPath, '/\\');
        }

        $directory = \dirname($path);
        $directory = $directory === '.' ? '' : \trim($directory, '/');

        return \rtrim($this->getSiteRoot(), '/\\') . ($directory ? '/' . $directory : '');
    }

    /**
     * Extract the folder portion from the encoded upload path while keeping stream prefixes intact.
     *
     * @param string $path
     * @return string
     */
    protected function getUploadDirectory(string $path): string
    {
        $stream = explode('://', $path, 2);

        if (count($stream) === 2) {
            $scheme = $stream[0];
            $target = $stream[1];
            $separator = strrpos($target, '/');

            if ($separator === false) {
                return $scheme . '://';
            }

            return $scheme . '://' . \substr($target, 0, $separator);
        }

        $separator = strrpos($path, '/');

        if ($separator === false) {
            return $path;
        }

        return \substr($path, 0, $separator);
    }

    /**
     * @param string $size_str
     * @return int
     */
    protected function returnBytes(string $size_str): int
    {
        switch (\strtolower(\substr($size_str, -1))) {
            case 'm':
            case 'mb':
                return (int)$size_str * 1048576;
            case 'k':
            case 'kb':
                return (int)$size_str * 1024;
            case 'g':
            case 'gb':
                return (int)$size_str * 1073741824;
        }

        return (int) $size_str;
    }

    /**
     * @return JsonResponse
     */
    public function delete(string ...$pathParts): JsonResponse
    {
        if (!$this->authorize('filemanager.manage')) {
            throw new \RuntimeException('Not authorized.', 403);
        }

        $path = \implode('/', $pathParts);

        if (base64_decode($path, true) !== false) {
            $path = urldecode(base64_decode($path));
        }

        if (!$path) {
            throw new \RuntimeException('No file specified for delete', 400);
        }

        $targetPath = $this->resolveRequestPath($path, true);

        if (!is_file($targetPath) || PathGuard::isForbiddenFile($targetPath)) {
            throw new \RuntimeException('Access denied.', 403);
        }

        $file = File::instance($targetPath);

        if (!$file->exists()) {
            throw new \RuntimeException('File not found.', 404);
        }

        try {
            $file->delete();
        } catch (\Exception $e) {
            throw new \RuntimeException('File could not be deleted.', 500);
        }
        $file->free();

        // Do not disclose the absolute path.
        return new JsonResponse(['success', 'File deleted: ' . Genesis::basename($targetPath)]);
    }

    /**
     * Site root that relative (non-stream) picker paths are resolved against.
     *
     * @return string
     */
    protected function getSiteRoot(): string
    {
        return GENESIS_ROOT;
    }

    /**
     * @param string $tmpName
     * @return bool
     */
    protected function isUploadedFile(string $tmpName): bool
    {
        return is_uploaded_file($tmpName);
    }

    /**
     * Resolves a client-supplied path (stream or relative to the site root) to an existing file or
     * folder inside the allowed read (or write) roots. Symbolic links are resolved first.
     *
     * @param string $path
     * @param bool $write
     * @return string
     */
    protected function resolveRequestPath(string $path, bool $write = false): string
    {
        $path = PathGuard::assertCleanInput($path);
        $guard = $this->getPathGuard();

        if (\strpos($path, '://') !== false) {
            /** @var UniformResourceLocator $locator */
            $locator = $this->container['locator'];

            $scheme = explode('://', $path, 2)[0];
            if (!\in_array($scheme, $write ? static::$writeSchemes : static::$readSchemes, true)) {
                throw new \RuntimeException('Access denied.', 403);
            }

            $resolved = $locator->findResource($path, true);
            if (!is_string($resolved) || $resolved === '') {
                throw new \RuntimeException('File not found.', 404);
            }

            return $guard->resolveExisting($resolved, $write);
        }

        return $guard->resolveExisting(\rtrim($this->getSiteRoot(), '/\\') . '/' . \ltrim($path, '/'), $write);
    }

    /**
     * Folders the picker may read (assets) and write (media, theme images and custom files).
     *
     * @return array{read:string[],write:string[]}
     */
    protected function getGuardRoots(): array
    {
        /** @var UniformResourceLocator $locator */
        $locator = $this->container['locator'];

        $roots = ['read' => [], 'write' => []];
        $resources = [
            'genesis-media://' => 'write',
            'genesis-theme://images' => 'write',
            'genesis-theme://custom' => 'write',
            'genesis-assets://' => 'read',
        ];

        foreach ($resources as $uri => $type) {
            try {
                foreach ($locator->findResources($uri, true, true) as $path) {
                    $roots[$type][] = $path;
                }
            } catch (\Exception $e) {
                // Missing stream.
            }
        }

        if (isset($this->container['theme.path'])) {
            $roots['write'][] = $this->container['theme.path'] . '/images';
            $roots['write'][] = $this->container['theme.path'] . '/custom';
        }

        return $roots;
    }

    /**
     * @return PathGuard
     */
    protected function getPathGuard(): PathGuard
    {
        if (!$this->pathGuard) {
            $roots = $this->getGuardRoots();
            $this->pathGuard = new PathGuard($this->getSiteRoot(), $roots['read'], $roots['write']);
        }

        return $this->pathGuard;
    }

    /**
     * @param string|UniformResourceIterator $folder
     * @return bool
     */
    private function isStream(string|UniformResourceIterator $folder): bool
    {
        return $folder instanceof UniformResourceIterator || \strpos($folder, '://') !== false;
    }
}
