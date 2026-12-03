<?php

declare(strict_types=1);

namespace Genesis\Joomla\Import;

use Genesis\Component\Outline\MenuImportStore;
use Genesis\Tests\Integration\Support\MemoryMenuStore;

/**
 * The Joomla MenuStore and SqlRunner (src/platforms/joomla/classes/Genesis/Joomla/Import/) as
 * the Joomla Importer uses them, for JoomlaImportTest (in its own PHP process):
 *
 * - MenuStore: the site menus of $GLOBALS['joomla_test_menus'] (a MemoryMenuStore).
 * - SqlRunner: records the statements it is given in $GLOBALS['joomla_test_sql'] and answers
 *   $GLOBALS['joomla_test_sql_error'] as its error ('' : success, every statement changed 1 row).
 */
final class MenuStore implements MenuImportStore
{
    private MemoryMenuStore $site;

    public function __construct()
    {
        $this->site = $GLOBALS['joomla_test_menus'];
    }

    public function rootId(): int
    {
        return $this->site->rootId();
    }

    public function menuTypeExists(string $menutype): bool
    {
        return $this->site->menuTypeExists($menutype);
    }

    public function createMenuType(string $menutype, string $title, string $description): void
    {
        $this->site->createMenuType($menutype, $title, $description);
    }

    public function items(?string $menutype = null): array
    {
        return $this->site->items($menutype);
    }

    public function aliasTaken(int $parentId, string $alias, string $language): bool
    {
        return $this->site->aliasTaken($parentId, $alias, $language);
    }

    public function componentId(string $element): ?int
    {
        return $this->site->componentId($element);
    }

    public function accessLevelExists(int $access): bool
    {
        return $this->site->accessLevelExists($access);
    }

    public function createItem(array $data): array
    {
        return $this->site->createItem($data);
    }

    public function updateParams(int $id, array $params): void
    {
        $this->site->updateParams($id, $params);
    }

    public function assignStyle(int $itemId, int $styleId): int
    {
        return $this->site->assignStyle($itemId, $styleId);
    }

    public function cleanCache(): void
    {
        $this->site->cleanCache();
    }
}

final class SqlRunner
{
    /**
     * @param list<array<string, mixed>> $statements
     */
    public function check(array $statements): string
    {
        return (string) ($GLOBALS['joomla_test_sql_check_error'] ?? '');
    }

    /**
     * @param list<array<string, mixed>> $statements
     * @return array{executed: int, rows: int, error: string}
     */
    public function run(array $statements): array
    {
        $GLOBALS['joomla_test_sql'][] = $statements;
        $error = (string) $GLOBALS['joomla_test_sql_error'];

        return $error === ''
            ? ['executed' => \count($statements), 'rows' => \count($statements), 'error' => '']
            : ['executed' => 0, 'rows' => 0, 'error' => $error];
    }
}

$GLOBALS['joomla_test_menus'] = new MemoryMenuStore();
$GLOBALS['joomla_test_sql'] = [];
$GLOBALS['joomla_test_sql_error'] = '';
