<?php

namespace Statamic\Eloquent\Database;

use Illuminate\Database\Eloquent\Model as Eloquent;

class BaseModel extends Eloquent
{
    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->setTable(config('statamic.eloquent-driver.table_prefix', '').$this->getTable());

        if ($connection = config('statamic.eloquent-driver.connection', false)) {
            $this->setConnection($connection);
        }
    }

    /**
     * MySQL's json and PostgreSQL's jsonb columns don't keep object keys in the order they were written, so a value
     * read back can differ from the one being saved in key order alone. Eloquent compares JSON casts strictly and
     * would write the row again, so on those connections compare them regardless of key order.
     */
    public function originalIsEquivalent($key)
    {
        if (! $this->hasCast($key, ['array', 'json', 'object', 'collection']) || ! $this->connectionReordersJsonKeys()) {
            return parent::originalIsEquivalent($key);
        }

        $attribute = $this->attributes[$key] ?? null;
        $original = $this->original[$key] ?? null;

        if (! is_string($attribute) || ! is_string($original)) {
            return parent::originalIsEquivalent($key);
        }

        return $this->sortKeys($this->fromJson($attribute)) === $this->sortKeys($this->fromJson($original));
    }

    private function connectionReordersJsonKeys(): bool
    {
        $connection = $this->getConnection();

        // MariaDB stores JSON as text, which keeps the key order, even when it's connected to with the mysql driver.
        return match ($connection->getDriverName()) {
            'mysql' => ! $connection->isMaria(),
            'pgsql' => true,
            default => false,
        };
    }

    private function sortKeys($value)
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(fn ($item) => $this->sortKeys($item), $value);
    }
}
