<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Support;

use Genesis\Admin\Controller\Html\Import;

/**
 * Accepts the test archives as uploaded files.
 */
final class UploadedArchiveImport extends Import
{
    protected function isUploadedFile(string $filename): bool
    {
        return is_file($filename);
    }
}
