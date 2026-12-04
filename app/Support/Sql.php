<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * The few bits of SQL each database writes its own way (SQLite, MySQL/MariaDB, PostgreSQL). Everything else goes
 * through the query builder, which already speaks all of them.
 */
class Sql
{
    public static function driver(): string
    {
        return DB::connection()->getDriverName();
    }

    /** The start of the hour a timestamp column falls in, as an expression (Y-m-d H:00:00). */
    public static function hour(string $column): string
    {
        return match (self::driver()) {
            'sqlite' => "strftime('%Y-%m-%d %H:00:00', {$column})",
            'pgsql' => "date_trunc('hour', {$column})",
            default => "DATE_FORMAT({$column}, '%Y-%m-%d %H:00:00')",
        };
    }
}
