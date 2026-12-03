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
 * check() runs before the import writes anything (Importer): every column must exist in its
 * table, every parent_id of a menu item or a category must be an existing site item or one the
 * file inserts before, and field values may only belong to article, category and contact fields
 * (not to user fields). run() checks again, runs the statements, rebuilds the nested sets of the
 * tables written (menu, categories) in the same transaction, and rolls everything back on a
 * database error or a failed rebuild. Caches are cleaned after the commit.
 *
 * @package Genesis\Joomla\Import
 */
class SqlRunner
{
    /** Field contexts whose values an import may write (#__fields.context). */
    public const FIELD_CONTEXTS = ['com_content.article', 'com_content.categories', 'com_contact.contact', 'com_contact.mail', 'com_contact.categories'];

    protected DatabaseInterface $db;

    public function __construct(?DatabaseInterface $db = null)
    {
        $this->db = $db ?? Factory::getContainer()->get(DatabaseInterface::class);
    }

    /**
     * Why the statements cannot run on this site ('' when they can).
     *
     * @param list<array{type: string, table: string, ignore: bool, columns: list<string>, rows: list<list<string|int|float|null>>, set: array<string, string|int|float|null>, where: array<string, string|int|float|null>, line: int}> $statements
     */
    public function check(array $statements): string
    {
        $prefix = $this->db->getPrefix();
        $columns = [];
        $inserted = [];

        try {
            foreach ($statements as $statement) {
                $table = $statement['table'];
                $line = $statement['line'];
                $columns[$table] ??= array_map('strtolower', array_keys($this->db->getTableColumns($prefix . $table, false)));
                $used = array_merge($statement['columns'], array_keys($statement['set']), array_keys($statement['where']));
                foreach ($used as $column) {
                    if (!\in_array($column, $columns[$table], true)) {
                        return "Line {$line}: #__{$table} has no column {$column}.";
                    }
                }

                if (\in_array($table, SqlImportValidator::NESTED_TABLES, true)) {
                    $parents = $this->values($statement, 'parent_id');
                    $missing = array_diff($parents, $inserted[$table] ?? [], $this->existing($table, $parents));
                    if ($missing) {
                        return "Line {$line}: #__{$table} has no item " . \implode(', ', $missing) . ' (parent_id).';
                    }
                    $inserted[$table] = array_merge($inserted[$table] ?? [], $this->values($statement, 'id'));
                }

                if ($table === 'fields_values') {
                    $fields = $this->values($statement, 'field_id');
                    $allowed = $this->fieldsOfContexts($fields);
                    $refused = array_diff($fields, $allowed);
                    if ($refused) {
                        return "Line {$line}: field " . \implode(', ', $refused) . ' is not an article, category or contact field of this site.';
                    }
                }
            }
        } catch (\RuntimeException $e) {
            return 'The tables could not be read: ' . $e->getMessage();
        }

        return '';
    }

    /**
     * @param list<array{type: string, table: string, ignore: bool, columns: list<string>, rows: list<list<string|int|float|null>>, set: array<string, string|int|float|null>, where: array<string, string|int|float|null>, line: int}> $statements
     * @return array{executed: int, rows: int, error: string}
     *         error: why nothing was changed ('' on success)
     */
    public function run(array $statements): array
    {
        if (($error = $this->check($statements)) !== '') {
            return ['executed' => 0, 'rows' => 0, 'error' => $error];
        }

        $prefix = $this->db->getPrefix();
        $quoteName = fn (string $name): string => $this->db->quoteName($name);
        $quote = fn (string $value): string => $this->db->quote($value);
        $tables = array_unique(array_column($statements, 'table'));

        $executed = $rows = 0;
        $line = 0;
        $this->db->transactionStart();
        try {
            foreach ($statements as $statement) {
                $line = $statement['line'];
                $this->db->setQuery(SqlImportValidator::toSql($statement, $prefix . $statement['table'], $quoteName, $quote))->execute();
                $rows += \max(0, (int) $this->db->getAffectedRows());
                $executed++;
            }

            // The nested sets are part of the change: a rebuild that fails undoes the statements.
            $line = 0;
            if (\in_array('menu', $tables, true) && (new MenuTable($this->db))->rebuild() === false) {
                throw new \RuntimeException('the menu tree could not be rebuilt');
            }
            if (\in_array('categories', $tables, true) && (new CategoryTable($this->db))->rebuild() === false) {
                throw new \RuntimeException('the category tree could not be rebuilt');
            }

            $this->db->transactionCommit();
        } catch (\RuntimeException $e) {
            $this->db->transactionRollback();

            return ['executed' => 0, 'rows' => 0, 'error' => ($line ? "Line {$line}: the database refused the statement" : 'The import failed')
                . ', nothing was changed (' . $e->getMessage() . ').'];
        }

        if (\in_array('menu', $tables, true)) {
            CacheHelper::cleanMenu();
        }
        if (array_intersect(['modules', 'modules_menu'], $tables)) {
            CacheHelper::cleanModules();
        }
        CacheHelper::cleanSystem();

        return ['executed' => $executed, 'rows' => $rows, 'error' => ''];
    }

    /**
     * The integer values of a column in a statement (inserted rows, SET and WHERE).
     *
     * @param array{type: string, table: string, ignore: bool, columns: list<string>, rows: list<list<string|int|float|null>>, set: array<string, string|int|float|null>, where: array<string, string|int|float|null>, line: int} $statement
     * @return list<int>
     */
    protected function values(array $statement, string $column): array
    {
        $values = [];
        $index = array_search($column, $statement['columns'], true);
        if ($index !== false) {
            foreach ($statement['rows'] as $row) {
                $values[] = (int) $row[$index];
            }
        }
        foreach (['set', 'where'] as $part) {
            if (\array_key_exists($column, $statement[$part])) {
                $values[] = (int) $statement[$part][$column];
            }
        }

        return array_values(array_unique($values));
    }

    /**
     * The ids among $ids of existing site items of a nested-set table (the root node included).
     *
     * @param list<int> $ids
     * @return list<int>
     */
    protected function existing(string $table, array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $query = $this->db->getQuery(true)
            ->select($this->db->quoteName('id'))
            ->from($this->db->quoteName('#__' . $table))
            ->where($this->db->quoteName('id') . ' IN (' . \implode(',', array_map('intval', $ids)) . ')');
        if ($table === 'menu') {
            $query->where($this->db->quoteName('client_id') . ' = 0');
        }

        return array_map('intval', (array) $this->db->setQuery($query)->loadColumn());
    }

    /**
     * The ids among $ids of fields of the allowed contexts (FIELD_CONTEXTS).
     *
     * @param list<int> $ids
     * @return list<int>
     */
    protected function fieldsOfContexts(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $contexts = array_map(fn (string $context): string => $this->db->quote($context), static::FIELD_CONTEXTS);
        $query = $this->db->getQuery(true)
            ->select($this->db->quoteName('id'))
            ->from($this->db->quoteName('#__fields'))
            ->where($this->db->quoteName('id') . ' IN (' . \implode(',', array_map('intval', $ids)) . ')')
            ->where($this->db->quoteName('context') . ' IN (' . \implode(',', $contexts) . ')');

        return array_map('intval', (array) $this->db->setQuery($query)->loadColumn());
    }
}
