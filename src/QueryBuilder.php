<?php

namespace Statamic\Eloquent;

use Closure;
use Statamic\Query\EloquentQueryBuilder;

abstract class QueryBuilder extends EloquentQueryBuilder
{
    public function where($column, $operator = null, $value = null, $boolean = 'and')
    {
        if ($this->isLikeOnPostgres($column, $operator, func_num_args())) {
            $wrapped = $this->builder->getConnection()->getQueryGrammar()->wrap($this->column($column));

            // Postgres has no LOWER() for non-text types (timestamps, integers, uuids, etc).
            // Casting is a no-op for columns that are already text.
            $this->builder->whereRaw("LOWER(CAST({$wrapped} AS TEXT)) LIKE ?", [mb_strtolower($value)], $boolean);

            return $this;
        }

        return parent::where(...func_get_args());
    }

    private function isLikeOnPostgres($column, $operator, int $args): bool
    {
        return $args > 2
            && ! is_array($column)
            && ! $column instanceof Closure
            && is_string($operator)
            && strtolower($operator) === 'like'
            && $this->builder->getConnection()->getDriverName() === 'pgsql';
    }
}
