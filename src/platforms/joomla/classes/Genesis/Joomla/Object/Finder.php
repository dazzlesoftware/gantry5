<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Joomla\Object;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\DatabaseQuery;

/**
 * Class Finder
 * @package Genesis\Joomla\Object
 */
abstract class Finder
{
    /** @var string Table associated with the model. */
    protected string $table = '';
    /** @var string */
    protected string $primaryKey = 'id';
    /** @var \Joomla\Database\DatabaseQuery */
    protected DatabaseQuery $query;
    /** @var Database */
    protected DatabaseInterface $db;
    /** @var int */
    protected int $start = 0;
    /** @var int */
    protected int $limit = 20;
    /** @var bool */
    protected bool $skip = false;

    /**
     * Finder constructor.
     *
     * @param array $options
     */
    public function __construct(array $options = [])
    {
        if (!$this->table) {
            throw new \DomainException('Table name missing from ' . get_class($this));
        }

        $this->db = Factory::getContainer()->get(DatabaseInterface::class);
        $this->query = $this->db->getQuery(true);
        $this->query->from($this->table . ' AS a');

        if ($options) {
            $this->parse($options);
        }
    }

    /**
     * @param array $options
     * @return $this
     */
    public function parse(array $options): static
    {
        foreach ($options as $method => $params) {
            if (method_exists($this, $method)) {
                call_user_func_array([$this, $method], (array) $params);
            }
        }

        return $this;
    }

    /**
     * Set limitstart for the query.
     *
     * @param int $limitstart
     * @return $this
     */
    public function start(int $limitstart = 0): static
    {
        $this->start = (int)$limitstart;

        return $this;
    }

    /**
     * Set limit to the query.
     *
     * @param int $limit
     *
     * @return $this
     */
    public function limit(?int $limit = null): static
    {
        if (null !== $limit) {
            $this->limit = (int)$limit;
        }

        return $this;
    }

    /**
     * Set order by field and direction.
     *
     * This function can be used more than once to chain order by.
     *
     * @param  string $by
     * @param  string|int $direction
     * @param  string $alias
     *
     * @return $this
     */
    public function order(string $by, string|int $direction = 1, string $alias = 'a'): static
    {
        if ($direction === 'RANDOM') {
            $this->query->order('RAND()');

            return $this;
        }

        if (\is_numeric($direction)) {
            $direction = $direction > 0 ? 'ASC' : 'DESC';
        } else {
            $direction = \strtolower((string)$direction) === 'desc' ? 'DESC' : 'ASC';
        }
        $by = (string)$alias . '.' . $this->db->quoteName($by);
        $this->query->order("{$by} {$direction}");

        return $this;
    }

    /**
     * Filter by field.
     *
     * @param  string           $field       Field name.
     * @param  string           $operation   Operation (>|>=|<|<=|=|IN|NOT IN)
     * @param  string|int|array $value       Value.
     *
     * @return $this
     */
    public function where(string $field, string $operation, string|int|array $value): static
    {
        $db = $this->db;
        $operation = \strtoupper($operation);
        switch ($operation)
        {
            case '>':
            case '>=':
            case '<':
            case '<=':
            case '=':
                // Quote all non integer values.
                $value = (string)(int)$value === (string)$value ? (int)$value : $db->quote($value);
                $this->query->where("{$this->db->quoteName($field)} {$operation} {$value}");
                break;
            case 'BETWEEN':
            case 'NOT BETWEEN':
                list($a, $b) = (array) $value;
                // Quote all non integer values.
                $a = (string)(int)$a === (string)$a ? (int)$a : $db->quote($a);
                $b = (string)(int)$b === (string)$b ? (int)$b : $db->quote($b);
                $this->query->where("{$this->db->quoteName($field)} {$operation} {$a} AND {$b}");
                break;
            case 'IN':
            case 'NOT IN':
                $value = (array) $value;
                if (empty($value)) {
                    // WHERE field IN (nothing).
                    $this->query->where('0');
                } else {
                    // Quote all non integer values.
                    array_walk($value, static function (mixed &$value) use ($db): void { $value = (string)(int)$value === (string)$value ? (int)$value : $db->quote($value); });
                    $list = \implode(',', $value);
                    $this->query->where("{$this->db->quoteName($field)} {$operation} ({$list})");
                }
                break;
        }

        return $this;
    }

    /**
     * Get items.
     *
     * Derived classes should generally override this function to return correct objects.
     *
     * @return array
     */
    public function find(): array|Collection
    {
        if ($this->skip) {
            return [];
        }

        $baseQuery = clone $this->query;
        $this->prepare();
        $query = $this->query;
        $this->query = $baseQuery;

        $query->select('a.' . $this->primaryKey);
        $this->db->setQuery($query, $this->start, $this->limit);

        return $this->db->loadColumn() ?: [];
    }

    /**
     * Count items.
     *
     * @return int
     */
    public function count(): int
    {
        $baseQuery = clone $this->query;
        $this->prepare();
        $query = $this->query;
        $this->query = $baseQuery;

        $query->select('COUNT(*)');
        $this->db->setQuery($query);

        return (int)$this->db->loadResult();
    }

    /**
     * Override to include common where rules.
     *
     * @return void
     */
    protected function prepare(): void
    {
    }
}
