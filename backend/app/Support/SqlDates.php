<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Raw SQL date snippets written for whichever database is in use: MySQL in production,
 * SQLite in the CI test run, which has no date_format().
 */
final class SqlDates
{
    /** "2026-09" for a date column. */
    public static function yearMonth(string $column): string
    {
        return self::format($column, '%Y-%m');
    }

    /** "2026-09-01" for a date column. */
    public static function firstOfMonth(string $column): string
    {
        return self::format($column, '%Y-%m-01');
    }

    private static function format(string $column, string $pattern): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('{$pattern}', {$column})"
            : "date_format({$column}, '{$pattern}')";
    }
}
