<?php

namespace App\Database;

use Illuminate\Database\MySqlConnection as Base;
use Illuminate\Database\Schema\Grammars\MySqlGrammar;
use Illuminate\Support\Fluent;

/**
 * MySQL, with JSON columns kept as text. MySQL's own JSON type rewrites what is stored (keys re-sorted, spaces
 * added), and the newsroom keeps order in JSON (Bitcoin first in the markets, segments in running order) and looks
 * for exact text in it. SQLite, PostgreSQL's json and MariaDB keep it as written already. (AppServiceProvider)
 */
class MySqlConnection extends Base
{
    protected function getDefaultSchemaGrammar()
    {
        return new class($this) extends MySqlGrammar
        {
            protected function typeJson(Fluent $column)
            {
                return 'longtext';
            }

            protected function typeJsonb(Fluent $column)
            {
                return 'longtext';
            }
        };
    }
}
