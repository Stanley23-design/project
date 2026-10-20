<?php

namespace App\Queries;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** SQL dialect details for trusted internal JSON projections, never user SQL. */
class JsonRows
{
    public static function source(string $tableAlias, string $jsonColumn, string $path, string $rowAlias): string
    {
        foreach ([$tableAlias, $jsonColumn, $rowAlias] as $identifier) {
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_.]*$/D', $identifier)) {
                throw new InvalidArgumentException('Invalid internal JSON identifier.');
            }
        }
        if (!in_array($path, ['$[*]', '$.bonus[*]'], true)) {
            throw new InvalidArgumentException('Unsupported JSON row path.');
        }
        if (DB::getDriverName() === 'sqlite') {
            $sqlitePath = str_replace('[*]', '', $path);
            return "json_each({$jsonColumn}, '{$sqlitePath}') AS {$rowAlias}";
        }
        if (DB::getDriverName() !== 'mysql') {
            throw new InvalidArgumentException('Report JSON queries support MySQL and SQLite.');
        }
        return "JSON_TABLE(COALESCE({$jsonColumn}, JSON_ARRAY()), '{$path}' COLUMNS (ordinal FOR ORDINALITY, value JSON PATH '$')) AS {$rowAlias}";
    }

    public static function value(string $jsonColumn, string $key): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_.]*$/D', $jsonColumn) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $key)) {
            throw new InvalidArgumentException('Invalid internal JSON field.');
        }
        $expression = "JSON_EXTRACT({$jsonColumn}, '$.{$key}')";
        return DB::getDriverName() === 'sqlite' ? $expression : "NULLIF(JSON_UNQUOTE({$expression}), 'null')";
    }

    public static function ordinal(string $alias): string
    {
        return DB::getDriverName() === 'sqlite' ? "CAST({$alias}.key AS INTEGER)" : "{$alias}.ordinal";
    }

    public static function integer(string $expression): string
    {
        return 'CAST('.$expression.' AS '.(DB::getDriverName() === 'sqlite' ? 'INTEGER' : 'SIGNED').')';
    }

    public static function dateTime(string $date, string $time): string
    {
        $time = "COALESCE(NULLIF(TRIM({$time}), ''), '00:00:00')";
        return DB::getDriverName() === 'sqlite' ? "DATE({$date}) || ' ' || {$time}" : "CONCAT(DATE({$date}), ' ', {$time})";
    }
}
