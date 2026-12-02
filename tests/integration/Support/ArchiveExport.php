<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Support;

use Genesis\Admin\Controller\Html\Export;

/**
 * Html\Export without sending the file.
 */
final class ArchiveExport extends Export
{
    /**
     * @return array{file: string, name: string, reserved: string}
     */
    public function archive(): array
    {
        $this->authorizeExport();

        return $this->createArchive();
    }
}
