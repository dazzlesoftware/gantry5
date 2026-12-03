<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Component\Outline;

/**
 * Parses and validates the SQL of an import archive (joomla/mysql/custom.sql) before any of it
 * runs. The SQL is never sent to the database as it is: every accepted statement is parsed into
 * its table, columns and literal values, and the platform builds and runs its own statement from
 * them (Genesis\Joomla\Import\SqlRunner), so the database never sees a comment, an expression or
 * a second statement of the archive.
 *
 * Accepted, and nothing else (keywords in any case):
 *
 *   INSERT [IGNORE] INTO `#__table` (`col`, ...) VALUES (literal, ...)[, (literal, ...)]... ;
 *   UPDATE `#__table` SET `col` = literal[, `col` = literal]... WHERE `key` = literal[ AND `key` = literal] ;
 *
 * - The table is written in backticks with the site prefix placeholder (`#__name`, lower case)
 *   and is one of TABLES. Columns are plain names (backticks optional), listed once.
 * - A literal is a string ('...' or "...", MySQL escapes), a decimal number (optionally negative,
 *   with a fraction or exponent) or NULL. No functions (LOAD_FILE, SLEEP, BENCHMARK, ...), user
 *   variables, sub-queries, hexadecimal or bit literals, column references or operators.
 * - An UPDATE changes one row: its WHERE clause compares exactly the key columns of the table
 *   (KEY_COLUMNS, e.g. `id`) with values, and it does not set them. REPLACE is refused (it would
 *   delete and replace existing rows of the site); INSERT IGNORE keeps existing rows.
 * - Rows of the nested-set tables (menu, categories) are placed by their parent_id only (an INSERT
 *   names a parent_id of 1 or more and no lft, rgt or level; the rebuild after the statements
 *   computes them and the path); the runner checks that every parent exists or is inserted by the
 *   file, so every item is reached by the rebuild.
 * - Menu items: link is empty, an internal "index.php?..." or an http(s) URL (no javascript: or
 *   data: URLs); home stays 0 (the home page of the site is not changed by an import).
 * - Rows of the nested-set tables (menu, categories) may not use id 0 or 1 (the root node);
 *   asset_id may only be 0 or NULL (assets are not imported); client_id may only be 0 (site),
 *   and an UPDATE of a table with client_id only changes site rows (the runner adds
 *   "AND client_id = 0"). id, lft, rgt, level and path are not changed by an UPDATE.
 * - Comments ("# ...", "-- ...") are allowed only on their own between statements; a comment
 *   inside a statement and every block comment (also MySQL's executable /*! ... *\/) are refused.
 * - Outside string literals only ASCII letters, digits, spaces, tabs, line breaks and the
 *   characters ( ) , ; = ` (and - . in numbers) are accepted (no NUL byte, no other control character, no
 *   Unicode look-alike of a quote or a semicolon); the file must be valid UTF-8.
 * - Everything else is refused: other statements (SELECT, SET, TRUNCATE, DELETE, DROP, ALTER,
 *   CREATE, LOAD DATA, CALL, ...), INSERT ... SELECT, ON DUPLICATE KEY UPDATE, INTO OUTFILE.
 *
 * One refused statement refuses the whole file (validate() returns every reason).
 *
 * @package Genesis\Component\Outline
 */
class SqlImportValidator
{
    /** Tables (without the prefix) statements may write to. */
    public const TABLES = [
        'categories',
        'contact_details',
        'content',
        'content_frontpage',
        'fields_values',
        'menu',
        'menu_types',
        'modules',
        'modules_menu',
        'workflow_associations',
    ];

    /** Nested-set tables: their root node (id 1) is never written; they are rebuilt afterwards. */
    public const NESTED_TABLES = ['categories', 'menu'];

    /** Tables with a client_id column (0: site, 1: administrator). */
    public const CLIENT_TABLES = ['menu', 'menu_types', 'modules'];

    /** Columns an UPDATE never sets. */
    public const PROTECTED_COLUMNS = ['id', 'lft', 'rgt', 'level', 'path'];

    /** Columns of the nested-set tables that the rebuild computes: an INSERT does not name them (path, NOT NULL, may be given: the rebuild replaces it). */
    public const TREE_COLUMNS = ['lft', 'rgt', 'level'];

    /** The key of each table: an UPDATE compares exactly these columns (one row). */
    public const KEY_COLUMNS = [
        'categories' => ['id'],
        'contact_details' => ['id'],
        'content' => ['id'],
        'content_frontpage' => ['content_id'],
        'fields_values' => ['field_id', 'item_id'],
        'menu' => ['id'],
        'menu_types' => ['id'],
        'modules' => ['id'],
        'modules_menu' => ['moduleid', 'menuid'],
        'workflow_associations' => ['item_id', 'extension'],
    ];

    /** Largest SQL file accepted (bytes). */
    public const MAX_SIZE = 16 * 1024 * 1024;

    /** Most statements accepted in a file. */
    public const MAX_STATEMENTS = 10000;

    /** @var list<array{0: string, 1: string|null, 2: int}> type, value, line */
    private array $tokens = [];
    private int $pos = 0;

    /**
     * Validates a SQL file.
     *
     * @return array{statements: list<array{type: string, table: string, ignore: bool, columns: list<string>, rows: list<list<string|int|float|null>>, set: array<string, string|int|float|null>, where: array<string, string|int|float|null>, line: int}>, errors: list<string>}
     *         statements: the parsed statements (empty when there is an error or none), errors: why the
     *         file or its statements are refused ("Line N: ...")
     */
    public function validate(string $sql): array
    {
        if (\strlen($sql) > static::MAX_SIZE) {
            return ['statements' => [], 'errors' => ['The SQL file is larger than ' . (static::MAX_SIZE >> 20) . ' MB.']];
        }

        if (\str_starts_with($sql, "\xEF\xBB\xBF")) {
            $sql = \substr($sql, 3);
        }

        if (!\preg_match('//u', $sql)) {
            return ['statements' => [], 'errors' => ['The SQL file is not valid UTF-8.']];
        }

        try {
            $statements = $this->tokenize($sql);
        } catch (\UnexpectedValueException $e) {
            return ['statements' => [], 'errors' => [$e->getMessage()]];
        }

        if (\count($statements) > static::MAX_STATEMENTS) {
            return ['statements' => [], 'errors' => ['The SQL file has more than ' . static::MAX_STATEMENTS . ' statements.']];
        }

        $parsed = [];
        $errors = [];
        foreach ($statements as $tokens) {
            $line = $tokens[0][2];
            try {
                $parsed[] = $this->parseStatement($tokens);
            } catch (\UnexpectedValueException $e) {
                $errors[] = "Line {$line}: " . $e->getMessage();
            }
        }

        return ['statements' => $errors ? [] : $parsed, 'errors' => $errors];
    }

    /**
     * The SQL that runs for a validated statement (validate()), built from its parts only: the
     * table and columns are quoted names, every value is quoted by the database driver (strings),
     * written as a number or NULL. An UPDATE of a table with client_id only changes site rows,
     * an UPDATE of a nested-set table never the root node.
     *
     * @param array{type: string, table: string, ignore: bool, columns: list<string>, rows: list<list<string|int|float|null>>, set: array<string, string|int|float|null>, where: array<string, string|int|float|null>, line: int} $statement
     * @param string $table the table name with the site prefix
     * @param callable(string): string $quoteName quotes a table or column name
     * @param callable(string): string $quote quotes and escapes a string value
     */
    public static function toSql(array $statement, string $table, callable $quoteName, callable $quote): string
    {
        $value = static function (string|int|float|null $value) use ($quote): string {
            if ($value === null) {
                return 'NULL';
            }
            if (\is_int($value)) {
                return (string) $value;
            }
            if (\is_float($value)) {
                // The shortest form that reads back as the same number (serialize_precision).
                return \is_finite($value) ? (string) json_encode($value) : 'NULL';
            }

            return $quote($value);
        };
        $pairs = static function (array $values, string $glue) use ($quoteName, $value): string {
            $sql = [];
            foreach ($values as $column => $item) {
                $sql[] = $quoteName((string) $column) . ' = ' . $value($item);
            }

            return \implode($glue, $sql);
        };

        if ($statement['type'] === 'UPDATE') {
            $sql = 'UPDATE ' . $quoteName($table) . ' SET ' . $pairs($statement['set'], ', ') . ' WHERE ' . $pairs($statement['where'], ' AND ');
            if (\in_array($statement['table'], static::CLIENT_TABLES, true)) {
                $sql .= ' AND ' . $quoteName('client_id') . ' = 0';
            }
            if (\in_array($statement['table'], static::NESTED_TABLES, true)) {
                $sql .= ' AND ' . $quoteName('id') . ' > 1';
            }

            return $sql;
        }

        $rows = [];
        foreach ($statement['rows'] as $row) {
            $rows[] = '(' . \implode(', ', array_map($value, $row)) . ')';
        }

        return ($statement['ignore'] ? 'INSERT IGNORE' : 'INSERT')
            . ' INTO ' . $quoteName($table)
            . ' (' . \implode(', ', array_map($quoteName, $statement['columns'])) . ')'
            . ' VALUES ' . \implode(', ', $rows);
    }

    /**
     * Splits the SQL into statements of tokens: [type, value, line]. Types: word, ident (in
     * backticks), string, number, punct ("(", ")", ",", "=").
     *
     * @return list<list<array{0: string, 1: string|null, 2: int}>>
     */
    protected function tokenize(string $sql): array
    {
        $statements = [];
        $current = [];
        $line = 1;
        $n = \strlen($sql);
        $i = 0;

        while ($i < $n) {
            $c = $sql[$i];

            if ($c === "\n") {
                $line++;
                $i++;
                continue;
            }
            if ($c === ' ' || $c === "\t" || $c === "\r") {
                $i++;
                continue;
            }

            // Comments: only on their own between statements.
            $dashComment = $c === '-' && ($sql[$i + 1] ?? '') === '-' && \in_array($sql[$i + 2] ?? "\n", [' ', "\t", "\n", "\r"], true);
            if ($c === '#' || $dashComment) {
                if ($current) {
                    throw new \UnexpectedValueException("Line {$line}: a comment inside a statement is not allowed.");
                }
                $end = \strpos($sql, "\n", $i);
                $i = $end === false ? $n : $end;
                continue;
            }
            if ($c === '/' && ($sql[$i + 1] ?? '') === '*') {
                throw new \UnexpectedValueException("Line {$line}: block comments (/* ... */) are not allowed.");
            }

            if ($c === ';') {
                if ($current) {
                    $statements[] = $current;
                    $current = [];
                }
                $i++;
                continue;
            }

            if ($c === "'" || $c === '"') {
                [$value, $i, $lines] = $this->readString($sql, $i, $line);
                $current[] = ['string', $value, $line];
                $line += $lines;
                continue;
            }

            if ($c === '`') {
                $end = \strpos($sql, '`', $i + 1);
                if ($end === false) {
                    throw new \UnexpectedValueException("Line {$line}: unterminated identifier.");
                }
                $name = \substr($sql, $i + 1, $end - $i - 1);
                if (!\preg_match('/^(#__)?[A-Za-z0-9_]+$/D', $name)) {
                    throw new \UnexpectedValueException("Line {$line}: invalid identifier.");
                }
                $current[] = ['ident', $name, $line];
                $i = $end + 1;
                continue;
            }

            if (\preg_match('/\G-?(\d+(\.\d*)?|\.\d+)([eE][+-]?\d+)?/A', $sql, $m, 0, $i) && !($c === '-' && $current && \in_array(end($current)[0], ['number', 'string', 'ident', 'word'], true))) {
                $next = $sql[$i + \strlen($m[0])] ?? '';
                if ($next !== '' && \preg_match('/[A-Za-z0-9_]/', $next)) {
                    throw new \UnexpectedValueException("Line {$line}: invalid number.");
                }
                $current[] = ['number', $m[0], $line];
                $i += \strlen($m[0]);
                continue;
            }

            if (\preg_match('/\G[A-Za-z_][A-Za-z0-9_]*/A', $sql, $m, 0, $i)) {
                $current[] = ['word', $m[0], $line];
                $i += \strlen($m[0]);
                continue;
            }

            if (strpbrk($c, '(),=') !== false) {
                $current[] = ['punct', $c, $line];
                $i++;
                continue;
            }

            $shown = \ord($c) < 0x20 || \ord($c) > 0x7e ? sprintf('byte 0x%02X', \ord($c)) : "'{$c}'";
            throw new \UnexpectedValueException("Line {$line}: unexpected {$shown} outside a string.");
        }

        if ($current) {
            $statements[] = $current;
        }

        return $statements;
    }

    /**
     * Reads a string literal (MySQL rules: backslash escapes, a doubled quote is a quote).
     *
     * @return array{0: string, 1: int, 2: int} value, position after the literal, line breaks in it
     */
    protected function readString(string $sql, int $i, int $line): array
    {
        static $escapes = ['0' => "\0", 'b' => "\x08", 'n' => "\n", 'r' => "\r", 't' => "\t", 'Z' => "\x1A", '%' => '\\%', '_' => '\\_'];

        $quote = $sql[$i];
        $n = \strlen($sql);
        $value = '';
        $i++;
        while ($i < $n) {
            $c = $sql[$i];
            if ($c === '\\') {
                if ($i + 1 >= $n) {
                    break;
                }
                $next = $sql[$i + 1];
                $value .= $escapes[$next] ?? $next;
                $i += 2;
                continue;
            }
            if ($c === $quote) {
                if (($sql[$i + 1] ?? '') === $quote) {
                    $value .= $quote;
                    $i += 2;
                    continue;
                }

                return [$value, $i + 1, substr_count($value, "\n")];
            }
            $value .= $c;
            $i++;
        }

        throw new \UnexpectedValueException("Line {$line}: unterminated string.");
    }

    /**
     * @param list<array{0: string, 1: string|null, 2: int}> $tokens
     * @return array{type: string, table: string, ignore: bool, columns: list<string>, rows: list<list<string|int|float|null>>, set: array<string, string|int|float|null>, where: array<string, string|int|float|null>, line: int}
     */
    protected function parseStatement(array $tokens): array
    {
        $this->tokens = $tokens;
        $this->pos = 0;

        $statement = ['type' => '', 'table' => '', 'ignore' => false, 'columns' => [], 'rows' => [], 'set' => [], 'where' => [], 'line' => $tokens[0][2]];
        $keyword = $this->keyword();

        switch ($keyword) {
            case 'INSERT':
            case 'REPLACE':
                $statement['type'] = $keyword;
                if ($keyword === 'INSERT' && $this->acceptKeyword('IGNORE')) {
                    $statement['ignore'] = true;
                }
                $this->expectKeyword('INTO');
                $statement['table'] = $this->table();
                $statement['columns'] = $this->columnList();
                $this->expectKeyword('VALUES');
                do {
                    $row = $this->valueList();
                    if (\count($row) !== \count($statement['columns'])) {
                        throw new \UnexpectedValueException('the number of values does not match the number of columns.');
                    }
                    $statement['rows'][] = $row;
                } while ($this->acceptPunct(','));
                break;

            case 'UPDATE':
                $statement['type'] = 'UPDATE';
                $statement['table'] = $this->table();
                $this->expectKeyword('SET');
                do {
                    [$column, $value] = $this->assignment();
                    if (\array_key_exists($column, $statement['set'])) {
                        throw new \UnexpectedValueException("column {$column} is set twice.");
                    }
                    $statement['set'][$column] = $value;
                } while ($this->acceptPunct(','));
                if (!$this->acceptKeyword('WHERE')) {
                    throw new \UnexpectedValueException('UPDATE needs a WHERE clause.');
                }
                do {
                    [$column, $value] = $this->assignment();
                    if (\array_key_exists($column, $statement['where'])) {
                        throw new \UnexpectedValueException("column {$column} is compared twice.");
                    }
                    $statement['where'][$column] = $value;
                } while ($this->acceptKeyword('AND'));
                break;

            default:
                throw new \UnexpectedValueException('only INSERT and UPDATE statements are allowed' . ($keyword !== '' ? " (found {$keyword})." : '.'));
        }

        if ($this->pos < \count($this->tokens)) {
            $token = $this->tokens[$this->pos];
            throw new \UnexpectedValueException('unexpected ' . ($token[0] === 'string' ? 'string' : "\"{$token[1]}\"") . ' after the statement.');
        }

        $this->checkRules($statement);

        return $statement;
    }

    /**
     * The rules on the values of the tables (root nodes, assets, clients).
     *
     * @param array{type: string, table: string, ignore: bool, columns: list<string>, rows: list<list<string|int|float|null>>, set: array<string, string|int|float|null>, where: array<string, string|int|float|null>, line: int} $statement
     */
    protected function checkRules(array $statement): void
    {
        $table = $statement['table'];
        $nested = \in_array($table, static::NESTED_TABLES, true);

        if ($statement['type'] === 'REPLACE') {
            throw new \UnexpectedValueException('REPLACE is not allowed (it deletes and replaces existing rows of the site); use INSERT IGNORE.');
        }

        $check = static function (string $column, mixed $value) use ($table, $nested): void {
            if ($nested && $column === 'id' && (int) $value <= 1) {
                throw new \UnexpectedValueException("the root node (id 0 or 1) of #__{$table} cannot be written.");
            }
            if ($column === 'asset_id' && $value !== null && (string) $value !== '0') {
                throw new \UnexpectedValueException('asset_id can only be 0 or NULL (assets are not imported).');
            }
            if ($column === 'client_id' && (string) $value !== '0') {
                throw new \UnexpectedValueException('client_id can only be 0 (site).');
            }
            if ($nested && $column === 'parent_id' && (!\is_int($value) || $value < 1)) {
                throw new \UnexpectedValueException("parent_id of #__{$table} must be the id of an item (1 or more).");
            }
            if ($table === 'menu' && $column === 'home' && (string) $value !== '0') {
                throw new \UnexpectedValueException('home can only be 0 (the home page of the site is not changed by an import).');
            }
            if ($table === 'menu' && $column === 'link'
                && !($value === null || $value === '' || (\is_string($value) && \preg_match('#^(index\.php\?|https?://)[^\s\x00-\x1f]*$#iD', $value)))) {
                throw new \UnexpectedValueException('a menu item link can only be "index.php?..." or an http(s) URL.');
            }
        };


        foreach ($statement['rows'] as $row) {
            foreach ($statement['columns'] as $index => $column) {
                $check($column, $row[$index]);
            }
        }

        foreach ($statement['set'] as $column => $value) {
            if (\in_array($column, static::PROTECTED_COLUMNS, true)) {
                throw new \UnexpectedValueException("UPDATE cannot change {$column}.");
            }
            $check($column, $value);
        }

        if ($nested && $statement['type'] === 'INSERT') {
            foreach ($statement['columns'] as $column) {
                if (\in_array($column, static::TREE_COLUMNS, true)) {
                    throw new \UnexpectedValueException("{$column} of #__{$table} is computed by the import (items are placed by parent_id).");
                }
            }
            if (!\in_array('parent_id', $statement['columns'], true)) {
                throw new \UnexpectedValueException("an item of #__{$table} needs a parent_id.");
            }
        }

        if ($statement['type'] === 'UPDATE') {
            $keys = static::KEY_COLUMNS[$table];
            $where = array_keys($statement['where']);
            $sorted = $keys;
            sort($where);
            sort($sorted);
            if ($where !== $sorted) {
                throw new \UnexpectedValueException("an UPDATE of #__{$table} changes one row: WHERE compares exactly " . \implode(' and ', $keys) . '.');
            }
            foreach ($statement['where'] as $column => $value) {
                if ($column === 'extension' ? !\is_string($value) : (!\is_int($value) || $value < 1)) {
                    throw new \UnexpectedValueException("{$column} in WHERE must be " . ($column === 'extension' ? 'a string.' : 'an id (1 or more).'));
                }
                if ($column === 'id' && $nested && $value <= 1) {
                    throw new \UnexpectedValueException("the root node (id 0 or 1) of #__{$table} cannot be written.");
                }
            }
            foreach ($keys as $key) {
                if (\array_key_exists($key, $statement['set'])) {
                    throw new \UnexpectedValueException("UPDATE cannot change {$key}.");
                }
            }
        }
    }

    protected function keyword(): string
    {
        $token = $this->tokens[$this->pos] ?? null;
        if ($token === null || $token[0] !== 'word') {
            return '';
        }
        $this->pos++;

        return \strtoupper((string) $token[1]);
    }

    protected function acceptKeyword(string $keyword): bool
    {
        $token = $this->tokens[$this->pos] ?? null;
        if ($token !== null && $token[0] === 'word' && \strtoupper((string) $token[1]) === $keyword) {
            $this->pos++;

            return true;
        }

        return false;
    }

    protected function expectKeyword(string $keyword): void
    {
        if (!$this->acceptKeyword($keyword)) {
            throw new \UnexpectedValueException("{$keyword} expected.");
        }
    }

    protected function acceptPunct(string $char): bool
    {
        $token = $this->tokens[$this->pos] ?? null;
        if ($token !== null && $token[0] === 'punct' && $token[1] === $char) {
            $this->pos++;

            return true;
        }

        return false;
    }

    protected function expectPunct(string $char): void
    {
        if (!$this->acceptPunct($char)) {
            throw new \UnexpectedValueException("\"{$char}\" expected.");
        }
    }

    /**
     * The table: `#__name` of the allowed tables.
     */
    protected function table(): string
    {
        $token = $this->tokens[$this->pos] ?? null;
        $name = $token !== null && $token[0] === 'ident' ? (string) $token[1] : '';
        if (!\preg_match('/^#__([a-z0-9_]+)$/D', $name, $m)) {
            throw new \UnexpectedValueException('the table must be written as `#__name` (the site prefix placeholder in backticks).');
        }
        if (!\in_array($m[1], static::TABLES, true)) {
            throw new \UnexpectedValueException("the table #__{$m[1]} is not allowed.");
        }
        $this->pos++;

        return $m[1];
    }

    protected function column(): string
    {
        $token = $this->tokens[$this->pos] ?? null;
        if ($token === null || !\in_array($token[0], ['word', 'ident'], true) || !\preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', (string) $token[1])) {
            throw new \UnexpectedValueException('column name expected.');
        }
        $this->pos++;

        return \strtolower((string) $token[1]);
    }

    /**
     * @return list<string>
     */
    protected function columnList(): array
    {
        $this->expectPunct('(');
        $columns = [];
        do {
            $column = $this->column();
            if (\in_array($column, $columns, true)) {
                throw new \UnexpectedValueException("column {$column} is listed twice.");
            }
            $columns[] = $column;
        } while ($this->acceptPunct(','));
        $this->expectPunct(')');

        return $columns;
    }

    /**
     * @return list<string|int|float|null>
     */
    protected function valueList(): array
    {
        $this->expectPunct('(');
        $values = [];
        do {
            $values[] = $this->literal();
        } while ($this->acceptPunct(','));
        $this->expectPunct(')');

        return $values;
    }

    /**
     * @return array{0: string, 1: string|int|float|null}
     */
    protected function assignment(): array
    {
        $column = $this->column();
        $this->expectPunct('=');

        return [$column, $this->literal()];
    }

    /**
     * A literal: string, number or NULL. Numbers are returned as int or float.
     */
    protected function literal(): string|int|float|null
    {
        $token = $this->tokens[$this->pos] ?? null;
        if ($token === null) {
            throw new \UnexpectedValueException('value expected.');
        }

        if ($token[0] === 'string') {
            $this->pos++;

            return (string) $token[1];
        }

        if ($token[0] === 'number') {
            $this->pos++;
            $number = (string) $token[1];

            if (\preg_match('/^-?\d+$/D', $number) && \strlen(\ltrim($number, '-')) < 19) {
                return (int) $number;
            }
            $float = (float) $number;
            if (!is_finite($float)) {
                throw new \UnexpectedValueException('number out of range.');
            }

            return $float;
        }

        if ($token[0] === 'word' && \strtoupper((string) $token[1]) === 'NULL') {
            $this->pos++;

            return null;
        }

        throw new \UnexpectedValueException('only literal values (strings, numbers, NULL) are allowed' . ($token[0] === 'word' ? " (found {$token[1]})." : '.'));
    }
}
