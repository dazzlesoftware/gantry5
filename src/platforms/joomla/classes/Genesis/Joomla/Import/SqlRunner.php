<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Joomla\Import;

use Genesis\Component\Outline\SqlImportValidator;
use Genesis\Joomla\CacheHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Table\Category as CategoryTable;
use Joomla\CMS\Table\Menu as MenuTable;
use Joomla\Database\DatabaseInterface;

/**
 * Runs the statements of an archive's joomla/mysql/custom.sql that SqlImportValidator accepted,
 * in one transaction: the SQL that runs is built from the parsed statements
 * (SqlImportValidator::toSql()), with the site prefix and the quoting of the database driver.
 *
 * Before anything runs, every column must exist in its table, and a REPLACE of a table with
 * client_id may not replace a row of the administrator (an existing row with the same id, or
 * the same menutype, whose client_id is not 0). After the statements, the nested sets of the
 * tables written (menu, categories) are rebuilt and the caches cleaned. Any database error
 * rolls everything back.
 *
 * @package Genesis\Joomla\Import
 */
class SqlRunner
{
    protected DatabaseInterface $db;

    public function __construct(?DatabaseInterface $db = null)
    {
        $this->db = $db ?? Factory::getContainer()->get(DatabaseInterface::class);
    }

    /**
     * @param list<array{type: string, table: string, ignore: bool, columns: list<string>, rows: list<list<string|int|float|null>>, set: array<string, string|int|float|null>, where: array<string, string|int|float|null>, line: int}> $statements
     * @return array{executed: int, rows: int, error: string}
     *         error: why nothing was changed ('' on success)
     */
    public function run(array $statements): array
    {
        $prefix = $this->db->getPrefix();
        $columns = [];

        try {
            foreach ($statements as $statement) {
                $table = $statement['table'];
                $columns[$table] ??= array_map('strtolower', array_keys($this->db->getTableColumns($prefix . $table, false)));
                $used = array_merge($statement['columns'], array_keys($statement['set']), array_keys($statement['where']));
                foreach ($used as $column) {
                    if (!\in_array($column, $columns[$table], true)) {
                        return ['executed' => 0, 'rows' => 0, 'error' => "Line {$statement['line']}: #__{$table} has no column {$column}."];
                    }
                }
                if ($statement['type'] === 'REPLACE' && ($error = $this->replacesAdministratorRows($statement, $prefix . $table)) !== '') {
                    return ['executed' => 0, 'rows' => 0, 'error' => "Line {$statement['line']}: {$error}"];
                }
            }
        } catch (\RuntimeException $e) {
            return ['executed' => 0, 'rows' => 0, 'error' => 'The tables could not be read: ' . $e->getMessage()];
        }

        $quoteName = fn (string $name): string => $this->db->quoteName($name);
        $quote = fn (string $value): string => $this->db->quote($value);

        $executed = $rows = 0;
        $line = 0;
        $this->db->transactionStart();
        try {
            foreach ($statements as $statement) {
                $line = $statement['line'];
                $this->db->setQuery(SqlImportValidator::toSql($statement, $prefix . $statement['table'], $quoteName, $quote))->execute();
                $rows += max(0, (int) $this->db->getAffectedRows());
                $executed++;
            }
            $this->db->transactionCommit();
        } catch (\RuntimeException $e) {
            $this->db->transactionRollback();

            return ['executed' => 0, 'rows' => 0, 'error' => "Line {$line}: the database refused the statement, nothing was changed (" . $e->getMessage() . ').'];
        }

        $tables = array_unique(array_column($statements, 'table'));
        if (\in_array('menu', $tables, true)) {
            (new MenuTable($this->db))->rebuild();
            CacheHelper::cleanMenu();
        }
        if (\in_array('categories', $tables, true)) {
            (new CategoryTable($this->db))->rebuild();
        }
        if (array_intersect(['modules', 'modules_menu'], $tables)) {
            CacheHelper::cleanModules();
        }
        CacheHelper::cleanSystem();

        return ['executed' => $executed, 'rows' => $rows, 'error' => ''];
    }

    /**
     * Why a REPLACE would replace a row of the administrator ('' when it does not).
     *
     * @param array{type: string, table: string, ignore: bool, columns: list<string>, rows: list<list<string|int|float|null>>, set: array<string, string|int|float|null>, where: array<string, string|int|float|null>, line: int} $statement
     */
    protected function replacesAdministratorRows(array $statement, string $table): string
    {
        if (!\in_array($statement['table'], SqlImportValidator::CLIENT_TABLES, true)) {
            return '';
        }

        foreach (['id', 'menutype'] as $key) {
            $index = array_search($key, $statement['columns'], true);
            if ($index === false || ($key === 'menutype' && $statement['table'] !== 'menu_types')) {
                continue;
            }
            $values = array_map(fn (mixed $row): string => $this->db->quote((string) $row[$index]), $statement['rows']);
            $query = $this->db->getQuery(true)
                ->select('COUNT(*)')
                ->from($this->db->quoteName($table))
                ->where($this->db->quoteName($key) . ' IN (' . implode(',', $values) . ')')
                ->where($this->db->quoteName('client_id') . ' <> 0');
            if ((int) $this->db->setQuery($query)->loadResult() > 0) {
                return "REPLACE would replace an administrator row of #__{$statement['table']}.";
            }
        }

        return '';
    }
}
